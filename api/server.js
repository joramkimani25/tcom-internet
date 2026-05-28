// ============================================
// TCOM API — Express Server
// ============================================

require('dotenv').config();

const express = require('express');
const cors = require('cors');
const helmet = require('helmet');
const rateLimit = require('express-rate-limit');

const { testConnections } = require('./db');
const authRoutes = require('./routes/authRoutes');
const customerRoutes = require('./routes/customerRoutes');
const chatRoutes = require('./routes/chatRoutes');
const ticketRoutes = require('./routes/ticketRoutes');
const planRoutes = require('./routes/planRoutes');
const mpesaRoutes = require('./routes/mpesaRoutes');
const loyaltyRoutes = require('./routes/loyaltyRoutes');
const connectionRoutes = require('./routes/connectionRoutes');
const notificationRoutes = require('./routes/notificationRoutes');
const splynxRoutes = require('./routes/splynxRoutes');
const financeRoutes = require('./routes/financeRoutes');
const reportsManagementRoutes = require('./routes/reportsManagementRoutes');
const backupSyncRoutes = require('./routes/backupSyncRoutes');
const { startOnuSync } = require('./jobs/onuSync');
const { startInvoiceReminder } = require('./jobs/invoiceReminder');
const { startDailySnapshot } = require('./jobs/dailySnapshot');
let kraRoutes = null;
let startKraSyncWorkers = null;

try {
  kraRoutes = require('./routes/kraRoutes');
} catch (err) {
  console.warn('[startup] KRA routes unavailable:', err.message);
}

try {
  ({ startKraSyncWorkers } = require('./jobs/kraSyncWorker'));
} catch (err) {
  console.warn('[startup] KRA workers unavailable:', err.message);
}

const app = express();
const PORT = process.env.PORT || 3001;

// --------------- Middleware ---------------
app.use(helmet());
app.use(cors());
app.use(express.json());

// Rate limiter for auth endpoints
const authLimiter = rateLimit({
  windowMs: 15 * 60 * 1000, // 15 minutes
  max: 30,                   // 30 attempts per window
  message: { error: 'Too many requests, please try again later' },
  standardHeaders: true,
  legacyHeaders: false,
});

// --------------- Routes ---------------
app.get('/api/health', async (req, res) => {
  res.json({ status: 'ok', timestamp: new Date().toISOString(), version: '1.0.0' });
});

app.use('/api/auth', authLimiter, authRoutes);

// Public endpoint: packages for new customers (no auth required)
app.get('/api/plans/packages', async (req, res) => {
  try {
    const { remotePool } = require('./db');
    const [rows] = await remotePool.query(
      `SELECT price,
              MAX(CAST(REGEXP_REPLACE(title, '[^0-9]', '') AS UNSIGNED)) AS speed
       FROM plans
       WHERE price > 0 AND deleted_at IS NULL
         AND title LIKE 'Internet - Main %'
         AND title NOT LIKE 'Internet - Main2%'
       GROUP BY price
       ORDER BY price`
    );
    res.json(rows.map(r => ({ speed: Number(r.speed), price: Number(r.price) })));
  } catch (err) {
    console.error('[packages]', err.message);
    res.status(500).json({ error: 'Failed to load packages' });
  }
});

app.use('/api/customer', customerRoutes);
app.use('/api/billing', customerRoutes);
app.use('/api/chat', chatRoutes);
app.use('/api/tickets', ticketRoutes);
app.use('/api/plans', planRoutes);
app.use('/api/mpesa', mpesaRoutes);
app.use('/api/loyalty', loyaltyRoutes);
app.use('/api/connection', connectionRoutes);
app.use('/api/notifications', notificationRoutes);
app.use('/api/splynx', splynxRoutes);
app.use('/api/expired-accounts', require('./routes/expiredAccountsRoutes'));
app.use('/api/finance', financeRoutes);
if (kraRoutes) {
  app.use('/api/kra', kraRoutes);
}
app.use('/api/reports-management', reportsManagementRoutes);
app.use('/api/backup-sync', backupSyncRoutes);

// Legacy endpoint aliasing - redirect to finance routes
app.get('/api/finance-dashboard-stats', (req, res) => res.redirect(307, '/api/finance/dashboard-stats' + (req.url.includes('?') ? req.url.slice(req.url.indexOf('?')) : '')));
app.get('/api/list-invoices', (req, res) => res.redirect(307, '/api/finance/invoices' + (req.url.includes('?') ? req.url.slice(req.url.indexOf('?')) : '')));
app.get('/api/view-invoices/:id', (req, res) => res.redirect(307, `/api/finance/invoices/${req.params.id}`));
app.get('/api/list-payments', (req, res) => res.redirect(307, '/api/finance/payments' + (req.url.includes('?') ? req.url.slice(req.url.indexOf('?')) : '')));
app.get('/api/list-mpesa', (req, res) => res.redirect(307, '/api/finance/mpesa' + (req.url.includes('?') ? req.url.slice(req.url.indexOf('?')) : '')));

// --------------- Error Handler ---------------
app.use((err, req, res, next) => {
  console.error('[UNHANDLED ERROR]', err);
  res.status(500).json({ error: 'Internal server error' });
});

// --------------- Start ---------------
async function start() {
  console.log('\n🚀 TCOM API starting...\n');
  console.log('  Testing database connections...');
  await testConnections();
  console.log('');

  app.listen(PORT, '0.0.0.0', () => {
    console.log(`  ✓ API server listening on port ${PORT}`);
    console.log(`  ✓ Health check: http://localhost:${PORT}/api/health`);
    console.log(`  ✓ Auth routes:  http://localhost:${PORT}/api/auth/*\n`);
  });

  // Start ONU sync job (SmartOLT → local onu_devices every 10 min)
  startOnuSync();

  // Start invoice reminder job (daily check)
  startInvoiceReminder();

  // Start daily snapshot job (captures expiring accounts at midnight)
  startDailySnapshot();

  // Start KRA sync & reconciliation workers (outbox replay + nightly reconciliation)
  if (startKraSyncWorkers) {
    startKraSyncWorkers();
  }
}

start().catch(err => {
  console.error('Fatal startup error:', err);
  process.exit(1);
});
