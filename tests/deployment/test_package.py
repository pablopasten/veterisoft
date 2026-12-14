import pathlib
import shutil
import subprocess
import sys
import tempfile
import unittest
import zipfile


class HostingPackageTest(unittest.TestCase):
    def test_package_excludes_configuration_and_patient_files(self):
        source=pathlib.Path(__file__).resolve().parents[2]
        with tempfile.TemporaryDirectory() as temp:
            root=pathlib.Path(temp)
            for name in ['scripts','vendor','app','bootstrap/cache','config','database','resources','routes','public/assets','storage/app/private','lang/es']:
                (root/name).mkdir(parents=True,exist_ok=True)
            shutil.copyfile(source/'scripts/build_hosting.py',root/'scripts/build_hosting.py')
            shutil.copyfile(source/'scripts/hosting.htaccess',root/'scripts/hosting.htaccess')
            for name in ['.env','vendor/.env','bootstrap/cache/config.php','storage/app/private/patient.pdf','database/database.sqlite']:
                (root/name).write_text('DO_NOT_DEPLOY')
            (root/'vendor/autoload.php').write_text('<?php')
            (root/'lang/es/validation.php').write_text('<?php return [];')
            (root/'public/assets/app.css').write_text('body{}')
            subprocess.run([sys.executable,str(root/'scripts/build_hosting.py')],check=True,capture_output=True)
            with zipfile.ZipFile(root/'dist/veterisoft-release.zip') as archive:
                names=archive.namelist()
                self.assertIn('_app/vendor/autoload.php',names)
                self.assertIn('_app/lang/es/validation.php',names)
                self.assertIn('index.php',names)
                self.assertIn('_app/.htaccess',names)
                self.assertFalse(any('storage/' in name or '.env' in name or name.endswith('.sqlite') for name in names))
                self.assertEqual(archive.read('_app/.htaccess'),b'Require all denied\n')


if __name__=='__main__': unittest.main()
