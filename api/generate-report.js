#!/usr/bin/env node
/**
 * TONYCOM Automated Daily Report Generator
 * 
 * Usage:
 *   node generate-report.js --mode evening     # Today's performance (6PM)
 *   node generate-report.js --mode morning     # Yesterday's results + action items (6AM)
 *   node generate-report.js --mode evening --test   # Save HTML to /tmp, don't send
 *   node generate-report.js --mode evening --no-sms # Skip SMS
 *   node generate-report.js --mode evening --no-email # Skip email
 */

const nodemailer = require('nodemailer');
const https = require('https');
const http = require('http');
const fs = require('fs');

// ==================== CONFIGURATION ====================
const CONFIG = {
  nodeApi: 'http://localhost:3500/api',
  nodeApiKey: 'tcom-api-key-2024',
  phpApi: 'https://tickets.tonycommgroupltd.com/api',

  smtp: {
    host: 'mail.tonycommgroupltd.com',
    port: 587,
    secure: false,
    auth: {
      user: 'support@tonycommgroupltd.com',
      pass: '@Tonycomm0110345166'
    }
  },
  emailFrom: 'TONYCOM Reports <support@tonycommgroupltd.com>',
  emailTo: ['joramkimani25@gmail.com', 'wachirantn@gmail.com', 'kiagayu@gmail.com'],

  sms: {
    apiKey: 'e45c19dea7f24edc02da2705e3468fa4',
    partnerId: '3319',
    shortcode: 'TONYCOM_NET',
    url: 'https://quicksms.advantasms.com/api/services/sendsms/',
    recipients: ['0712848481', '0718742693', '0713403503', '0724085570']
  }
};

// ==================== HTTP HELPER ====================
function httpFetch(url, options = {}) {
  return new Promise((resolve, reject) => {
    const isHttps = url.startsWith('https');
    const mod = isHttps ? https : http;
    const parsed = new URL(url);

    const reqOpts = {
      hostname: parsed.hostname,
      port: parsed.port || (isHttps ? 443 : 80),
      path: parsed.pathname + parsed.search,
      method: options.method || 'GET',
      headers: { 'Content-Type': 'application/json', ...options.headers },
      rejectUnauthorized: false
    };

    const req = mod.request(reqOpts, (res) => {
      let body = '';
      res.on('data', chunk => body += chunk);
      res.on('end', () => {
        try { resolve(JSON.parse(body)); }
        catch (e) { reject(new Error(`Parse error from ${url}: ${body.substring(0, 300)}`)); }
      });
    });

    req.on('error', reject);
    req.setTimeout(20000, () => { req.destroy(); reject(new Error(`Timeout: ${url}`)); });

    if (options.body) {
      const payload = typeof options.body === 'string' ? options.body : JSON.stringify(options.body);
      req.write(payload);
    }
    req.end();
  });
}

// ==================== DATE / FORMAT HELPERS ====================
const MONTHS = ['January','February','March','April','May','June','July','August','September','October','November','December'];

function toDateStr(d) { return d.toISOString().split('T')[0]; }
function fmtDate(d) { return `${d.getDate()} ${MONTHS[d.getMonth()]} ${d.getFullYear()}`; }
function fmtMonth(d) { return MONTHS[d.getMonth()]; }
function fmtNum(n) { return (n != null ? Number(n) : 0).toLocaleString('en-KE'); }
function escHtml(s) { return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }

function normalizePhone(phone) {
  if (!phone) return { valid: false, normalized: phone };
  const cleaned = String(phone).trim().replace(/[^\d+]/g, '');
  if (cleaned.startsWith('+')) {
    return { valid: /^\+254\d{9}$/.test(cleaned), normalized: cleaned };
  }
  if (/^254\d{9}$/.test(cleaned)) {
    return { valid: true, normalized: '+' + cleaned };
  }
  if (/^0\d{9}$/.test(cleaned)) {
    return { valid: true, normalized: '+254' + cleaned.slice(1) };
  }
  return { valid: false, normalized: cleaned };
}

function formatAdvantaPhone(phone) {
  const result = normalizePhone(phone);
  if (!result.valid) return null;
  return result.normalized.replace(/^\+/, '');
}

function yesterday(d) {
  const y = new Date(d);
  y.setDate(y.getDate() - 1);
  return y;
}

