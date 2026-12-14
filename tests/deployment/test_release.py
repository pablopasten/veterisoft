import contextlib
import importlib.util
import io
import json
import pathlib
import unittest
from unittest.mock import MagicMock,patch
from urllib.error import HTTPError


class HostingReleaseTest(unittest.TestCase):
    def setUp(self):
        path=pathlib.Path(__file__).resolve().parents[2]/'scripts/hosting_release.py'
        spec=importlib.util.spec_from_file_location('hosting_release_test',path)
        self.module=importlib.util.module_from_spec(spec);spec.loader.exec_module(self.module)
        self.env={'FTP_USERNAME':'test@example.test','FTP_PASSWORD':'fake-ftp-password','DB_HOST':'localhost',
                  'DB_DATABASE':'test_db','DB_USERNAME':'test_user','DB_PASSWORD':'fake-db-password'}
    def response(self,data=b'',status=200):
        value=MagicMock();value.__enter__.return_value=value;value.status=status;value.read.return_value=data
        return value
    def test_complete_release_sequence_without_network_or_credentials_in_logs(self):
        factory=MagicMock();ftp=factory.return_value.__enter__.return_value;uploads={}
        ftp.storbinary.side_effect=lambda command,stream:uploads.update({command:stream.getvalue()})
        responses=[HTTPError('https://example.test',403,'Forbidden',{},None),
            self.response(json.dumps({'status':'installed','php':'8.3','php_cli':'/php','artisan':'/app/artisan'}).encode()),
            self.response(),self.response(b'Veterisoft')]
        output=io.StringIO()
        with patch.dict(self.module.os.environ,self.env),patch.object(self.module.ftplib,'FTP_TLS',factory),\
             patch.object(self.module.urllib.request,'urlopen',side_effect=responses),\
             patch.object(pathlib.Path,'read_bytes',return_value=b'zip'),\
             patch.object(pathlib.Path,'read_text',return_value='PHP __DEPLOY_TOKEN_HASH__ __ZIP_SHA256__'),\
             contextlib.redirect_stdout(output):
            self.module.main()
        self.assertIn('STOR .env',uploads)
        self.assertNotIn('fake-db-password',output.getvalue())
        self.assertIn('Landing publicada',output.getvalue())
    def test_unprotected_web_directory_stops_before_uploading_environment(self):
        factory=MagicMock();ftp=factory.return_value.__enter__.return_value
        with patch.dict(self.module.os.environ,self.env),patch.object(self.module.ftplib,'FTP_TLS',factory),\
             patch.object(self.module.urllib.request,'urlopen',return_value=self.response(b'public')) ,\
             patch.object(pathlib.Path,'read_bytes',return_value=b'zip'),contextlib.redirect_stdout(io.StringIO()):
            with self.assertRaisesRegex(ValueError,'privada es accesible'):
                self.module.main()
        self.assertNotIn('STOR .env',[call.args[0] for call in ftp.storbinary.call_args_list])


if __name__=='__main__':unittest.main()
