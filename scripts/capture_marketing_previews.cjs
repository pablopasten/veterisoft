const {chromium}=require('playwright');
const fs=require('node:fs');
const path=require('node:path');
const http=require('node:http');
const assert=require('node:assert/strict');
const publicRoot=path.resolve(__dirname,'../public');
const imageRoot=path.join(publicRoot,'assets/previews');
const server=http.createServer((request,response)=>{
  const pathname=new URL(request.url,'http://127.0.0.1').pathname;
  const filename=path.resolve(publicRoot,'.'+pathname);
  if(!filename.startsWith(publicRoot+path.sep)){response.writeHead(403).end();return;}
  fs.readFile(filename,(error,content)=>{
    if(error){response.writeHead(404).end();return;}
    const type={'.html':'text/html; charset=utf-8','.css':'text/css','.js':'text/javascript','.png':'image/png','.jpg':'image/jpeg'}[path.extname(filename)]||'application/octet-stream';
    response.writeHead(200,{'Content-Type':type});response.end(content);
  });
});
(async()=>{
  await new Promise(resolve=>server.listen(8791,'127.0.0.1',resolve));
  const browser=await chromium.launch({headless:true});
  try{
    for(const [name,width,height] of [['dashboard',1440,1000],['hospital',1440,1000],['portal',1440,1000],['portal-mobile',390,780]]){
      const page=await browser.newPage({viewport:{width,height},deviceScaleFactor:1,reducedMotion:'reduce'});
      const errors=[];page.on('pageerror',error=>errors.push(error.message));
      await page.goto('http://127.0.0.1:8791/assets/previews/'+(name==='portal-mobile'?'portal':name)+'.html',{waitUntil:'networkidle'});
      assert.equal(await page.locator('h1').count(),1);
      assert.deepEqual(errors,[]);
      await page.screenshot({path:path.join(imageRoot,name+'.jpg'),type:'jpeg',quality:86});
      await page.close();
    }
    for(const width of [390,414,768,1440]){
      const page=await browser.newPage({viewport:{width,height:900},reducedMotion:'reduce'});
      const errors=[];page.on('pageerror',error=>errors.push(error.message));
      await page.goto('http://127.0.0.1:8791/assets/previews/home.html',{waitUntil:'networkidle'});
      assert.equal(await page.locator('h1').count(),1);
      for(const id of ['hospital','tutores','resumen']){
        await page.locator('#tab-'+id).click();assert.equal(await page.locator('#view-'+id).isVisible(),true);
      }
      await page.locator('.comparison-scroll').evaluate(element=>{element.scrollLeft=element.scrollWidth;});
      const layout=await page.evaluate(()=>({viewport:innerWidth,document:document.documentElement.scrollWidth}));
      assert.ok(layout.document<=layout.viewport+2,JSON.stringify(layout));
      assert.deepEqual(errors,[]);await page.close();
    }
    console.log('Home comprobado sin desborde en 390, 414, 768 y 1440 px.');
    console.log('Cuatro capturas generadas desde vistas reales con datos ficticios.');
  }finally{
    await browser.close();
    for(const name of ['dashboard','hospital','portal','home'])fs.rmSync(path.join(imageRoot,name+'.html'),{force:true});
    await new Promise(resolve=>server.close(resolve));
  }
})().catch(error=>{console.error(error);process.exitCode=1;server.close();});
