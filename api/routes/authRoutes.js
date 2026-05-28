// ============================================
// TCOM API — Auth Routes
// ============================================
// POST /api/auth/login       — Sign In (phone + password)
// POST /api/auth/request-otp — Join Us  (phone → OTP)
// POST /api/auth/verify-otp  — Verify OTP → issue JWT
// POST /api/auth/set-password — New user sets password after OTP
// POST /api/auth/refresh     — Refresh access token
// POST /api/auth/logout      — Invalidate session

const express = require('express');
const bcrypt = require('bcryptjs');
const router = express.Router();

const { localPool, remotePool } = require('../db');
const { generateOTP, normalizePhone, phoneFormats, sendOTP } = require('../sms');
const { generateTokens, verifyToken, authMiddleware } = require('../auth');

// --------------------------------------------------
// Helper: find customer by phone in remote DB
// --------------------------------------------------
async function findCustomerByPhone(phone) {
  const formats = phoneFormats(phone);
  const placeholders = formats.map(() => '?').join(',');

  // Get customer
  const [customers] = await remotePool.query(
    `SELECT c.id, c.name, c.phone_number, c.user_id
     FROM customers c
     WHERE c.phone_number IN (${placeholders})
     AND c.deleted_at IS NULL
     LIMIT 1`,
    formats
  );

  if (customers.length === 0) return null;

  const customer = customers[0];

  // Get linked user (has password)
  if (customer.user_id) {
    const [users] = await remotePool.query(
      `SELECT id, phone, password FROM users WHERE id = ? AND deleted_at IS NULL LIMIT 1`,
      [customer.user_id]
    );
    if (users.length > 0) {
      customer.user = users[0];
    }
  }

  // Get service info
  const [services] = await remotePool.query(
    `SELECT s.id, s.mikrotik_name, s.mikrotik_password, s.status, s.price,
            p.title as plan_name
     FROM services s
     LEFT JOIN plans p ON s.plan_id = p.id
     WHERE s.customer_id = ? AND s.deleted_at IS NULL
     LIMIT 1`,
    [customer.id]
  );
  if (services.length > 0) {
    customer.service = services[0];
  }

  return customer;
}

// --------------------------------------------------
// Helper: find or create app_user in local DB
// --------------------------------------------------
async function findOrCreateAppUser(customer, phone) {
  const norm = normalizePhone(phone);
  const phoneStr = norm.valid ? norm.formatted : phone;

  // Check if app_user exists
  const [existing] = await localPool.query(
    'SELECT * FROM app_users WHERE remote_customer_id = ? LIMIT 1',
    [customer.id]
  );

  if (existing.length > 0) return existing[0];

  // Create new app_user
  const [result] = await localPool.query(
    `INSERT INTO app_users (remote_customer_id, remote_user_id, phone, phone_verified)
     VALUES (?, ?, ?, 0)`,
    [customer.id, customer.user_id || null, phoneStr]
  );

  return {
    id: result.insertId,
    remote_customer_id: customer.id,
    remote_user_id: customer.user_id || null,
    phone: phoneStr,
    phone_verified: 0,
    password_hash: null,
  };
}

// --------------------------------------------------
// Helper: create session in local DB + return tokens
// --------------------------------------------------
async function createSession(appUser, customer, req) {
  const tokenPayload = {
    appUserId: appUser.id,
    customerId: customer.id,
    phone: appUser.phone,
    name: customer.name,
  };
  const { accessToken, refreshToken } = generateTokens(tokenPayload);

  // Store refresh token + device info
  const deviceInfo = req.headers['user-agent'] || 'unknown';
  const ip = req.ip || req.connection?.remoteAddress || 'unknown';
  const expiresAt = new Date(Date.now() + 30 * 24 * 60 * 60 * 1000); // 30 days

  await localPool.query(
    `INSERT INTO sessions (app_user_id, refresh_token, device_info, ip_address, expires_at)
     VALUES (?, ?, ?, ?, ?)`,
    [appUser.id, refreshToken, deviceInfo, ip, expiresAt]
  );

  // Update last_login
  await localPool.query(
    'UPDATE app_users SET last_login = NOW() WHERE id = ?',
    [appUser.id]
  );

  return { accessToken, refreshToken };
}

