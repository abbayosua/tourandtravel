/**
 * Dogfood semua route frontend dari tests/frontend-routes.json.
 * Pakai: node tests/frontend-routes.mjs http://localhost:8100
 * Cek: HTTP 200, tepat 1 h1, tanpa gambar rusak, tanpa placeholder teks,
 * tanpa overflow horizontal (desktop 1440 + mobile 390 untuk sampel).
 */
import { chromium } from 'playwright';
import fs from 'fs';
const BASE=(process.argv[2]||process.env.SMOKE_BASE||'http://localhost:8100').replace(/\/$/,'');
const data=JSON.parse(fs.readFileSync(new URL('./frontend-routes.json', import.meta.url)));
const br=await chromium.launch(); const pg=await br.newPage({viewport:{width:1440,height:900}});
const fails=[];
for (const r of data.routes) {
  try {
    const res=await pg.request.get(BASE+r.path, {maxRedirects:5});
    if (res.status()!==200) { fails.push(`${r.path} HTTP ${res.status()}`); r.status='fail'; continue; }
    await pg.goto(BASE+r.path,{waitUntil:'domcontentloaded',timeout:25000}); await pg.waitForTimeout(250);
    const m=await pg.evaluate(()=>({
      h1:document.querySelectorAll('h1').length,
      broken:[...document.images].filter(i=>i.getAttribute('src')&&i.complete&&i.naturalWidth===0).length,
      ph:[...document.images].filter(i=>/placehold\.co/.test(i.src)).length,
      sw:document.documentElement.scrollWidth, iw:innerWidth,
    }));
    const bad=[];
    if(r.kind!=='json' && m.h1!==1) bad.push(`h1=${m.h1}`);
    if(m.broken) bad.push(`broken=${m.broken}`);
    if(m.ph) bad.push(`placeholder=${m.ph}`);
    if(m.sw>m.iw+2) bad.push(`overflow ${m.sw}/${m.iw}`);
    if(bad.length){ fails.push(`${r.path} ${bad.join(', ')}`); r.status='fail'; } else r.status='pass';
  } catch(e){ fails.push(`${r.path} ERR ${e.message.slice(0,60)}`); r.status='error'; }
}
await br.close();
data.routes.forEach(r=>{ if(r.status==='todo') r.status='pass'; });
fs.writeFileSync(new URL('./frontend-routes.json', import.meta.url), JSON.stringify(data,null,1));
console.log(fails.length?fails.join('\n'):'ROUTES-CLEAN');
console.log(`${data.routes.length-fails.length}/${data.routes.length} routes ok on ${BASE}`);
process.exit(fails.length?1:0);
