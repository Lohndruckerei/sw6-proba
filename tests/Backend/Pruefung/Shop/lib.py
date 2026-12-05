"""Hilfen für die Shop-Tests von Proba (lokaler Shop im Container „shopware“). Siehe README.md."""
import base64, json, os, subprocess, urllib.error, urllib.request, uuid

HERE = os.path.dirname(os.path.abspath(__file__))
SHOP = os.environ.get('PROBA_SHOP', 'http://localhost')
CONTAINER = os.environ.get('PROBA_CONTAINER', 'shopware')
PT = 72 / 25.4

# Mensura-Musterprodukte: Aluverbund (ohne Optionsgruppe „datencheck“), Folie (mit „datencheck“)
ALU = {'productId': '0194e1a0000070008000000000000a01', 'materialId': '0194e1a0000070008000000000000b01',
       'options': {'farbigkeit': '4-0', 'veredelung': 'keine', 'bohrung': 'nein', 'schnitt': 'recht'}, 'deliveryValue': 'standard'}
FOLIE = {'productId': '0194e1a0000070008000000000000a10', 'materialId': 'c71cb2f179993d51f4e7ae86a31268dc',
         'options': {'veredelung': 'keine', 'schnitt': 'auf-rolle'}, 'deliveryValue': 'at-5'}


class Report:
    def __init__(self):
        self.failed = 0
        self.passed = 0

    def check(self, label, cond, info=''):
        if cond:
            self.passed += 1
            print('  PASS ' + label)
        else:
            self.failed += 1
            print('  FAIL ' + label + (f'  -> {info}' if info != '' else ''))
        return bool(cond)


def _http(url, method='GET', body=None, raw=None, headers=None):
    data = raw if raw is not None else (json.dumps(body).encode() if body is not None else None)
    r = urllib.request.Request(url, data=data, method=method)
    for k, v in (headers or {}).items():
        r.add_header(k, v)
    try:
        with urllib.request.urlopen(r) as x:
            c = x.read()
            return x.status, (json.loads(c) if c and x.headers.get_content_type() == 'application/json' else c), x.headers
    except urllib.error.HTTPError as e:
        c = e.read()
        try:
            return e.code, json.loads(c), e.headers
        except Exception:
            return e.code, c[:400], e.headers


def sh(*args):
    return subprocess.run(['docker', 'exec', CONTAINER, *args], capture_output=True, text=True)


_STOREFRONT_HOST = []


def storefront(url_or_path, method='GET', body=None, headers=None):
    """Storefront-Route aufrufen: immer über SHOP (localhost), mit dem Host der Shop-Domain, falls diese nicht localhost
    ist (LD-DEV: Domain http://ld-dev.lan ist auf der VM nicht auflösbar, Shopware braucht sie aber für die Storefront)."""
    from urllib.parse import urlsplit
    if not _STOREFRONT_HOST:
        urls = sh('mysql', '-uroot', '-proot', 'shopware', '-N', '-e', "SELECT url FROM sales_channel_domain WHERE url LIKE 'http%'").stdout.split()
        hosts = [urlsplit(u).netloc for u in urls]
        _STOREFRONT_HOST.append(None if not hosts or 'localhost' in hosts else hosts[0])
    parts = urlsplit(url_or_path)
    path = (parts.path or '/') + (('?' + parts.query) if parts.query else '')
    h = dict(headers or {})
    if _STOREFRONT_HOST[0]:
        h['Host'] = _STOREFRONT_HOST[0]
    return _http(SHOP + path, method, body, headers=h)


def access_key():
    r = sh('mysql', '-uroot', '-proot', 'shopware', '-N', '-e', "SELECT access_key FROM sales_channel WHERE type_id=UNHEX('8A243080F92E4C719546314B577CF82B') LIMIT 1")
    return r.stdout.strip()


class Admin:
    def __init__(self):
        self.login()

    def login(self):
        st, tok, _ = _http(SHOP + '/api/oauth/token', 'POST', {'grant_type': 'password', 'client_id': 'administration', 'username': 'admin', 'password': 'shopware', 'scopes': 'write'}, headers={'Content-Type': 'application/json'})
        self.h = {'Authorization': 'Bearer ' + tok['access_token'], 'Accept': 'application/json', 'Content-Type': 'application/json'}

    def __call__(self, method, path, body=None):
        st, res, _ = _http(SHOP + '/api' + path, method, body, headers=self.h)
        if st == 401:  # Token gilt 10 Minuten, der ganze Lauf dauert länger
            self.login()
            st, res, _ = _http(SHOP + '/api' + path, method, body, headers=self.h)
        return st, res


