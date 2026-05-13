module.exports = async (req, res) => {
  if (req.method === 'OPTIONS') { res.statusCode = 204; res.end(); return; }
  if (!['GET','POST','OPTIONS'].includes(req.method)) { res.setHeader('Allow','GET,POST,OPTIONS'); res.statusCode = 405; res.end(JSON.stringify({ error: 'Method Not Allowed' })); return; }

  const api_url = (process.env.API_URL || '').replace(/\/+$/, '');
  const token = process.env.TELEGRAM_TOKEN || '';
  const ownerId = process.env.TELEGRAM_OWNER_ID || process.env.TELEGRAM_ID || '';

  res.setHeader('Content-Type', 'application/json; charset=utf-8');

  if (!api_url) {
    res.statusCode = 400; return res.end(JSON.stringify({ error: 'API_URL not configured' }));
  }

  const result = {};

  if (token) {
    try {
      const r = await fetch(api_url + '/setToken', {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ token })
      });
      const text = await r.text();
      let body = text;
      try { body = JSON.parse(text); } catch (e) {}
      result.setToken = { status: r.status, body };
    } catch (err) {
      result.setToken = { error: String(err) };
    }
  } else {
    result.setToken = { warning: 'TELEGRAM_TOKEN not set' };
  }

  if (ownerId) {
    try {
      const r2 = await fetch(api_url + '/setId', {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ userId: ownerId })
      });
      const text2 = await r2.text();
      let body2 = text2;
      try { body2 = JSON.parse(text2); } catch (e) {}
      result.setId = { status: r2.status, body: body2 };
    } catch (err) {
      result.setId = { error: String(err) };
    }
  } else {
    result.setId = { warning: 'TELEGRAM_OWNER_ID not set' };
  }

  res.statusCode = 200;
  res.end(JSON.stringify(result));
};
