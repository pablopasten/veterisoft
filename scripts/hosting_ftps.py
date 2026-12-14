"""FTPS explícito: comprobación por defecto y subida de paquete preparado."""
import ftplib
import os
from pathlib import Path
import ssl
import sys


def package_files(root):
    if not root.is_dir() or root.is_symlink():
        raise ValueError("Falta el paquete dist/hosting; no hay aplicación para subir.")
    files = []
    for path in sorted(root.rglob("*")):
        rel = path.relative_to(root)
        if path.is_symlink():
            raise ValueError("El paquete contiene enlaces simbólicos.")
        if any(part in {".git", ".ssh", "node_modules", "uploads", "backups"}
               or part.startswith(".env") for part in rel.parts):
            raise ValueError("El paquete contiene datos excluidos del despliegue.")
        if path.is_file():
            if any(c in rel.as_posix() for c in "\r\n"):
                raise ValueError("Nombre de archivo no permitido.")
            files.append((path, rel))
    if not files:
        raise ValueError("El paquete está vacío.")
    return files


def main():
    operation = os.environ.get("FTPS_OPERATION", "comprobar")
    if operation not in {"comprobar", "desplegar"}:
        raise ValueError("Operación inválida.")
    user = os.environ.get("FTPS_USERNAME", "")
    password = os.environ.get("FTPS_PASSWORD", "")
    if not user or not password:
        raise ValueError("Configura los secretos FTP_USERNAME y FTP_PASSWORD.")
    target = os.environ.get("FTPS_REMOTE_DIR", "")
    if not target or any(c in target for c in "\r\n") or ".." in target.split("/"):
        raise ValueError("Configura FTPS_REMOTE_DIR con una ruta válida dentro de la cuenta FTP.")
    # Validar todo el paquete antes de abrir una conexión o escribir archivos.
    files = package_files(Path("dist/hosting")) if operation == "desplegar" else []
    with ftplib.FTP_TLS(context=ssl.create_default_context(), timeout=30) as ftp:
        ftp.connect(os.environ.get("FTPS_HOST", "s480.v2nets.com"),
                    int(os.environ.get("FTPS_PORT", "21")))
        ftp.auth()
        print('Certificado TLS verificado. Iniciando autenticación.', flush=True)
        ftp.login(user, password)
        print('Autenticación correcta. Comprobando carpeta y canal de datos.', flush=True)
        ftp.prot_p()
        ftp.set_pasv(True)
        ftp.cwd(target)
        base = ftp.pwd()
        # NLST comprueba también la conexión de datos cifrada en modo pasivo.
        print('Carpeta accesible. Comprobando listado por canal cifrado.', flush=True)
        ftp.nlst()
        print("Conexión FTPS, autenticación y canal de datos comprobados.")
        for local, rel in files:
            ftp.cwd(base)
            for directory in rel.parts[:-1]:
                try:
                    ftp.cwd(directory)
                except ftplib.error_perm as error:
                    if not str(error).startswith("550"):
                        raise
                    ftp.mkd(directory)
                    ftp.cwd(directory)
            with local.open("rb") as stream:
                ftp.storbinary("STOR " + rel.name, stream)
        if operation == "desplegar":
            print(f"Paquete subido: {len(files)} archivos. No se eliminaron archivos remotos.")


if __name__ == "__main__":
    try:
        main()
    except ValueError as error:
        print(str(error), file=sys.stderr)
        sys.exit(1)
    except ftplib.error_perm as error:
        code = str(error)[:3]
        print(f'FTP rechazó la operación (código {code if code.isdigit() else "desconocido"}).', file=sys.stderr)
        sys.exit(1)
    except Exception as error:
        # Evitar volcar respuestas del servidor o datos de autenticación en los logs.
        print(f"Falló FTPS ({type(error).__name__}). Revisar red, TLS, ruta y credenciales.",
              file=sys.stderr)
        sys.exit(1)
