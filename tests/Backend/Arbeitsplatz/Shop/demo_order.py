#!/usr/bin/env python3
"""Testbestellung für Browser-Durchgänge im Arbeitsplatz anlegen bzw. wieder entfernen (keine Übergabe an Opus).

    python3 -B tests/Backend/Arbeitsplatz/Shop/demo_order.py anlegen   → Bestellnummer und Akten-Links
    python3 -B tests/Backend/Arbeitsplatz/Shop/demo_order.py entfernen → Bestellungen und Kunden „Proba Shoptest“ dieses Werkzeugs

Gastkunde mit @example.com-Adresse (es geht keine echte Mail raus). Positionen: Aluverbund ohne Beschnitt
(manual_review mit Fehler), Aluverbund mit Beschnitt (manual_review bzw. approved), Aluverbund „später“ (missing).
"""
import json, os, sys

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, os.path.join(HERE, '../../Pruefung/Shop'))
from lib import ALU, Admin, Store, access_key, kernel, pdf, sh  # noqa: E402

MARK = '/tmp/proba-arbeitsplatz-demo.json'
# Links für den Browser unter Windows (LD-DEV); auf der VM selbst ist ld-dev.lan nicht auflösbar, der Test nutzt localhost
ADMIN_URL = os.environ.get('PROBA_ADMIN_URL', 'http://ld-dev.lan/admin')


def anlegen():
    admin = Admin()
    s = Store(access_key())
    customer = s.guest(admin)
    a = s.mensura(ALU, 1000, 700, per=5)
    b = s.mensura(ALU, 1000, 700, per=5)
    c = s.mensura(ALU, 1000, 700, per=5)
    for li, data in ((a, pdf(trim=False)), (b, pdf(bleed=5))):
        st, up = s.upload('demo.pdf', data, {'lineItemId': li})
        s('PATCH', f'/ld-proba/cart/line-item/{li}/artwork', {'uploadIds': [up['id']], 'acknowledgements': [{'uploadId': up['id'], 'key': x['key']} for x in up['quickCheck']['results'] if x.get('customerApproval')]})
    s('PATCH', f'/ld-proba/cart/line-item/{c}/artwork', {'delivery': 'later'})
    st, o = s('POST', '/checkout/order', {})
    if st != 200:
        print('Bestellung fehlgeschlagen', st, o)
        return 1
    arts = kernel({'action': 'artworks', 'orderId': o['id']})['result']
    marks = json.load(open(MARK)) if os.path.exists(MARK) else {'orders': [], 'customers': []}
    marks['orders'].append(o['id'])
    marks['customers'].append(customer)
    json.dump(marks, open(MARK, 'w'))
    print('Bestellung', o['orderNumber'])
    for art in arts:
        print(f"  {art['status']:<16} {ADMIN_URL}#/proba/pruefung/akte/{art['id']}")
    return 0


def entfernen():
    if not os.path.exists(MARK):
        print('nichts angelegt')
        return 0
    admin = Admin()
    marks = json.load(open(MARK))
    for o in marks['orders']:
        admin('DELETE', f'/order/{o}')
    for c in marks['customers']:
        if c:
            admin('DELETE', f'/customer/{c}')
    sh('bash', '-c', 'cd /var/www/html && bin/console proba:upload:cleanup >/dev/null')
    os.remove(MARK)
    print(f"entfernt: {len(marks['orders'])} Bestellung(en), {len(marks['customers'])} Kunde(n)")
    return 0


if __name__ == '__main__':
    sys.exit(anlegen() if (sys.argv[1:] or ['anlegen'])[0] == 'anlegen' else entfernen())
