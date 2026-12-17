import {chromium} from 'playwright';
const B='http://localhost:8100'; const br=await chromium.launch(); const pg=await br.newPage({viewport:{width:1280,height:900}});
const res={};
await pg.goto(B+'/register.php', {waitUntil:'domcontentloaded'}); await pg.waitForTimeout(500);
res.registerFields=await pg.locator('input').evaluateAll(es=>es.map(e=>e.name||e.id).filter(Boolean).slice(0,10));
const email='e2e-user-'+Date.now()+'@example.com'; res.email=email;
await pg.locator('input[name="name"]').fill('E2E User').catch(()=>{});
await pg.locator('input[name="email"]').fill(email).catch(()=>{});
await pg.locator('input[name="phone"]').fill('081200009010').catch(()=>{});
await pg.locator('input[name="password"]').fill('E2ePass123!').catch(()=>{});
const cp=pg.locator('input[name="confirm_password"],input[name="password2"]').first();
if(await cp.count()) await cp.fill('E2ePass123!');
await pg.locator('button[type="submit"],input[type="submit"]').first().click().catch(()=>{});
await pg.waitForTimeout(1800);
res.afterRegister=pg.url().slice(0,90);
// login if needed
if(/login/.test(pg.url())){
  await pg.locator('input[name="email"],input[name="username"]').first().fill(email);
  await pg.locator('input[name="password"],input[type="password"]').first().fill('E2ePass123!');
  await pg.locator('button[type="submit"]').first().click(); await pg.waitForTimeout(1500);
  res.afterLogin=pg.url().slice(0,90);
}
await pg.goto(B+'/profile.php', {waitUntil:'domcontentloaded'}); await pg.waitForTimeout(600);
res.profileOk=!/login/.test(pg.url()); res.profileTitle=await pg.title();
await pg.goto(B+'/my-bookings.php', {waitUntil:'domcontentloaded'}); await pg.waitForTimeout(500);
res.myBookingsOk=!/login/.test(pg.url());
await pg.goto(B+'/price-alerts.php', {waitUntil:'domcontentloaded'}).catch(()=>{}); await pg.waitForTimeout(400);
res.priceAlerts=pg.url().slice(0,70);
await pg.goto(B+'/logout.php', {waitUntil:'domcontentloaded'}); await pg.waitForTimeout(500);
await pg.goto(B+'/profile.php', {waitUntil:'domcontentloaded'}); await pg.waitForTimeout(400);
res.profileAfterLogout=pg.url().includes('login');
console.log(JSON.stringify(res,null,1));
await br.close();
