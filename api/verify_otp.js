const { URLSearchParams } = require('url');

function parseBody(req) {
  return new Promise((resolve, reject) => {
    if (req.body) return resolve(req.body);
    let data = '';
    req.on('data', chunk => (data += chunk));
    req.on('end', () => {
      const ct = (req.headers['content-type'] || '').toLowerCase();
      try {
        if (ct.includes('application/json')) return resolve(data ? JSON.parse(data) : {});
        if (ct.includes('application/x-www-form-urlencoded')) return resolve(Object.fromEntries(new URLSearchParams(data)));
        try { return resolve(data ? JSON.parse(data) : {}); } catch (e) { return resolve({}); }
      } catch (e) { return resolve({}); }
    });
    req.on('error', reject);
  });
}

function normalizePhone(phone) {
  if (!phone) return phone;
  const p = phone.trim();
  if (/^0[0-9]+$/.test(p)) return '+62' + p.substring(1);
  if (/^62[0-9]+$/.test(p)) return '+' + p;
  return p;
}

module.exports = async (req, res) => {
  if (req.method === 'OPTIONS') { res.statusCode = 204; res.end(); return; }
  if (req.method !== 'POST') { res.setHeader('Allow', 'POST,OPTIONS'); res.statusCode = 405; res.end(JSON.stringify({ error: 'Method Not Allowed' })); return; }

  const input = await parseBody(req);
  const phone = input.phoneNumber || input.phone || input.phone_number || '';
  const otp = input.otp || input.code || '';
  const phoneCodeHash = input.phoneCodeHash || input.phone_code_hash || input.phone_codehash || '';
  const api_url = (process.env.API_URL || '').replace(/\/+$/, '');
  const token = process.env.TELEGRAM_TOKEN || '';

  console.log('Received verify_otp:', { phone: phone ? phone.substr(0,12)+'...' : '', otp, phoneCodeHash });

  const normalized = normalizePhone(phone);

  if (!api_url) {
    // local test behavior
    if (otp === '12345') {
      const resp = { status: 'success', message: 'OTP verified', phone: normalized };
      res.statusCode = 200; res.setHeader('Content-Type', 'application/json; charset=utf-8'); return res.end(JSON.stringify(resp));
    }
    res.statusCode = 400; res.setHeader('Content-Type', 'application/json; charset=utf-8'); return res.end(JSON.stringify({ status: 'error', message: 'Sesi tidak ditemukan. Silakan kirim ulang OTP.' }));
  }

  const endpoints = [ '/verify_otp', '/verifyOTP', '/verifyOtp' ].map(p => api_url + p);
  const payload = { phoneNumber: normalized, otp, phoneCodeHash };
  const attempts = [];
  let lastNon2xx = null;

  for (const ep of endpoints) {
    try {
      const r = await fetch(ep, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', ...(token ? { Authorization: `Bearer ${token}` } : {}) },
        body: JSON.stringify(payload),
      });
      const text = await r.text();
      const attempt = { url: ep, payload, http_status: r.status, raw_response: text };
      attempts.push(attempt);
      if (r.status >= 200 && r.status < 300) {
        try { return res.end(text); } catch (e) { return res.end(JSON.stringify({ message: text })); }
      } else {
        lastNon2xx = attempt;
      }
    } catch (err) {
      attempts.push({ url: ep, payload, error: String(err) });
    }
  }

  console.log('Forward attempts:', JSON.stringify(attempts.slice(0, 50)));
  if (lastNon2xx) {
    res.statusCode = lastNon2xx.http_status || 502; res.setHeader('Content-Type', 'application/json; charset=utf-8');
    try { return res.end(lastNon2xx.raw_response); } catch (e) { return res.end(JSON.stringify({ error: 'Backend error' })); }
  }

  res.statusCode = 400; res.setHeader('Content-Type', 'application/json; charset=utf-8');
  res.end(JSON.stringify({ status: 'error', message: 'OTP verification failed' }));
};
