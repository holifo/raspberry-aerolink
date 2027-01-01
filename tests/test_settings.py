import json, os, shutil, subprocess, sys, tempfile, unittest
from pathlib import Path
ROOT = Path(__file__).resolve().parents[1]


class Settings(unittest.TestCase):
    """The settings page's commands, on a copy of the repo with a home of its own."""
    def setUp(self):
        self.t = tempfile.TemporaryDirectory()
        self.home = Path(self.t.name)
        self.repo = self.home / 'raspberry-aerolink'
        for d in ('config', 'scripts', 'ansible'):
            shutil.copytree(ROOT / d, self.repo / d, ignore=shutil.ignore_patterns('settings.local.yml', '.settings*'))
        self.env = dict(os.environ, HOME=str(self.home))

    def tearDown(self):
        self.t.cleanup()

    def tool(self, name, *a, stdin=''):
        return subprocess.run([sys.executable, str(self.repo / 'scripts/tools' / name), *a], input=stdin,
                              capture_output=True, text=True, env=self.env)

    def apply(self, **kw):
        return json.loads(self.tool('settings_form.py', 'apply', stdin=json.dumps(kw)).stdout)

    def test_a_change_is_saved_and_reaches_the_service(self):
        r = self.apply(gain='29.7', sdr_device='00000001', station_title="O'Neill $HOME `x`")
        self.assertTrue(r['ok'] and r['restart'], r)
        conf = self.home / '.raspberry-aerolink.conf'
        out = subprocess.run(['bash', '-c', '. "$1"; echo "$GAIN|$SDR_DEVICE"', '-', str(conf)], capture_output=True, text=True).stdout
        self.assertEqual(out.strip(), '29.7|00000001')
        self.assertEqual(oct(conf.stat().st_mode & 0o777), '0o600')
        self.assertFalse(self.apply(station_title='x')['restart'])

    def test_wrong_values_are_refused_and_nothing_is_saved(self):
        for bad in ({'gain': '60'}, {'channels': '118.0 136.975'}, {'sdr_device': 'a b;rm'}, {'admin_password': 'x'},
                    {'latitude': 'north'}, {'nothing': '1'}, {'station_title': 'a\nb'}):
            r = self.apply(**bad)
            self.assertFalse(r['ok'], bad)
            self.assertEqual(list(r['errors']), list(bad))
        self.assertFalse((self.repo / 'config/settings.local.yml').exists())

    def test_a_port_another_site_uses_is_refused(self):
        sites = self.home / 'sites'
        sites.mkdir()
        (sites / 'satwx').write_text('server {\n  listen 8080;\n}\n')
        (sites / 'aerolink').write_text('server {\n  listen 8081;\n}\n')
        self.env['NGINX_ENABLED'] = str(sites)
        self.assertFalse(self.apply(web_port='8080')['ok'])
        self.assertFalse(self.apply(web_tls_port='8080')['ok'])
        self.assertTrue(self.apply(web_port='8081')['ok'])

    def test_secrets_are_never_shown(self):
        self.tool('settings.py', 'set', 'admin_password', 'geheim-123')
        out = self.tool('settings_form.py', 'show').stdout
        self.assertNotIn('geheim', out)
        self.assertNotIn('geheim', self.tool('settings.py', 'summary').stdout)

    def test_every_setting_is_in_the_form_the_schema_and_the_file(self):
        import yaml
        keys = set(yaml.safe_load((self.repo / 'config/settings.yml').read_text()))
        self.assertEqual(keys, set(json.loads((self.repo / 'config/settings_schema.json').read_text())['properties']))
        shown = {s['key'] for sec in json.loads(self.tool('settings_form.py', 'show').stdout)['sections'] for s in sec['settings']}
        self.assertEqual(keys, shown)


class Leftovers(unittest.TestCase):
    def test_no_weather_satellite_code_left(self):
        r = subprocess.run(['git', 'grep', '-niE', 'satdump|sw1|meteor_m2|lrit|hrit|band_scan', '--', ':!docs', ':!CHANGELOG.md',
                            ':!CLAUDE.md', ':!tests/test_settings.py'], cwd=ROOT, capture_output=True, text=True).stdout
        # waits for a sibling's recording; the same files in all three projects
        allowed = ('install_and_upgrade.sh', 'scripts/dev/lint_js.sh', 'scripts/dev/test_station_update.sh', 'webpanel/public/assets/js/themes.js')
        self.assertEqual([x for x in r.splitlines() if not x.startswith(allowed)], [])


if __name__ == '__main__':
    unittest.main()
