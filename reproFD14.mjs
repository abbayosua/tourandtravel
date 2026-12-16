import {chromium} from 'playwright';
const B='https://demo.tourandtravel.web.id'; const br=await chromium.launch(); const pg=await br.newPage({viewport:{width:1280,height:860}});
const L={};
await pg.goto(B+'/?lang=en', {waitUntil:'domcontentloaded'}); await pg.waitForTimeout(1300);
L.en=await pg.evaluate(()=>document.body.innerText.split('\n').filter(l=>/tour found|packages|Hotels|Guests|Rooms|nights?|Hotel/i.test(l)).slice(0,12));
L.badges=await pg.evaluate(()=>[...document.querySelectorAll('.badge')].map(b=>b.textContent.trim()).filter(t=>/\d+[DHMN]/i.test(t)).slice(0,8));
// USD paint: set USD then sample slider labels over time
await pg.goto(B+'/hotels.php?lang=en', {waitUntil:'domcontentloaded'}); await pg.waitForTimeout(900);
await pg.locator('#currencyDropdown').click().catch(()=>{});
await pg.waitForTimeout(300);
await pg.locator('.currency-btn[data-currency="USD"]').click().catch(()=>{});
const samples=[];
for(let i=0;i<5;i++){ await pg.waitForTimeout(400); samples.push(await pg.evaluate(()=>document.getElementById('hPriceMaxLabel')?.textContent.trim())); }
L.usdSamples=samples;
console.log(JSON.stringify(L,null,1));
await br.close();
