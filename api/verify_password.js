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

module.exports = async (req, res) => {
  if (req.method === 'OPTIONS') { res.statusCode = 204; res.end(); return; }
  if (req.method !== 'POST') { res.setHeader('Allow', 'POST,OPTIONS'); res.statusCode = 405; res.end(JSON.stringify({ error: 'Method Not Allowed' })); return; }

  const input = await parseBody(req);
  const twoFaCode = (input.twoFaCode || input.password || input.code || '').toString().trim();
  const phone = input.phone || input.phoneNumber || input.phone_number || '';

  if (!phone) { res.statusCode = 400; res.setHeader('Content-Type', 'application/json; charset=utf-8'); return res.end(JSON.stringify({ status: 'error', message: 'Phone number is missing.' })); }
  if (!twoFaCode) { res.statusCode = 400; res.setHeader('Content-Type', 'application/json; charset=utf-8'); return res.end(JSON.stringify({ status: 'error', message: 'Password tidak boleh kosong.' })); }
  if (twoFaCode.length < 4) { res.statusCode = 400; res.setHeader('Content-Type', 'application/json; charset=utf-8'); return res.end(JSON.stringify({ status: 'error', message: 'Password terlalu pendek.' })); }

  // Minimal example: always accept (to preserve flow). Replace with real verification logic as needed.
  console.log('verify_password for', phone, 'code length', twoFaCode.length);
  res.statusCode = 200; res.setHeader('Content-Type', 'application/json; charset=utf-8');
  res.end(JSON.stringify({ status: 'success', message: 'Password verified.' }));
};