function monthStart(d) {
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-01`;
}

// ==================== API FETCHERS ====================
async function fetchFinanceSummary(date) {
  const url = `${CONFIG.nodeApi}/finance/report/summary?period=daily&date=${date}`;
  return httpFetch(url, { headers: { 'x-api-key': CONFIG.nodeApiKey } });
}

async function fetchNewCustomers(start, end) {
  let url = `${CONFIG.nodeApi}/finance/new-customers`;
  if (start && end) url += `?start=${start}&end=${end}`;
  return httpFetch(url, { headers: { 'x-api-key': CONFIG.nodeApiKey } });
}

async function fetchTicketSnapshot(dateOrToday) {
  const path = dateOrToday === 'today' ? 'today' : `date/${dateOrToday}`;
  return httpFetch(`${CONFIG.phpApi}/ticket-snapshots/${path}`);
}

// ==================== FETCH ALL DATA ====================
async function fetchAllData(mode) {
  const now = new Date();
  const reportDate = mode === 'morning' ? yesterday(now) : now;
  const dateStr = toDateStr(reportDate);
  const mStart = monthStart(reportDate);

  console.log('  Fetching live data from APIs...');

  const safeCall = (label, fn) => fn().catch(e => {
    console.error(`  ✗ ${label}: ${e.message}`);
    return { success: false };
  });

  const [financeSummary, currentSummary, dayCustomers, monthCustomers, ticketSnap] = await Promise.all([
    safeCall('Finance summary', () => fetchFinanceSummary(dateStr)),
    safeCall('Current summary', () => fetchNewCustomers()),                  // always "today" for week/month counts
    safeCall('Day customers',   () => fetchNewCustomers(dateStr, dateStr)),  // specific day's new customers
    safeCall('Month customers', () => fetchNewCustomers(mStart, dateStr)),   // monthly paid/unpaid
    safeCall('Ticket snapshot', () => fetchTicketSnapshot(mode === 'morning' ? dateStr : 'today'))
  ]);

  // Morning SMS needs today's fresh ticket snapshot (not yesterday's)
  let todayTicketSnap = ticketSnap;
  if (mode === 'morning') {
    todayTicketSnap = await safeCall('Today tickets', () => fetchTicketSnapshot('today'));
    console.log(`  TodayTix: ${todayTicketSnap.success ? '✓' : '✗'}`);
  }

  console.log(`  Finance:  ${financeSummary.success ? '✓' : '✗'}`);
  console.log(`  Summary:  ${currentSummary.success ? '✓' : '✗'}`);
  console.log(`  DayCust:  ${dayCustomers.success ? '✓' : '✗'}`);
  console.log(`  MonthCust:${monthCustomers.success ? '✓' : '✗'}`);
  console.log(`  Tickets:  ${ticketSnap.success ? '✓' : '✗'}`);

  if (!financeSummary.success && !currentSummary.success) {
    throw new Error('Critical: Both finance APIs failed. Aborting.');
  }

  return { financeSummary, currentSummary, dayCustomers, monthCustomers, ticketSnap, todayTicketSnap, reportDate };
}

// ==================== HTML TEMPLATE ENGINE ====================
const TYPE_COLORS = ['#5b8def','#2ecc71','#e74c3c','#f1c40f','#1abc9c','#9b59b6','#e67e22','#2c3e50','#e91e63','#3498db','#795548','#607d8b'];

function buildHTML(data, mode) {
  const { financeSummary, currentSummary, dayCustomers, monthCustomers, ticketSnap, todayTicketSnap, reportDate } = data;
  const fs = financeSummary;

  // --- Extract values ---
  const totalCust   = fs.customers?.total || 0;
  const activeCust  = fs.customers?.statuses?.Active?.count || 0;
  const expiredCust = fs.customers?.statuses?.Expired?.count || 0;
  const newInPeriod = fs.customers?.newInPeriod || 0;
  const activePct   = totalCust > 0 ? Math.round((activeCust / totalCust) * 100) : 0;
  const expiredPct  = 100 - activePct;

  const mpesaAmt  = fs.revenue?.mpesa?.amount || 0;
  const mpesaCnt  = fs.revenue?.mpesa?.count || 0;
  const creditAmt = fs.credit?.inPeriod?.amount || 0;
  const creditCnt = fs.credit?.inPeriod?.count || 0;

  const au = fs.customers?.activeUnpaid || {};
  const unpaidCnt     = au.count || 0;
  const prepaidUnpaid = au.prepaid || 0;
  const recurUnpaid   = au.recurring || 0;

  // New customers counts
  const dayCount = dayCustomers.summary?.total || dayCustomers.customers?.length || 0;
  const weekCount  = currentSummary.summary?.thisWeek || 0;
  const monthCount = currentSummary.summary?.thisMonth || 0;
  const custList = dayCustomers.customers || [];
  const totalFirstPay = custList.reduce((s, c) => s + (c.first_payment || 0), 0);

  // Monthly paid vs unpaid
  const mTotal  = monthCustomers.summary?.total || monthCustomers.customers?.length || 0;
  const mCusts  = monthCustomers.customers || [];
  const mPaid   = mCusts.filter(c => (c.first_payment || 0) > 0).length;
  const mUnpaid = mTotal - mPaid;
  const mPaidPct   = mTotal > 0 ? Math.round((mPaid / mTotal) * 100) : 0;
  const mUnpaidPct = 100 - mPaidPct;

  // Tickets
  const yesterdayTicketData = ticketSnap.data || {};
  const todayTicketData = todayTicketSnap?.data || yesterdayTicketData;
  const emailTicketData = mode === 'morning' ? todayTicketData : yesterdayTicketData;
  const carryOverPending = yesterdayTicketData.pending || 0;
  const tTotal    = emailTicketData.total || 0;
  const tAttended = emailTicketData.attended || 0;
  const tPending  = emailTicketData.pending || 0;
  const tRate     = emailTicketData.rate || 0;
  const byType    = emailTicketData.by_type || [];

  // Labels
  const mo = fmtMonth(reportDate);
  const yr = reportDate.getFullYear();
  const timeNow = new Date();
  const timeStr = `${String(timeNow.getHours()).padStart(2,'0')}:${String(timeNow.getMinutes()).padStart(2,'0')}`;
  const dayLabel = mode === 'morning' ? 'Yesterday' : 'Today';
  const titleIcon = mode === 'morning' ? '&#127749;' : '&#128202;';
  const subtitle = mode === 'morning' ? "Yesterday's Results + Today's Action Items" : 'Comprehensive Business Overview';

  // --- Customer table rows ---
  let custRows = '';
  if (custList.length > 0) {
    custList.forEach((c, i) => {
      const bg = i % 2 !== 0 ? ' style="background:#fff;"' : '';
      const plan = (c.plan_name || '').replace(/^Internet\s*-?\s*/i, '');
      custRows += `<tr${bg}><td style="padding:6px 8px;border-bottom:1px solid #eee;">${escHtml(c.name || 'N/A')}</td><td style="text-align:center;border-bottom:1px solid #eee;">${escHtml(plan)}</td><td style="text-align:center;border-bottom:1px solid #eee;">${fmtNum(c.plan_price)}</td><td style="text-align:center;border-bottom:1px solid #eee;color:#27ae60;font-weight:bold;">${fmtNum(c.first_payment)}</td></tr>`;
    });
    custRows += `<tr><td colspan="3" style="padding:6px 8px;font-weight:bold;">Total First Payments</td><td style="text-align:center;font-weight:bold;color:#1a5276;">KES ${fmtNum(totalFirstPay)}</td></tr>`;
  } else {
    custRows = `<tr><td colspan="4" style="padding:12px;text-align:center;color:#999;">No new customers ${dayLabel.toLowerCase()}</td></tr>`;
  }

  // --- Ticket type rows ---
  let ticketRows = '';
  byType.forEach((t, i) => {
    const bg = i % 2 === 0 ? ' style="background:#f8f9fa;"' : '';
    const col = TYPE_COLORS[i % TYPE_COLORS.length];
    const pct = t.total > 0 ? Math.round((t.attended / t.total) * 100) : 0;
    const barColor = pct >= 80 ? '#27ae60' : pct >= 40 ? '#f39c12' : '#e74c3c';
    const barBg = pct >= 80 ? '#e8f8f5' : '#fde8e8';
    const typeUrl = `https://tickets.tonycommgroupltd.com/tickets?type=${encodeURIComponent(t.type)}`;
    ticketRows += `<tr${bg}><td style="padding:6px 8px;border-bottom:1px solid #eee;"><span style="color:${col};">&#9679;</span> <a href="${typeUrl}" style="color:#1a5276;text-decoration:none;font-weight:500;" target="_blank">${escHtml(t.type)}</a></td><td style="text-align:center;border-bottom:1px solid #eee;font-weight:bold;">${t.total}</td><td style="text-align:center;border-bottom:1px solid #eee;color:#27ae60;">${t.attended}</td><td style="text-align:center;border-bottom:1px solid #eee;color:#e74c3c;">${t.pending}</td><td style="text-align:center;border-bottom:1px solid #eee;">${pct}%</td><td style="padding:6px 8px;border-bottom:1px solid #eee;"><table width="100%" style="border-radius:8px;overflow:hidden;height:12px;background:${barBg};" cellpadding="0" cellspacing="0"><tr><td width="${Math.max(pct, 2)}%" style="background:${barColor};height:12px;"></td><td></td></tr></table></td></tr>`;
  });

  if (mode === 'morning') {
    return `<html><head><meta charset="utf-8"><title>TONYCOM Morning Report</title></head>
<body style="margin:0;padding:0;background:#f0f2f5;font-family:Arial,Helvetica,sans-serif;">
<table width="100%" cellpadding="0" cellspacing="0" style="background:#f0f2f5;padding:20px;">
<tr><td align="center">
<table width="700" cellpadding="0" cellspacing="0" style="background:#fff;border-radius:12px;overflow:hidden;box-shadow:0 2px 8px rgba(0,0,0,0.08);">

<!-- HEADER -->
<tr><td style="background:linear-gradient(135deg,#1a5276,#2980b9);padding:24px 30px;">
<table width="100%"><tr>
<td><span style="color:#fff;font-size:24px;font-weight:bold;">&#127749; TONYCOM Morning Report</span><br>
<span style="color:rgba(255,255,255,0.75);font-size:13px;">Yesterday's Results + Today's Action Items</span></td>
<td align="right"><span style="color:#fff;font-size:16px;font-weight:bold;">${fmtDate(reportDate)}</span><br>
<span style="color:rgba(255,255,255,0.7);font-size:12px;">Generated at ${timeStr} EAT</span></td>
</tr></table>
</td></tr>

<!-- SECTION 1: CUSTOMER OVERVIEW -->
<tr><td style="padding:20px 30px 5px;">
<table width="100%"><tr><td style="font-size:18px;font-weight:bold;color:#1a5276;border-bottom:3px solid #3498db;padding-bottom:8px;">&#128101; Customer Overview</td></tr></table>
</td></tr>
<tr><td style="padding:10px 30px;">
<table width="100%" cellpadding="0" cellspacing="0">
<tr>
<td width="33%" style="padding:5px;"><table width="100%" style="background:#eaf2f8;border-radius:10px;border-left:4px solid #2980b9;padding:14px;"><tr><td style="color:#777;font-size:10px;text-transform:uppercase;letter-spacing:1px;">Total Customers</td></tr><tr><td style="color:#1a5276;font-size:30px;font-weight:bold;">${fmtNum(totalCust)}</td></tr></table></td>
<td width="33%" style="padding:5px;"><table width="100%" style="background:#e8f8f5;border-radius:10px;border-left:4px solid #27ae60;padding:14px;"><tr><td style="color:#777;font-size:10px;text-transform:uppercase;letter-spacing:1px;">Online / Active</td></tr><tr><td style="color:#27ae60;font-size:30px;font-weight:bold;">${fmtNum(activeCust)} <span style="font-size:14px;color:#777;">(${activePct}%)</span></td></tr></table></td>
<td width="33%" style="padding:5px;"><table width="100%" style="background:#fdf2f2;border-radius:10px;border-left:4px solid #e74c3c;padding:14px;"><tr><td style="color:#777;font-size:10px;text-transform:uppercase;letter-spacing:1px;">Expired / Disabled</td></tr><tr><td style="color:#e74c3c;font-size:30px;font-weight:bold;">${fmtNum(expiredCust)} <span style="font-size:14px;color:#777;">(${expiredPct}%)</span></td></tr></table></td>
</tr></table>
</td></tr>
<tr><td style="padding:5px 30px 15px;">
<table width="100%" style="border-radius:20px;overflow:hidden;height:22px;" cellpadding="0" cellspacing="0"><tr>
<td width="${activePct}%" style="background:linear-gradient(90deg,#27ae60,#2ecc71);height:22px;text-align:center;color:#fff;font-size:11px;font-weight:bold;">${activePct}% Active</td>
<td width="${expiredPct}%" style="background:linear-gradient(90deg,#e74c3c,#c0392b);height:22px;text-align:center;color:#fff;font-size:11px;font-weight:bold;">${expiredPct}% Expired</td>
</tr></table>
</td></tr>

<!-- SECTION 2: NEW PPPoE CREATED YESTERDAY -->
<tr><td style="padding:15px 30px 5px;">
<table width="100%"><tr><td style="font-size:18px;font-weight:bold;color:#1a5276;border-bottom:3px solid #27ae60;padding-bottom:8px;">&#127381; New PPPoE Created Yesterday</td></tr></table>
</td></tr>
<tr><td style="padding:10px 30px;">
<table width="100%" cellpadding="0" cellspacing="0">
<tr>
<td width="100%" style="padding:5px;"><table width="100%" style="background:#e8f8f5;border-radius:10px;padding:14px;text-align:center;"><tr><td style="color:#777;font-size:10px;text-transform:uppercase;">Created Yesterday</td></tr><tr><td style="color:#27ae60;font-size:32px;font-weight:bold;">${dayCount}</td></tr></table></td>
</tr></table>
</td></tr>
<tr><td style="padding:5px 30px 15px;">
<table width="100%" style="font-size:12px;border-collapse:collapse;background:#f8f9fa;border-radius:8px;overflow:hidden;">
<tr style="background:#27ae60;"><th style="padding:8px;color:#fff;text-align:left;">Customer</th><th style="padding:8px;color:#fff;">Plan</th><th style="padding:8px;color:#fff;">Price</th><th style="padding:8px;color:#fff;">1st Payment</th></tr>
${custRows}
</table>
</td></tr>

<!-- SECTION 3: ALL NEW TICKETS BY TYPE -->
<tr><td style="padding:15px 30px 5px;">
<table width="100%"><tr><td style="font-size:18px;font-weight:bold;color:#1a5276;border-bottom:3px solid #e74c3c;padding-bottom:8px;">&#127915; All New Tickets by Type</td></tr></table>
</td></tr>
<tr><td style="padding:10px 30px;">
<table width="100%" cellpadding="0" cellspacing="0">
<tr>
<td width="25%" style="padding:5px;"><table width="100%" style="background:#eaf2f8;border-radius:10px;padding:12px;text-align:center;"><tr><td style="color:#777;font-size:10px;text-transform:uppercase;">Total</td></tr><tr><td style="color:#1a5276;font-size:28px;font-weight:bold;">${tTotal}</td></tr></table></td>
<td width="25%" style="padding:5px;"><table width="100%" style="background:#e8f8f5;border-radius:10px;padding:12px;text-align:center;"><tr><td style="color:#777;font-size:10px;text-transform:uppercase;">Attended</td></tr><tr><td style="color:#27ae60;font-size:28px;font-weight:bold;">${tAttended}</td></tr></table></td>
<td width="25%" style="padding:5px;"><table width="100%" style="background:#fdf2f2;border-radius:10px;padding:12px;text-align:center;"><tr><td style="color:#777;font-size:10px;text-transform:uppercase;">Pending</td></tr><tr><td style="color:#e74c3c;font-size:28px;font-weight:bold;">${tPending}</td></tr></table></td>
<td width="25%" style="padding:5px;"><table width="100%" style="background:#fef9e7;border-radius:10px;padding:12px;text-align:center;"><tr><td style="color:#777;font-size:10px;text-transform:uppercase;">Attendance</td></tr><tr><td style="color:#f39c12;font-size:28px;font-weight:bold;">${tRate}%</td></tr></table></td>
</tr></table>
</td></tr>
<tr><td style="padding:5px 30px 15px;">
<table width="100%" style="font-size:12px;border-collapse:collapse;">
<tr style="background:#1a5276;"><th style="padding:8px;text-align:left;color:#fff;">Type</th><th style="padding:8px;text-align:center;color:#fff;">Total</th><th style="padding:8px;text-align:center;color:#fff;">Attended</th><th style="padding:8px;text-align:center;color:#fff;">Pending</th><th style="padding:8px;text-align:center;color:#fff;">Attendance %</th><th style="padding:8px;color:#fff;width:140px;">Progress</th></tr>
${ticketRows}
<tr style="background:#1a5276;"><td style="padding:8px;color:#fff;font-weight:bold;">TOTAL</td><td style="text-align:center;color:#fff;font-weight:bold;">${tTotal}</td><td style="text-align:center;color:#2ecc71;font-weight:bold;">${tAttended}</td><td style="text-align:center;color:#e74c3c;font-weight:bold;">${tPending}</td><td style="text-align:center;color:#f39c12;font-weight:bold;">${tRate}%</td><td></td></tr>
</table>
</td></tr>

<!-- SECTION 4: ACTION ITEMS -->
<tr><td style="padding:15px 30px 5px;">
<table width="100%"><tr><td style="font-size:18px;font-weight:bold;color:#1a5276;border-bottom:3px solid #2980b9;padding-bottom:8px;">&#9989; Today's Action Items</td></tr></table>
</td></tr>
<tr><td style="padding:10px 30px 20px;">
<table width="100%" style="font-size:13px;">
${carryOverPending > 0 ? `<tr><td style="padding:6px 0;color:#e74c3c;">&#9888;&#65039; <b>${carryOverPending} pending tickets</b> carried over from yesterday &mdash; prioritize attendance</td></tr>` : ''}
${unpaidCnt > 0 ? `<tr><td style="padding:6px 0;color:#f39c12;">&#128176; <b>${unpaidCnt} active customers unpaid</b> (Prepaid: ${prepaidUnpaid}, Recurring: ${recurUnpaid}) &mdash; follow up</td></tr>` : ''}
${mUnpaid > 0 ? `<tr><td style="padding:6px 0;color:#8e44ad;">&#128100; <b>${mUnpaid} new customer(s) this month haven't paid</b> &mdash; send reminders</td></tr>` : ''}
<tr><td style="padding:6px 0;color:#27ae60;">&#128200; Yesterday's M-Pesa: KES ${fmtNum(mpesaAmt)} &mdash; ${mpesaAmt >= 100000 ? 'strong day!' : 'push for more collections today'}</td></tr>
</table>
</td></tr>

<!-- FOOTER -->
<tr><td style="padding:20px 30px;background:#1a5276;text-align:center;">
<p style="color:rgba(255,255,255,0.9);font-size:12px;margin:0;">TONYCOM Group Ltd - Morning Business Report</p>
<p style="color:rgba(255,255,255,0.6);font-size:10px;margin:5px 0 0;">Generated on ${toDateStr(reportDate)} at ${timeStr} EAT | tickets.tonycommgroupltd.com</p>
</td></tr>

</table>
</td></tr></table>
</body></html>`;
  }

  // Attended/pending bar widths
  const aPct = Math.max(tRate, 1);
  const pPct = 100 - aPct;

  // --- Assemble HTML ---
  let html = `<html><head><meta charset="utf-8"><title>TONYCOM Daily Report</title></head>
<body style="margin:0;padding:0;background:#f0f2f5;font-family:Arial,Helvetica,sans-serif;">
<table width="100%" cellpadding="0" cellspacing="0" style="background:#f0f2f5;padding:20px;">
<tr><td align="center">
<table width="700" cellpadding="0" cellspacing="0" style="background:#fff;border-radius:12px;overflow:hidden;box-shadow:0 2px 8px rgba(0,0,0,0.08);">

<!-- HEADER -->
<tr><td style="background:linear-gradient(135deg,#1a5276,#2980b9);padding:24px 30px;">
<table width="100%"><tr>
<td><span style="color:#fff;font-size:24px;font-weight:bold;">${titleIcon} TONYCOM Daily Report</span><br>
<span style="color:rgba(255,255,255,0.75);font-size:13px;">${subtitle}</span></td>
<td align="right"><span style="color:#fff;font-size:16px;font-weight:bold;">${fmtDate(reportDate)}</span><br>
<span style="color:rgba(255,255,255,0.7);font-size:12px;">Generated at ${timeStr} EAT</span></td>
</tr></table>
</td></tr>

<!-- ===================== SECTION 1: CUSTOMER STATUS ===================== -->
<tr><td style="padding:20px 30px 5px;">
<table width="100%"><tr><td style="font-size:18px;font-weight:bold;color:#1a5276;border-bottom:3px solid #3498db;padding-bottom:8px;">&#128101; Customer Status</td></tr></table>
</td></tr>
<tr><td style="padding:10px 30px;">
<table width="100%" cellpadding="0" cellspacing="0">
<tr>
<td width="25%" style="padding:5px;"><table width="100%" style="background:#eaf2f8;border-radius:10px;border-left:4px solid #2980b9;padding:14px;"><tr><td style="color:#777;font-size:10px;text-transform:uppercase;letter-spacing:1px;">Total Customers</td></tr><tr><td style="color:#1a5276;font-size:30px;font-weight:bold;">${fmtNum(totalCust)}</td></tr></table></td>
<td width="25%" style="padding:5px;"><table width="100%" style="background:#e8f8f5;border-radius:10px;border-left:4px solid #27ae60;padding:14px;"><tr><td style="color:#777;font-size:10px;text-transform:uppercase;letter-spacing:1px;">Active / Online</td></tr><tr><td style="color:#27ae60;font-size:30px;font-weight:bold;">${fmtNum(activeCust)} <span style="font-size:14px;color:#777;">(${activePct}%)</span></td></tr></table></td>
<td width="25%" style="padding:5px;"><table width="100%" style="background:#fdf2f2;border-radius:10px;border-left:4px solid #e74c3c;padding:14px;"><tr><td style="color:#777;font-size:10px;text-transform:uppercase;letter-spacing:1px;">Expired</td></tr><tr><td style="color:#e74c3c;font-size:30px;font-weight:bold;">${fmtNum(expiredCust)} <span style="font-size:14px;color:#777;">(${expiredPct}%)</span></td></tr></table></td>
<td width="25%" style="padding:5px;"><table width="100%" style="background:#eaf2f8;border-radius:10px;border-left:4px solid #3498db;padding:14px;"><tr><td style="color:#777;font-size:10px;text-transform:uppercase;letter-spacing:1px;">New This Month</td></tr><tr><td style="color:#3498db;font-size:30px;font-weight:bold;">${fmtNum(newInPeriod)}</td></tr></table></td>
</tr></table>
</td></tr>
<tr><td style="padding:5px 30px 15px;">
<table width="100%" style="border-radius:20px;overflow:hidden;height:22px;" cellpadding="0" cellspacing="0"><tr>
<td width="${activePct}%" style="background:linear-gradient(90deg,#27ae60,#2ecc71);height:22px;text-align:center;color:#fff;font-size:11px;font-weight:bold;">${activePct}% Active</td>
<td width="${expiredPct}%" style="background:linear-gradient(90deg,#e74c3c,#c0392b);height:22px;text-align:center;color:#fff;font-size:11px;font-weight:bold;">${expiredPct}% Expired</td>
</tr></table>
</td></tr>

<!-- ===================== SECTION 2: NEW PPPoE CREATED ===================== -->
<tr><td style="padding:15px 30px 5px;">
<table width="100%"><tr><td style="font-size:18px;font-weight:bold;color:#1a5276;border-bottom:3px solid #27ae60;padding-bottom:8px;">&#127381; New PPPoE Created on System</td></tr></table>
</td></tr>
<tr><td style="padding:10px 30px;">
<table width="100%" cellpadding="0" cellspacing="0">
<tr>
<td width="33%" style="padding:5px;"><table width="100%" style="background:#e8f8f5;border-radius:10px;padding:14px;text-align:center;"><tr><td style="color:#777;font-size:10px;text-transform:uppercase;">${dayLabel}</td></tr><tr><td style="color:#27ae60;font-size:32px;font-weight:bold;">${dayCount}</td></tr></table></td>
<td width="33%" style="padding:5px;"><table width="100%" style="background:#fef9e7;border-radius:10px;padding:14px;text-align:center;"><tr><td style="color:#777;font-size:10px;text-transform:uppercase;">This Week</td></tr><tr><td style="color:#f39c12;font-size:32px;font-weight:bold;">${weekCount}</td></tr></table></td>
<td width="33%" style="padding:5px;"><table width="100%" style="background:#eaf2f8;border-radius:10px;padding:14px;text-align:center;"><tr><td style="color:#777;font-size:10px;text-transform:uppercase;">This Month (${mo})</td></tr><tr><td style="color:#2980b9;font-size:32px;font-weight:bold;">${monthCount}</td></tr></table></td>
</tr></table>
</td></tr>
<tr><td style="padding:5px 30px 15px;">
<table width="100%" style="font-size:12px;border-collapse:collapse;background:#f8f9fa;border-radius:8px;overflow:hidden;">
<tr style="background:#27ae60;"><th style="padding:8px;color:#fff;text-align:left;">Customer</th><th style="padding:8px;color:#fff;">Plan</th><th style="padding:8px;color:#fff;">Price</th><th style="padding:8px;color:#fff;">1st Payment</th></tr>
${custRows}
</table>
</td></tr>

<!-- ===================== SECTION 3: DAILY REVENUE & CREDIT ===================== -->
<tr><td style="padding:15px 30px 5px;">
<table width="100%"><tr><td style="font-size:18px;font-weight:bold;color:#1a5276;border-bottom:3px solid #f39c12;padding-bottom:8px;">&#128176; ${dayLabel}'s Revenue &amp; Credit Report</td></tr></table>
</td></tr>
<tr><td style="padding:10px 30px;">
<table width="100%" cellpadding="0" cellspacing="0">
<tr>
<td width="33%" style="padding:5px;"><table width="100%" style="background:#e8f8f5;border-radius:10px;border-left:4px solid #27ae60;padding:14px;"><tr><td style="color:#777;font-size:10px;text-transform:uppercase;">M-Pesa Revenue</td></tr><tr><td style="color:#27ae60;font-size:24px;font-weight:bold;">KES ${fmtNum(mpesaAmt)}</td></tr><tr><td style="color:#999;font-size:11px;">${mpesaCnt} transactions</td></tr></table></td>
<td width="33%" style="padding:5px;"><table width="100%" style="background:#fdf2f2;border-radius:10px;border-left:4px solid #e74c3c;padding:14px;"><tr><td style="color:#777;font-size:10px;text-transform:uppercase;">Credits Given ${dayLabel}</td></tr><tr><td style="color:#e74c3c;font-size:24px;font-weight:bold;">KES ${fmtNum(creditAmt)}</td></tr><tr><td style="color:#999;font-size:11px;">${creditCnt} transactions</td></tr></table></td>
<td width="33%" style="padding:5px;"><table width="100%" style="background:#fef9e7;border-radius:10px;border-left:4px solid #f39c12;padding:14px;"><tr><td style="color:#777;font-size:10px;text-transform:uppercase;">Active But Unpaid</td></tr><tr><td style="color:#f39c12;font-size:24px;font-weight:bold;">${unpaidCnt}</td></tr><tr><td style="color:#999;font-size:11px;">Prepaid: <b style="color:#e67e22;">${prepaidUnpaid}</b> | Recurring: <b style="color:#8e44ad;">${recurUnpaid}</b></td></tr></table></td>
</tr></table>
</td></tr>

<!-- ===================== SECTION 4: MONTHLY NEW CUSTOMER PAYMENT STATUS ===================== -->
<tr><td style="padding:15px 30px 5px;">
<table width="100%"><tr><td style="font-size:18px;font-weight:bold;color:#1a5276;border-bottom:3px solid #8e44ad;padding-bottom:8px;">&#128197; ${mo} ${yr} - New Customer Payment Status</td></tr></table>
</td></tr>
<tr><td style="padding:10px 30px;">
<table width="100%" cellpadding="0" cellspacing="0">
<tr>
<td width="33%" style="padding:5px;"><table width="100%" style="background:#eaf2f8;border-radius:10px;padding:14px;text-align:center;"><tr><td style="color:#777;font-size:10px;text-transform:uppercase;">Total New (${mo})</td></tr><tr><td style="color:#2980b9;font-size:32px;font-weight:bold;">${mTotal}</td></tr></table></td>
<td width="33%" style="padding:5px;"><table width="100%" style="background:#e8f8f5;border-radius:10px;padding:14px;text-align:center;"><tr><td style="color:#777;font-size:10px;text-transform:uppercase;">Paid</td></tr><tr><td style="color:#27ae60;font-size:32px;font-weight:bold;">${mPaid} <span style="font-size:14px;">(${mPaidPct}%)</span></td></tr></table></td>
<td width="33%" style="padding:5px;"><table width="100%" style="background:#fdf2f2;border-radius:10px;padding:14px;text-align:center;"><tr><td style="color:#777;font-size:10px;text-transform:uppercase;">Not Paid</td></tr><tr><td style="color:#e74c3c;font-size:32px;font-weight:bold;">${mUnpaid} <span style="font-size:14px;">(${mUnpaidPct}%)</span></td></tr></table></td>
</tr></table>
</td></tr>
<tr><td style="padding:5px 30px 15px;">
<table width="100%" style="border-radius:20px;overflow:hidden;height:22px;" cellpadding="0" cellspacing="0"><tr>
<td width="${mPaidPct}%" style="background:linear-gradient(90deg,#27ae60,#2ecc71);height:22px;text-align:center;color:#fff;font-size:11px;font-weight:bold;">${mPaidPct}% Paid</td>
<td width="${mUnpaidPct}%" style="background:#e74c3c;height:22px;${mUnpaidPct > 5 ? `text-align:center;color:#fff;font-size:11px;font-weight:bold;">${mUnpaidPct}% Unpaid` : '">'}</td>
</tr></table>
</td></tr>

<!-- ===================== SECTION 5: TICKET ATTENDANCE ===================== -->
<tr><td style="padding:15px 30px 5px;">
<table width="100%"><tr><td style="font-size:18px;font-weight:bold;color:#1a5276;border-bottom:3px solid #e74c3c;padding-bottom:8px;">&#127915; ${dayLabel}'s Ticket Attendance Overview</td></tr></table>
</td></tr>
<tr><td style="padding:10px 30px;">
<table width="100%" cellpadding="0" cellspacing="0">
<tr>
<td width="25%" style="padding:5px;"><table width="100%" style="background:#eaf2f8;border-radius:10px;padding:12px;text-align:center;"><tr><td style="color:#777;font-size:10px;text-transform:uppercase;">Total</td></tr><tr><td style="color:#1a5276;font-size:28px;font-weight:bold;">${tTotal}</td></tr></table></td>
<td width="25%" style="padding:5px;"><table width="100%" style="background:#e8f8f5;border-radius:10px;padding:12px;text-align:center;"><tr><td style="color:#777;font-size:10px;text-transform:uppercase;">Attended</td></tr><tr><td style="color:#27ae60;font-size:28px;font-weight:bold;">${tAttended}</td></tr></table></td>
<td width="25%" style="padding:5px;"><table width="100%" style="background:#fdf2f2;border-radius:10px;padding:12px;text-align:center;"><tr><td style="color:#777;font-size:10px;text-transform:uppercase;">Pending</td></tr><tr><td style="color:#e74c3c;font-size:28px;font-weight:bold;">${tPending}</td></tr></table></td>
<td width="25%" style="padding:5px;"><table width="100%" style="background:#fef9e7;border-radius:10px;padding:12px;text-align:center;"><tr><td style="color:#777;font-size:10px;text-transform:uppercase;">Attendance</td></tr><tr><td style="color:#f39c12;font-size:28px;font-weight:bold;">${tRate}%</td></tr></table></td>
</tr></table>
</td></tr>
<tr><td style="padding:5px 30px 10px;">
<table width="100%" style="border-radius:20px;overflow:hidden;height:22px;" cellpadding="0" cellspacing="0"><tr>
<td width="${aPct}%" style="background:linear-gradient(90deg,#27ae60,#2ecc71);height:22px;text-align:center;color:#fff;font-size:11px;font-weight:bold;">${tRate}% Attended</td>
<td width="${pPct}%" style="background:linear-gradient(90deg,#e74c3c,#c0392b);height:22px;text-align:center;color:#fff;font-size:11px;font-weight:bold;">${100 - tRate}% Pending</td>
</tr></table>
</td></tr>
<tr><td style="padding:5px 30px 15px;">
<table width="100%" style="font-size:12px;border-collapse:collapse;">
<tr style="background:#1a5276;"><th style="padding:8px;text-align:left;color:#fff;">Type</th><th style="padding:8px;text-align:center;color:#fff;">Total</th><th style="padding:8px;text-align:center;color:#fff;">Done</th><th style="padding:8px;text-align:center;color:#fff;">Pending</th><th style="padding:8px;text-align:center;color:#fff;">%</th><th style="padding:8px;color:#fff;width:140px;">Progress</th></tr>
${ticketRows}
<tr style="background:#1a5276;"><td style="padding:8px;color:#fff;font-weight:bold;">TOTAL</td><td style="text-align:center;color:#fff;font-weight:bold;">${tTotal}</td><td style="text-align:center;color:#2ecc71;font-weight:bold;">${tAttended}</td><td style="text-align:center;color:#e74c3c;font-weight:bold;">${tPending}</td><td style="text-align:center;color:#f39c12;font-weight:bold;">${tRate}%</td><td></td></tr>
</table>
</td></tr>`;

  // --- Morning mode: add action items ---
  if (mode === 'morning') {
    html += `
<!-- ===================== SECTION 6: ACTION ITEMS (Morning) ===================== -->
<tr><td style="padding:15px 30px 5px;">
<table width="100%"><tr><td style="font-size:18px;font-weight:bold;color:#1a5276;border-bottom:3px solid #2980b9;padding-bottom:8px;">&#9989; Today's Action Items</td></tr></table>
</td></tr>
<tr><td style="padding:10px 30px 20px;">
<table width="100%" style="font-size:13px;">
${tPending > 0 ? `<tr><td style="padding:6px 0;color:#e74c3c;">&#9888;&#65039; <b>${tPending} pending tickets</b> carried over from yesterday &mdash; prioritize attendance</td></tr>` : ''}
${unpaidCnt > 0 ? `<tr><td style="padding:6px 0;color:#f39c12;">&#128176; <b>${unpaidCnt} active customers unpaid</b> (Prepaid: ${prepaidUnpaid}, Recurring: ${recurUnpaid}) &mdash; follow up</td></tr>` : ''}
${mUnpaid > 0 ? `<tr><td style="padding:6px 0;color:#8e44ad;">&#128100; <b>${mUnpaid} new customer(s) this month haven't paid</b> &mdash; send reminders</td></tr>` : ''}
<tr><td style="padding:6px 0;color:#27ae60;">&#128200; Yesterday's M-Pesa: KES ${fmtNum(mpesaAmt)} &mdash; ${mpesaAmt >= 100000 ? 'strong day!' : 'push for more collections today'}</td></tr>
</table>
</td></tr>`;
  }

  // --- Footer ---
  html += `
<!-- FOOTER -->
<tr><td style="padding:20px 30px;background:#1a5276;text-align:center;">
<p style="color:rgba(255,255,255,0.9);font-size:12px;margin:0;">TONYCOM Group Ltd - ${mode === 'morning' ? 'Morning' : 'Daily'} Business Report</p>
<p style="color:rgba(255,255,255,0.6);font-size:10px;margin:5px 0 0;">Generated on ${toDateStr(reportDate)} at ${timeStr} EAT | tickets.tonycommgroupltd.com</p>
</td></tr>

</table>
</td></tr></table>
</body></html>`;

  return html;
}

// ==================== SMS SUMMARY ====================
function buildSMS(data, mode) {
  if (mode === 'morning') {
    return buildMorningSMS(data);
  }
  return buildEveningSMS(data);
}

function buildMorningSMS(data) {
  const td = data.todayTicketSnap?.data || {};
  const byType = td.by_type || [];
  const pendingTotal = td.pending || 0;

  let msg = `ALL NEW TICKETS BY TYPE (${pendingTotal})\n`;
  byType.forEach(t => {
    if (t.pending > 0) {
      msg += `${t.type}: ${t.pending} - New\n`;
    }
  });
  return msg.trim();
}

function buildEveningSMS(data) {
  const td = data.ticketSnap?.data || {};
  const byType = td.by_type || [];
  const custList = data.dayCustomers?.customers || [];
  const dayCount = data.dayCustomers?.summary?.total || custList.length || 0;

  let msg = `TODAY'S TICKETS BY TYPE\n`;
  byType.forEach(t => {
    const pct = t.total > 0 ? Math.round((t.attended / t.total) * 100) : 0;
    msg += `${t.type}: ${t.total} | Done:${t.attended} Pending:${t.pending} (${pct}%)\n`;
  });
  msg += `TOTAL: ${td.total||0} | Done:${td.attended||0} Pending:${td.pending||0} (${td.rate||0}%)\n\n`;

  msg += `NEW PPPoE TODAY: ${dayCount}\n`;
  custList.forEach(c => {
    const plan = (c.plan_name || '').replace(/^Internet\s*-?\s*/i, '');
    msg += `- ${c.name}: ${plan}, KES ${fmtNum(c.first_payment || 0)}\n`;
  });

  return msg.trim();
}

async function sendSMS(message) {
  for (const phone of CONFIG.sms.recipients) {
    const formatted = formatAdvantaPhone(phone);
    if (!formatted) {
      console.error(`  SMS skipped: invalid recipient format for ${phone}`);
      continue;
    }
    try {
      await httpFetch(CONFIG.sms.url, {
        method: 'POST',
        body: {
          apikey: CONFIG.sms.apiKey,
          partnerID: CONFIG.sms.partnerId,
          message,
          shortcode: CONFIG.sms.shortcode,
          mobile: formatted
        }
      });
      console.log(`  SMS sent to ${phone} as ${formatted}`);
    } catch (e) {
      console.error(`  SMS failed for ${phone} (${formatted}): ${e.message}`);
    }
  }
}

// ==================== EMAIL ====================
async function sendEmail(html, mode, reportDate) {
  const transporter = nodemailer.createTransport({
    ...CONFIG.smtp,
    tls: {
      rejectUnauthorized: false,
      ...(CONFIG.smtp.tls || {})
    }
  });
  const icon = mode === 'morning' ? '🌅' : '📊';
  const subject = `${icon} TONYCOM ${mode === 'morning' ? 'Morning' : 'Daily'} Report - ${fmtDate(reportDate)}`;

  const info = await transporter.sendMail({
    from: CONFIG.emailFrom,
    to: CONFIG.emailTo.join(', '),
    subject,
    html
  });
  console.log(`  Email sent: ${info.messageId}`);
}

// ==================== MAIN ====================
async function main() {
  const args = process.argv.slice(2);
  const modeIdx = args.indexOf('--mode');
  const mode = modeIdx !== -1 ? args[modeIdx + 1] : 'evening';
  const testMode   = args.includes('--test');
  const skipSms    = args.includes('--no-sms');
  const skipEmail  = args.includes('--no-email');

  if (!['morning', 'evening'].includes(mode)) {
    console.error('Usage: node generate-report.js --mode morning|evening [--test] [--no-sms] [--no-email]');
    process.exit(1);
  }

  console.log(`\n=== TONYCOM Report Generator ===`);
  console.log(`  Mode: ${mode}`);
  console.log(`  Time: ${new Date().toLocaleString('en-KE', { timeZone: 'Africa/Nairobi' })}`);
  console.log('');

  // 1. Fetch live data
  const data = await fetchAllData(mode);
  const { reportDate } = data;
  console.log(`  Report date: ${toDateStr(reportDate)}\n`);

  // 2. Generate HTML
  console.log('  Generating HTML report...');
  const html = buildHTML(data, mode);

  // 3. Save to file (always, for debugging / test)
  const outFile = `/tmp/tcom-report-${mode}-${toDateStr(reportDate)}.html`;
  fs.writeFileSync(outFile, html);
  console.log(`  Saved: ${outFile}`);

  if (testMode) {
    console.log('\n  [TEST MODE] Skipping email and SMS.\n');
    return;
  }

  // 4. Send email
  if (!skipEmail) {
    console.log('\n  Sending email...');
    try {
      await sendEmail(html, mode, reportDate);
    } catch (e) {
      console.error(`  Email error: ${e.message}`);
    }
  }

  // 5. Send SMS
  if (!skipSms) {
    console.log('\n  Sending SMS...');
    const smsText = buildSMS(data, mode);
    await sendSMS(smsText);
  }

  console.log('\n=== Report complete ===\n');
}

main().catch(e => {
  console.error('FATAL:', e.message);
  process.exit(1);
});
