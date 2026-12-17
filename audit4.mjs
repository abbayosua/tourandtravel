import {chromium} from 'playwright';
const B='http://localhost:8100'; const br=await chromium.launch(); const pg=await br.newPage({viewport:{width:1280,height:900}});
const pages=['/','/tours.php','/hotels.php','/hotel-detail.php?slug=ibis-styles-bandung','/tour-detail.php?slug=beijing-qushui-lanting-cabang-sihui','/ferries.php','/pelni.php','/trains.php','/flights.php','/track.php','/destinasi.php','/login.php','/register.php','/forgot-password.php'];
const out=[];
for (const p of pages) {
  await pg.goto(B+p, {waitUntil:'domcontentloaded'}); await pg.waitForTimeout(350);
  const r=await pg.evaluate(()=>{
    const noAlt=[...document.images].filter(i=>!i.hasAttribute('alt')).length;
    const hs=[...document.querySelectorAll('h1,h2,h3,h4,h5,h6')].map(h=>+h.tagName[1]);
    let jump=false; for(let i=1;i<hs.length;i++){ if(hs[i]-hs[i-1]>1){ jump=true; break; } }
    return {noAlt, h1:document.querySelectorAll('h1').length, jump, title:document.title.length};
  });
  const bad=[];
  if(r.noAlt) bad.push(`img-no-alt ${r.noAlt}`);
  if(r.h1!==1) bad.push(`h1=${r.h1}`);
  if(r.jump) bad.push('heading-jump');
  if(!r.title) bad.push('no-title');
  if(bad.length) out.push(`${p}: ${bad.join(', ')}`);
}
// footer links
await pg.goto(B+'/', {waitUntil:'domcontentloaded'}); await pg.waitForTimeout(400);
const links=[...new Set(await pg.evaluate(()=>[...document.querySelectorAll('footer a[href]')].map(a=>a.getAttribute('href')).filter(h=>h&&!h.startsWith('#')&&!h.startsWith('http')&&!h.startsWith('mailto')&&!h.startsWith('tel'))))];
for (const h of links) { const res=await pg.request.get(new URL(h, B).href); if(res.status()>=400) out.push('footer '+h+' '+res.status()); }
console.log(out.length?out.join('\n'):'A11Y-CLEAN');
await br.close();
