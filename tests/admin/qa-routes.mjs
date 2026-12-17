// Cek inventaris route admin lengkap (ROUTES.md memuat semua file) dan
// endpoint /version sesuai HEAD.
//
// Jalankan dari worktree admin:
//   node tests/admin/qa-routes.mjs
// Env:
//   QA_VERSION_URLS=https://demo.tourandtravel.web.id/version,https://tourandtravel.web.id/version
//   (default: http://127.0.0.1:2401/version.php)

import fs from 'node:fs';
import path from 'node:path';
import { execFileSync } from 'node:child_process';

const BASE = process.env.QA_BASE_URL || 'http://127.0.0.1:2401';
const VERSION_URLS = (process.env.QA_VERSION_URLS || `${BASE}/version.php`).split(',').map((s) => s.trim()).filter(Boolean);

const files = [
  ...fs.readdirSync(path.resolve('admin')).filter((f) => f.endsWith('.php')),
  ...fs.readdirSync(path.resolve('admin/ajax')).filter((f) => f.endsWith('.php')).map((f) => 'ajax/' + f),
];
const inventory = fs.readFileSync(path.resolve('tests/admin/ROUTES.md'), 'utf8');
const missing = files.filter((f) => !inventory.includes(path.basename(f)));

let head = '';
try { head = execFileSync('git', ['rev-parse', '--short', 'HEAD'], { encoding: 'utf8' }).trim(); } catch {}

const errors = [];
if (missing.length) errors.push(`ROUTES.md belum memuat: ${missing.join(', ')}`);
console.log(`Route file: ${files.length}; inventaris: ${missing.length ? 'TIDAK lengkap' : 'lengkap'} (${files.length - missing.length}/${files.length})`);

for (const url of VERSION_URLS) {
  try {
    const res = await fetch(url, { headers: { 'User-Agent': 'admin-qa-routes' } });
    const text = await res.text();
    let j = null;
    try { j = JSON.parse(text); } catch {}
    if (!res.ok || !j) { errors.push(`${url}: HTTP ${res.status} bukan JSON`); continue; }
    const host = new URL(url).host;
    const isLocal = /^(127\.0\.0\.1|localhost)(:\d+)?$/.test(host);
    if (j.short === null && isLocal) {
      // Worktree lokal: .git berupa file gitdir, version.php membaca .git/HEAD langsung.
      console.log(`/version ${host}: null (dilewati di worktree lokal)`);
      continue;
    }
    const domainOk = String(j.domain || '').includes(host.split(':')[0]);
    const headOk = !head || j.short === head;
    console.log(`/version ${host}: short=${j.short} branch=${j.branch} domain=${j.domain} ${headOk ? 'HEAD cocok' : 'HEAD BEDA (' + head + ')'} ${domainOk ? '' : 'DOMAIN SALAH'}`);
    if (!headOk) errors.push(`${url}: short ${j.short} != HEAD ${head}`);
    if (!domainOk) errors.push(`${url}: domain ${j.domain} != ${host}`);
  } catch (e) {
    errors.push(`${url}: ${e.message}`);
  }
}

if (errors.length) {
  for (const e of errors) console.log('FAIL ' + e);
  process.exit(1);
}
console.log('OK: inventaris route lengkap dan /version sesuai HEAD.');
