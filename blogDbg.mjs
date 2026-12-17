import {chromium} from 'playwright';
const br=await chromium.launch(); const pg=await br.newPage();
await pg.goto('http://localhost:8100/blog-detail.php?slug=tips-memilih-paket-tour-keluarga', {waitUntil:'domcontentloaded'}); await pg.waitForTimeout(700);
console.log(await pg.evaluate(()=>[...document.images].filter(i=>i.getAttribute('src')&&i.complete&&i.naturalWidth===0).map(i=>i.src.slice(0,110))));
await br.close();
