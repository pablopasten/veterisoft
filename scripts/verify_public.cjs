const {chromium}=require('playwright');
const fs=require('node:fs');
const assert=require('node:assert/strict');
(async()=>{
  fs.mkdirSync('screenshots',{recursive:true});
  const browser=await chromium.launch({headless:true});
  try{
    for(const [name,width,height] of [['desktop',1440,1000],['mobile',390,844]]){
      const page=await browser.newPage({viewport:{width,height},deviceScaleFactor:1,reducedMotion:'reduce'});
      const errors=[];page.on('pageerror',error=>errors.push(error.name));
      const response=await page.goto('https://veterisoft.cl/',{waitUntil:'networkidle'});
      await page.locator('h1').waitFor({state:'visible',timeout:15000});
      console.log('Página pública: '+response.status()+' · '+await page.title()+' · '+page.url());
      await page.screenshot({path:'screenshots/landing-'+name+'.png',fullPage:true});
      assert.equal(response.status(),200);
      assert.equal(await page.locator('h1').count(),1,'Debe mostrarse el contenido de la landing');
      assert.equal(await page.locator('.plan').count(),3);
      assert.equal(await page.locator('.benefit-grid article').count(),4);
      assert.ok(await page.locator('.comparison-table tbody tr').count()>35);
      for(const tab of ['tab-hospital','tab-tutores','tab-resumen']){
        await page.locator('#'+tab).click();
        const panel=page.locator('#'+await page.locator('#'+tab).getAttribute('aria-controls'));
        await panel.waitFor({state:'visible'});
        assert.equal(await page.locator('[role=tabpanel]:visible').count(),1);
      }
      await page.locator('#tab-resumen').focus();await page.keyboard.press('ArrowRight');
      assert.equal(await page.locator('#tab-hospital').getAttribute('aria-selected'),'true');
      await page.keyboard.press('Home');
      assert.equal(await page.locator('#tab-resumen').getAttribute('aria-selected'),'true');
      for(const src of await page.locator('.home-hero-stage img, .showcase-panel img').evaluateAll(images=>[...new Set(images.map(img=>img.src))])){
        const image=await page.request.get(src);assert.equal(image.status(),200,'Falta una captura pública');
        assert.ok(image.headers()['content-type'].startsWith('image/'));
      }
      await page.locator('.comparison-scroll').evaluate(element=>{element.scrollLeft=element.scrollWidth;});
      const layout=await page.evaluate(()=>({width:innerWidth,documentWidth:document.documentElement.scrollWidth,
        outside:[...document.querySelectorAll('body *')].filter(e=>e.getBoundingClientRect().right>innerWidth+2 && !e.closest('.comparison-scroll')).map(e=>({tag:e.tagName,class:e.className,right:Math.round(e.getBoundingClientRect().right),width:Math.round(e.getBoundingClientRect().width)})).slice(0,15)}));
      assert.equal(layout.documentWidth>layout.width+2,false,JSON.stringify(layout));
      await page.locator('.comparison-scroll').evaluate(element=>{element.scrollLeft=0;});
      await page.evaluate(()=>window.scrollTo(0,0));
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
    if(process.env.PLATFORM_EMAIL && process.env.PLATFORM_PASSWORD){
      const page=await browser.newPage();
      await page.goto('https://veterisoft.cl/admin/ingresar',{waitUntil:'networkidle'});
      await page.locator('input[name=email]').fill(process.env.PLATFORM_EMAIL);
      await page.locator('input[name=password]').fill(process.env.PLATFORM_PASSWORD);
      // No screenshots or traces after entering credentials or opening private administration.
      await Promise.all([page.waitForURL('https://veterisoft.cl/admin',{timeout:15000}),page.getByRole('button',{name:'Ingresar →',exact:true}).click()]);
      await page.getByText('Activar una clínica de forma administrativa',{exact:true}).click();
      const form=page.locator('form[action="/admin/clinicas"]');
      await form.locator('[name=name]').fill('Clínica de Pruebas');
      await form.locator('[name=slug]').fill('');
      await page.getByText('Tu portal: veterisoft.cl/clinica-de-pruebas',{exact:true}).waitFor({state:'visible'});
      await form.locator('[name=slug]').fill('admin');
      await form.locator('[name=admin_name]').fill('Verificación');
      await form.locator('[name=email]').fill('validation@example.test');
      await form.locator('[name=password]').fill(require('node:crypto').randomBytes(18).toString('hex'));
      await form.locator('[name=reason]').fill('Comprobación de validación de dirección reservada');
      // Reserved address is rejected before insertion: this check creates no live clinic.
      await form.getByRole('button',{name:'Crear clínica y administrador',exact:true}).click();
      await page.getByText('Esa dirección está reservada. Elige otra para la clínica.',{exact:true}).waitFor({state:'visible'});
      console.log('Formulario de clínicas: dirección automática y validación en español comprobadas sin crear registros.');
      await page.locator('form[action="/admin/salir"] button').click();
      await page.close();
      console.log('Inicio y cierre de sesión de administración general comprobados en el hosting.');
    }else{throw new Error('Faltan credenciales para verificar el acceso de administración.');}
  }finally{await browser.close();}
})().catch(error=>{console.error(error.message);process.exitCode=1;});