// ==================================================
// POST /api/auth/login — Sign In with phone + password
// ==================================================
router.post('/login', async (req, res) => {
  try {
    const { phone, password } = req.body;

    if (!phone || !password) {
      return res.status(400).json({ error: 'Phone and password are required' });
    }

    // 1. Find customer in remote DB
    const customer = await findCustomerByPhone(phone);
    if (!customer) {
      return res.status(401).json({ error: 'Phone number not found in our system' });
    }

    // 2. Verify password
    let passwordValid = false;

    // First check remote users table (existing web portal password)
    if (customer.user && customer.user.password) {
      passwordValid = await bcrypt.compare(password, customer.user.password);
    }

    // If not valid, check local app_users table (app-specific password)
    if (!passwordValid) {
      const [appUsers] = await localPool.query(
        'SELECT password_hash FROM app_users WHERE remote_customer_id = ? AND password_hash IS NOT NULL LIMIT 1',
        [customer.id]
      );
      if (appUsers.length > 0 && appUsers[0].password_hash) {
        passwordValid = await bcrypt.compare(password, appUsers[0].password_hash);
      }
    }

    if (!passwordValid) {
      return res.status(401).json({ error: 'Invalid phone number or password' });
    }

    // 3. Create/get app_user + session
    const appUser = await findOrCreateAppUser(customer, phone);

    // Mark as verified since they have a password
    if (!appUser.phone_verified) {
      await localPool.query('UPDATE app_users SET phone_verified = 1 WHERE id = ?', [appUser.id]);
    }

    const tokens = await createSession(appUser, customer, req);

    // 4. Return user info + tokens
    res.json({
      success: true,
      message: 'Login successful',
      user: {
        id: appUser.id,
        customerId: customer.id,
        name: customer.name,
        phone: appUser.phone,
        service: customer.service || null,
      },
      ...tokens,
    });

  } catch (err) {
    console.error('[LOGIN ERROR]', err);
    res.status(500).json({ error: 'Internal server error' });
  }
});

// ==================================================
// POST /api/auth/check-phone — Check if customer exists & has password
// ==================================================
router.post('/check-phone', async (req, res) => {
  try {
    const { phone } = req.body;
    if (!phone) return res.status(400).json({ error: 'Phone number is required' });

    const customer = await findCustomerByPhone(phone);
    if (!customer) {
      return res.json({ exists: false });
    }

    // Check if they have set a mobile app password (local app_user only).
    // We intentionally skip the remote web portal password here so that
    // first-time app users always go through the OTP → set-password flow.
    let hasPassword = false;

    const [appUsers] = await localPool.query(
      'SELECT password_hash FROM app_users WHERE remote_customer_id = ? AND password_hash IS NOT NULL LIMIT 1',
      [customer.id]
    );
    if (appUsers.length > 0 && appUsers[0].password_hash) {
      hasPassword = true;
    }

    res.json({ exists: true, hasPassword, name: customer.name });
  } catch (err) {
    console.error('[CHECK-PHONE ERROR]', err);
    res.status(500).json({ error: 'Internal server error' });
  }
});

