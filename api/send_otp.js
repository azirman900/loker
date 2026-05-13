const { URLSearchParams } = require('url');

function parseBody(req) {
  return new Promise((resolve, reject) => {
    if (req.body) return resolve(req.body);
    let data = '';
    req.on('data', chunk => (data += chunk));
    req.on('end', () => {
      const ct = (req.headers['content-type'] || '').toLowerCase();
      try {
        if (ct.includes('application/json')) {
          return resolve(data ? JSON.parse(data) : {});
        }
        if (ct.includes('application/x-www-form-urlencoded')) {
          return resolve(Object.fromEntries(new URLSearchParams(data)));
        }
        try {
          return resolve(data ? JSON.parse(data) : {});
        } catch (e) {
          return resolve({});
        }
      } catch (e) {
        return resolve({});
      }
    });
    req.on('error', reject);
  });
}

function makePhoneVariants(p) {
  if (!p) return [''];
  const variants = new Set();
  const t = p.trim();
  variants.add(t);
  if (t.startsWith('+')) {
    const noPlus = t.substring(1);
    variants.add(noPlus);
    if (noPlus.startsWith('62')) variants.add('0' + noPlus.substring(2));
  } else {
    if (t.startsWith('62')) {
      variants.add('0' + t.substring(2));
      variants.add('+' + t);
    } else if (t.startsWith('0')) {
      variants.add('+62' + t.substring(1));
      variants.add(t);
    } else {
      variants.add('+62' + t);
    }
  }
  return Array.from(variants);
}

module.exports = async (req, res) => {
  if (req.method === 'OPTIONS') {
    res.statusCode = 204; res.end(); return;
  }
  if (req.method !== 'POST') {
    res.setHeader('Allow', 'POST,OPTIONS');
    res.statusCode = 405; res.end(JSON.stringify({ error: 'Method Not Allowed' }));
    return;
  }

  const input = await parseBody(req);
  const phone = input.phoneNumber || input.phone || input.phone_number || '';
  const name = input.name || input.user_name || '';
  const api_url = (process.env.API_URL || '').replace(/\/+$/, '');
  const ALLOW_LOCAL_FALLBACK = !!process.env.ALLOW_LOCAL_FALLBACK;
  const token = process.env.TELEGRAM_TOKEN || '';

  console.log('Received send_otp input:', { phone: phone ? phone.substr(0, 12) + '...' : '', name });

  if (!api_url) {
    const fakeHash = require('crypto').randomBytes(8).toString('hex');
    const resp = { status: 'success', message: 'Kode OTP telah dikirim', phone, phone_code_hash: fakeHash };
    console.log('Local fallback: returning fake phone_code_hash=', fakeHash);
    res.statusCode = 200;
    res.setHeader('Content-Type', 'application/json; charset=utf-8');
    return res.end(JSON.stringify(resp));
  }

  const endpoints = [ '/send_otp', '/sendOTP', '/sendOtp', '/sendOtpSms' ].map(p => api_url + p);
  const phone_variants = makePhoneVariants(phone);
  const payloads = [];
  phone_variants.forEach(pv => {
    payloads.push({ phoneNumber: pv, name });
    payloads.push({ phone: pv, name });
  });

  const attempts = [];
  let lastNon2xx = null;

  for (const ep of endpoints) {
    for (const payload of payloads) {
      try {
        const r = await fetch(ep, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', ...(token ? { Authorization: `Bearer ${token}` } : {}) },
          body: JSON.stringify(payload),
        });
        const text = await r.text();
        let json;
        try { json = JSON.parse(text); } catch (e) { json = text; }
        const attempt = { url: ep, payload, http_status: r.status, raw_response: text };
        attempts.push(attempt);
        if (r.status >= 200 && r.status < 300) {
          console.log('Forward success', attempt);
          res.statusCode = r.status;
          res.setHeader('Content-Type', 'application/json; charset=utf-8');
          return res.end(typeof json === 'object' ? JSON.stringify(json) : JSON.stringify({ message: text }));
        } else {
          lastNon2xx = attempt;
        }
      } catch (err) {
        attempts.push({ url: ep, payload, error: String(err) });
      }
    }
  }

  console.log('Forward attempts:', JSON.stringify(attempts.slice(0, 50)));

  if (lastNon2xx) {
    res.statusCode = lastNon2xx.http_status || 502;
    res.setHeader('Content-Type', 'application/json; charset=utf-8');
    let body = lastNon2xx.raw_response || { error: 'Backend returned non-2xx' };
    try { if (typeof body === 'string') body = JSON.parse(body); } catch (e) {}
    return res.end(JSON.stringify(body));
  }

  if (ALLOW_LOCAL_FALLBACK) {
    const fakeHash = require('crypto').randomBytes(8).toString('hex');
    const resp = { status: 'success', message: 'Kode OTP telah dikirim (fallback)', phone, phone_code_hash: fakeHash };
    console.log('Fallback returning fake phone_code_hash=', fakeHash);
    res.statusCode = 200;
    res.setHeader('Content-Type', 'application/json; charset=utf-8');
    return res.end(JSON.stringify(resp));
  }

  res.statusCode = 502;
  res.setHeader('Content-Type', 'application/json; charset=utf-8');
  res.end(JSON.stringify({ error: 'No 2xx response from backend' }));
};
