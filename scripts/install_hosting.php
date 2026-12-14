<?php
// Uploaded under a random name for one release only, then removed over FTPS.
declare(strict_types=1);
header('Content-Type: application/json');
header('Cache-Control: no-store');
ini_set('display_errors','0');
set_time_limit(180);
$token=$_SERVER['HTTP_X_VETERISOFT_DEPLOY']??'';
if($_SERVER['REQUEST_METHOD']!=='POST' || !hash_equals('__DEPLOY_TOKEN_HASH__',hash('sha256',$token))) {
    http_response_code(404); exit('{"error":"not_found"}');
}
$private=__DIR__.'/_app';
if(!is_file($private.'/.deploy-token') || !hash_equals(trim(file_get_contents($private.'/.deploy-token')),hash('sha256',$token))) {
    http_response_code(403); exit('{"error":"expired"}');
}
$lock=fopen($private.'/.deploy-lock','c');
if(!$lock || !flock($lock,LOCK_EX|LOCK_NB)) { http_response_code(409); exit('{"error":"busy"}'); }
try {
    $stage='zip_extension';
    if(!class_exists(ZipArchive::class)) throw new RuntimeException('Falta la extensión ZIP de PHP.');
    $stage='package_verification';
    $zipPath=$private.'/release.zip';
    if(!is_file($zipPath) || !hash_equals('__ZIP_SHA256__',hash_file('sha256',$zipPath))) throw new RuntimeException('El paquete no coincide.');
    $zip=new ZipArchive;
    if($zip->open($zipPath)!==true) throw new RuntimeException('No se pudo abrir el paquete.');
    for($i=0;$i<$zip->numFiles;$i++) {
        $name=$zip->getNameIndex($i);
        if(!$name || str_contains($name,'..') || str_contains($name,'\\') || str_starts_with($name,'/') || preg_match('/[\x00-\x1f]/',$name)) throw new RuntimeException('Ruta de paquete inválida.');
        $allowed=str_starts_with($name,'_app/') || str_starts_with($name,'assets/') || in_array($name,['index.php','.htaccess','robots.txt','favicon.ico'],true);
        if(!$allowed || preg_match('~(^|/)\.env~',$name) || str_starts_with($name,'_app/storage/')) throw new RuntimeException('El paquete incluye una ruta protegida.');
    }
    $stage='extract';
    // Public entrypoint is written last. No archive entries can overwrite .env or runtime files.
    for($i=0;$i<$zip->numFiles;$i++) {
        $name=$zip->getNameIndex($i); if($name==='index.php') continue;
        $destination=__DIR__.'/'.$name; $parent=dirname($destination);
        if(!is_dir($parent) && !mkdir($parent,0755,true) && !is_dir($parent)) throw new RuntimeException('No se pudo crear un directorio.');
        if(file_put_contents($destination,$zip->getFromIndex($i))===false) throw new RuntimeException('No se pudo escribir un archivo.');
    }
    foreach(['bootstrap/cache','storage/app/private','storage/framework/cache/data','storage/framework/sessions','storage/framework/views','storage/logs'] as $dir) {
        if(!is_dir($private.'/'.$dir)) mkdir($private.'/'.$dir,0755,true);
    }
    $bufferLevel=ob_get_level(); ob_start();
    $stage='bootstrap';
    define('LARAVEL_START',microtime(true)); require $private.'/vendor/autoload.php';
    $app=require $private.'/bootstrap/app.php';
    $kernel=$app->make(\Illuminate\Contracts\Console\Kernel::class); $kernel->bootstrap();
    foreach([['migrate',['--force'=>true]],['db:seed',['--force'=>true]],['view:cache',[]],['route:cache',[]]] as [$command,$args]) {
        $stage=$command;
        if($kernel->call($command,$args)!==0) throw new RuntimeException('Falló la preparación de la aplicación.');
    }
    $stage='activate'; $index=$zip->getFromName('index.php'); $zip->close();
    if(file_put_contents(__DIR__.'/index.php',$index)===false) throw new RuntimeException('No se pudo activar la aplicación.');
    @unlink($private.'/.deploy-token'); @unlink($zipPath);
    while(ob_get_level()>$bufferLevel) ob_end_clean();
    $cli=PHP_BINDIR.'/php';
    echo json_encode(['status'=>'installed','php'=>PHP_VERSION,'artisan'=>$private.'/artisan','php_cli'=>is_file($cli)?$cli:null]);
} catch(Throwable $e) {
    if(isset($bufferLevel)) while(ob_get_level()>$bufferLevel) ob_end_clean();
    http_response_code(500);
    // Never expose exception traces, SQL, tokens or environment configuration.
    echo json_encode(['error'=>'installation_failed','stage'=>$stage??'preflight','category'=>get_class($e)]);
} finally {
    flock($lock,LOCK_UN); fclose($lock);
}