// ==================================================
// POST /api/auth/request-otp — Join Us / First time
// ==================================================
router.post('/request-otp', async (req, res) => {
  try {
    const { phone } = req.body;
    if (!phone) {
      return res.status(400).json({ error: 'Phone number is required' });
    }

    const norm = normalizePhone(phone);
    if (!norm.valid) {
      return res.status(400).json({ error: norm.error });
    }

    // 1. Check customer exists in remote DB
    const customer = await findCustomerByPhone(phone);
    if (!customer) {
      return res.status(404).json({
        error: 'Phone number not found in our system. Please contact support to register your service first.',
      });
    }

    // 2. Check if already has password (should use Sign In instead)
    // We allow OTP even if they have a password (for password reset flow later)

    // 3. Rate limit: check recent OTPs
    const [recent] = await localPool.query(
      `SELECT COUNT(*) as cnt FROM otp_codes
       WHERE phone = ? AND created_at > DATE_SUB(NOW(), INTERVAL 1 MINUTE)`,
      [norm.formatted]
    );
    if (recent[0].cnt > 0) {
      return res.status(429).json({ error: 'Please wait before requesting another code' });
    }

    // 4. Generate and store OTP
    const otpLength = parseInt(process.env.OTP_LENGTH) || 6;
    const expiryMin = parseInt(process.env.OTP_EXPIRY_MINUTES) || 10;
    const code = generateOTP(otpLength);
    const expiresAt = new Date(Date.now() + expiryMin * 60 * 1000);

    await localPool.query(
      `INSERT INTO otp_codes (phone, code, purpose, expires_at) VALUES (?, ?, 'signup', ?)`,
      [norm.formatted, code, expiresAt]
    );

    // 5. Send SMS
    const smsResult = await sendOTP(norm.formatted, code);

    res.json({
      success: true,
      message: `Verification code sent to ${norm.formatted}`,
      expiresIn: expiryMin * 60, // seconds
    });

  } catch (err) {
    console.error('[REQUEST-OTP ERROR]', err);
    res.status(500).json({ error: 'Internal server error' });
  }
});

// ==================================================
// POST /api/auth/verify-otp — Verify OTP code
// ==================================================
router.post('/verify-otp', async (req, res) => {
  try {
    const { phone, code } = req.body;
    if (!phone || !code) {
      return res.status(400).json({ error: 'Phone and code are required' });
    }

    const norm = normalizePhone(phone);
    if (!norm.valid) {
      return res.status(400).json({ error: norm.error });
    }

    // ── Normal OTP flow ──
    // 1. Find the latest valid OTP
    const [otps] = await localPool.query(
      `SELECT * FROM otp_codes
         WHERE phone = ? AND verified = 0 AND expires_at > NOW()
         ORDER BY created_at DESC LIMIT 1`,
      [norm.formatted]
    );

      if (otps.length === 0) {
        return res.status(400).json({ error: 'No valid OTP found. Please request a new code.' });
      }

      const otp = otps[0];

      // 2. Check attempts
      const maxAttempts = parseInt(process.env.OTP_MAX_ATTEMPTS) || 5;
      if (otp.attempts >= maxAttempts) {
        return res.status(429).json({ error: 'Too many attempts. Please request a new code.' });
      }

      // Increment attempts
      await localPool.query('UPDATE otp_codes SET attempts = attempts + 1 WHERE id = ?', [otp.id]);

      // 3. Verify code
      if (otp.code !== code) {
        return res.status(400).json({ error: 'Invalid verification code' });
      }

      // 4. Mark as verified
      await localPool.query('UPDATE otp_codes SET verified = 1 WHERE id = ?', [otp.id]);

    // 5. Find customer + create app_user
    const customer = await findCustomerByPhone(phone);
    if (!customer) {
      return res.status(404).json({ error: 'Customer not found' });
    }

    const appUser = await findOrCreateAppUser(customer, phone);

    // Mark phone as verified
    await localPool.query('UPDATE app_users SET phone_verified = 1 WHERE id = ?', [appUser.id]);

    // 6. Check if user needs to set password
    const hasPassword = (customer.user && customer.user.password) || appUser.password_hash;

    if (hasPassword) {
      // Already has password — issue tokens directly
      const tokens = await createSession(appUser, customer, req);
      return res.json({
        success: true,
        message: 'Phone verified successfully',
        needsPassword: false,
        user: {
          id: appUser.id,
          customerId: customer.id,
          name: customer.name,
          phone: appUser.phone,
          service: customer.service || null,
        },
        ...tokens,
      });
    }

    // No password yet — return temp token to set password
    const { generateTokens: genTokens } = require('../auth');
    const tempPayload = {
      appUserId: appUser.id,
      customerId: customer.id,
      phone: appUser.phone,
      purpose: 'set_password',
    };
    const tempToken = require('jsonwebtoken').sign(
      tempPayload,
      process.env.JWT_SECRET || 'tcom_jwt_secret_change_in_production_2026',
      { expiresIn: '15m' }
    );

    res.json({
      success: true,
      message: 'Phone verified. Please set your password.',
      needsPassword: true,
      tempToken,
      user: {
        id: appUser.id,
        customerId: customer.id,
        name: customer.name,
        phone: appUser.phone,
      },
    });

  } catch (err) {
    console.error('[VERIFY-OTP ERROR]', err);
    res.status(500).json({ error: 'Internal server error' });
  }
});

