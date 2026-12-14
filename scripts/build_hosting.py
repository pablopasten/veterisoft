"""Build a code-only ZIP for the existing cPanel document root."""
from pathlib import Path
from zipfile import ZipFile, ZIP_DEFLATED

root=Path(__file__).resolve().parent.parent
if not (root/'vendor/autoload.php').is_file():
    raise SystemExit('Faltan las dependencias de producción: ejecutar composer install primero.')
target=root/'dist'
target.mkdir(exist_ok=True)
private_dirs=['app','bootstrap','config','database','resources','routes','lang','vendor']
with ZipFile(target/'veterisoft-release.zip','w',ZIP_DEFLATED) as archive:
    for directory in private_dirs:
        for path in sorted((root/directory).rglob('*')):
            relative=path.relative_to(root)
            if path.is_symlink() or not path.is_file(): continue
            if any(part.startswith('.env') or part in {'.git','node_modules','__pycache__'} for part in relative.parts): continue
            if relative.parts[:2]==('bootstrap','cache'): continue
            if path.suffix in {'.sqlite','.sqlite3'}: continue
            archive.write(path,'_app/'+relative.as_posix())
    for name in ['artisan','composer.json','composer.lock']:
        if (root/name).exists(): archive.write(root/name,'_app/'+name)
    for path in sorted((root/'public').rglob('*')):
        if path.is_file() and path.name not in {'index.php','.htaccess'}:
            archive.write(path,path.relative_to(root/'public').as_posix())
    archive.writestr('index.php',"""<?php
define('LARAVEL_START', microtime(true));
require __DIR__.'/_app/vendor/autoload.php';
$app=require_once __DIR__.'/_app/bootstrap/app.php';
$app->handleRequest(\\Illuminate\\Http\\Request::capture());
""")
    archive.writestr('.htaccess',(root/'scripts/hosting.htaccess').read_text())
    archive.writestr('_app/.htaccess','Require all denied\n')
print('Paquete de código creado, sin configuración ni datos de usuarios.')
