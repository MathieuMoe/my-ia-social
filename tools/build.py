#!/usr/bin/env python3
"""
Construit MyIASocial.

Une seule extension : gratuite sans clé ; une clé de licence valide (Réglages → Licence)
débloque la formule Pro au chargement (constante MYIAS_PRO). Pas de variante de fichiers.

Sorties (dans dist/ ou le dossier donné) :
  myiasocial-X.Y.Z.zip + myiasocial.zip      extension WordPress (dossier myiasocial/)
  myiasocial-relay-X.Y.Z.zip                  relais de connexion pour licences.mam-com.com
                                              (dossier social/, SANS config.php ni données)
Usage : python3 tools/build.py [dossier_sortie]
"""
import os, re, sys, zipfile

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
OUT = sys.argv[1] if len(sys.argv) > 1 else os.path.join(ROOT, 'dist')
SLUG = 'myiasocial'
MAIN = 'myiasocial.php'
# Jamais dans l'extension : outils, documentation, relais (il vit sur le serveur de licences).
SKIP = {'.git', '.github', 'dist', 'build', 'tools', 'docs', 'server', 'node_modules', '__pycache__',
        'CHANGELOG.md', 'README.md', 'LICENSE', '.gitattributes', '.gitignore'}
TEXT = ('.php', '.js', '.css', '.txt', '.md', '.json', '.htaccess')
# Indices de secret qui ne doivent jamais partir dans un paquet.
SECRET = re.compile(r'(sk-[A-Za-z0-9]{20,}|AIza[0-9A-Za-z_\-]{30,}|-----BEGIN [A-Z ]*PRIVATE KEY-----)')


def read(p):
    return open(p, encoding='utf-8').read()


def version():
    main = read(os.path.join(ROOT, MAIN))
    head = re.search(r'^\s*\*\s*Version:\s*(\S+)', main, re.M).group(1)
    const = re.search(r"define\( 'MYIAS_VERSION', '([^']+)' \)", main).group(1)
    stable = re.search(r'^Stable tag:\s*(\S+)', read(os.path.join(ROOT, 'readme.txt')), re.M).group(1)
    if not head == const == stable:
        raise SystemExit('Versions différentes : en-tête %s, MYIAS_VERSION %s, readme.txt %s' % (head, const, stable))
    if '= %s =' % head not in read(os.path.join(ROOT, 'readme.txt')):
        raise SystemExit('readme.txt : section « = %s = » absente du Changelog.' % head)
    return head


def walk(base_dir, skip):
    for base, dirs, files in os.walk(base_dir):
        dirs[:] = sorted(d for d in dirs if d not in skip)
        for f in sorted(files):
            if f in skip or f.endswith('.zip'):
                continue
            p = os.path.join(base, f)
            yield os.path.relpath(p, base_dir).replace(os.sep, '/'), p


def check_text(rel, data, errors):
    if rel.endswith(TEXT) or os.path.basename(rel).startswith('.'):
        t = data.decode('utf-8', 'replace')
        if SECRET.search(t):
            errors.append('secret probable dans ' + rel)


def zip_files(path, prefix, files):
    with zipfile.ZipFile(path, 'w', zipfile.ZIP_DEFLATED) as z:
        for rel in sorted(files):
            z.writestr(prefix + '/' + rel, files[rel])


def build():
    ver = version()
    errors = []
    plugin = {}
    for rel, p in walk(ROOT, SKIP):
        plugin[rel] = open(p, 'rb').read()
        check_text(rel, plugin[rel], errors)
    for need in (MAIN, 'readme.txt', 'uninstall.php', 'includes/main.php', 'assets/admin.js', 'assets/admin.css'):
        if need not in plugin:
            errors.append('fichier manquant : ' + need)
    main_inc = plugin.get('includes/main.php', b'').decode('utf-8')
    m = re.search(r"foreach \( array\(([^)]*)\) as \$myias_f \)", main_inc)
    for cls in re.findall(r"'([a-z-]+)'", m.group(1) if m else ''):
        if 'includes/class-myias-%s.php' % cls not in plugin:
            errors.append('includes/main.php charge un fichier absent : includes/class-myias-%s.php' % cls)
    if not m:
        errors.append('includes/main.php : liste des classes introuvable')

    relay = {}
    sdir = os.path.join(ROOT, 'server', 'social')
    for rel, p in walk(sdir, {'data', 'config.php'}):
        relay[rel] = open(p, 'rb').read()
        check_text(rel, relay[rel], errors)
    relay['data/.htaccess'] = open(os.path.join(sdir, 'data', '.htaccess'), 'rb').read()
    if 'config.php' in relay:
        errors.append('config.php ne doit jamais être empaqueté')

    if errors:
        raise SystemExit('Construction refusée :\n  ' + '\n  '.join(sorted(set(errors))))
    os.makedirs(OUT, exist_ok=True)
    made = []
    for target in ('%s-%s.zip' % (SLUG, ver), '%s.zip' % SLUG):
        zp = os.path.join(OUT, target)
        zip_files(zp, SLUG, plugin)
        made.append(zp)
    zp = os.path.join(OUT, '%s-relay-%s.zip' % (SLUG, ver))
    zip_files(zp, 'social', relay)
    made.append(zp)
    return ver, made, len(plugin), len(relay)


if __name__ == '__main__':
    v, made, n, r = build()
    for z in made:
        print('✔', z)
    print('  MyIASocial %s · extension : %d fichiers · relais : %d fichiers' % (v, n, r))