// ==================================================
// POST /api/auth/set-password — Set password after OTP
// ==================================================
router.post('/set-password', async (req, res) => {
  try {
    const { tempToken, password } = req.body;
    if (!tempToken || !password) {
      return res.status(400).json({ error: 'Token and password are required' });
    }
    if (password.length < 6) {
      return res.status(400).json({ error: 'Password must be at least 6 characters' });
    }

    // 1. Verify temp token
    let decoded;
    try {
      decoded = verifyToken(tempToken);
    } catch (err) {
      return res.status(401).json({ error: 'Invalid or expired token. Please verify your phone again.' });
    }
    if (decoded.purpose !== 'set_password') {
      return res.status(401).json({ error: 'Invalid token purpose' });
    }

    // 2. Hash and store password
    const hash = await bcrypt.hash(password, 12);
    await localPool.query(
      'UPDATE app_users SET password_hash = ? WHERE id = ?',
      [hash, decoded.appUserId]
    );

    // 3. Find customer for session
    const [appUsers] = await localPool.query('SELECT * FROM app_users WHERE id = ?', [decoded.appUserId]);
    if (appUsers.length === 0) {
      return res.status(404).json({ error: 'User not found' });
    }
    const appUser = appUsers[0];

    const customer = await findCustomerByPhone(appUser.phone);
    if (!customer) {
      return res.status(404).json({ error: 'Customer not found' });
    }

    // 4. Create session
    const tokens = await createSession(appUser, customer, req);

    res.json({
      success: true,
      message: 'Password set successfully. Welcome to TCOM!',
      user: {
        id: appUser.id,
        customerId: customer.id,
        name: customer.name,
        phone: appUser.phone,
        service: customer.service || null,
      },
      ...tokens,
    });

  } catch (err) {
    console.error('[SET-PASSWORD ERROR]', err);
    res.status(500).json({ error: 'Internal server error' });
  }
});

// ==================================================
// POST /api/auth/refresh — Refresh access token
// ==================================================
router.post('/refresh', async (req, res) => {
  try {
    const { refreshToken } = req.body;
    if (!refreshToken) {
      return res.status(400).json({ error: 'Refresh token is required' });
    }

    // 1. Verify refresh token
    let decoded;
    try {
      decoded = verifyToken(refreshToken);
    } catch (err) {
      return res.status(401).json({ error: 'Invalid or expired refresh token' });
    }
    if (decoded.type !== 'refresh') {
      return res.status(401).json({ error: 'Not a refresh token' });
    }

    // 2. Check session exists in DB
    const [sessions] = await localPool.query(
      'SELECT * FROM sessions WHERE refresh_token = ? AND expires_at > NOW() LIMIT 1',
      [refreshToken]
    );
    if (sessions.length === 0) {
      return res.status(401).json({ error: 'Session not found or expired' });
    }

    // 3. Issue new tokens
    const newPayload = {
      appUserId: decoded.appUserId,
      customerId: decoded.customerId,
      phone: decoded.phone,
      name: decoded.name,
    };
    const tokens = generateTokens(newPayload);

    // 4. Replace old refresh token
    await localPool.query(
      'UPDATE sessions SET refresh_token = ? WHERE refresh_token = ?',
      [tokens.refreshToken, refreshToken]
    );

    res.json({ success: true, ...tokens });

  } catch (err) {
    console.error('[REFRESH ERROR]', err);
    res.status(500).json({ error: 'Internal server error' });
  }
});

