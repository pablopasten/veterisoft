const {chromium}=require('playwright');
const fs=require('node:fs');
const assert=require('node:assert/strict');
(async()=>{
  fs.mkdirSync('screenshots',{recursive:true});
  const browser=await chromium.launch({headless:true});
  try{
    for(const [name,width,height] of [['desktop',1440,1000],['mobile',390,844]]){
      const page=await browser.newPage({viewport:{width,height},deviceScaleFactor:1});
      const errors=[];page.on('pageerror',error=>errors.push(error.name));
      const response=await page.goto('https://veterisoft.cl/',{waitUntil:'networkidle'});
      console.log('Página pública: '+response.status()+' · '+await page.title()+' · '+page.url());
      await page.screenshot({path:'screenshots/landing-'+name+'.png',fullPage:true});
      assert.equal(response.status(),200);
      assert.equal(await page.locator('h1').count(),1,'Debe mostrarse el contenido de la landing');
      assert.equal(await page.locator('.plan').count(),3);
      const overflow=await page.evaluate(()=>document.documentElement.scrollWidth>window.innerWidth+2);
      await page.screenshot({path:'screenshots/landing-'+name+'.png',fullPage:true});
      assert.equal(overflow,false,'La landing desborda horizontalmente en '+name);
      assert.deepEqual(errors,[]);
      const login=await page.goto('https://veterisoft.cl/admin/ingresar',{waitUntil:'networkidle'});
      assert.equal(login.status(),200);await page.locator('input[type=password]').waitFor({state:'visible'});
      await page.screenshot({path:'screenshots/admin-'+name+'.png',fullPage:true});
      const privateResponse=await page.request.get('https://veterisoft.cl/_app/.env');
      assert.equal(privateResponse.status(),403,'La configuración debe estar protegida');
      await page.close();
    }
    console.log('Landing y acceso administrativo verificados en escritorio y móvil; configuración privada bloqueada.');
  }finally{await browser.close();}
})().catch(error=>{console.error(error.message);process.exitCode=1;});