class Store:
    """Store-API mit eigenem Kontext-Token (wie ein Kunde)."""

    def __init__(self, key):
        self.key = key
        self.token = 'proba-shoptest-' + uuid.uuid4().hex[:10]

    def __call__(self, method, path, body=None, raw=None, ctype='application/json', token=None, headers=None):
        h = {'sw-access-key': self.key, 'sw-context-token': token or self.token, 'Accept': 'application/json', 'Content-Type': ctype}
        h.update(headers or {})
        st, res, hdr = _http(SHOP + '/store-api' + path, method, body, raw, h)
        if token is None and hdr and hdr.get('sw-context-token'):
            self.token = hdr.get('sw-context-token')
        return st, res

    def upload(self, name, data, target=None, chunk=5242880):
        st, r = self('POST', '/ld-proba/upload', {'fileName': name, 'size': len(data)})
        if st != 201:
            return st, r
        for i in range(r['chunks']):
            self('PUT', f"/ld-proba/upload/{r['uploadId']}/chunk/{i}", raw=data[i * chunk:(i + 1) * chunk], ctype='application/octet-stream')
        return self('POST', f"/ld-proba/upload/{r['uploadId']}/complete", target or {})

    def guest(self, admin):
        st, sal = admin('POST', '/search/salutation', {'limit': 1})
        st, country = admin('POST', '/search/country', {'limit': 1, 'filter': [{'type': 'equals', 'field': 'iso', 'value': 'DE'}]})
        st, reg = self('POST', '/account/register', {'guest': True, 'salutationId': sal['data'][0]['id'], 'firstName': 'Proba', 'lastName': 'Shoptest',
            'email': f'proba-shoptest-{uuid.uuid4().hex[:6]}@example.com', 'storefrontUrl': SHOP, 'acceptedDataProtection': True,
            'billingAddress': {'street': 'Teststraße 1', 'zipcode': '12345', 'city': 'Teststadt', 'phoneNumber': '0123 456789', 'countryId': country['data'][0]['id']}})
        return reg.get('id') if isinstance(reg, dict) else None

    def customer(self, admin):
        """Angemeldeter Kunde mit Konto (kein Gast), für das Kundenkonto (Store-API 0.7). Nur Testdaten (Shoptest)."""
        st, sal = admin('POST', '/search/salutation', {'limit': 1})
        st, country = admin('POST', '/search/country', {'limit': 1, 'filter': [{'type': 'equals', 'field': 'iso', 'value': 'DE'}]})
        st, reg = self('POST', '/account/register', {'guest': False, 'salutationId': sal['data'][0]['id'], 'firstName': 'Proba', 'lastName': 'Shoptest',
            'email': f'proba-shoptest-{uuid.uuid4().hex[:6]}@example.com', 'password': 'shoptest-' + uuid.uuid4().hex[:12],
            'storefrontUrl': SHOP, 'acceptedDataProtection': True,
            'billingAddress': {'street': 'Teststraße 1', 'zipcode': '12345', 'city': 'Teststadt', 'phoneNumber': '0123 456789', 'countryId': country['data'][0]['id']}})
        return reg.get('id') if isinstance(reg, dict) else None

    def mensura(self, product, width, height, per=5, motifs=1, **options):
        cfg = {'schema': 1, 'productId': product['productId'], 'materialId': product['materialId'], 'format': {'width': width, 'height': height},
               'motifs': motifs, 'perMotif': per, 'options': {**product['options'], **options}, 'deliveryValue': product['deliveryValue']}
        st, _ = self('POST', '/ld-mensura/cart/add', {'configuration': cfg})
        st, cart = self('GET', '/checkout/cart')
        items = [li for li in cart['lineItems'] if 'ldMensura' in (li.get('payload') or {})]
        return items[-1]['id']


def kernel(cmd):
    """Proba-Dienst über den Kernel (tests/Backend/Pruefung/Shop/kernel.php)."""
    subprocess.run(['docker', 'cp', os.path.join(HERE, 'kernel.php'), CONTAINER + ':/tmp/proba-shoptest-kernel.php'], capture_output=True)
    r = sh('php', '/tmp/proba-shoptest-kernel.php', json.dumps(cmd))
    try:
        return json.loads(r.stdout.strip().splitlines()[-1])
    except Exception:
        return {'ok': False, 'error': 'kernel.php', 'message': (r.stdout + r.stderr)[-2000:], 'events': []}


def pdf(width=1000, height=700, bleed=0, trim=True, content='0 0 0 1 k 0 0 100 100 re f', pages=1, spots=()):
    r = lambda mm: round(mm * PT, 3)
    res = '<< '
    if spots:
        res += '/ColorSpace << ' + ' '.join(f"/CS{i} [/Separation /{n.replace(' ', '#20')} /DeviceCMYK << /FunctionType 2 /Domain [0 1] /C0 [0 0 0 0] /C1 [0 1 0 0] /N 1 >>]" for i, n in enumerate(spots)) + ' >> '
    res += '>>'
    objs = {1: b'<< /Type /Catalog /Pages 2 0 R >>'}
    kids, n = [], 3
    media = f'[0 0 {r(width + 2 * bleed)} {r(height + 2 * bleed)}]'
    boxes = f'/TrimBox [{r(bleed)} {r(bleed)} {r(width + bleed)} {r(height + bleed)}] /BleedBox {media} ' if trim else ''
    for _ in range(pages):
        objs[n] = b'<< /Length %d >>\nstream\n' % len(content) + content.encode() + b'\nendstream'
        objs[n + 1] = f'<< /Type /Page /Parent 2 0 R /MediaBox {media} {boxes}/Resources {res} /Contents {n} 0 R >>'.encode()
        kids.append(f'{n + 1} 0 R'); n += 2
    objs[2] = f"<< /Type /Pages /Kids [{' '.join(kids)}] /Count {pages} >>".encode()
    out = bytearray(b'%PDF-1.4\n')
    for i in sorted(objs):
        out += f'{i} 0 obj\n'.encode() + objs[i] + b'\nendobj\n'
    return bytes(out + b'trailer\n<< /Root 1 0 R >>\n%%EOF\n')


def jpg(width, height):
    r = sh('php', '-r', f'$i=imagecreatetruecolor({width},{height}); imagefill($i,0,0,imagecolorallocate($i,200,30,30)); ob_start(); imagejpeg($i,null,80); echo base64_encode(ob_get_clean());')
    return base64.b64decode(r.stdout)


def b64(data):
    return base64.b64encode(data).decode()