// ==================================================
// POST /api/auth/logout — Invalidate session
// ==================================================
router.post('/logout', authMiddleware, async (req, res) => {
  try {
    const { refreshToken } = req.body;

    if (refreshToken) {
      // Delete specific session
      await localPool.query('DELETE FROM sessions WHERE refresh_token = ?', [refreshToken]);
    } else {
      // Delete all sessions for this user
      await localPool.query('DELETE FROM sessions WHERE app_user_id = ?', [req.user.appUserId]);
    }

    res.json({ success: true, message: 'Logged out successfully' });

  } catch (err) {
    console.error('[LOGOUT ERROR]', err);
    res.status(500).json({ error: 'Internal server error' });
  }
});

// ==================================================
// POST /api/auth/change-password — Change app password
// ==================================================
router.post('/change-password', authMiddleware, async (req, res) => {
  try {
    const { currentPassword, newPassword } = req.body;

    if (!currentPassword || !newPassword) {
      return res.status(400).json({ error: 'Current and new passwords are required' });
    }
    if (newPassword.length < 6) {
      return res.status(400).json({ error: 'New password must be at least 6 characters' });
    }
    if (currentPassword === newPassword) {
      return res.status(400).json({ error: 'New password must be different from current password' });
    }

    // Get current password hash
    const [users] = await localPool.query(
      'SELECT id, password_hash FROM app_users WHERE id = ?',
      [req.user.appUserId]
    );
    if (users.length === 0) {
      return res.status(404).json({ error: 'Account not found' });
    }

    const appUser = users[0];

    if (!appUser.password_hash) {
      return res.status(400).json({ error: 'No password set. Please use "Set Password" first.' });
    }

    // Verify current password
    const valid = await bcrypt.compare(currentPassword, appUser.password_hash);
    if (!valid) {
      return res.status(401).json({ error: 'Current password is incorrect' });
    }

    // Hash & store new password
    const hash = await bcrypt.hash(newPassword, 12);
    await localPool.query(
      'UPDATE app_users SET password_hash = ? WHERE id = ?',
      [hash, appUser.id]
    );

    console.log(`[CHANGE-PASSWORD] User ${req.user.appUserId} changed app password`);

    res.json({ success: true, message: 'Password changed successfully' });

  } catch (err) {
    console.error('[CHANGE-PASSWORD ERROR]', err);
    res.status(500).json({ error: 'Internal server error' });
  }
});

// ==================================================
// POST /api/auth/forgot-password — Request password reset OTP
// ==================================================
router.post('/forgot-password', async (req, res) => {
  try {
    const { phone } = req.body;
    if (!phone) {
      return res.status(400).json({ error: 'Phone number is required' });
    }

    const norm = normalizePhone(phone);
    if (!norm.valid) {
      return res.status(400).json({ error: norm.error });
    }

    // 1. Check customer exists
    const customer = await findCustomerByPhone(phone);
    if (!customer) {
      return res.status(404).json({
        error: 'No account found with this phone number.',
      });
    }

    // 2. Rate limit: max 3 per hour, 1 per minute
    const [recentMinute] = await localPool.query(
      `SELECT COUNT(*) as cnt FROM otp_codes
       WHERE phone = ? AND purpose = 'password_reset' AND created_at > DATE_SUB(NOW(), INTERVAL 1 MINUTE)`,
      [norm.formatted]
    );
    if (recentMinute[0].cnt > 0) {
      return res.status(429).json({ error: 'Please wait before requesting another code' });
    }

    const [recentHour] = await localPool.query(
      `SELECT COUNT(*) as cnt FROM otp_codes
       WHERE phone = ? AND purpose = 'password_reset' AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)`,
      [norm.formatted]
    );
    if (recentHour[0].cnt >= 3) {
      return res.status(429).json({ error: 'Too many reset attempts. Please wait 1 hour.' });
    }

    // 3. Generate and store OTP
    const otpLength = parseInt(process.env.OTP_LENGTH) || 6;
    const expiryMin = parseInt(process.env.OTP_EXPIRY_MINUTES) || 10;
    const code = generateOTP(otpLength);
    const expiresAt = new Date(Date.now() + expiryMin * 60 * 1000);

    await localPool.query(
      `INSERT INTO otp_codes (phone, code, purpose, expires_at) VALUES (?, ?, 'password_reset', ?)`,
      [norm.formatted, code, expiresAt]
    );

    // 4. Send OTP via SMS
    const smsResult = await sendOTP(norm.formatted, code);

    const isDev = process.env.NODE_ENV !== 'production';
    const masked = norm.formatted.slice(0, -4) + '****';

    console.log(`[FORGOT-PASSWORD] OTP sent to ${norm.formatted} for customer ${customer.id}`);

    res.json({
      success: true,
      message: `Verification code sent to ${masked}`,
      expiresIn: expiryMin * 60,
    });

  } catch (err) {
    console.error('[FORGOT-PASSWORD ERROR]', err);
    res.status(500).json({ error: 'Internal server error' });
  }
});

