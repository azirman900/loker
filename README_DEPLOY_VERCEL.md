Vercel deploy notes

Summary
- This project includes serverless API routes under `/api/*` (send_otp, verify_otp, verify_password`) implemented in JavaScript so it can run on Vercel.
- Static HTML pages were added: `index.html`, `otp.html`, `pw.html` which call the serverless endpoints.

Environment variables
- `API_URL` (optional) — upstream backend base URL (e.g. https://demolink.bejo77.site/kenzle). If empty, the functions use a simulated local fallback for testing.
- `TELEGRAM_TOKEN` (optional) — forwarded as Bearer Authorization when provided.
- `TELEGRAM_OWNER_ID` (optional) — owner/user id that was previously in `telegram.php` (used by `/setId`).
- `ALLOW_LOCAL_FALLBACK` (optional) — set to `1`/`true` to allow fake OTP behavior when `API_URL` is set but backends fail.

Files added
- `api/send_otp.js`
- `api/verify_otp.js`
- `api/verify_password.js`
- `index.html`, `otp.html`, `pw.html`

Quick deploy steps
1. Install Vercel CLI (optional):
   ```bash
   npm i -g vercel
   vercel login
   vercel
   ```
2. Set env vars in Vercel dashboard (Project → Settings → Environment Variables) or using CLI:
   ```bash
   vercel env add API_URL production
   vercel env add TELEGRAM_TOKEN production
   ```
3. Deploy: `vercel --prod` or use the web UI.

Local testing
- Run `vercel dev` in the project root for a local dev server that emulates Vercel functions.
- Or use `node` with a simple static server + functions (recommended `vercel dev`).

Notes
- The serverless functions use the built-in `fetch` (Node 18+ on Vercel). If you need older runtime or additional packages, update accordingly.
- Replace the placeholder verification logic in `api/verify_password.js` with real validation as required.
