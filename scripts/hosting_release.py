"""One-site FTPS deployment with verified HTTPS protection before credentials."""
import base64
import ftplib
import hashlib
import io
import json
import os
from pathlib import Path
import secrets
import ssl
import urllib.error
import urllib.request

CURRENT_STAGE='preflight'

def stage(label):
    global CURRENT_STAGE
    CURRENT_STAGE=label
    print('Etapa: '+label,flush=True)


def upload(ftp, path, data):
    ftp.storbinary('STOR '+path,io.BytesIO(data))


def required(name):
    value=os.environ.get(name,'')
    if not value: raise ValueError('Falta el secreto '+name)
    return value


def dotenv(value):
    # JSON double-quoted strings are compatible with dotenv for generated values.
    if any(c in value for c in '\r\n\x00'): raise ValueError('Configuración con caracteres no permitidos.')
    return json.dumps(value,ensure_ascii=False).replace('$','\\$')


def main():
    root=Path(__file__).resolve().parent.parent
    archive=(root/'dist/veterisoft-release.zip').read_bytes()
    config={key:required(key) for key in ['DB_HOST','DB_DATABASE','DB_USERNAME','DB_PASSWORD']}
    user=required('FTP_USERNAME'); password=required('FTP_PASSWORD')
    token=secrets.token_urlsafe(40); token_hash=hashlib.sha256(token.encode()).hexdigest()
    installer='vs-deploy-'+secrets.token_hex(12)+'.php'
    site='https://veterisoft.cl'
    with ftplib.FTP_TLS(context=ssl.create_default_context(),timeout=60) as ftp:
        stage('conectar FTPS')
        ftp.connect('s480.v2nets.com',21)
        stage('autenticar FTPS')
        ftp.login(user,password);ftp.prot_p();ftp.cwd('/')
        stage('crear carpeta privada')
        try: ftp.cwd('_app')
        except ftplib.error_perm:
            ftp.mkd('_app');ftp.cwd('_app')
        stage('subir protección privada')
        upload(ftp,'.htaccess',b'Require all denied\n')
        stage('subir prueba de protección')
        upload(ftp,'protection-check.txt',b'private-directory-protection-check')
        # Refuse to upload any credentials unless the web server denies access.
        stage('verificar HTTPS y bloqueo privado')
        try:
            urllib.request.urlopen(site+'/_app/protection-check.txt',timeout=20)
        except urllib.error.HTTPError as error:
            if error.code!=403: raise ValueError('No se confirmó la protección de la carpeta privada.')
        else: raise ValueError('La carpeta privada es accesible: instalación detenida.')
        print('HTTPS y protección de la carpeta privada verificados.',flush=True)
        stage('leer configuración existente')
        existing=io.BytesIO()
        try: ftp.retrbinary('RETR .env',existing.write)
        except ftplib.error_perm as error:
            if not str(error).startswith('550'): raise
        previous=existing.getvalue().decode()
        app_key=None
        for line in previous.splitlines():
            if line.startswith('APP_KEY='): app_key=line.split('=',1)[1].strip().strip('"\'')
        if previous and not app_key: raise ValueError('La instalación existente no tiene APP_KEY válida; no se reemplazará.')
        if not app_key: app_key='base64:'+base64.b64encode(secrets.token_bytes(32)).decode()
        values={'APP_NAME':'Veterisoft','APP_ENV':'production','APP_KEY':app_key,'APP_DEBUG':'false','APP_URL':site,
                'APP_LOCALE':'es','APP_FALLBACK_LOCALE':'es','DB_CONNECTION':'mysql','DB_PORT':'3306',
                'SESSION_DRIVER':'file','SESSION_SECURE_COOKIE':'true','SESSION_ENCRYPT':'true',
                'CACHE_STORE':'file','QUEUE_CONNECTION':'database','CHECKOUT_ENABLED':'false',**config}
        # Initial platform password is hashed by PHP on the runner before upload.
        for key in ['PLATFORM_EMAIL','PLATFORM_PASSWORD_HASH','MAIL_HOST','MAIL_PORT','MAIL_USERNAME','MAIL_PASSWORD','MAIL_FROM_ADDRESS','FLOW_API_KEY','FLOW_SECRET_KEY']:
            if os.environ.get(key): values[key]=os.environ[key]
        values.update({'MAIL_MAILER':'smtp','MAIL_FROM_NAME':'Veterisoft','FLOW_API_URL':'https://sandbox.flow.cl/api'})
        values['MAIL_SCHEME']='smtps' if values.get('MAIL_PORT')=='465' else 'smtp'
        # Preserve optional configuration already edited on the hosting.
        preserve=['PLATFORM_EMAIL','PLATFORM_PASSWORD_HASH','MAIL_HOST','MAIL_PORT','MAIL_USERNAME','MAIL_PASSWORD','MAIL_FROM_ADDRESS','FLOW_API_KEY','FLOW_SECRET_KEY','FLOW_API_URL','CHECKOUT_ENABLED']
        old={line.split('=',1)[0]:line.split('=',1)[1] for line in previous.splitlines() if '=' in line and not line.startswith('#')}
        lines=[]
        for key,value in values.items():
            if key in preserve and not os.environ.get(key) and key in old: lines.append(key+'='+old[key])
            else: lines.append(key+'='+dotenv(value))
        # Include optional previous keys that were not supplied by this run.
        for key in preserve:
            if key not in values and key in old: lines.append(key+'='+old[key])
        stage('configurar aplicación')
        upload(ftp,'.env',('\n'.join(lines)+'\n').encode())
        upload(ftp,'.deploy-token',token_hash.encode())
        stage('subir paquete de aplicación')
        upload(ftp,'release.zip',archive)
        ftp.cwd('/')
        script=(root/'scripts/install_hosting.php').read_text().replace('__DEPLOY_TOKEN_HASH__',token_hash).replace('__ZIP_SHA256__',hashlib.sha256(archive).hexdigest())
        upload(ftp,installer,script.encode())
        try:
            stage('ejecutar instalación HTTPS')
            request=urllib.request.Request(site+'/'+installer,data=b'',headers={'X-Veterisoft-Deploy':token},method='POST')
            try:
                with urllib.request.urlopen(request,timeout=240) as response:
                    result=json.loads(response.read())
            except urllib.error.HTTPError as error:
                try: detail=json.loads(error.read())
                except (json.JSONDecodeError,UnicodeDecodeError): detail={}
                install_stage=detail.get('stage','unknown')
                if install_stage not in {'zip_extension','package_verification','extract','bootstrap','migrate','db:seed','view:cache','route:cache','activate'}: install_stage='unknown'
                raise ValueError('El hosting detuvo la instalación en la etapa '+install_stage+'.') from None
            if result.get('status')!='installed': raise ValueError('El hosting no confirmó la instalación.')
            print('Aplicación instalada y migraciones ejecutadas. PHP '+result['php'],flush=True)
            if result.get('php_cli'):
                print('Cron: '+result['php_cli']+' '+result['artisan']+' schedule:run',flush=True)
        finally:
            ftp.delete(installer)
            for path in ['_app/.deploy-token','_app/release.zip','_app/protection-check.txt']:
                try: ftp.delete(path)
                except ftplib.error_perm: pass
        with urllib.request.urlopen(site+'/up',timeout=30) as response:
            if response.status!=200: raise ValueError('Falló la comprobación de salud.')
        print('Comprobación HTTP final correcta.',flush=True)
        with urllib.request.urlopen(site+'/',timeout=30) as response:
            if response.status!=200 or b'Veterisoft' not in response.read(): raise ValueError('La landing no respondió como se esperaba.')
        print('Landing publicada y accesible por HTTPS.',flush=True)


if __name__=='__main__':
    try: main()
    except ValueError as error:
        print(str(error));raise SystemExit(1)
    except Exception as error:
        # Do not print bodies, SQL, URLs with credentials, or raw server responses.
        print('Falló la instalación en '+CURRENT_STAGE+' ('+type(error).__name__+').');raise SystemExit(1)