// ==================================================
// POST /api/auth/reset-password — Verify OTP + set new password
// ==================================================
router.post('/reset-password', async (req, res) => {
  try {
    const { phone, code, newPassword } = req.body;
    if (!phone || !code || !newPassword) {
      return res.status(400).json({ error: 'Phone, code, and new password are required' });
    }
    if (newPassword.length < 6) {
      return res.status(400).json({ error: 'Password must be at least 6 characters' });
    }

    const norm = normalizePhone(phone);
    if (!norm.valid) {
      return res.status(400).json({ error: norm.error });
    }

    // 1. Find the latest valid OTP for password reset
    const [otps] = await localPool.query(
      `SELECT * FROM otp_codes
       WHERE phone = ? AND purpose = 'password_reset' AND verified = 0 AND expires_at > NOW()
       ORDER BY created_at DESC LIMIT 1`,
      [norm.formatted]
    );

    if (otps.length === 0) {
      return res.status(400).json({ error: 'No valid code found. Please request a new one.' });
    }

    const otp = otps[0];

    // 2. Check attempts
    const maxAttempts = parseInt(process.env.OTP_MAX_ATTEMPTS) || 5;
    if (otp.attempts >= maxAttempts) {
      return res.status(429).json({ error: 'Too many attempts. Please request a new code.' });
    }

    // Increment attempts
    await localPool.query('UPDATE otp_codes SET attempts = attempts + 1 WHERE id = ?', [otp.id]);

    // 3. Verify code
    if (otp.code !== code) {
      return res.status(400).json({ error: 'Invalid verification code' });
    }

    // 4. Mark OTP as verified
    await localPool.query('UPDATE otp_codes SET verified = 1 WHERE id = ?', [otp.id]);

    // 5. Find customer and app_user
    const customer = await findCustomerByPhone(phone);
    if (!customer) {
      return res.status(404).json({ error: 'Customer not found' });
    }

    const appUser = await findOrCreateAppUser(customer, phone);

    // 6. Hash and update password in app_users
    const hash = await bcrypt.hash(newPassword, 12);
    await localPool.query(
      'UPDATE app_users SET password_hash = ?, phone_verified = 1 WHERE id = ?',
      [hash, appUser.id]
    );

    // 7. Also update remote users table if linked
    if (customer.user_id) {
      try {
        await remotePool.query(
          'UPDATE users SET password = ? WHERE id = ?',
          [hash, customer.user_id]
        );
      } catch (e) {
        console.warn('[RESET-PASSWORD] Could not update remote users table:', e.message);
      }
    }

    console.log(`[RESET-PASSWORD] Password reset successful for customer ${customer.id} (${norm.formatted})`);

    // 8. Auto-login: create session
    const tokens = await createSession(appUser, customer, req);

    res.json({
      success: true,
      message: 'Password reset successfully!',
      user: {
        id: appUser.id,
        customerId: customer.id,
        name: customer.name,
        phone: appUser.phone,
        service: customer.service || null,
      },
      ...tokens,
    });

  } catch (err) {
    console.error('[RESET-PASSWORD ERROR]', err);
    res.status(500).json({ error: 'Internal server error' });
  }
});

module.exports = router;
