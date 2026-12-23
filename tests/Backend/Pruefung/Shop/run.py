#!/usr/bin/env python3
"""Shop-Tests von Proba (Bereich Prüfung) gegen den lokalen Shop. Aufruf und Voraussetzungen: README.md.

Abläufe: Upload in Teilstücken, Schnellprüfung mit Sollwerten, Warenkorb und Bestellsperre, Bestellabschluss mit
Einordnung (K3) und Ereignissen, Aktionen des Arbeitsplatzes mit Link „Neue Daten hochladen“ und Mitarbeiter-Version,
Abfragen (Akte, Listen, Zähler, gegen die Vertrags-Schemas), Erinnerungen mit Feiertagen. Räumt am Ende immer auf.
"""
import glob, hashlib, json, os, subprocess, sys, uuid

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from lib import ALU, CONTAINER, FOLIE, SHOP, Admin, Report, Store, _http, access_key, b64, jpg, kernel, pdf, sh, storefront  # noqa: E402

CONTRACT = os.path.join(os.path.dirname(os.path.abspath(__file__)), '../../../../docs/contract/schema')
R = Report()
KEY = access_key()
ADMIN = Admin()
ORDERS, CUSTOMERS, FLOWS, TAGS = [], [], [], []


def section(name):
    print('\n== ' + name)


def order(store, clear_payment=True):
    st, o = store('POST', '/checkout/order', {})
    if R.check('Bestellung angelegt', st == 200 and isinstance(o, dict) and 'id' in o, o):
        ORDERS.append(o['id'])
        if clear_payment:
            clear_payment_hold(o['id'])
        return o
    return None


def clear_payment_hold(order_id):
    """Zahlungstor (Q51): Ordos Lesedienst hält Gast-Bestellungen mit Vorkasse schon beim Bestellabschluss an. Für alle
    Tests außer test_payment_hold gilt die Zahlung als geklärt: ein payment_cleared wie von Ordo (nur Proba-Kennzeichen,
    Ordos eigener Stand bleibt). Ohne Kennzeichen ändert das Ereignis nichts."""
    r = kernel({'action': 'paymentEvent', 'name': 'ordo.order.payment_cleared', 'values': {
        'orderId': order_id, 'eventId': uuid.uuid4().hex, 'occurredAt': None, 'cleared': True, 'reason': 'shoptest',
        'actor': {'type': 'system', 'userId': None, 'name': 'Proba-Shoptest'}}})
    if not r.get('ok'):
        print('  (Zahlungstor nicht gelöst: ' + str(r.get('message'))[:200] + ')')


def artworks(order_id):
    return {a['lineItem']: a for a in kernel({'action': 'artworks', 'orderId': order_id})['result']}


def ordo_tasks():
    """Ordo legt für „nach drei Erinnerungen“ eigene Aufgaben an; Proba zeigt diese Fälle dann nicht (Q47)."""
    return kernel({'action': 'counts'})['result']['customerService'].get('handledByOrdo') is True


def by_ordo(t):
    """Ziel kommt aus Ordo (canChoose false): Testpositionen (Kunden-Mail @example.com/.test) gehen dort fest an INTERN
    (KONZEPT Q41, sw6-ordo 00a276a); eine eigene Wahl lehnt Proba mit 409 TARGET_FROM_ORDO ab."""
    return t.get('canChoose') is False


def check_ordo_target(t, label):
    R.check(label + ': Ziel aus Ordo fest INTERN (opus), keine eigene Wahl',
            t.get('source') == 'ordo' and t.get('target') == 'opus' and t.get('internal') is True and t.get('supplierName') == 'INTERN', t)


def schema_validator():
    try:
        from jsonschema import Draft202012Validator
        from referencing import Registry, Resource
    except ImportError:
        return None
    base = 'https://lohndruckerei.eu/proba/contract/schema/'
    reg = Registry()
    for p in glob.glob(os.path.join(CONTRACT, '*.json')):
        reg = reg.with_resource(base + os.path.basename(p), Resource.from_contents(json.load(open(p))))

    def valid(data, ref):
        errs = list(Draft202012Validator({'$ref': base + ref}, registry=reg).iter_errors(data))
        return '; '.join(f"{list(e.path)}: {e.message[:120]}" for e in errs[:3])
    return valid


# ---------------------------------------------------------------------------------------------------------------
def test_upload():
    section('Upload in Teilstücken')
    s = Store(KEY)
    st, o = s('GET', '/ld-proba/options')
    R.check('Optionen: 2 GB, 5 MiB, ZIP in formats', st == 200 and o['maxSize'] == 2147483648 and o['chunkSize'] == 5242880 and any(f['type'] == 'zip' for f in o['formats']), o)
    data = pdf(bleed=2) + b'%' + os.urandom(11 * 1024 * 1024) + b'\n%%EOF\n'
    st, r = s('POST', '/ld-proba/upload', {'fileName': 'gross.pdf', 'size': len(data), 'sha256': hashlib.sha256(data).hexdigest()})
    R.check('anmelden: 3 Teilstücke', st == 201 and r['chunks'] == 3, r)
    uid = r['uploadId']
    for i in (0, 2):
        s('PUT', f'/ld-proba/upload/{uid}/chunk/{i}', raw=data[i * 5242880:(i + 1) * 5242880], ctype='application/octet-stream')
    st, res = s('POST', f'/ld-proba/upload/{uid}/complete', {})
    R.check('abschließen ohne Teilstück 1: 422 mit meta.missing', st == 422 and res['errors'][0]['meta']['missing'] == [1], res)
    st, res = s('PUT', f'/ld-proba/upload/{uid}/chunk/1', raw=b'x', ctype='application/octet-stream')
    R.check('falsche Teilstückgröße: 422', st == 422 and res['errors'][0]['code'] == 'PROBA__CHUNK_INVALID', res)
    s('PUT', f'/ld-proba/upload/{uid}/chunk/1', raw=data[5242880:2 * 5242880], ctype='application/octet-stream')
    st, res = s('POST', f'/ld-proba/upload/{uid}/complete', {})
    R.check('abschließen: PDF geprüft', st == 200 and res['type'] == 'pdf' and res['state'] == 'checked', res)
    st, body = s('GET', f'/ld-proba/upload/{uid}/file')
    R.check('Datei byte-genau zurück', st == 200 and hashlib.sha256(body).hexdigest() == hashlib.sha256(data).hexdigest())
    st, _ = s('GET', f'/ld-proba/upload/{uid}', token='fremder-token')
    R.check('fremder Kontext: 404', st == 404)
    st, res = s('POST', '/ld-proba/upload', {'fileName': 'riesig.pdf', 'size': 3 * 1024 ** 3})
    R.check('3 GB: 413 mit Mailadresse', st == 413 and res['errors'][0]['meta']['mail'], res)
    st, res = s('POST', '/ld-proba/upload', {'fileName': 'programm.exe', 'size': 10})
    R.check('.exe: 415', st == 415, res)
    small = pdf()
    st, r = s('POST', '/ld-proba/upload', {'fileName': 'x.pdf', 'size': len(small), 'sha256': '0' * 64})
    s('PUT', f"/ld-proba/upload/{r['uploadId']}/chunk/0", raw=small, ctype='application/octet-stream')
    st, res = s('POST', f"/ld-proba/upload/{r['uploadId']}/complete", {})
    R.check('falsche Prüfsumme: 422', st == 422 and res['errors'][0]['code'] == 'PROBA__CHECKSUM_MISMATCH', res)
    st, res = s.upload('daten.zip', b'PK\x03\x04' + bytes(300))
    R.check('ZIP ohne Übernahme: Druckdaten, Prüfung später', st == 200 and res['quickCheck']['status'] == 'not_checked', res)
    for u in (uid, r['uploadId'], res.get('id')):
        if u:
            s('DELETE', f'/ld-proba/upload/{u}')
    st, _ = s('GET', f'/ld-proba/upload/{uid}')
    R.check('gelöscht: 404', st == 404)


def test_quick_check():
    section('Schnellprüfung mit Sollwerten')
    s = Store(KEY)
    li = s.mensura(ALU, 1000, 700, per=5)
    st, ok = s.upload('schild.pdf', pdf(bleed=5), {'lineItemId': li})
    R.check('Sollwerte aus der Warenkorbposition: Format ok', st == 200 and any(x['key'] == 'format.size' and x['status'] == 'ok' for x in ok['quickCheck']['results']), ok)
    st, rgb = s.upload('rgb.jpg', jpg(2400, 1200), {'lineItemId': li})
    R.check('JPG: Auflösung und RGB mit Kundenfreigabe', st == 200 and {x['key'] for x in rgb['quickCheck']['results'] if x.get('customerApproval')} == {'image.resolution', 'color.space'}, rgb.get('quickCheck'))
    cfg = {'schema': 1, 'productId': ALU['productId'], 'materialId': ALU['materialId'], 'format': {'width': 1200, 'height': 800}, 'motifs': 1, 'perMotif': 2, 'options': ALU['options']}
    st, qc = s('POST', '/ld-proba/quick-check', {'uploadIds': [ok['id'], rgb['id']], 'target': {'productId': ALU['productId'], 'configuration': cfg}})
    R.check('quick-check mit neuem Format: Formatfehler, Seiten über beide Dateien', st == 200 and qc['status'] == 'error' and qc['pages']['total'] == 2, qc)
    li_k = s.mensura(ALU, 1000, 700, per=5, schnitt='kontur')
    st, spot = s.upload('kontur.pdf', pdf(bleed=2, spots=('PANTONE 485 C', 'Linie')), {'lineItemId': li_k})
    R.check('Volltonfarben mit Ersatzfarbe (CMYK aus dem PDF)', st == 200 and [x.get('alternate') for x in spot['spotColors']] == [{'space': 'cmyk', 'values': [0.0, 1.0, 0.0, 0.0]}] * 2, spot.get('spotColors'))
    st, res = s('POST', f"/ld-proba/upload/{ok['id']}/complete", {'lineItemId': 'gibt-es-nicht'})
    R.check('erneut abschließen ist idempotent', st == 200, res)
    s('DELETE', '/checkout/cart')


def test_cart():
    section('Warenkorb und Bestellsperre')
    s = Store(KEY)
    li = s.mensura(ALU, 1000, 700, per=5)
    st, state = s('GET', '/ld-proba/cart/artwork')
    R.check('ohne Lieferweg: choice_missing, canOrder false', state['canOrder'] is False and state['items'][0]['state'] == 'choice_missing', state)
    st, cart = s('GET', '/checkout/cart')
    errors = cart['errors'].values() if isinstance(cart['errors'], dict) else cart['errors']
    R.check('Warenkorb-Fehler ld-proba-artwork-missing', any(e.get('messageKey') == 'ld-proba-artwork-missing' for e in errors), cart['errors'])
    st, item = s('PATCH', f'/ld-proba/cart/line-item/{li}/artwork', {'delivery': 'later'})
    R.check('später: Liefertermin-Hinweis, canOrder', st == 200 and item['state'] == 'later' and item['deliveryNote'], item)
    st, up = s.upload('rgb.jpg', jpg(2400, 1200), {'lineItemId': li})
    st, up2 = s.upload('b.pdf', pdf(bleed=5), {'lineItemId': li})
    st, opts = s('GET', '/ld-proba/options')
    max_files = opts.get('maxFiles', 1) if isinstance(opts, dict) else 1
    st, res = s('PATCH', f'/ld-proba/cart/line-item/{li}/artwork', {'uploadIds': [up['id'], up2['id']]})
    if max_files == 1:
        R.check('maxFiles 1, zwei Dateien: 422 ONE_FILE_ONLY', st == 422 and res['errors'][0]['code'] == 'PROBA__ONE_FILE_ONLY', res)
    else:
        # Store-API 0.9 (p25-1 a): mehrere Dateien als Teile a, b … nur als PDF, höchstens maxFiles
        R.check('JPG + PDF als Teile: 422 PARTS_PDF_ONLY', st == 422 and res['errors'][0]['code'] == 'PROBA__PARTS_PDF_ONLY', res)
        st, up3 = s.upload('c.pdf', pdf(bleed=5), {'lineItemId': li})
        st, item = s('PATCH', f'/ld-proba/cart/line-item/{li}/artwork', {'uploadIds': [up2['id'], up3['id']]})
        R.check('zwei PDFs: Teile a/b, Seiten fortlaufend', st == 200 and [p['key'] for p in item.get('parts') or []] == ['a', 'b']
                and [p['pageOffset'] for p in item['parts']] == [0, 1] and [p['uploadId'] for p in item['parts']] == [up2['id'], up3['id']], (st, item))
        st, res = s('PATCH', f'/ld-proba/cart/line-item/{li}/artwork', {'uploadIds': [uuid.uuid4().hex for _ in range(max_files + 1)]})
        R.check(f'mehr als maxFiles ({max_files}): 422 TOO_MANY_FILES', st == 422 and res['errors'][0]['code'] == 'PROBA__TOO_MANY_FILES'
                and res['errors'][0].get('meta', {}).get('max') in (None, max_files), res)
    st, item = s('PATCH', f'/ld-proba/cart/line-item/{li}/artwork', {'uploadIds': [up['id']]})
    R.check('Datei mit Hinweisen: approval_missing', item['state'] == 'approval_missing' and len(item['openApprovals']) == 2, item)
    st, res = s('PATCH', f'/ld-proba/cart/line-item/{li}/artwork', {'distribution': [{'uploadId': up['id'], 'page': 1, 'quantity': 3}]})
    R.check('Aufteilung ≠ Stückzahl: 422', st == 422 and res['errors'][0]['code'] == 'PROBA__DISTRIBUTION_SUM', res)
    st, item = s('PATCH', f'/ld-proba/cart/line-item/{li}/artwork', {'acknowledgements': [{'uploadId': up['id'], 'key': x['key']} for x in item['openApprovals']]})
    R.check('Hinweise bestätigt: keine Sperre', item['openApprovals'] == [] and item['state'] == 'upload_warning', item)
    st, state = s('GET', '/ld-proba/cart/artwork')
    R.check('canOrder true', state['canOrder'] is True, state)
    li2 = s.mensura(ALU, 148, 210, per=10, farbigkeit='4-4')
    st, flyer = s.upload('flyer.pdf', pdf(148, 210, bleed=2), {'lineItemId': li2})
    st, item = s('PATCH', f'/ld-proba/cart/line-item/{li2}/artwork', {'uploadIds': [flyer['id']]})
    st, state = s('GET', '/ld-proba/cart/artwork')
    R.check('4/4 mit 1 Seite: Frage sperrt', state['canOrder'] is False and 'Frage' in (item['reminder'] or ''), item)
    st, item = s('PATCH', f'/ld-proba/cart/line-item/{li2}/artwork', {'answers': [{'uploadId': flyer['id'], 'key': 'pages.sides', 'answer': 'back_same'}]})
    st, state = s('GET', '/ld-proba/cart/artwork')
    R.check('Antwort gegeben: canOrder', state['canOrder'] is True, state)
    s('DELETE', '/checkout/cart')


def test_order_and_workflow():
    section('Bestellabschluss, Einordnung (K3), Arbeitsplatz, Link, Mitarbeiter-Version')
    tag, flow = uuid.uuid4().hex, uuid.uuid4().hex
    ADMIN('POST', '/tag', {'id': tag, 'name': 'Proba-Shoptest freigegeben'}); TAGS.append(tag)
    ADMIN('POST', '/flow', {'id': flow, 'name': 'Proba-Shoptest approved', 'eventName': 'proba.artwork.approved', 'active': True, 'priority': 1,
        'sequences': [{'actionName': 'action.add.order.tag', 'config': {'entity': 'order', 'tagIds': {tag: 'x'}}, 'position': 1, 'displayGroup': 1, 'trueCase': False}]}); FLOWS.append(flow)
    # erster Status nach dem Anlegen (Bestellabschluss über die Store-API): proba.artwork.status_changed als Flow
    tag_sc, flow_sc = uuid.uuid4().hex, uuid.uuid4().hex
    ADMIN('POST', '/tag', {'id': tag_sc, 'name': 'Proba-Shoptest status_changed'}); TAGS.append(tag_sc)
    ADMIN('POST', '/flow', {'id': flow_sc, 'name': 'Proba-Shoptest status_changed', 'eventName': 'proba.artwork.status_changed', 'active': True, 'priority': 1,
        'sequences': [{'actionName': 'action.add.order.tag', 'config': {'entity': 'order', 'tagIds': {tag_sc: 'x'}}, 'position': 1, 'displayGroup': 1, 'trueCase': False}]}); FLOWS.append(flow_sc)
    s = Store(KEY)
    CUSTOMERS.append(s.guest(ADMIN))
    a = s.mensura(FOLIE, 1000, 1000, per=1, datencheck='kein')
    b = s.mensura(FOLIE, 1000, 1000, per=1, datencheck='check')
    c = s.mensura(ALU, 1000, 700, per=5)
    d = s.mensura(ALU, 1000, 700, per=5)
    e = s.mensura(ALU, 1000, 700, per=5)
    f = s.mensura(ALU, 148, 210, per=10, farbigkeit='4-4')   # Antwort im Warenkorb, bleibt nach der Bestellung
    g = s.mensura(ALU, 148, 210, per=10, farbigkeit='4-4')   # später; Link mit Frage zur Rückseite
    h = s.mensura(ALU, 100, 100, per=5)                      # später; Link mit dreiseitiger Datei und Aufteilung
    k = s.mensura(ALU, 600, 400, per=10, farbigkeit='4-4')   # später; Link mit vierseitiger Datei (2 Motive VS+RS)
    st, flyer = s.upload('flyer.pdf', pdf(148, 210, bleed=2), {'lineItemId': f})
    s('PATCH', f'/ld-proba/cart/line-item/{f}/artwork', {'uploadIds': [flyer['id']], 'answers': [{'uploadId': flyer['id'], 'key': 'pages.sides', 'answer': 'back_same'}]})
    s('PATCH', f'/ld-proba/cart/line-item/{g}/artwork', {'delivery': 'later'})
    s('PATCH', f'/ld-proba/cart/line-item/{h}/artwork', {'delivery': 'later'})
    s('PATCH', f'/ld-proba/cart/line-item/{k}/artwork', {'delivery': 'later'})
    for li, data in ((a, pdf(1000, 1000, bleed=2)), (b, pdf(1000, 1000, bleed=2)), (c, pdf(trim=False))):
        st, up = s.upload('datei.pdf', data, {'lineItemId': li})
        s('PATCH', f'/ld-proba/cart/line-item/{li}/artwork', {'uploadIds': [up['id']], 'acknowledgements': [{'uploadId': up['id'], 'key': x['key']} for x in up['quickCheck']['results'] if x.get('customerApproval')]})
    s('PATCH', f'/ld-proba/cart/line-item/{d}/artwork', {'delivery': 'later'})
    s('PATCH', f'/ld-proba/cart/line-item/{e}/artwork', {'delivery': 'external', 'external': {'channel': 'wetransfer', 'note': 'kommt morgen'}})
    o = order(s)
    if not o:
        return None
    arts = artworks(o['id'])
    R.check('Kein Datencheck + ok: approved', arts[a]['status'] == 'approved', arts[a])
    R.check('Mit Datencheck: manual_review', arts[b]['status'] == 'manual_review', arts[b])
    R.check('ohne Daten-Option, Beschnitt fehlt: manual_review', arts[c]['status'] == 'manual_review', arts[c])
    R.check('später: missing; anderer Weg: external_pending', arts[d]['status'] == 'missing' and arts[e]['status'] == 'external_pending', (arts[d], arts[e]))
    test_deep_check(arts[a], arts[b])
    st, ord_ = ADMIN('POST', '/search/order', {'ids': [o['id']], 'associations': {'tags': {}}})
    akte_f = kernel({'action': 'artwork', 'artworkId': arts[f]['id']})['result']
    R.check('Antwort aus dem Warenkorb bleibt nach der Bestellung (back_same)', akte_f['files'][0]['answers'] == [{'uploadId': flyer['id'], 'key': 'pages.sides', 'answer': 'back_same'}], akte_f['files'][0].get('answers'))
    R.check('Sicherheitsabstand in der Akte (3 mm)', akte_f['files'][0]['pageList'][0].get('safetyMm') == 3.0, akte_f['files'][0]['pageList'])

    # Link mit Frage zur Rückseite (Store-API 0.4)
    r = kernel({'action': 'reject', 'artworkId': arts[g]['id'], 'versionId': None, 'text': 'Bitte Druckdaten senden.'})
    tok_g = r['result']['token']
    st, view = s('GET', f'/ld-proba/artwork-link/{tok_g}')
    R.check('Link-Stand mit Sicherheitsabstand', st == 200 and view['target'].get('safetyMm') == 3.0, view.get('target'))
    st, up = s.upload('flyer-vorne.pdf', pdf(148, 210, bleed=2), {'linkToken': tok_g})
    st, res = s('POST', f'/ld-proba/artwork-link/{tok_g}/attach', {'uploadId': up['id']})
    R.check('attach ohne Antwort auf die Rückseiten-Frage: 422 ANSWER_MISSING', st == 422 and res['errors'][0]['code'] == 'PROBA__ANSWER_MISSING', res)
    st, res = s('POST', f'/ld-proba/artwork-link/{tok_g}/attach', {'uploadId': up['id'], 'answers': [{'key': 'pages.sides', 'answer': 'egal'}]})
    R.check('ungültige Antwort: 422', st == 422 and res['errors'][0]['code'] == 'PROBA__ANSWER_INVALID', res)
    st, res = s('POST', f'/ld-proba/artwork-link/{tok_g}/attach', {'uploadId': up['id'], 'answers': [{'key': 'pages.sides', 'answer': 'back_blank'}]})
    akte_g = kernel({'action': 'artwork', 'artworkId': arts[g]['id']})['result']
    R.check('attach mit Antwort: used, Antwort an der Version', st == 200 and res['state'] == 'used' and akte_g['files'][0]['answers'] == [{'uploadId': up['id'], 'key': 'pages.sides', 'answer': 'back_blank'}], (st, res, akte_g['files'][0].get('answers')))

    # Link mit dreiseitiger Datei und Aufteilung
    r = kernel({'action': 'reject', 'artworkId': arts[h]['id'], 'versionId': None, 'text': 'Bitte Druckdaten senden.'})
    tok_h = r['result']['token']
    st, up = s.upload('drei-motive.pdf', pdf(100, 100, bleed=2, pages=3), {'linkToken': tok_h})
    st, res = s('POST', f'/ld-proba/artwork-link/{tok_h}/attach', {'uploadId': up['id'], 'distribution': [{'page': 1, 'quantity': 2}, {'page': 2, 'quantity': 2}]})
    R.check('Aufteilung ≠ Stückzahl: 422', st == 422 and res['errors'][0]['code'] == 'PROBA__DISTRIBUTION_SUM', res)
    st, res = s('POST', f'/ld-proba/artwork-link/{tok_h}/attach', {'uploadId': up['id'], 'distribution': [{'page': 1, 'quantity': 2}, {'page': 2, 'quantity': 2}, {'page': 3, 'quantity': 1}]})
    akte_h = kernel({'action': 'artwork', 'artworkId': arts[h]['id']})['result']
    R.check('attach mit Aufteilung: used, Aufteilung an der Version', st == 200 and [d['quantity'] for d in akte_h['files'][0]['distribution']] == [2, 2, 1], (st, res, akte_h['files'][0].get('distribution')))
    # 4/4 mit vierseitiger Datei: Seite 1+2 und 3+4 sind je ein Motiv, Aufteilung über die Vorderseiten (0.4.1)
    r = kernel({'action': 'reject', 'artworkId': arts[k]['id'], 'versionId': None, 'text': 'Bitte Druckdaten senden.'})
    tok_k = r['result']['token']
    st, up = s.upload('zwei-motive-vs-rs.pdf', pdf(600, 400, bleed=2, pages=4), {'linkToken': tok_k})
    R.check('4/4, 4 Seiten: Vorschlag nur Vorderseiten 1 und 3 (je 5)', st == 200 and [(x['page'], x['quantity']) for x in up['pages']['suggestion']] == [(1, 5), (3, 5)], up.get('pages'))
    st, res = s('POST', f'/ld-proba/artwork-link/{tok_k}/attach', {'uploadId': up['id'], 'distribution': [{'page': 1, 'quantity': 5}, {'page': 2, 'quantity': 5}]})
    R.check('Aufteilung auf eine Rückseite: 422 DISTRIBUTION_INVALID', st == 422 and res['errors'][0]['code'] == 'PROBA__DISTRIBUTION_INVALID', res)
    st, res = s('POST', f'/ld-proba/artwork-link/{tok_k}/attach', {'uploadId': up['id'], 'distribution': [{'page': 1, 'quantity': 5}, {'page': 3, 'quantity': 5}]})
    R.check('Aufteilung über die Vorderseiten: used', st == 200 and res['state'] == 'used', (st, res))
    R.check('Flow auf proba.artwork.approved ausgelöst', any(t['id'] == tag for t in ord_['data'][0]['tags']), ord_['data'][0]['tags'])
    R.check('Flow auf proba.artwork.status_changed beim Bestellabschluss ausgelöst (erster Status)', any(t['id'] == tag_sc for t in ord_['data'][0]['tags']), ord_['data'][0]['tags'])

    art = arts[c]
    akte = kernel({'action': 'artwork', 'artworkId': art['id']})['result']
    item = next(i for i in akte['checklist'] if not i['done'])
    r = kernel({'action': 'checkItem', 'artworkId': art['id'], 'itemId': item['id'], 'versionId': '0' * 32, 'done': True})
    R.check('Abhaken mit veralteter Version: 409', r.get('code') == 'PROBA__VERSION_OUTDATED', r)
    r = kernel({'action': 'checkItem', 'artworkId': art['id'], 'itemId': item['id'], 'versionId': art['versionId'], 'done': True, 'note': 'passt'})
    R.check('Abhaken (Benutzer ohne Admin-Rechte)', r['ok'] and r['result']['done'] is True, r)
    changes = lambda r: [(ev['previousStatus'], ev['status'], ev['artworkId']) for ev in r['events'] if ev['name'] == 'status_changed']
    r = kernel({'action': 'question', 'artworkId': art['id'], 'versionId': art['versionId'], 'text': 'Logo am Rand gewollt?'})
    R.check('Rückfrage: Ereignis question', r['ok'] and any(ev['name'] == 'question' for ev in r['events']), r)
    R.check('status_changed genau einmal: manual_review → question, actor Benutzer',
            changes(r) == [('manual_review', 'question', art['id'])] and next(ev['actor'] for ev in r['events'] if ev['name'] == 'status_changed') not in (None, 'system'), r['events'])
    r = kernel({'action': 'resume', 'artworkId': art['id'], 'versionId': art['versionId'], 'note': 'telefonisch geklärt'})
    R.check('fortsetzen', r['ok'], r)
    R.check('status_changed genau einmal: question → manual_review', changes(r) == [('question', 'manual_review', art['id'])], r['events'])
    r = kernel({'action': 'note', 'artworkId': art['id'], 'text': 'nur eine Notiz'})
    R.check('Notiz ohne Statuswechsel: kein status_changed', r['ok'] and changes(r) == [], r['events'])
    r = kernel({'action': 'reject', 'artworkId': art['id'], 'versionId': art['versionId'], 'blockKeys': ['bleed.missing'], 'text': 'Bitte 5 mm ergänzen.'})
    R.check('status_changed genau einmal: manual_review → customer_action', changes(r) == [('manual_review', 'customer_action', art['id'])], r['events'])
    rejected = next((ev for ev in r['events'] if ev['name'] == 'rejected'), None)
    R.check('Fehlermeldung: Ereignis mit Link und Kunde als Empfänger', r['ok'] and rejected and rejected['uploadUrl'] and len(rejected['recipients']) == 1, r)
    token = r['result']['token']
    st, view = s('GET', f'/ld-proba/artwork-link/{token}')
    R.check('Link: open mit abgelehnter Datei', st == 200 and view['state'] == 'open' and view['rejectedFile'], view)
    st, page = s('GET', '/ld-proba/artwork-link/' + 'x' * 43)
    R.check('unbekannter Token: 404', st == 404)
    st, up = s.upload('neu-rgb.pdf', pdf(content='1 0 0 rg 0 0 100 100 re f', trim=False, bleed=5), {'linkToken': token})
    st, res = s('POST', f'/ld-proba/artwork-link/{token}/attach', {'uploadId': up['id']})
    R.check('attach ohne Kundenfreigabe: 422', st == 422 and res['errors'][0]['code'] == 'PROBA__APPROVAL_MISSING', res)
    st, res = s('POST', f'/ld-proba/artwork-link/{token}/attach', {'uploadId': up['id'], 'acknowledgements': [{'key': 'color.space'}]})
    R.check('attach mit Freigabe: used', st == 200 and res['state'] == 'used', res)
    st, res = s('POST', f'/ld-proba/artwork-link/{token}/attach', {'uploadId': up['id'], 'acknowledgements': [{'key': 'color.space'}]})
    R.check('zweites attach: 410', st == 410, res)
    art = artworks(o['id'])[c]
    r = kernel({'action': 'staffUpload', 'artworkId': art['id'], 'versionId': art['versionId'], 'fileName': 'korrigiert.pdf', 'data': b64(pdf(bleed=5)), 'reason': 'staff_correction', 'note': 'PitStop: Beschnitt ergänzt'})
    R.check('Mitarbeiter-Version: Ereignis superseded', r['ok'] and any(ev['name'] == 'superseded' and ev['versionNumber'] == 3 for ev in r['events']), r)
    akte = kernel({'action': 'artwork', 'artworkId': art['id']})['result']
    R.check('Versionen: 3 current (staff), 2 superseded (link), 1 rejected (customer)',
            [(f['versionNumber'], f['status'], f['source']) for f in akte['files']] == [(3, 'current', 'staff'), (2, 'superseded', 'link'), (1, 'rejected', 'customer')], akte['files'])
    return o


def test_deep_check(none_art, check_art):
    section('Tiefenprüfung (Stufe 4, Gerüst)')
    r = sh('bash', '-c', 'cd /var/www/html && bin/console proba:deep-check --tools --json')
    tools = json.loads(r.stdout or '{}')
    R.check('Befehl --tools: gs, qpdf, pdfcpu gemeldet', sorted(tools) == ['gs', 'pdfcpu', 'qpdf'], r.stdout + r.stderr)
    rep = kernel({'action': 'fileReport', 'fileId': none_art['versionId']})['result']
    R.check('Kein Datencheck: keine Tiefenprüfung', rep['report'] is None, rep['report'])
    rep = kernel({'action': 'fileReport', 'fileId': check_art['versionId']})['result']
    # Die Warteschlange (Dockware-Cron) kann schon gelaufen sein
    R.check('Mit Datencheck: nach der Bestellung eingeplant', (rep['report'] or {}).get('status') in ('queued', 'done'), rep['report'])
    r = kernel({'action': 'deepCheck', 'fileId': check_art['versionId']})
    report = r.get('result') or {}
    keys = {x['key']: x['status'] for x in report.get('results', [])}
    gs = (tools.get('gs') or {}).get('available') is True
    ink = next((x for x in report.get('results', []) if x['key'] == 'color.total_ink'), {})
    R.check('Prüfung: done, PHP-Regeln geprüft, total_ink ' + ('mit Ghostscript ok (100 % K)' if gs else 'offen (ohne Ghostscript)'),
            report.get('status') == 'done' and keys.get('color.profile') == 'warning' and keys.get('fonts.embedded') == 'ok'
            and keys.get('transparency') == 'ok' and keys.get('spot.unexpected') == 'ok'
            and (ink.get('status') == 'ok' and (ink.get('value') or {}).get('maxPercent') == 100.0 and ink.get('expected') == {'warning': 300, 'error': 340}
                 if gs else ink.get('status') == 'not_checked'), (gs, ink))
    rep = kernel({'action': 'fileReport', 'fileId': check_art['versionId']})['result']
    items = rep['items']
    R.check('Checkliste: neue Punkte mit Herkunft deep_check, ok abgehakt',
            items.get('color.profile', {}).get('origin') == 'deep_check' and items.get('fonts.embedded', {}).get('done') is True
            and items.get('color.total_ink', {}).get('done') is gs and items.get('format.size', {}).get('origin') == 'quick_check', items)
    if gs:
        # Gesamtfarbauftrag (PRUEFREGELN 3.1): Registrierschwarz 400 % Fehler, Tiefschwarz 240 % ok, Profilgrenze 230 % Hinweis
        cases = (('Registrierschwarz 100/100/100/100', '1 1 1 1 k 0 0 100 100 re f', {}, 'error', 400.0),
                 ('Tiefschwarz 60/40/40/100', '0.6 0.4 0.4 1 k 0 0 100 100 re f', {}, 'ok', 240.0),
                 ('Tiefschwarz mit Profilgrenze 230/260 %', '0.6 0.4 0.4 1 k 0 0 100 100 re f', {'color.total_ink': {'threshold': 230, 'errorThreshold': 260}}, 'warning', 240.0))
        for name, content, rules, status, percent in cases:
            res = kernel({'action': 'inkCheck', 'data': b64(pdf(210, 297, content=content)), 'rules': rules})
            got = next((x for x in (res.get('result') or {}).get('results', []) if x['key'] == 'color.total_ink'), {})
            R.check(f'Farbauftrag {name}: {status} ({percent:g} %)', got.get('status') == status and abs(((got.get('value') or {}).get('maxPercent') or 0) - percent) <= 1.0
                    and (status == 'ok' or (got.get('value') or {}).get('pages') == [1]), got)
    else:
        print('  (Ghostscript nicht im Container – Farbauftrag nur ohne Werkzeug geprüft)')
    kernel({'action': 'deepCheck', 'fileId': check_art['versionId']})
    again = kernel({'action': 'fileReport', 'fileId': check_art['versionId']})['result']['items']
    R.check('zweiter Lauf legt keine Punkte doppelt an', len(again) == len(items), (len(again), len(items)))
    akte = kernel({'action': 'artwork', 'artworkId': check_art['id']})['result']
    labels = {i['ruleKey']: i.get('label') for i in akte['checklist']}
    # Sprache des Admin-Benutzers (de-DE oder en-GB)
    R.check('Akte: Punkte der Tiefenprüfung mit Namen',
            labels.get('fonts.embedded') in ('Schriften eingebettet', 'Fonts embedded') and labels.get('spot.unexpected') in ('Unerwartete Volltonfarben', 'Unexpected spot colours')
            and labels.get('transparency') in ('Transparenzen', 'Transparency'), labels)
    R.check('Status der Position bleibt manual_review', akte['status'] == 'manual_review', akte['status'])
    # Admin-API 0.8: Prüfbericht in der Akte (files[].deepCheck), Werkzeuge ohne Serverpfade
    dc = next((f.get('deepCheck') for f in akte['files'] if f['id'] == check_art['versionId']), None)
    R.check('Akte: deepCheck done mit Ergebnissen, Werkzeugen (gs, qpdf, pdfcpu) und Dauer, ohne Pfade',
            isinstance(dc, dict) and dc['status'] == 'done' and dc.get('summary') in ('warning', 'not_checked', 'error', 'ok')
            and {x['key'] for x in dc.get('results', [])} >= {'color.profile', 'fonts.embedded', 'color.total_ink'}
            and sorted(dc.get('tools', {})) == ['gs', 'pdfcpu', 'qpdf'] and all(set(t) == {'available', 'version'} for t in dc['tools'].values())
            and isinstance(dc.get('durationMs'), int), dc)
    none_akte = kernel({'action': 'artwork', 'artworkId': none_art['id']})['result']
    R.check('Akte ohne Datencheck: deepCheck null', all(f.get('deepCheck', 'fehlt') is None for f in none_akte['files']), [f.get('deepCheck', 'fehlt') for f in none_akte['files']])
    valid = schema_validator()
    if valid:
        R.check('Schema Akte mit deepCheck', not valid(akte, 'admin-artwork.schema.json'), valid(akte, 'admin-artwork.schema.json'))


def test_query(o):
    section('Akte, Listen, Zähler (Vertrag admin-api)')
    valid = schema_validator()
    counts = kernel({'action': 'counts'})['result']
    lists = {area: kernel({'action': 'list', 'area': area, 'request': {'limit': 100}})['result'] for area in ('eingang', 'pruefung', 'ausgang', 'freigabe')}
    R.check('Zähler passen zu den Listen', all(counts['areas'][a]['total'] == lists[a]['total'] for a in lists), (counts, {a: lists[a]['total'] for a in lists}))
    archiv = kernel({'action': 'list', 'area': 'archiv', 'request': {'term': o['orderNumber']}})['result']
    R.check('Archiv: Suche nach Bestellnummer findet 9 Positionen', archiv['total'] == 9, archiv['total'])
    one = next(i for i in archiv['items'] if i['status'] == 'manual_review')
    akte = kernel({'action': 'artwork', 'artworkId': one['artworkId']})['result']
    viewer = kernel({'action': 'artwork', 'artworkId': one['artworkId'], 'asViewer': True})['result']
    R.check('erlaubte Aktionen: ohne Bearbeitungsrecht keine', viewer['allowedActions'] == [] and 'reject' in akte['allowedActions'], (viewer['allowedActions'], akte['allowedActions']))
    blocks = kernel({'action': 'messageBlocks'})['result']['blocks']
    R.check('7 Textbausteine', len(blocks) == 7, len(blocks))
    if valid:
        R.check('Schema counts', not valid(counts, 'admin-queue.schema.json#/$defs/counts'), valid(counts, 'admin-queue.schema.json#/$defs/counts'))
        for area, data in {**lists, 'archiv': archiv}.items():
            R.check('Schema list ' + area, not valid(data, 'admin-queue.schema.json#/$defs/listResponse'), valid(data, 'admin-queue.schema.json#/$defs/listResponse'))
        R.check('Schema Akte', not valid(akte, 'admin-artwork.schema.json'), valid(akte, 'admin-artwork.schema.json'))
    else:
        print('  (jsonschema nicht installiert – Schema-Prüfung übersprungen)')


def test_reminders():
    section('Erinnerungen (Werktage, Feiertage, nach drei an den Kundenservice)')
    s = Store(KEY)
    CUSTOMERS.append(s.guest(ADMIN))
    a = s.mensura(ALU, 1000, 700, per=5)
    b = s.mensura(ALU, 1000, 700, per=5)
    s('PATCH', f'/ld-proba/cart/line-item/{a}/artwork', {'delivery': 'later'})
    s('PATCH', f'/ld-proba/cart/line-item/{b}/artwork', {'delivery': 'external', 'external': {'channel': 'mail'}})
    o = order(s)
    if not o:
        return
    mine = lambda r: [ev for ev in r['events'] if ev['orderId'] == o['id']]
    # Tage in der Zukunft relativ zur Bestellung: nächster Montag als „Tag 1“
    import datetime
    today = datetime.date.today()
    monday = today + datetime.timedelta(days=(7 - today.weekday()) % 7 or 7)
    day = lambda n, h=9: (monday + datetime.timedelta(days=n)).strftime('%Y-%m-%d') + f' {h:02d}:00'
    holiday = (monday + datetime.timedelta(days=2))
    kernel({'action': 'setConfig', 'key': 'LdProba.config.holidays', 'value': holiday.strftime('%d.%m.%Y') + ' Testfeiertag'})
    r = kernel({'action': 'reminderRun', 'at': day(0, 7)})
    R.check('vor 8 Uhr: keine', r['result']['skipped'] is not None and mine(r) == [], r['result'])
    r = kernel({'action': 'reminderRun', 'at': day(0)})
    R.check('Tag 1: beide erinnert', sorted(ev['reminderNumber'] for ev in mine(r) if ev['name'] == 'reminded') == [1, 1], mine(r))
    first = next(ev for ev in mine(r) if ev['name'] == 'reminded' and ev['status'] == 'missing')
    r = kernel({'action': 'reminderRun', 'at': day(0, 15)})
    R.check('Tag 1 nochmal: nicht zweimal am Tag', mine(r) == [], mine(r))
    r = kernel({'action': 'reminderRun', 'at': day(1)})
    R.check('Tag 2: zweite', sorted(ev['reminderNumber'] for ev in mine(r) if ev['name'] == 'reminded') == [2, 2], mine(r))
    r = kernel({'action': 'reminderRun', 'at': day(2)})
    R.check('Feiertag aus der Einstellung: übersprungen', r['result']['skipped'] == 'Feiertag' and mine(r) == [], r['result'])
    r = kernel({'action': 'reminderRun', 'at': day(5)})
    R.check('Samstag: übersprungen', r['result']['skipped'] == 'Wochenende', r['result'])
    r = kernel({'action': 'reminderRun', 'at': day(3)})
    R.check('Tag 3: dritte und reminders_exhausted', sum(1 for ev in mine(r) if ev['name'] == 'reminders_exhausted') == 2, mine(r))
    r = kernel({'action': 'reminderRun', 'at': day(4)})
    R.check('danach keine mehr', mine(r) == [], mine(r))
    arts = artworks(o['id'])
    cs = {i['artworkId']: i for i in kernel({'action': 'list', 'area': 'eingang', 'request': {'limit': 100, 'filter': {'urgency': ['customer_service']}}})['result']['items']}
    if ordo_tasks():
        counts = kernel({'action': 'counts'})['result']
        R.check('mit Ordo (Q47): kein Kundenservice-Fall in Proba, Zähler fehlende Daten 0, handledByOrdo',
                not any(arts[x]['id'] in cs for x in (a, b)) and counts['customerService']['missingData'] == 0
                and counts['customerService']['handledByOrdo'] is True, (list(cs)[:5], counts.get('customerService')))
    else:
        R.check('Kundenservice: fehlende Daten nach drei Erinnerungen, „Kunden kontaktieren (Druckdaten)“',
            all(cs.get(arts[x]['id'], {}).get('customerService', {}).get('reason') == 'reminders_exhausted'
                and cs[arts[x]['id']]['nextAction'] in ('Kunden kontaktieren (Druckdaten)', 'Contact customer (print files)') for x in (a, b)), list(cs)[:5])
        counts = kernel({'action': 'counts'})['result']
        R.check('Zähler Kundenservice: fehlende Daten, Ampel rot', counts['customerService']['missingData'] >= 2 and counts['customerService']['light'] == 'red'
            and counts['areas']['eingang']['customerService'] >= 2, counts.get('customerService'))
    kernel({'action': 'reminderRestart', 'artworkId': arts[a]['id']})
    cs = {i['artworkId']: i for i in kernel({'action': 'list', 'area': 'eingang', 'request': {'limit': 100}})['result']['items']}
    if not ordo_tasks():
        R.check('nach Neustart kein Fall mehr', cs[arts[a]['id']]['customerService'] is None and cs[arts[b]['id']]['customerService'] is not None,
            (cs[arts[a]['id']]['customerService'], cs[arts[b]['id']]['customerService']))
    r = kernel({'action': 'reminderRun', 'at': day(7)})
    R.check('Neustart: nur die neu gestartete Position', [(ev['status'], ev['reminderNumber']) for ev in mine(r) if ev['name'] == 'reminded'] == [('missing', 1)], mine(r))
    token = first['uploadUrl'].rsplit('/', 1)[1]
    st, view = s('GET', f'/ld-proba/artwork-link/{token}')
    R.check('Link aus der Erinnerung: open, ohne abgelehnte Datei', st == 200 and view['state'] == 'open' and view['rejectedFile'] is None, view)
    st, up = s.upload('nachgereicht.pdf', pdf(bleed=5), {'linkToken': token})
    st, res = s('POST', f'/ld-proba/artwork-link/{token}/attach', {'uploadId': up['id']})
    R.check('Daten über den Erinnerungslink: eingegangen', st == 200 and artworks(o['id'])[a]['status'] == 'manual_review', (st, res))
    kernel({'action': 'setConfig', 'key': 'LdProba.config.holidays', 'value': ''})


def test_approval():
    section('Druckfreigabe des Korrekturabzugs (Store-API 0.5.1)')
    valid = schema_validator()
    s = Store(KEY)
    CUSTOMERS.append(s.guest(ADMIN))
    items = [s.mensura(FOLIE, 1000, 1000, per=1, datencheck='check') for _ in range(4)]
    for li in items:
        st, up = s.upload('datei.pdf', pdf(1000, 1000, bleed=2), {'lineItemId': li})
        s('PATCH', f'/ld-proba/cart/line-item/{li}/artwork', {'uploadIds': [up['id']], 'acknowledgements': [{'uploadId': up['id'], 'key': x['key']} for x in up['quickCheck']['results'] if x.get('customerApproval')]})
    o = order(s)
    if not o:
        return
    arts = artworks(o['id'])
    p1, p2, p3, p4 = (arts[li] for li in items)
    token_of = lambda r: next((ev['approvalUrl'] for ev in r['events'] if ev['name'] == 'approval_requested' and ev['approvalUrl']), '/' + 'x' * 43).rsplit('/', 1)[1]
    changes = lambda r: [(ev['previousStatus'], ev['status']) for ev in r['events'] if ev['name'] == 'status_changed']

    # 1. senden, ansehen, freigeben
    r = kernel({'action': 'approvalRequest', 'artworkId': p1['id'], 'versionId': '0' * 32, 'text': 'x'})
    R.check('senden mit veralteter Version: 409', r.get('code') == 'PROBA__VERSION_OUTDATED', r)
    r = kernel({'action': 'approvalRequest', 'artworkId': p1['id'], 'versionId': p1['versionId'], 'text': 'Bitte prüfen Sie den Abzug.'})
    R.check('senden: Ereignis approval_requested mit Link, status_changed → awaiting_approval',
            r['ok'] and '/ld-proba/freigabe/' in (r['result']['approvalUrl'] or '') and changes(r) == [('manual_review', 'awaiting_approval')], r)
    t1 = token_of(r)
    st, view = s('GET', f'/ld-proba/approval/{t1}')
    R.check('Freigabe-Stand: open, canDecide, Begleittext, Vorschau im Browser',
            st == 200 and view['state'] == 'open' and view['canDecide'] and view['message']['text'] == 'Bitte prüfen Sie den Abzug.'
            and view['proof']['preview'] == {'server': False, 'browser': True, 'fileUrl': f'/store-api/ld-proba/approval/{t1}/file'}, view)
    first = sh('mysql', '-uroot', '-proot', 'shopware', '-N', '-e', "SELECT TRIM(first_name) FROM user WHERE username = 'admin'").stdout.strip() or None
    R.check('Begleittext mit Vorname des Mitarbeiters (nicht Benutzername), Name aus der Bestellung (0.5.2)',
            view['message']['author'] == first and view.get('customerName') == 'Proba Shoptest', (view['message'], view.get('customerName'), first))
    if valid:
        R.check('Schema approval (open)', not valid(view, 'approval.schema.json'), valid(view, 'approval.schema.json'))
    st, _ = s('GET', '/ld-proba/approval/' + 'x' * 43)
    R.check('unbekannter Token: 404', st == 404)
    st, raw = s('GET', f'/ld-proba/approval/{t1}/file')
    R.check('Datei des Korrekturabzugs: PDF', st == 200 and isinstance(raw, bytes) and raw.startswith(b'%PDF'), st)
    st, res = s('GET', f'/ld-proba/approval/{t1}/preview/1')
    R.check('Vorschaubild vom Server: 404 NO_PREVIEW', st == 404 and res['errors'][0]['code'] == 'PROBA__NO_PREVIEW', res)
    st, page, hdr = storefront(f'/ld-proba/freigabe/{t1}')
    R.check('Seite /ld-proba/freigabe/{token}: 200, noindex', st == 200 and 'noindex' in (hdr.get('X-Robots-Tag') or ''), (st, dict(hdr or {})))
    base = {'versionId': p1['versionId']}
    st, res = s('POST', f'/ld-proba/approval/{t1}/decide', {**base, 'decision': 'approve', 'approvalTextHash': 'f' * 64})
    R.check('Wortlaut geändert: 409 TEXT_CHANGED', st == 409 and res['errors'][0]['code'] == 'PROBA__APPROVAL_TEXT_CHANGED', res)
    st, res = s('POST', f'/ld-proba/approval/{t1}/decide', {'versionId': '0' * 32, 'decision': 'approve', 'approvalTextHash': view['approvalText']['hash']})
    R.check('falsche Version: 409 SUPERSEDED mit meta.approval', st == 409 and res['errors'][0]['code'] == 'PROBA__APPROVAL_SUPERSEDED' and 'approval' in res['errors'][0].get('meta', {}), res)
    st, res = s('POST', f'/ld-proba/approval/{t1}/decide', {**base, 'decision': 'approve', 'approvalTextHash': view['approvalText']['hash'], 'acknowledgements': [], 'name': 'Anna Beispiel'})
    R.check('freigeben: state approved, Entscheidung mit Name', st == 200 and res['state'] == 'approved' and res['decision']['name'] == 'Anna Beispiel' and not res['canDecide'], res)
    if valid and st == 200:
        R.check('Schema approval (approved)', not valid(res, 'approval.schema.json'), valid(res, 'approval.schema.json'))
    R.check('Position approved', artworks(o['id'])[items[0]]['status'] == 'approved')
    st, res = s('POST', f'/ld-proba/approval/{t1}/decide', {**base, 'decision': 'approve', 'approvalTextHash': view['approvalText']['hash']})
    R.check('zweite Entscheidung: 410 DECIDED', st == 410 and res['errors'][0]['code'] == 'PROBA__APPROVAL_DECIDED', res)

    # 2. neuer Abzug überholt den alten, Ändern nur mit Kommentar
    r = kernel({'action': 'approvalRequest', 'artworkId': p2['id'], 'versionId': p2['versionId']})
    old = token_of(r)
    r = kernel({'action': 'approvalRequest', 'artworkId': p2['id'], 'versionId': p2['versionId'], 'text': 'Neuer Abzug'})
    t2 = token_of(r)
    R.check('zweiter Abzug: kein zweiter Statuswechsel', changes(r) == [], r['events'])
    st, view = s('GET', f'/ld-proba/approval/{old}')
    R.check('älterer Link: superseded', st == 200 and view['state'] == 'superseded' and not view['canDecide'], view.get('state'))
    st, res = s('POST', f'/ld-proba/approval/{t2}/decide', {'versionId': p2['versionId'], 'decision': 'reject', 'comment': ' '})
    R.check('Ändern ohne Kommentar und Datei: 422 COMMENT_REQUIRED', st == 422 and res['errors'][0]['code'] == 'PROBA__COMMENT_REQUIRED', res)
    st, res = s('POST', f'/ld-proba/approval/{t2}/decide', {'versionId': p2['versionId'], 'decision': 'reject', 'comment': 'Bitte das Logo größer.'})
    R.check('Ändern mit Kommentar: rejected, ohne neue Version', st == 200 and res['state'] == 'rejected' and res['decision']['comment'] == 'Bitte das Logo größer.' and res['decision']['newVersion'] is False, res)
    akte = kernel({'action': 'artwork', 'artworkId': p2['id']})['result']
    R.check('zurück im Arbeitsplatz (manual_review), Kommentar als Antwort', akte['status'] == 'manual_review'
            and any(m.get('kind') == 'answer' and m.get('text') == 'Bitte das Logo größer.' for m in akte.get('messages', [])), (akte['status'], akte.get('messages')))

    # 3. Hinweis mit Kundenfreigabe: RGB-Datei vom Mitarbeiter, Kunde muss beim Freigeben bestätigen
    r = kernel({'action': 'staffUpload', 'artworkId': p3['id'], 'versionId': p3['versionId'], 'fileName': 'rgb.pdf', 'data': b64(pdf(1000, 1000, bleed=2, content='1 0 0 rg 0 0 100 100 re f')), 'reason': 'staff_correction'})
    v3 = r['result']
    r = kernel({'action': 'approvalRequest', 'artworkId': p3['id'], 'versionId': v3})
    t3 = token_of(r)
    st, view = s('GET', f'/ld-proba/approval/{t3}')
    R.check('Hinweis zum Farbraum zu bestätigen', st == 200 and [a['key'] for a in view['acknowledgements']] == ['color.space'], view.get('acknowledgements'))
    st, res = s('POST', f'/ld-proba/approval/{t3}/decide', {'versionId': v3, 'decision': 'approve', 'approvalTextHash': view['approvalText']['hash']})
    R.check('freigeben ohne Bestätigung: 422 APPROVAL_MISSING', st == 422 and res['errors'][0]['code'] == 'PROBA__APPROVAL_MISSING', res)
    st, res = s('POST', f'/ld-proba/approval/{t3}/decide', {'versionId': v3, 'decision': 'approve', 'approvalTextHash': view['approvalText']['hash'], 'acknowledgements': [{'key': 'color.space'}]})
    R.check('freigeben mit Bestätigung: approved', st == 200 and res['state'] == 'approved', res)
    akte = kernel({'action': 'artwork', 'artworkId': p3['id']})['result']
    R.check('Kundenfreigabe an der Version (Quelle link)', any(a.get('ruleKey') == 'color.space' and a.get('source') == 'link' for a in akte.get('acknowledgements', []) + [x for f in akte.get('files', []) for x in f.get('acknowledgements', [])]), akte.get('acknowledgements'))

    # 4. Ändern mit neuen Daten (Upload mit Target approvalToken)
    r = kernel({'action': 'approvalRequest', 'artworkId': p4['id'], 'versionId': p4['versionId']})
    t4 = token_of(r)
    st, up = s.upload('neu.pdf', pdf(1000, 1000, bleed=2), {'approvalToken': t4})
    R.check('Upload mit approvalToken: Sollwerte der Position', st == 200 and up['quickCheck']['status'] in ('ok', 'warning'), up.get('quickCheck'))
    st, res = s('POST', f'/ld-proba/approval/{t4}/decide', {'versionId': p4['versionId'], 'decision': 'reject', 'uploadId': up['id']})
    R.check('Ändern mit neuen Daten: rejected, newVersion', st == 200 and res['state'] == 'rejected' and res['decision']['newVersion'] is True, res)
    akte = kernel({'action': 'artwork', 'artworkId': p4['id']})['result']
    R.check('neue Version 2 (link), Status nach Einordnung manual_review', [(f['versionNumber'], f['source']) for f in akte['files']][0] == (2, 'link') and akte['status'] == 'manual_review', (akte['status'], akte['files']))

    # 5. abgelaufen
    r = kernel({'action': 'approvalRequest', 'artworkId': p2['id'], 'versionId': p2['versionId']})
    t5 = token_of(r)
    import hashlib as _h
    sh('mysql', '-uroot', '-proot', 'shopware', '-e', f"UPDATE ld_proba_approval SET expires_at = NOW() - INTERVAL 1 DAY WHERE token_hash = '{_h.sha256(t5.encode()).hexdigest()}'")
    st, view = s('GET', f'/ld-proba/approval/{t5}')
    R.check('abgelaufen: state expired, Kontaktadresse', st == 200 and view['state'] == 'expired' and view['contactEmail'], view.get('state'))
    st, res = s('POST', f'/ld-proba/approval/{t5}/decide', {'versionId': p2['versionId'], 'decision': 'reject', 'comment': 'x'})
    R.check('Entscheidung nach Ablauf: 410 EXPIRED', st == 410 and res['errors'][0]['code'] == 'PROBA__APPROVAL_EXPIRED', res)


def test_approval_reminders():
    section('Erinnerung an offene Druckfreigaben (Q24)')
    import datetime
    s = Store(KEY)
    CUSTOMERS.append(s.guest(ADMIN))
    items = [s.mensura(FOLIE, 1000, 1000, per=1, datencheck='check') for _ in range(2)]
    for li in items:
        st, up = s.upload('datei.pdf', pdf(1000, 1000, bleed=2), {'lineItemId': li})
        s('PATCH', f'/ld-proba/cart/line-item/{li}/artwork', {'uploadIds': [up['id']], 'acknowledgements': [{'uploadId': up['id'], 'key': x['key']} for x in up['quickCheck']['results'] if x.get('customerApproval')]})
    o = order(s)
    if not o:
        return
    arts = artworks(o['id'])
    p1, p2 = arts[items[0]], arts[items[1]]
    links = {}
    for p in (p1, p2):
        r = kernel({'action': 'approvalRequest', 'artworkId': p['id'], 'versionId': p['versionId']})
        links[p['id']] = next(ev['approvalUrl'] for ev in r['events'] if ev['name'] == 'approval_requested')
    # Gültigkeit fest auf 30 Tage: sonst läuft der Link (Vorgabe 14 Tage) je nach Wochentag und Uhrzeit des Laufs
    # schon vor dem Neustart-Lauf (Tag 7 = bis zu heute + 14) ab, und der Test schlägt nur nachts/montags fehl.
    sh('mysql', '-uroot', '-proot', 'shopware', '-e', "UPDATE ld_proba_approval SET expires_at = NOW() + INTERVAL 30 DAY WHERE artwork_id IN (UNHEX('" + p1['id'] + "'), UNHEX('" + p2['id'] + "')) AND result IS NULL")
    mine = lambda r: [ev for ev in r['events'] if ev['orderId'] == o['id'] and ev['name'].startswith('approval_')]
    today = datetime.date.today()
    monday = today + datetime.timedelta(days=(7 - today.weekday()) % 7 or 7)
    day = lambda n, h=9: (monday + datetime.timedelta(days=n)).strftime('%Y-%m-%d') + f' {h:02d}:00'

    r = kernel({'action': 'approvalReminderRun', 'at': day(0, 7)})
    R.check('vor 8 Uhr: keine', r['result']['skipped'] is not None and mine(r) == [], r['result'])
    r = kernel({'action': 'approvalReminderRun', 'at': day(0)})
    rem = [ev for ev in mine(r) if ev['name'] == 'approval_reminded']
    R.check('Tag 1: beide erinnert (Nr. 1), mit demselben Link', sorted(ev['reminderNumber'] for ev in rem) == [1, 1]
            and {ev['artworkId']: ev['approvalUrl'] for ev in rem} == links, (rem, links))
    r = kernel({'action': 'approvalReminderRun', 'at': day(0, 15)})
    R.check('Tag 1 nochmal: nicht zweimal am Tag', mine(r) == [], mine(r))
    r = kernel({'action': 'approvalReminderRun', 'at': day(5)})
    R.check('Samstag: übersprungen', r['result']['skipped'] == 'Wochenende' and mine(r) == [], r['result'])
    r = kernel({'action': 'approvalReminderRun', 'at': day(1)})
    R.check('Tag 2: zweite', sorted(ev['reminderNumber'] for ev in mine(r) if ev['name'] == 'approval_reminded') == [2, 2], mine(r))
    r = kernel({'action': 'approvalReminderRun', 'at': day(2)})
    R.check('Tag 3: dritte und approval_reminders_exhausted', sum(1 for ev in mine(r) if ev['name'] == 'approval_reminders_exhausted') == 2, mine(r))
    r = kernel({'action': 'approvalReminderRun', 'at': day(3)})
    R.check('danach keine mehr', mine(r) == [], mine(r))
    akte = kernel({'action': 'artwork', 'artworkId': p1['id']})['result']
    ap = akte.get('approval') or {}
    R.check('Akte approval: open, 3 Erinnerungen, an den Kundenservice; Neustart erlaubt',
            ap.get('state') == 'open' and ap.get('reminderCount') == 3 and ap.get('remindersStoppedAt') and 'approval_reminders_restart' in akte['allowedActions'], (ap, akte['allowedActions']))
    cs = {i['artworkId']: i for i in kernel({'action': 'list', 'area': 'ausgang', 'request': {'limit': 100}})['result']['items']}
    if ordo_tasks():
        R.check('mit Ordo (Q47): Druckfreigabe nach drei Erinnerungen kein Proba-Fall, nicht ganz oben als customer_service',
                all(cs.get(p['id'], {}).get('customerService') is None and cs.get(p['id'], {}).get('urgency') != 'customer_service' for p in (p1, p2)),
                [(i['artworkId'], i['urgency']) for i in cs.values()][:5])
    else:
        R.check('Kundenservice: Druckfreigabe nach drei Erinnerungen ganz oben, „Kunden kontaktieren (Druckfreigabe)“',
            all(cs.get(p['id'], {}).get('customerService', {}) and cs[p['id']]['customerService']['reason'] == 'approval_reminders_exhausted'
                and cs[p['id']]['nextAction'] in ('Kunden kontaktieren (Druckfreigabe)', 'Contact customer (approval)') for p in (p1, p2))
            and list(cs.values())[0]['urgency'] == 'customer_service', [(i['artworkId'], i['urgency']) for i in cs.values()][:5])
    kernel({'action': 'approvalReminderRestart', 'artworkId': p1['id']})
    r = kernel({'action': 'approvalReminderRun', 'at': day(7)})
    R.check('Neustart: nur die neu gestartete Position, Nr. 1', [(ev['artworkId'], ev['reminderNumber']) for ev in mine(r) if ev['name'] == 'approval_reminded'] == [(p1['id'], 1)], mine(r))
    cs = {i['artworkId']: i for i in kernel({'action': 'list', 'area': 'ausgang', 'request': {'limit': 100}})['result']['items']}
    if not ordo_tasks():
        R.check('nach Neustart kein Fall mehr, die andere Position bleibt', cs[p1['id']]['customerService'] is None and cs[p2['id']]['customerService'] is not None,
            (cs[p1['id']]['customerService'], cs[p2['id']]['customerService']))

    later = (today + datetime.timedelta(days=40)).strftime('%Y-%m-%d') + ' 10:00'
    r = kernel({'action': 'approvalReminderRun', 'at': later})
    R.check('Link abgelaufen: approval_expired für beide, einmalig', sorted(ev['artworkId'] for ev in mine(r) if ev['name'] == 'approval_expired') == sorted([p1['id'], p2['id']])
            and not any(ev['name'] == 'approval_reminded' for ev in mine(r)), mine(r))
    r = kernel({'action': 'approvalReminderRun', 'at': later})
    R.check('zweiter Lauf: kein zweites approval_expired', mine(r) == [], mine(r))
    st = artworks(o['id'])[items[0]]['status']
    R.check('Status bleibt awaiting_approval', st == 'awaiting_approval', st)
    sh('mysql', '-uroot', '-proot', 'shopware', '-e', "UPDATE ld_proba_approval SET expires_at = NOW() - INTERVAL 1 DAY WHERE artwork_id IN (UNHEX('" + p1['id'] + "'), UNHEX('" + p2['id'] + "'))")
    lst = kernel({'action': 'list', 'area': 'ausgang', 'request': {'limit': 100, 'filter': {'urgency': ['customer_service']}}})['result']
    item = next((i for i in lst['items'] if i['artworkId'] == p1['id']), None)
    R.check('Kundenservice: abgelaufen ganz oben mit „Neuen Freigabe-Link senden“',
            item and item['urgency'] == 'customer_service' and item['customerService']['reason'] == 'approval_expired'
            and item['nextAction'] in ('Neuen Freigabe-Link senden', 'Send new approval link'), item)
    counts = kernel({'action': 'counts'})['result']
    R.check('Zähler Kundenservice: abgelaufen gezählt, Ampel rot', counts['customerService']['approvalExpired'] >= 2 and counts['customerService']['light'] == 'red'
            and counts['areas']['ausgang']['customerService'] >= 2, counts.get('customerService'))
    r = kernel({'action': 'approvalRequest', 'artworkId': p1['id'], 'versionId': p1['versionId']})
    akte = kernel({'action': 'artwork', 'artworkId': p1['id']})['result']
    R.check('neu senden: neuer Abzug offen, Zählung neu', r['ok'] and akte['approval']['state'] == 'open' and akte['approval']['reminderCount'] == 0, akte.get('approval'))
    lst = kernel({'action': 'list', 'area': 'ausgang', 'request': {'limit': 100}})['result']
    item = next((i for i in lst['items'] if i['artworkId'] == p1['id']), None)
    R.check('neuer Link: kein Kundenservice-Fall mehr', item and item['urgency'] != 'customer_service' and item['customerService'] is None, item)


SM_IDS = ['5052' + 'f' * 28, '5052' + 'e' * 28]   # Test-Zeilen in ld_supplier_material
TEST_SUPPLIER = '5052' + 'd' * 28                  # eigener Test-Lieferant ohne Schnittstelle, nie ein echter
INTERN_ID = 'FB8D3CD2C98A7E4DBDBD07537038621A'


def supplier_setup():
    """Material „Folie“: INTERN als Standard (nur wenn das Material sonst keine Lieferanten hat) und der
    Test-Lieferant PROBA-SHOPTEST ohne Schnittstelle zur Wahl – so geht nie etwas an einen echten Lieferanten.
    Aufräumen entfernt genau diese Zeilen, auch bei Abbruch."""
    mysql = lambda q: sh('mysql', '-uroot', '-proot', 'shopware', '-N', '-e', q)
    mysql(f"INSERT IGNORE INTO ld_supplier (id, supplier_number, name, active, internal, created_at) VALUES "
          f"(UNHEX('{TEST_SUPPLIER}'), 'PROBA-SHOPTEST', 'Proba Shoptest Lieferant (ohne Schnittstelle)', 1, 0, NOW(3))")
    ids = ', '.join(f"UNHEX('{i}')" for i in SM_IDS)
    others = mysql(f"SELECT COUNT(*) FROM ld_supplier_material WHERE material_id = UNHEX('{FOLIE['materialId']}') AND id NOT IN ({ids})").stdout.strip()
    rows = ([(SM_IDS[0], INTERN_ID, 1, 0)] if others == '0' else []) + [(SM_IDS[1], TEST_SUPPLIER, 0, 1)]
    mysql('INSERT IGNORE INTO ld_supplier_material (id, supplier_id, material_id, is_default, priority, active, created_at) VALUES '
          + ', '.join(f"(UNHEX('{i}'), UNHEX('{sup}'), UNHEX('{FOLIE['materialId']}'), {d}, {p}, 1, NOW(3))" for i, sup, d, p in rows))
    if others != '0':
        print('  (Material „Folie“ hat schon Lieferanten im LieferLotse – Test nimmt trotzdem nur PROBA-SHOPTEST)')
    return TEST_SUPPLIER.lower()


def supplier_cleanup():
    sh('mysql', '-uroot', '-proot', 'shopware', '-e', 'DELETE FROM ld_supplier_material WHERE id IN (' + ', '.join(f"UNHEX('{i}')" for i in SM_IDS) + ')'
       f"; DELETE FROM ld_supplier WHERE id = UNHEX('{TEST_SUPPLIER}')")


def pdf_text(data):
    """Sichtbarer Text eines PDF (smalot/pdfparser aus dem Shop)."""
    subprocess.run(['docker', 'exec', '-i', CONTAINER, 'sh', '-c', 'cat > /tmp/proba-shoptest.pdf'], input=data, check=True)
    r = sh('php', '-r', "require '/var/www/html/vendor/autoload.php'; echo (new \\Smalot\\PdfParser\\Parser())->parseFile('/tmp/proba-shoptest.pdf')->getText();")
    sh('rm', '-f', '/tmp/proba-shoptest.pdf')
    return r.stdout


def test_handover():
    section('Übergabe an Produktion und Lieferanten (uebergabe.md 1.4)')
    valid = schema_validator()
    test_supplier = supplier_setup()
    s = Store(KEY)
    CUSTOMERS.append(s.guest(ADMIN))
    a = s.mensura(FOLIE, 1000, 1000, per=2, datencheck='check')   # intern (Wahl des Mitarbeiters ohne Ordo)
    b = s.mensura(FOLIE, 1000, 1000, per=2, datencheck='check')   # Ziel wie es kommt (Standard des Materials)
    c = s.mensura(FOLIE, 1000, 1000, per=2, datencheck='check')   # offener Fehler in der Checkliste
    for li, data in ((a, pdf(1000, 1000, bleed=2)), (b, pdf(1000, 1000, bleed=2)), (c, pdf(1000, 1000, trim=False))):
        st, up = s.upload('datei.pdf', data, {'lineItemId': li})
        s('PATCH', f'/ld-proba/cart/line-item/{li}/artwork', {'uploadIds': [up['id']], 'acknowledgements': [{'uploadId': up['id'], 'key': x['key']} for x in up['quickCheck']['results'] if x.get('customerApproval')]})
    o = order(s)
    if not o:
        return
    arts = artworks(o['id'])
    pa, pb, pc = arts[a], arts[b], arts[c]
    names = lambda r, n: [ev for ev in r['events'] if ev['name'] == n]

    # Freigeben (Mitarbeiter, ld_proba.editor)
    r = kernel({'action': 'release', 'artworkId': pa['id'], 'versionId': pa['versionId']})
    R.check('übergeben vor der Freigabe: 409 STATUS_NOT_ALLOWED', r.get('code') == 'PROBA__STATUS_NOT_ALLOWED', r)
    r = kernel({'action': 'approve', 'artworkId': pc['id'], 'versionId': pc['versionId']})
    R.check('freigeben mit offenem Fehler: 409 CHECKLIST_OPEN mit Punkten', r.get('code') == 'PROBA__CHECKLIST_OPEN', r)
    akte = kernel({'action': 'artwork', 'artworkId': pc['id']})['result']
    for item in [i for i in akte['checklist'] if i['result'] == 'error' and not i['done']]:
        kernel({'action': 'checkItem', 'artworkId': pc['id'], 'itemId': item['id'], 'versionId': pc['versionId'], 'done': True, 'note': 'Beschnitt ergänzen wir'})
    r = kernel({'action': 'approve', 'artworkId': pc['id'], 'versionId': pc['versionId'], 'note': 'geklärt'})
    R.check('nach dem Abhaken: freigegeben, approved (automatic false)', r['ok'] and any(ev['automatic'] is False for ev in names(r, 'approved')), r)
    for p in (pa, pb):
        kernel({'action': 'approve', 'artworkId': p['id'], 'versionId': p['versionId']})
    akte = kernel({'action': 'artwork', 'artworkId': pa['id']})['result']
    R.check('Akte: approved, release erlaubt, destination (Sollwerte target bleiben), leere Übergaben', akte['status'] == 'approved' and 'release' in akte['allowedActions']
            and 'destination' in akte and 'widthMm' in (akte.get('target') or {}) and akte.get('handovers') == [], (akte['status'], akte['allowedActions'], akte.get('destination')))
    d = akte.get('destination')
    if isinstance(d, dict) and d.get('chooseable') is False:
        R.check('destination mit Ordo: Testposition fest INTERN, nicht wählbar',
                d['source'] == 'ordo' and d['target'] == 'opus' and d['internal'] is True and d['supplierName'] == 'INTERN', d)
    else:
        R.check('destination ohne Ordo: chooseable mit Lieferanten, Standard INTERN (reason null)',
                isinstance(d, dict) and d['chooseable'] is True and isinstance(d.get('suppliers'), list) and d['source'] in ('lieferlotse', 'fallback')
                and (d['target'] is not None or d['reason'] in ('no_default', 'no_supplier')), d)
    viewer = kernel({'action': 'artwork', 'artworkId': pa['id'], 'asViewer': True})['result']
    R.check('ohne Recht ld_proba.release kein release', 'release' not in viewer['allowedActions'], viewer['allowedActions'])

    # interne Produktion (ohne Ordo: Wahl des Mitarbeiters = Lieferant INTERN, ohne LieferLotse Rückfall intern)
    ta = kernel({'action': 'target', 'artworkId': pa['id']})['result']
    intern = None if by_ordo(ta) else next((x['id'] for x in ta.get('choices', []) if x['internal']), None)
    r = kernel({'action': 'release', 'artworkId': pa['id'], 'versionId': pa['versionId'], 'supplierId': intern, 'note': 'intern drucken'})
    rel = names(r, 'released')
    R.check('an Opus: released mit Datei (Name, Pfad, sha256), status_changed approved → released',
            r['ok'] and rel and rel[0]['target'] == 'opus' and rel[0]['files'] and (rel[0]['baseNumber'] or '').startswith(o['orderNumber'] + ' - ')
            # Übergabe 1.8: Name „<Bestellnr> - <Pos>.pdf“, interner Name der Version 1 = baseNumber, eine Datei ohne Teil
            and rel[0]['files'][0]['name'] == rel[0]['baseNumber'] + '.pdf' and rel[0]['files'][0]['internalName'] == rel[0]['baseNumber']
            and rel[0]['files'][0]['part'] is None and rel[0]['fileMode'] is None
            and rel[0]['files'][0]['path'].startswith('ld-proba/handover/') and any(ev['previousStatus'] == 'approved' and ev['status'] == 'released' for ev in names(r, 'status_changed')), r)
    if r['ok']:
        h = r['result']
        R.check('Übergabe intern: sent, Weg event, kein Link', h['status'] == 'sent' and h['channel'] == 'event' and h['downloadUrl'] is None and not h['linkActive'], h)
        js = h.get('jobSheet') or {}
        R.check('Auftragsblatt erzeugt (Dokument, Nummer, Datei job_sheet im Paket und im Ereignis)',
                js.get('documentId') and js.get('documentNumber', '').startswith('AB-') and js.get('error') is None
                and [f['kind'] for f in h['files']] == ['artwork', 'job_sheet'] and any(f.get('kind') == 'job_sheet' for f in rel[0]['files']), (js, h['files']))
        st, docs = ADMIN('POST', '/search/document', {'filter': [{'type': 'equals', 'field': 'orderId', 'value': o['id']},
            {'type': 'equals', 'field': 'documentType.technicalName', 'value': 'ld_proba_job_sheet'}]})
        R.check('Auftragsblatt bei den Dokumenten der Bestellung', st == 200 and docs.get('total', 0) >= 1, docs.get('total') if isinstance(docs, dict) else docs)
        if js.get('documentId'):
            st, pdfdata, _ = _http(SHOP + f"/api/_action/document/{js['documentId']}/{js['deepLinkCode']}", headers=ADMIN.h)
            R.check('Auftragsblatt ist ein PDF', st == 200 and isinstance(pdfdata, bytes) and pdfdata.startswith(b'%PDF'), st)
            # W-13: Das Blatt geht an Lieferanten, im Fuß steht keine eigene Bankverbindung
            text = pdf_text(pdfdata)
            bank = sh('mysql', '-uroot', '-proot', '--default-character-set=utf8mb4', 'shopware', '-N', '-e', "SELECT JSON_UNQUOTE(JSON_EXTRACT(b.config, '$.bankName')), JSON_UNQUOTE(JSON_EXTRACT(b.config, '$.bankIban')), JSON_UNQUOTE(JSON_EXTRACT(b.config, '$.bankBic')) FROM document_base_config b JOIN document_type t ON t.id = b.document_type_id WHERE t.technical_name = 'ld_proba_job_sheet' AND b.global = 1").stdout.strip().split('\t')
            flat = ''.join(text.split())
            R.check('Auftragsblatt ohne Bankverbindung (Text lesbar, Bankangaben in den Belegeinstellungen gesetzt)',
                    js['documentNumber'] in text and len(bank) == 3 and all(v and v != 'null' for v in bank)
                    and not any(''.join(v.split()) in flat for v in bank) and not any(w in text for w in ('IBAN', 'BIC', 'Bankverbindung')),
                    (bank, text[-600:]))
        # Das Blatt geht an Lieferanten: keine Einkaufspreise, Margen oder Kosten (ld_mensura.purchase)
        sd = kernel({'action': 'jobSheetData', 'orderId': o['id'], 'handoverId': h['id']})
        text = json.dumps(sd.get('result'), ensure_ascii=False).lower()
        ek = sh('mysql', '-uroot', '-proot', 'shopware', '-N', '-e',
                f"SELECT CONCAT_WS(' ', m.purchase_total, m.sale_total) FROM ld_mensura_order_line_item m WHERE m.order_line_item_id = UNHEX('{pa['lineItemId']}')").stdout.split()
        values = [v for v in ek if v not in ('', 'NULL') and len(v.replace('.', '').strip('0')) >= 3]
        R.check('Auftragsblatt ohne EK, Marge, Preise (Wörter und Mensura-Werte)',
                sd.get('ok') and not any(w in text for w in ('purchase', 'einkauf', 'marge', 'margin', 'price', 'preis')) and not any(v in text for v in values),
                (sd.get('error') or sd.get('message'), values))
        files = kernel({'action': 'releasedFiles', 'lineItemId': pa['lineItemId']})['result']
        R.check('ArtworkFileProvider::releasedFiles liefert Druckdatei (kind artwork) und Auftragsblatt (kind job_sheet)',
                [f['kind'] for f in files] == ['artwork', 'job_sheet'] and files[0]['target'] == 'opus' and files[0]['sha256'] and files[0]['pageCount'] and files[1]['documentId'], files)
        r2 = kernel({'action': 'resend', 'handoverId': h['id']})
        R.check('intern erneut senden: 409 NOT_RESENDABLE', r2.get('code') == 'PROBA__HANDOVER_NOT_RESENDABLE', r2)
        akte = kernel({'action': 'artwork', 'artworkId': pa['id']})['result']
        R.check('Akte: released mit einer Übergabe', akte['status'] == 'released' and len(akte['handovers']) == 1, (akte['status'], akte.get('handovers')))
        if valid:
            R.check('Schema Akte mit Übergabe', not valid(akte, 'admin-artwork.schema.json'), valid(akte, 'admin-artwork.schema.json'))

    # Ziel wie es kommt (LieferLotse: Standard des Materials, sonst keine Übergabe)
    t = kernel({'action': 'target', 'artworkId': pb['id']})['result']
    if by_ordo(t):
        check_ordo_target(t, 'zweite Position')
        r = kernel({'action': 'release', 'artworkId': pb['id'], 'versionId': pb['versionId'], 'supplierId': test_supplier})
        R.check('mit Ordo eigene Wahl des Lieferanten: 409 TARGET_FROM_ORDO', r.get('code') == 'PROBA__TARGET_FROM_ORDO', r)
        print('  (mit Ordo gehen Testpositionen an INTERN – Weg zum Lieferanten übersprungen, getestet nur ohne Ordo)')
        return
    R.check('Ziel ohne Ordo aus dem LieferLotse bzw. Rückfall', t['source'] in ('lieferlotse', 'fallback', None) and t['canChoose'] is True, t)
    if not t['available']:
        r = kernel({'action': 'release', 'artworkId': pb['id'], 'versionId': pb['versionId']})
        R.check('kein Standard-Lieferant: 409 TARGET_OPEN mit Auswahl', r.get('code') == 'PROBA__TARGET_OPEN', r)
    manual = next((x['id'] for x in t.get('choices', []) if x['id'] == test_supplier), None)
    if manual is None and not t['available']:
        print('  (Material ohne externen Lieferanten – Weg zum Lieferanten übersprungen)')
        return
    r = kernel({'action': 'release', 'artworkId': pb['id'], 'versionId': pb['versionId'], 'supplierId': manual})
    R.check('übergeben (Ziel ' + ('Lieferant' if manual else t['target']) + ')', r['ok'], r)
    if not r['ok'] or r['result']['target'] != 'supplier':
        return
    h = r['result']
    R.check('Lieferant: Link aktiv, Versand über den LieferLotse sent oder failed (mit Text)',
            h['linkActive'] and h['downloadUrl'] and h['status'] in ('sent', 'failed') and (h['status'] == 'sent' or h['message']), h)
    R.check('Ereignis handover_sent bzw. handover_failed', len(names(r, 'handover_sent') + names(r, 'handover_failed')) == 1, r['events'])
    path = '/' + h['downloadUrl'].split('/', 3)[3]
    st, data, hdr = storefront(path)
    many = len(h['files']) > 1
    R.check('Download-Link: ' + ('ZIP mit Druckdatei und Auftragsblatt' if many else 'Datei') + ', noindex',
            st == 200 and isinstance(data, bytes) and data.startswith(b'PK\x03\x04' if many else b'%PDF') and 'noindex' in (hdr.get('X-Robots-Tag') or ''), st)
    st, data, hdr = storefront(path + '/' + h['files'][0]['name'])
    R.check('Download einzelne Datei', st == 200 and data.startswith(b'%PDF'), st)
    sheet = next((f['name'] for f in h['files'] if f.get('kind') == 'job_sheet'), None)
    st, data, hdr = storefront(path + '/' + (sheet or 'fehlt'))
    R.check('Lieferant: Auftragsblatt einzeln abrufbar', sheet and st == 200 and data.startswith(b'%PDF'), (sheet, st))
    hs = kernel({'action': 'handovers', 'artworkId': pb['id']})['result']
    R.check('Abruf protokolliert: downloaded, 3 Abrufe', hs[0]['status'] == 'downloaded' and hs[0]['downloadCount'] == 3, hs[0])
    akte = kernel({'action': 'artwork', 'artworkId': pb['id']})['result']
    R.check('Akte: resend erlaubt, Link in der Übergabe (für „Link kopieren“)', 'resend' in akte['allowedActions'] and akte['handovers'][0]['downloadUrl'] == h['downloadUrl'], (akte['allowedActions'], akte['handovers'][0].get('downloadUrl')))
    r = kernel({'action': 'resend', 'handoverId': h['id'], 'extendLinkDays': 30})
    R.check('erneut senden: neuer Link, 30 Tage', r['ok'] and r['result']['downloadUrl'] and r['result']['downloadUrl'] != h['downloadUrl']
            and r['result']['linkExpiresAt'] > h['linkExpiresAt'], r)
    st, _, _ = storefront(path)
    R.check('alter Link nach erneutem Senden gesperrt: 404', st == 404, st)
    if r['ok']:
        # Beispielfall für den Vertrag (contract/admin-api-0.2): Akte nach der Übergabe
        akte = kernel({'action': 'artwork', 'artworkId': pb['id']})['result']
        with open('/tmp/proba-artwork-released.json', 'w') as fh:
            json.dump(akte, fh, ensure_ascii=False, indent=2)


def test_parts():
    """Store-API 0.9 / Admin-API 0.13 / Übergabe 1.8: mehrere Dateien je Position (p25-1 a), Versionsliste im Konto,
    fileMode parts je Lieferant (p25-2 c). Einstellung handoverPartsSuppliers wird nur für den Lauf gesetzt."""
    section('Mehrere Dateien je Position, Versionsliste, Übergabe in Teilen (0.9 / 0.13 / 1.8)')
    valid = schema_validator()
    acks = lambda up: [{'uploadId': up['id'], 'key': x['key']} for x in (up.get('quickCheck') or {}).get('results', []) if x.get('customerApproval')]
    names = lambda r, n: [ev for ev in r['events'] if ev['name'] == n]
    s = Store(KEY)
    st, opts = s('GET', '/ld-proba/options')
    if not isinstance(opts, dict) or opts.get('maxFiles', 1) < 2:
        print('  (maxFiles < 2 – mehrere Dateien abgeschaltet, Ablauf übersprungen)')
        return

    # abweichendes Endformat: files.size_mismatch am Teil b (nur im Warenkorb, ohne Bestellung)
    li = s.mensura(FOLIE, 1000, 1000, per=2, datencheck='check')
    st, u1 = s.upload('vorne.pdf', pdf(1000, 1000, bleed=2), {'lineItemId': li})
    st, u2 = s.upload('klein.pdf', pdf(500, 500, bleed=2), {'lineItemId': li})
    st, item = s('PATCH', f'/ld-proba/cart/line-item/{li}/artwork', {'uploadIds': [u1['id'], u2['id']]})
    qc = lambda i: {x['key']: x['status'] for x in ((item.get('uploads') or [{}] * 2)[i].get('quickCheck') or {}).get('results', [])} if st == 200 else {}
    R.check('anderes Endformat: files.size_mismatch (error) an Teil b, nicht an a', st == 200 and qc(1).get('files.size_mismatch') == 'error' and 'files.size_mismatch' not in qc(0), (st, item))
    s('DELETE', '/checkout/cart')

    # 4/4 mit Vorder- und Rückseite als zwei 1-seitigen Teilen: Seitenfrage über alle Teile, also keine Frage, Bestellung möglich
    s2 = Store(KEY)
    CUSTOMERS.append(s2.guest(ADMIN))
    li2 = s2.mensura(ALU, 148, 210, per=10, farbigkeit='4-4')
    st, vs = s2.upload('vorderseite.pdf', pdf(148, 210, bleed=2), {'lineItemId': li2})
    st, rs = s2.upload('rueckseite.pdf', pdf(148, 210, bleed=2), {'lineItemId': li2})
    st, item = s2('PATCH', f'/ld-proba/cart/line-item/{li2}/artwork', {'uploadIds': [vs['id'], rs['id']], 'acknowledgements': acks(vs) + acks(rs)})
    questions = [((u.get('pages') or {}).get('question')) for u in (item.get('uploads') or [])] if st == 200 else None
    sides = [[x['key'] for x in (u.get('quickCheck') or {}).get('results', []) if x['key'] == 'pages.sides'] for u in (item.get('uploads') or [])] if st == 200 else None
    st2, state = s2('GET', '/ld-proba/cart/artwork')
    # blocking wird nicht ausgeliefert: nicht gesperrt = canOrder und kein upload_*-Stand mit Frage an Teil a
    R.check('4/4 mit zwei 1-seitigen Teilen: keine Seitenfrage, keine pages.sides-Warnung an a und b, upload_ok, canOrder',
            st == 200 and questions == [None, None] and sides == [[], []] and item.get('state') == 'upload_ok'
            and 'Frage' not in (item.get('reminder') or '') and state.get('canOrder') is True,
            (st, item.get('state') if isinstance(item, dict) else item, sides, questions, state.get('canOrder') if isinstance(state, dict) else state))
    R.check('4/4 mit zwei Teilen: Bestellung möglich', order(s2) is not None)

    # 4/4 mit drei 1-seitigen Teilen (3 Seiten, ungerade): Gesamtfrage an Teil a; Antwort nur dort, bleibt gespeichert
    if opts.get('maxFiles', 1) >= 3:
        s3 = Store(KEY)
        CUSTOMERS.append(s3.guest(ADMIN))
        li3 = s3.mensura(ALU, 148, 210, per=10, farbigkeit='4-4')
        ups = [s3.upload(f'teil-{n}.pdf', pdf(148, 210, bleed=2), {'lineItemId': li3})[1] for n in 'abc']
        ids = [u['id'] for u in ups]
        st, item = s3('PATCH', f'/ld-proba/cart/line-item/{li3}/artwork', {'uploadIds': ids, 'acknowledgements': [a for u in ups for a in acks(u)]})
        q = [((u.get('pages') or {}).get('question') or {}).get('key') for u in (item.get('uploads') or [])] if st == 200 else None
        st2, state = s3('GET', '/ld-proba/cart/artwork')
        R.check('4/4 mit drei 1-seitigen Teilen: Frage nur an Teil a, Bestellung gesperrt', q == ['pages.sides', None, None] and state.get('canOrder') is False, (st, q, state))
        st, res = s3('PATCH', f'/ld-proba/cart/line-item/{li3}/artwork', {'answers': [{'uploadId': ids[1], 'key': 'pages.sides', 'answer': 'back_blank'}]})
        R.check('Antwort an Teil b: 422 ANSWER_INVALID', st == 422 and (res.get('errors') or [{}])[0].get('code') == 'PROBA__ANSWER_INVALID', (st, res))
        answer = {'uploadId': ids[0], 'key': 'pages.sides', 'answer': 'back_blank'}
        st, item = s3('PATCH', f'/ld-proba/cart/line-item/{li3}/artwork', {'answers': [answer]})
        st2, state = s3('GET', '/ld-proba/cart/artwork')
        saved = next((i for i in state.get('items') or [] if i['lineItemId'] == li3), {}).get('artwork', {}).get('answers')
        R.check('Antwort an Teil a gespeichert, Bestellung möglich', st == 200 and saved == [answer] and state.get('canOrder') is True, (st, saved, state.get('canOrder')))
        o3 = order(s3)
        if o3:
            akte3 = kernel({'action': 'artwork', 'artworkId': artworks(o3['id'])[li3]['id']})['result']
            R.check('nach der Bestellung: Antwort an der Version (Teil a)', (akte3.get('files') or [{}])[0].get('answers') == [answer], (akte3.get('files') or [{}])[0].get('answers'))

    test_supplier = supplier_setup()
    CUSTOMERS.append(s.customer(ADMIN))
    li = s.mensura(FOLIE, 1000, 1000, per=2, motifs=2, datencheck='check')   # zwei Motive, je Teil eine Seite
    st, u1 = s.upload('motiv-1.pdf', pdf(1000, 1000, bleed=2), {'lineItemId': li})
    st, u2 = s.upload('motiv-2.pdf', pdf(1000, 1000, bleed=2), {'lineItemId': li})
    st, item = s('PATCH', f'/ld-proba/cart/line-item/{li}/artwork', {'uploadIds': [u1['id'], u2['id']], 'acknowledgements': acks(u1) + acks(u2)})
    R.check('Warenkorb: Teile a und b (je 1 Seite), pageOffset 0/1', st == 200 and [(p['key'], p['pageCount'], p['pageOffset']) for p in item.get('parts') or []] == [('a', 1, 0), ('b', 1, 1)], (st, item))
    o = order(s)
    if not o:
        return
    art = artworks(o['id'])[li]
    akte = kernel({'action': 'artwork', 'artworkId': art['id']})['result']
    v = (akte.get('files') or [{}])[0]
    base = akte.get('baseNumber') or ''
    R.check('Akte: baseNumber „<Bestellnr> - <Pos>“', base.startswith(o['orderNumber'] + ' - '), base)
    R.check('nach der Bestellung eine Version mit Teilen a/b, Seiten fortlaufend (2), zusammengeführt',
            len(akte.get('files') or []) == 1 and v.get('pageCount') == 2 and [(p['key'], p['pageOffset']) for p in v.get('parts') or []] == [('a', 0), ('b', 1)]
            and [p['internalName'] for p in v['parts']] == [base + '_a', base + '_b'] and not any(i.get('ruleKey') == 'files.merge' for i in akte.get('checklist') or []), v)
    if v.get('parts'):
        st, data, _ = _http(SHOP + v['parts'][1]['fileUrl'], headers=ADMIN.h)
        R.check('Arbeitsplatz: Teil b einzeln herunterladbar (?part=b)', st == 200 and isinstance(data, bytes) and data.startswith(b'%PDF'), st)
    if valid:
        R.check('Schema Akte mit Teilen', not valid(akte, 'admin-artwork.schema.json'), valid(akte, 'admin-artwork.schema.json'))

    # Kundenkonto: baseNumber, aktuelle Datei mit Teilen, Versionsliste
    st, view = s('GET', f"/ld-proba/account/order/{o['id']}/artwork")
    it = next((i for i in (view.get('items') or []) if i['orderLineItemId'] == art['lineItemId']), {}) if st == 200 else {}
    vers = it.get('versions') or []
    R.check('Konto: baseNumber, currentFile.parts a/b, Versionsliste mit Version 1 (current, internalName = baseNumber)',
            it.get('baseNumber') == base and [p['key'] for p in (it.get('currentFile') or {}).get('parts') or []] == ['a', 'b']
            and len(vers) == 1 and vers[0]['versionNumber'] == 1 and vers[0]['state'] == 'current' and vers[0]['internalName'] == base
            and [p['internalName'] for p in vers[0].get('parts') or []] == [base + '_a', base + '_b'], it)
    if valid:
        R.check('Schema Kundenkonto mit Versionsliste', not valid(view, 'account-artwork.schema.json'), valid(view, 'account-artwork.schema.json'))

    # Übergabe: Lieferant aus handoverPartsSuppliers → fileMode parts, Teile _a/_b samt Auftragsblatt in EINEM released
    r = kernel({'action': 'approve', 'artworkId': art['id'], 'versionId': art['versionId'], 'note': 'Shoptest Teile'})
    R.check('freigegeben', r['ok'], r)
    t = kernel({'action': 'target', 'artworkId': art['id']})['result']
    choice = None
    if by_ordo(t):
        supplier = t.get('supplierId')   # mit Ordo: Testpositionen fest INTERN
    else:
        choice = next((x['id'] for x in t.get('choices', []) if x['id'] == test_supplier), None)
        supplier = choice or t.get('supplierId')
    if not supplier:
        print('  (kein Ziel mit Lieferanten-ID – Übergabe in Teilen übersprungen)')
        return
    old = kernel({'action': 'getConfig', 'key': 'LdProba.config.handoverPartsSuppliers'}).get('result')
    kernel({'action': 'setConfig', 'key': 'LdProba.config.handoverPartsSuppliers', 'value': supplier})
    try:
        r = kernel({'action': 'release', 'artworkId': art['id'], 'versionId': art['versionId'], 'supplierId': choice, 'note': 'Shoptest Teile'})
    finally:
        kernel({'action': 'setConfig', 'key': 'LdProba.config.handoverPartsSuppliers', 'value': old})
    rel = names(r, 'released')
    ev = rel[0] if len(rel) == 1 else {}
    files = ev.get('files') or []
    R.check('ein einziges released mit baseNumber und fileMode parts', r['ok'] and len(rel) == 1 and ev.get('baseNumber') == base and ev.get('fileMode') == 'parts', r)
    R.check('files[]: Teile _a/_b samt Auftragsblatt (kind, part, internalName)',
            [(f['kind'], f['part']) for f in files] == [('artwork', 'a'), ('artwork', 'b'), ('job_sheet', None)]
            and [f['name'] for f in files[:2]] == [base + '_a.pdf', base + '_b.pdf'] and [f['internalName'] for f in files] == [base + '_a', base + '_b', base + '_Auftragsblatt']
            and [f.get('pageCount') for f in files[:2]] == [1, 1], files)
    if r['ok']:
        h = r['result']
        R.check('Übergabe: fileMode parts, files[].part a/b/null', h.get('fileMode') == 'parts' and [f.get('part') for f in h['files']] == ['a', 'b', None], h)
        akte = kernel({'action': 'artwork', 'artworkId': art['id']})['result']
        R.check('Akte: handedOverAt an der Version gesetzt', bool((akte.get('files') or [{}])[0].get('handedOverAt')), (akte.get('files') or [{}])[0])
        if valid:
            R.check('Schema Akte nach Übergabe in Teilen', not valid(akte, 'admin-artwork.schema.json'), valid(akte, 'admin-artwork.schema.json'))


def test_exchange():
    section('Datentausch nach der Übergabe (uebergabe.md 5.1)')
    valid = schema_validator()
    mysql = lambda q: sh('mysql', '-uroot', '-proot', 'shopware', '-N', '-e', q)
    test_supplier = supplier_setup()
    s = Store(KEY)
    CUSTOMERS.append(s.guest(ADMIN))
    items = [s.mensura(FOLIE, 1000, 1000, per=1, datencheck='check') for _ in range(3)]
    for li in items:
        st, up = s.upload('datei.pdf', pdf(1000, 1000, bleed=2), {'lineItemId': li})
        s('PATCH', f'/ld-proba/cart/line-item/{li}/artwork', {'uploadIds': [up['id']], 'acknowledgements': [{'uploadId': up['id'], 'key': x['key']} for x in up['quickCheck']['results'] if x.get('customerApproval')]})
    o = order(s)
    if not o:
        return
    arts = artworks(o['id'])
    pi, ps, pl = (arts[li] for li in items)     # intern, Lieferant, Lieferant mit Link
    names = lambda r, n: [ev for ev in r['events'] if ev['name'] == n]
    t = kernel({'action': 'target', 'artworkId': ps['id']})['result']
    ordo = by_ordo(t)
    supplier = next((x['id'] for x in t.get('choices', []) if x['id'] == test_supplier), None)
    intern = None if ordo else next((x['id'] for x in t.get('choices', []) if x['internal']), None)
    if ordo:
        check_ordo_target(t, 'Datentausch')
        kernel({'action': 'approve', 'artworkId': pi['id'], 'versionId': pi['versionId']})
        r = kernel({'action': 'release', 'artworkId': pi['id'], 'versionId': pi['versionId']})
        R.check('übergeben (intern, Ziel aus Ordo)', r['ok'], r)
        info = kernel({'action': 'exchangeInfo', 'artworkId': pi['id'], 'lineItemId': pi['lineItemId']})['result']
        r = kernel({'action': 'staffUpload', 'artworkId': pi['id'], 'versionId': pi['versionId'], 'fileName': 'neu.pdf',
                    'data': b64(pdf(1000, 1000, bleed=2, content='0 0 0 1 k 10 10 50 50 re f')), 'reason': 'customer_by_mail'})
        akte = kernel({'action': 'artwork', 'artworkId': pi['id']})['result']
        if info['mode'] == 'replace':
            R.check('intern vor Produktionsstart: direkt ersetzt, neu einordnen, Übergabe gesperrt',
                    r['ok'] and akte['status'] == 'manual_review' and akte['currentVersionId'] == r['result'] and akte['exchange'] is None
                    and all(h['status'] == 'superseded' for h in akte['handovers']), (info, akte['status'], [h['status'] for h in akte['handovers']]))
        else:
            R.check('intern ohne Opus-Job bzw. gestartet: Anfrage, exchange_decide erlaubt', r['ok'] and akte['status'] == 'exchange_requested'
                    and 'exchange_decide' in akte['allowedActions'], (info, akte['status']))
            if r['ok']:
                r = kernel({'action': 'exchangeDecide', 'artworkId': pi['id'], 'versionId': r['result'], 'decision': 'accept', 'note': 'geklärt'})
                akte = kernel({'action': 'artwork', 'artworkId': pi['id']})['result']
                R.check('annehmen (intern): neue Version aktuell, manual_review, Übergabe gesperrt', r['ok'] and akte['status'] == 'manual_review'
                        and all(h['status'] == 'superseded' for h in akte['handovers']), (akte['status'], [h['status'] for h in akte['handovers']]))
        print('  (mit Ordo gehen Testpositionen an INTERN – Datentausch beim Lieferanten übersprungen, getestet nur ohne Ordo)')
        return
    if supplier is None:
        print('  (kein externer Lieferant am Testmaterial – Datentausch übersprungen)')
        return
    # Link „Neue Daten hochladen“ vor der Übergabe (Fehlermeldung, dann geklärt)
    r = kernel({'action': 'reject', 'artworkId': pl['id'], 'versionId': pl['versionId'], 'text': 'Bitte prüfen.'})
    token = r['result']['token']
    kernel({'action': 'resume', 'artworkId': pl['id'], 'versionId': pl['versionId'], 'note': 'telefonisch geklärt'})
    for p, sup in ((pi, intern), (ps, supplier), (pl, supplier)):
        kernel({'action': 'approve', 'artworkId': p['id'], 'versionId': p['versionId']})
        r = kernel({'action': 'release', 'artworkId': p['id'], 'versionId': p['versionId'], 'supplierId': sup})
        R.check('übergeben (' + ('intern' if sup == intern else 'Lieferant') + ')', r['ok'], r)
    new_pdf = b64(pdf(1000, 1000, bleed=2, content='0 0 0 1 k 10 10 50 50 re f'))

    # intern: vor dem Produktionsstart direkt ersetzen (Q31), sonst Anfrage
    info = kernel({'action': 'exchangeInfo', 'artworkId': pi['id'], 'lineItemId': pi['lineItemId']})['result']
    r = kernel({'action': 'staffUpload', 'artworkId': pi['id'], 'versionId': pi['versionId'], 'fileName': 'neu.pdf', 'data': new_pdf, 'reason': 'customer_by_mail'})
    akte = kernel({'action': 'artwork', 'artworkId': pi['id']})['result']
    if info['mode'] == 'replace':
        R.check('intern vor Produktionsstart: direkt ersetzt, neu einordnen, Übergabe gesperrt',
                r['ok'] and akte['status'] == 'manual_review' and akte['currentVersionId'] == r['result'] and akte['exchange'] is None
                and all(h['status'] == 'superseded' for h in akte['handovers']), (info, akte['status'], [h['status'] for h in akte['handovers']]))
    else:
        R.check('intern ohne Opus-Job bzw. gestartet: Anfrage', r['ok'] and akte['status'] == 'exchange_requested', (info, akte['status']))

    # Lieferant: immer Anfrage
    r = kernel({'action': 'staffUpload', 'artworkId': ps['id'], 'versionId': ps['versionId'], 'fileName': 'neu.pdf', 'data': new_pdf, 'reason': 'customer_by_mail', 'note': 'Kunde hat Tippfehler gefunden'})
    v1 = r['result']
    akte = kernel({'action': 'artwork', 'artworkId': ps['id']})['result']
    R.check('Lieferant: Anfrage (requested), aktuelle Version bleibt, Ereignis exchange_requested, Status exchange_requested',
            r['ok'] and akte['status'] == 'exchange_requested' and akte['currentVersionId'] == ps['versionId']
            and akte['exchange'] and akte['exchange']['versionId'] == v1 and akte['exchange']['target'] == 'supplier'
            and any(f['id'] == v1 and f['status'] == 'requested' for f in akte['files']) and len(names(r, 'exchange_requested')) == 1, (akte['status'], akte.get('exchange')))
    R.check('Akte: exchange_decide erlaubt, ohne ld_proba.release nicht', 'exchange_decide' in akte['allowedActions']
            and 'exchange_decide' not in kernel({'action': 'artwork', 'artworkId': ps['id'], 'asViewer': True})['result']['allowedActions'], akte['allowedActions'])
    if valid:
        R.check('Schema Akte mit Datentausch', not valid(akte, 'admin-artwork.schema.json'), valid(akte, 'admin-artwork.schema.json'))
    r = kernel({'action': 'staffUpload', 'artworkId': ps['id'], 'versionId': ps['versionId'], 'fileName': 'neu2.pdf', 'data': new_pdf, 'reason': 'customer_by_mail'})
    v2 = r['result']
    akte = kernel({'action': 'artwork', 'artworkId': ps['id']})['result']
    R.check('zweite Anfrage ersetzt die erste (rejected)', akte['exchange']['versionId'] == v2 and next(f['status'] for f in akte['files'] if f['id'] == v1) == 'rejected', akte['exchange'])
    r = kernel({'action': 'exchangeDecide', 'artworkId': ps['id'], 'versionId': v1, 'decision': 'accept'})
    R.check('Entscheidung über die alte Anfrage: 409 VERSION_OUTDATED', r.get('code') == 'PROBA__VERSION_OUTDATED', r)
    r = kernel({'action': 'exchangeDecide', 'artworkId': ps['id'], 'versionId': v2, 'decision': 'decline', 'text': 'Die Produktion läuft schon.'})
    akte = kernel({'action': 'artwork', 'artworkId': ps['id']})['result']
    dec = names(r, 'exchange_decided')
    R.check('ablehnen: zurück auf released, Anfrage rejected, exchange_decided declined',
            r['ok'] and akte['status'] == 'released' and akte['exchange'] is None and next(f['status'] for f in akte['files'] if f['id'] == v2) == 'rejected'
            and dec and dec[0]['decision'] == 'declined' and akte['handovers'][0]['status'] != 'superseded', (akte['status'], dec))
    r = kernel({'action': 'staffUpload', 'artworkId': ps['id'], 'versionId': ps['versionId'], 'fileName': 'neu3.pdf', 'data': new_pdf, 'reason': 'customer_by_mail'})
    v3 = r['result']
    r = kernel({'action': 'exchangeDecide', 'artworkId': ps['id'], 'versionId': v3, 'decision': 'accept', 'note': 'mit Lieferant geklärt'})
    akte = kernel({'action': 'artwork', 'artworkId': ps['id']})['result']
    dec = names(r, 'exchange_decided')
    R.check('annehmen: neue Version aktuell, neu einordnen (manual_review), Übergaben gesperrt, exchange_decided accepted',
            r['ok'] and akte['currentVersionId'] == v3 and akte['status'] == 'manual_review' and all(h['status'] == 'superseded' and not h['linkActive'] for h in akte['handovers'])
            and dec and dec[0]['decision'] == 'accepted' and any(ev['name'] == 'superseded' for ev in r['events']), (akte['status'], [h['status'] for h in akte['handovers']], dec))

    # Link nach der Übergabe: wird zur Anfrage
    st, view = s('GET', f'/ld-proba/artwork-link/{token}')
    R.check('Link nach der Übergabe: open mit exchange true', st == 200 and view['state'] == 'open' and view.get('exchange') is True, view.get('state'))
    if valid:
        R.check('Schema Link mit exchange', not valid(view, 'artwork-link.schema.json'), valid(view, 'artwork-link.schema.json'))
    with open('/tmp/proba-shoptest-link-exchange.json', 'w') as fh:   # Vorlage für fixtures/link/datentausch.json
        json.dump(view, fh, ensure_ascii=False, indent=2)
    st, up = s.upload('vom-kunden.pdf', pdf(1000, 1000, bleed=2), {'linkToken': token})
    st, res = s('POST', f'/ld-proba/artwork-link/{token}/attach', {'uploadId': up['id']})
    akte = kernel({'action': 'artwork', 'artworkId': pl['id']})['result']
    R.check('attach nach der Übergabe: Anfrage zum Datentausch (Quelle link)', st == 200 and res['state'] == 'used'
            and akte['status'] == 'exchange_requested' and akte['exchange'] and akte['exchange']['source'] == 'link', (st, akte['status'], akte.get('exchange')))


def test_supplier_order():
    section('Druckdaten an der Lieferantenbestellung (uebergabe.md 1.7)')
    valid = schema_validator()
    mysql = lambda q: sh('mysql', '-uroot', '-proot', 'shopware', '-N', '-e', q)
    test_supplier = supplier_setup()
    s = Store(KEY)
    CUSTOMERS.append(s.guest(ADMIN))
    items = [s.mensura(FOLIE, 1000, 1000, per=1, datencheck='check') for _ in range(3)]
    for li in items:
        st, up = s.upload('datei.pdf', pdf(1000, 1000, bleed=2), {'lineItemId': li})
        s('PATCH', f'/ld-proba/cart/line-item/{li}/artwork', {'uploadIds': [up['id']], 'acknowledgements': [{'uploadId': up['id'], 'key': x['key']} for x in up['quickCheck']['results'] if x.get('customerApproval')]})
    o = order(s)
    if not o:
        return
    arts = artworks(o['id'])
    pr, pw, pi = (arts[li] for li in items)     # an den Lieferanten übergeben, noch nicht übergeben, intern übergeben
    t = kernel({'action': 'target', 'artworkId': pr['id']})['result']
    supplier = next((x['id'] for x in t.get('choices', []) if x['id'] == test_supplier), None)
    intern = next((x['id'] for x in t.get('choices', []) if x['internal']), None)
    if supplier is None:
        print('  (kein externer Lieferant am Testmaterial – Lieferantenbestellung übersprungen)')
        return
    if by_ordo(t):
        # Mit Ordo kommt das Ziel aus Ordo (Testpositionen fest an INTERN); eine eigene Wahl lehnt Proba mit 409 ab
        print('  (Ziel kommt aus Ordo, Testpositionen gehen an INTERN – Lieferantenbestellung übersprungen)')
        return
    for p in (pr, pw, pi):
        kernel({'action': 'approve', 'artworkId': p['id'], 'versionId': p['versionId']})
    h = kernel({'action': 'release', 'artworkId': pr['id'], 'versionId': pr['versionId'], 'supplierId': supplier})['result']
    kernel({'action': 'release', 'artworkId': pi['id'], 'versionId': pi['versionId'], 'supplierId': intern})
    lines = [pr['lineItemId'], pw['lineItemId'], pi['lineItemId']]
    log = lambda art, action: mysql(f"SELECT COALESCE(JSON_EXTRACT(new_value, '$.replacesPrevious'), 'null') FROM ld_proba_log WHERE artwork_id = UNHEX('{art}') AND action = '{action}' ORDER BY created_at").stdout.split()
    # Versand: ohne Schnittstelle beim Test-Lieferanten meldet der LieferLotse failed – replacesPrevious steht in beiden
    sends = lambda art: mysql(f"SELECT COALESCE(JSON_EXTRACT(new_value, '$.replacesPrevious'), 'null') FROM ld_proba_log WHERE artwork_id = UNHEX('{art}') AND action IN ('handover.sent', 'handover.failed') ORDER BY created_at").stdout.split()

    # Bestellung bilden (wie die Vorschau): Links der Übergabe, Hinweise für die anderen, nichts vermerkt
    r = kernel({'action': 'supplierOrder', 'orderId': o['id'], 'supplierId': supplier, 'lineItemIds': lines})
    R.check('Bestellung gebildet (alle drei Positionen)', r['ok'] and len(r['result']['items']) == 3, r.get('message') or r.get('result'))
    if not r['ok']:
        return
    so = r['result']
    files = so['artworkFiles']
    R.check('Druckdateien und Auftragsblatt der Übergabe mit ihrem Link angehängt',
            [f['name'] for f in files] == [f['name'] for f in h['files']] and len(files) == 2
            and all(f['url'].startswith(h['downloadUrl'] + '/') for f in files), (files, h['downloadUrl']))
    notes = so['notes'] or ''
    R.check('Hinweis „folgen separat“ für die zwei nicht an diesen Lieferanten übergebenen Positionen',
            notes.count('folgen separat.') == 2 and notes.count('Druckdaten für Position ') == 2, notes)
    st, data, _ = storefront(files[0]['url'])
    R.check('Link aus der Bestellung lädt die Druckdatei', st == 200 and isinstance(data, bytes) and data.startswith(b'%PDF'), st)
    akte = kernel({'action': 'artwork', 'artworkId': pr['id']})['result']
    R.check('Vorschau vermerkt nichts (orderAttachment null, kein Protokoll)',
            akte['handovers'][0]['orderAttachment'] is None and log(pr['id'], 'handover.order_attached') == [], akte['handovers'][0].get('orderAttachment'))
    R.check('erste Übergabe an den Lieferanten: replacesPrevious false', sends(pr['id']) == ['false'], sends(pr['id']))

    # wirklich gesendet: Vermerk an der Übergabe
    r = kernel({'action': 'supplierOrder', 'orderId': o['id'], 'supplierId': supplier, 'lineItemIds': lines, 'send': True})
    akte = kernel({'action': 'artwork', 'artworkId': pr['id']})['result']
    att = akte['handovers'][0]['orderAttachment']
    R.check('gesendet: orderAttachment {supplierOrderNumber, sentAt}, Protokoll handover.order_attached',
            r['ok'] and isinstance(att, dict) and att['supplierOrderNumber'] == so['number'] and att['sentAt']
            and len(log(pr['id'], 'handover.order_attached')) == 1, att)
    R.check('andere Positionen ohne Vermerk', log(pw['id'], 'handover.order_attached') == [] and log(pi['id'], 'handover.order_attached') == []
            and all(x['orderAttachment'] is None for x in kernel({'action': 'artwork', 'artworkId': pi['id']})['result']['handovers']))
    if valid:
        R.check('Schema Akte mit orderAttachment', not valid(akte, 'admin-artwork.schema.json'), valid(akte, 'admin-artwork.schema.json'))

    # erneut senden: neuer Link, Vermerk bleibt; die nächste Bestellung nimmt den neuen Link
    r = kernel({'action': 'resend', 'handoverId': h['id']})
    R.check('erneut senden: Vermerk bleibt', r['ok'] and r['result']['orderAttachment'] == att, r.get('result', {}).get('orderAttachment') if r['ok'] else r)
    so2 = kernel({'action': 'supplierOrder', 'orderId': o['id'], 'supplierId': supplier, 'lineItemIds': lines})['result']
    R.check('neue Bestellung mit dem neuen Link', r['ok'] and all(f['url'].startswith(r['result']['downloadUrl'] + '/') for f in so2['artworkFiles']), so2['artworkFiles'])

    # Datentausch angenommen, neue Version an denselben Lieferanten: replacesPrevious true
    r = kernel({'action': 'staffUpload', 'artworkId': pr['id'], 'versionId': pr['versionId'], 'fileName': 'neu.pdf',
                'data': b64(pdf(1000, 1000, bleed=2, content='0 0 0 1 k 10 10 50 50 re f')), 'reason': 'customer_by_mail'})
    v2 = r['result']
    kernel({'action': 'exchangeDecide', 'artworkId': pr['id'], 'versionId': v2, 'decision': 'accept'})
    so3 = kernel({'action': 'supplierOrder', 'orderId': o['id'], 'supplierId': supplier, 'lineItemIds': lines})['result']
    R.check('nach dem Datentausch (Übergabe ersetzt): keine Links mehr, Hinweis für alle drei',
            so3['artworkFiles'] == [] and (so3['notes'] or '').count('folgen separat.') == 3, so3)
    r = kernel({'action': 'approve', 'artworkId': pr['id'], 'versionId': v2})
    r = kernel({'action': 'release', 'artworkId': pr['id'], 'versionId': v2, 'supplierId': supplier}) if r['ok'] else r
    details = mysql(f"SELECT JSON_EXTRACT(result, '$.details.replacesPrevious') FROM ld_proba_handover WHERE id = UNHEX('{r['result']['id']}')").stdout.strip() if r['ok'] else None
    R.check('neue Version an denselben Lieferanten: replacesPrevious true (Protokoll, LieferLotse-Antwort)',
            r['ok'] and sends(pr['id'])[-1] == 'true' and details in ('true', 'NULL', ''), (r.get('message'), sends(pr['id']), details))
    so4 = kernel({'action': 'supplierOrder', 'orderId': o['id'], 'supplierId': supplier, 'lineItemIds': lines})['result']
    R.check('Bestellung danach mit dem Link der neuen Übergabe', r['ok'] and len(so4['artworkFiles']) == 2
            and all(f['url'].startswith(r['result']['downloadUrl'] + '/') for f in so4['artworkFiles']), so4['artworkFiles'])
    if r['ok']:
        rs = kernel({'action': 'resend', 'handoverId': r['result']['id']})
        R.check('erneut senden derselben Version: replacesPrevious false', rs['ok'] and sends(pr['id'])[-1] == 'false', sends(pr['id']))


def test_account():
    section('Druckdaten im Kundenkonto (Store-API 0.7, U8/U9)')
    valid = schema_validator()
    mysql = lambda q: sh('mysql', '--default-character-set=utf8mb4', '-uroot', '-proot', 'shopware', '-N', '-e', q)
    acks = lambda up: [{'key': x['key']} for x in (up.get('quickCheck') or {}).get('results', []) if x.get('customerApproval')]
    code = lambda r: (r.get('errors') or [{}])[0].get('code') if isinstance(r, dict) else None
    s = Store(KEY)
    CUSTOMERS.append(s.customer(ADMIN))
    a = s.mensura(ALU, 1000, 700, per=5)                               # später: Daten kommen aus dem Konto
    b = s.mensura(FOLIE, 1000, 1000, per=1, datencheck='check')        # Daten im Warenkorb, später Korrekturabzug im Konto
    s('PATCH', f'/ld-proba/cart/line-item/{a}/artwork', {'delivery': 'later'})
    st, up = s.upload('datei.pdf', pdf(1000, 1000, bleed=2), {'lineItemId': b})
    s('PATCH', f'/ld-proba/cart/line-item/{b}/artwork', {'uploadIds': [up['id']], 'acknowledgements': [{'uploadId': up['id'], **x} for x in acks(up)]})
    o = order(s)
    if not o:
        return
    arts = artworks(o['id'])
    pa, pb = arts[a], arts[b]
    base = '/ld-proba/account'

    # Zugriff: nur angemeldet, nur eigene Bestellungen (Q35)
    st, r = Store(KEY)('GET', f"{base}/order/{o['id']}/artwork")
    R.check('ohne Anmeldung: 401 PROBA__LOGIN_REQUIRED', st == 401 and code(r) == 'PROBA__LOGIN_REQUIRED', (st, r))
    other = Store(KEY)
    CUSTOMERS.append(other.customer(ADMIN))
    st, r = other('GET', f"{base}/order/{o['id']}/artwork")
    R.check('fremde Bestellung: 404 PROBA__ORDER_NOT_FOUND', st == 404 and code(r) == 'PROBA__ORDER_NOT_FOUND', (st, r))
    st, r = other('GET', f"{base}/line-item/{pb['lineItemId']}/file")
    R.check('fremde Position: 404 (Datei)', st == 404 and code(r) == 'PROBA__LINE_ITEM_NOT_FOUND', (st, r))
    st, r = other('GET', f"{base}/artwork?orderIds[]={o['id']}")
    R.check('fremde Bestellung fehlt in der Übersicht', st == 200 and r == {'orders': []}, (st, r))

    # Übersicht und Stand je Position
    st, sm = s('GET', f"{base}/artwork?orderIds[]={o['id']}&orderIds[]={uuid.uuid4().hex}")
    R.check('Übersicht: eine offene Position, nächste Aktion upload', st == 200 and sm == {'orders': [{'orderId': o['id'], 'open': 1, 'nextAction': 'upload', 'status': None}]}, (st, sm))
    st, view = s('GET', f"{base}/order/{o['id']}/artwork")
    items = {i['orderLineItemId']: i for i in (view.get('items') or [])} if st == 200 else {}
    ia, ib = items.get(pa['lineItemId'], {}), items.get(pb['lineItemId'], {})
    R.check('Position ohne Daten: missing, upload, canUpload, Hinweis zum Liefertermin, keine Datei',
            ia.get('status') == 'missing' and ia.get('nextAction') == 'upload' and ia.get('canUpload') is True and ia.get('uploadBlockedReason') is None
            and ia.get('deliveryNote') and ia.get('currentFile') is None and ia.get('exchange') is False, ia)
    R.check('Position mit Daten: aktuelle Datei (versionId, Quelle customer, fileUrl), keine Aktion',
            (ib.get('currentFile') or {}).get('versionId') == pb['versionId'] and ib['currentFile']['source'] == 'customer'
            and ib['currentFile']['fileUrl'] == f"/store-api{base}/line-item/{pb['lineItemId']}/file" and ib.get('nextAction') is None and ib.get('contactEmail'), ib)
    R.check('Kundensicht: keine Checkliste, kein Prüfbericht, keine Notizen', not any(k in json.dumps(view) for k in ('checklist', 'deepCheck', '"note"', 'purchase')), sorted(ib))
    if valid:
        R.check('Schema Kundenkonto (Bestellung)', not valid(view, 'account-artwork.schema.json'), valid(view, 'account-artwork.schema.json'))
    st, raw = s('GET', f"{base}/line-item/{pb['lineItemId']}/file")
    R.check('aktuelle Datei herunterladen: PDF', st == 200 and isinstance(raw, bytes) and raw.startswith(b'%PDF'), st)
    st, r = s('GET', f"{base}/line-item/{pa['lineItemId']}/file")
    R.check('noch keine Datei: 404 PROBA__LINE_ITEM_NOT_FOUND', st == 404 and code(r) == 'PROBA__LINE_ITEM_NOT_FOUND', (st, r))

    # neue Daten aus dem Konto (U8): Upload mit Target orderLineItemId, dann attach
    st, r = other.upload('fremd.pdf', pdf(1000, 700, bleed=5), {'orderLineItemId': pa['lineItemId']})
    R.check('Upload mit fremder Position als Ziel: 404', st == 404 and code(r) == 'PROBA__LINE_ITEM_NOT_FOUND', (st, r))
    st, up = s.upload('neu.pdf', pdf(1000, 700, bleed=5), {'orderLineItemId': pa['lineItemId']})
    R.check('Upload mit Target orderLineItemId: Sollwerte der Position (1000 × 700)', st == 200 and any(x['key'] == 'format.size' and x['status'] == 'ok' for x in up['quickCheck']['results']), up)
    st, r = s('POST', f"{base}/line-item/{pa['lineItemId']}/attach", {'uploadId': up['id']})
    R.check('attach ohne currentVersionId: 400 PROBA__REQUEST_INVALID', st == 400 and code(r) == 'PROBA__REQUEST_INVALID', (st, r))
    st, r = s('POST', f"{base}/line-item/{pa['lineItemId']}/attach", {'uploadId': up['id'], 'currentVersionId': pb['versionId']})
    R.check('attach mit veralteter Version: 409 PROBA__VERSION_OUTDATED mit meta.item', st == 409 and code(r) == 'PROBA__VERSION_OUTDATED' and 'item' in r['errors'][0].get('meta', {}), (st, r))
    st, item = s('POST', f"{base}/line-item/{pa['lineItemId']}/attach", {'uploadId': up['id'], 'currentVersionId': None, 'acknowledgements': acks(up)})
    R.check('attach: neue Version (Quelle customer), Status aus der Einordnung, keine Aktion mehr',
            st == 200 and (item.get('currentFile') or {}).get('fileName') == 'neu.pdf' and item['currentFile']['source'] == 'customer'
            and item['status'] in ('checking', 'manual_review', 'approved') and item['nextAction'] is None, (st, item))
    chan = mysql(f"SELECT JSON_UNQUOTE(JSON_EXTRACT(new_value, '$.channel')) FROM ld_proba_log WHERE artwork_id = UNHEX('{pa['id']}') AND action = 'file.added'").stdout.split()
    R.check('Protokoll: Kunde im Konto (channel account, Akteur Kunde)', chan == ['account'], chan)
    if valid and st == 200:
        R.check('Schema Kundenkonto (Position nach attach)', not valid(item, 'account-artwork.schema.json#/$defs/item'), valid(item, 'account-artwork.schema.json#/$defs/item'))

    # Übersicht ohne Handlungsbedarf (Store-API 0.7.1, F5/Q45): früheste Position als status
    st, sm = s('GET', f"{base}/artwork?orderIds[]={o['id']}")
    row = (sm.get('orders') or [{}])[0] if st == 200 else {}
    R.check('Übersicht ohne Aktion: open 0, nextAction null, status = frühester Stand',
            row.get('open') == 0 and row.get('nextAction') is None and row.get('status') in ('checking', 'manual_review', 'approved'), (st, sm))
    if valid and st == 200:
        R.check('Schema Kundenkonto (Übersicht 0.7.1)', not valid(row, 'account-artwork.schema.json#/$defs/summary'), valid(row, 'account-artwork.schema.json#/$defs/summary'))

    # Korrekturabzug im Konto (Q37): Hochladen gesperrt, freigeben über die Position, Mail-Link danach entschieden
    r = kernel({'action': 'approvalRequest', 'artworkId': pb['id'], 'versionId': pb['versionId'], 'text': 'Bitte prüfen Sie den Abzug.'})
    token = (r.get('result') or {}).get('token')
    st, view = s('GET', f"{base}/order/{o['id']}/artwork")
    ib = next((i for i in view.get('items', []) if i['orderLineItemId'] == pb['lineItemId']), {})
    R.check('Korrekturabzug offen: approve, canUpload false (awaiting_approval)',
            ib.get('nextAction') == 'approve' and ib.get('canUpload') is False and ib.get('uploadBlockedReason') == 'awaiting_approval', ib)
    st, r = s('POST', f"{base}/line-item/{pb['lineItemId']}/attach", {'uploadId': up['id'], 'currentVersionId': pb['versionId']})
    R.check('attach bei offener Freigabe: 409 PROBA__UPLOAD_NOT_ALLOWED (awaiting_approval)',
            st == 409 and code(r) == 'PROBA__UPLOAD_NOT_ALLOWED' and r['errors'][0].get('meta', {}).get('uploadBlockedReason') == 'awaiting_approval', (st, r))
    st, ap = s('GET', f"{base}/line-item/{pb['lineItemId']}/approval")
    R.check('Freigabe im Konto: open, Vorschau über die Konto-Route', st == 200 and ap.get('state') == 'open' and ap['proof']['versionId'] == pb['versionId']
            and ap['proof']['preview']['fileUrl'] == f"/store-api{base}/line-item/{pb['lineItemId']}/approval/file", (st, ap))
    if valid and st == 200:
        R.check('Schema approval (Konto)', not valid(ap, 'approval.schema.json'), valid(ap, 'approval.schema.json'))
    st, r = other('GET', f"{base}/line-item/{pb['lineItemId']}/approval")
    R.check('fremde Freigabe: 404', st == 404, (st, r))
    st, raw = s('GET', f"{base}/line-item/{pb['lineItemId']}/approval/file")
    R.check('Datei des Korrekturabzugs im Konto: PDF', st == 200 and isinstance(raw, bytes) and raw.startswith(b'%PDF'), st)
    st, r = s('GET', f"{base}/line-item/{pa['lineItemId']}/approval")
    R.check('ohne Korrekturabzug: 404 PROBA__APPROVAL_NOT_OPEN', st == 404 and code(r) == 'PROBA__APPROVAL_NOT_OPEN', (st, r))
    if st == 404 and ap.get('state') == 'open':
        st, res = s('POST', f"{base}/line-item/{pb['lineItemId']}/approval/decide", {'versionId': pb['versionId'], 'decision': 'approve',
            'approvalTextHash': ap['approvalText']['hash'], 'acknowledgements': [{'key': x['key']} for x in ap.get('acknowledgements', [])], 'name': 'Proba Shoptest'})
        R.check('freigeben im Konto: approved', st == 200 and res.get('state') == 'approved' and res['decision']['name'] == 'Proba Shoptest', (st, res))
        R.check('Position approved, Protokoll channel account',
                artworks(o['id'])[b]['status'] == 'approved'
                and mysql(f"SELECT JSON_UNQUOTE(JSON_EXTRACT(new_value, '$.channel')) FROM ld_proba_log WHERE artwork_id = UNHEX('{pb['id']}') AND action = 'approval.approved'").stdout.split() == ['account'])
        if token:
            st, link = s('GET', f'/ld-proba/approval/{token}')
            R.check('Mail-Link danach entschieden (approved)', st == 200 and link.get('state') == 'approved', (st, link.get('state') if isinstance(link, dict) else link))
        st, res = s('POST', f"{base}/line-item/{pb['lineItemId']}/approval/decide", {'versionId': pb['versionId'], 'decision': 'approve', 'approvalTextHash': ap['approvalText']['hash']})
        R.check('zweite Entscheidung: 410 PROBA__APPROVAL_DECIDED', st == 410 and code(res) == 'PROBA__APPROVAL_DECIDED', (st, res))


def test_portal():
    section('Freigaben für das Partnerportal (CustomerApprovalService, INTEGRATION.md 3.1)')
    valid = schema_validator()
    mysql = lambda q: sh('mysql', '--default-character-set=utf8mb4', '-uroot', '-proot', 'shopware', '-N', '-e', q)
    s = Store(KEY)
    cid = s.customer(ADMIN)
    CUSTOMERS.append(cid)
    li = s.mensura(FOLIE, 1000, 1000, per=1, datencheck='check')
    st, up = s.upload('datei.pdf', pdf(1000, 1000, bleed=2), {'lineItemId': li})
    s('PATCH', f'/ld-proba/cart/line-item/{li}/artwork', {'uploadIds': [up['id']], 'acknowledgements': [{'uploadId': up['id'], 'key': x['key']} for x in up['quickCheck']['results'] if x.get('customerApproval')]})
    o = order(s)
    if not o:
        return
    p = artworks(o['id'])[li]
    r = kernel({'action': 'approvalRequest', 'artworkId': p['id'], 'versionId': p['versionId'], 'text': 'Bitte prüfen.'})
    token = (r.get('result') or {}).get('token')
    portal = lambda call, **kw: kernel({'action': 'portal', 'call': call, 'orderId': o['id'], **kw}).get('result') or {}
    foreign = [uuid.uuid4().hex]

    lst = portal('list', customerIds=[cid, foreign[0]], filter={'state': 'open'})
    item = (lst.get('items') or [{}])[0]
    R.check('list (offen): genau die Freigabe der Position mit Bestellung, Version, Datei, Ablauf',
            lst.get('total') == 1 and item.get('lineItemId') == p['lineItemId'] and item.get('orderNumber') == o['orderNumber']
            and item.get('state') == 'open' and item.get('versionNumber') == 1 and item.get('fileName') == 'datei.pdf' and item.get('decidedAt') is None, lst)
    R.check('list für fremde Kunden bzw. ohne Kunden: leer', portal('list', customerIds=foreign).get('total') == 0 and portal('list', customerIds=[]).get('total') == 0)
    aid = item.get('approvalId')
    view = portal('view', approvalId=aid, customerIds=[cid], fileBase='/store-api/ld-partnerportal/approvals/' + str(aid))
    R.check('viewById: approval.schema.json, Datei über die Route des Aufrufers, orderId und lineItemId (3.1.1)', view.get('state') == 'open'
            and (view.get('proof') or {}).get('preview', {}).get('fileUrl') == f'/store-api/ld-partnerportal/approvals/{aid}/file'
            and view.get('orderId') == o['id'] and view.get('lineItemId') == p['lineItemId'], view)
    if valid and view.get('state'):
        R.check('Schema approval (Portal)', not valid(view, 'approval.schema.json'), valid(view, 'approval.schema.json'))
    R.check('viewById ohne fileBase: fileUrl null', (portal('view', approvalId=aid, customerIds=[cid]).get('proof') or {}).get('preview', {}).get('fileUrl') is None)
    R.check('viewById fremd: 404 PROBA__APPROVAL_INVALID', portal('view', approvalId=aid, customerIds=foreign) == {'error': 'PROBA__APPROVAL_INVALID', 'status': 404, 'meta': []})
    f = portal('file', approvalId=aid, customerIds=[cid])
    R.check('fileById: Datei als Strom (PDF)', f.get('head') == '%PDF-' and f.get('size', 0) > 0, f)
    body = {'versionId': p['versionId'], 'decision': 'reject', 'comment': 'Bitte Logo größer', 'uploadIds': [uuid.uuid4().hex], 'approvalTextHash': (view.get('approvalText') or {}).get('hash')}
    bad = portal('decide', approvalId=aid, customerIds=[cid], body=body)
    R.check('decideById mit unbekanntem uploadIds[]: Fehler vom Upload, nicht UPLOAD_NOT_ALLOWED, Freigabe bleibt offen', bad.get('error') not in (None, 'PROBA__UPLOAD_NOT_ALLOWED')
            and portal('view', approvalId=aid, customerIds=[cid]).get('state') == 'open', bad)
    R.check('decideById fremd: 404', portal('decide', approvalId=aid, customerIds=foreign, body=body).get('error') == 'PROBA__APPROVAL_INVALID')
    res = portal('decide', approvalId=aid, customerIds=[cid], body={'versionId': p['versionId'], 'decision': 'approve', 'approvalTextHash': (view.get('approvalText') or {}).get('hash'),
        'acknowledgements': [{'key': x['key']} for x in view.get('acknowledgements', [])], 'name': 'Proba Shoptest'})
    R.check('decideById freigeben: approved, Position approved, mit orderId', res.get('state') == 'approved' and res.get('orderId') == o['id']
            and artworks(o['id'])[li]['status'] == 'approved', res)
    chan = mysql(f"SELECT JSON_UNQUOTE(JSON_EXTRACT(new_value, '$.channel')) FROM ld_proba_log WHERE artwork_id = UNHEX('{p['id']}') AND action = 'approval.approved'").stdout.split()
    R.check('Protokoll channel portal', chan == ['portal'], chan)
    R.check('list: entschieden statt offen', portal('list', customerIds=[cid], filter={'state': 'open'}).get('total') == 0
            and (portal('list', customerIds=[cid], filter={'state': 'decided'}).get('items') or [{}])[0].get('state') == 'approved')
    if token:
        st, link = s('GET', f'/ld-proba/approval/{token}')
        R.check('Mail-Link danach entschieden', st == 200 and link.get('state') == 'approved', link.get('state') if isinstance(link, dict) else link)

    # Ablehnen mit neuer Datei über das Portal (Kanal portal): zweite Bestellung, Upload mit target.orderLineItemId, uploadIds[]
    li2 = s.mensura(FOLIE, 1000, 1000, per=1, datencheck='check')
    st, up1 = s.upload('datei.pdf', pdf(1000, 1000, bleed=2), {'lineItemId': li2})
    s('PATCH', f'/ld-proba/cart/line-item/{li2}/artwork', {'uploadIds': [up1['id']], 'acknowledgements': [{'uploadId': up1['id'], 'key': x['key']} for x in up1['quickCheck']['results'] if x.get('customerApproval')]})
    o2 = order(s)
    if not o2:
        return
    p2 = artworks(o2['id'])[li2]
    kernel({'action': 'approvalRequest', 'artworkId': p2['id'], 'versionId': p2['versionId'], 'text': 'Bitte prüfen.'})
    portal2 = lambda call, **kw: kernel({'action': 'portal', 'call': call, 'orderId': o2['id'], 'contextCustomerId': cid, **kw}).get('result') or {}
    aid2 = ((portal2('list', customerIds=[cid], filter={'state': 'open'}).get('items') or [{}])[0]).get('approvalId')
    view2 = portal2('view', approvalId=aid2, customerIds=[cid])
    st, up2 = s.upload('neu.pdf', pdf(1000, 1000, bleed=2, content='0 0 0 1 k 10 10 50 50 re f'), {'orderLineItemId': p2['lineItemId']})
    R.check('Upload mit target.orderLineItemId für die Position', st in (200, 201) and up2.get('id'), (st, up2))
    res2 = portal2('decide', approvalId=aid2, customerIds=[cid], body={'versionId': p2['versionId'], 'decision': 'reject', 'uploadIds': [up2.get('id')],
        'acknowledgements': [{'uploadId': up2.get('id'), 'key': x['key']} for x in (up2.get('quickCheck') or {}).get('results', []) if x.get('customerApproval')],
        'approvalTextHash': (view2.get('approvalText') or {}).get('hash')})
    after = artworks(o2['id'])[li2]
    R.check('decideById reject mit uploadIds[] (ohne Kommentar): abgelehnt, neue Version, Position nicht mehr auf der alten Datei', res2.get('state') == 'rejected'
            and after['versionId'] != p2['versionId'], (res2, after))
    src = mysql(f"SELECT source FROM ld_proba_artwork_file WHERE artwork_id = UNHEX('{p2['id']}') ORDER BY created_at DESC LIMIT 1").stdout.split()
    R.check('neue Version mit Quelle portal', src == ['portal'], src)


def test_reorder():
    section('Nachbestellung aus dem Partnerportal: Druckdaten übernehmen (Q49, proba.artwork.reused)')
    valid = schema_validator()
    s = Store(KEY)
    cid = s.customer(ADMIN)
    CUSTOMERS.append(cid)
    src = s.mensura(ALU, 1000, 700, per=5)
    st, up = s.upload('plakat-alt.pdf', pdf(1000, 700, bleed=2), {'lineItemId': src})
    s('PATCH', f'/ld-proba/cart/line-item/{src}/artwork', {'uploadIds': [up['id']], 'acknowledgements': [{'uploadId': up['id'], 'key': x['key']} for x in up['quickCheck']['results'] if x.get('customerApproval')]})
    nodata = s.mensura(ALU, 1000, 700, per=5)
    s('PATCH', f'/ld-proba/cart/line-item/{nodata}/artwork', {'delivery': 'later'})
    o1 = order(s)
    if not o1:
        return
    p = artworks(o1['id'])[src]
    if p['status'] != 'approved':
        kernel({'action': 'approve', 'artworkId': p['id'], 'versionId': p['versionId']})
    p = artworks(o1['id'])[src]
    R.check('Quelle freigegeben', p['status'] == 'approved', p)

    same = s.mensura(ALU, 1000, 700, per=20)
    other = s.mensura(ALU, 1000, 500, per=5)
    missing = s.mensura(ALU, 1000, 700, per=5)
    for li in (same, other, missing):
        s('PATCH', f'/ld-proba/cart/line-item/{li}/artwork', {'delivery': 'later'})
    o2 = order(s)
    if not o2:
        return
    a2 = artworks(o2['id'])
    ids = {k: a2[k]['lineItemId'] for k in (same, other, missing)}
    old = {k: v['lineItemId'] for k, v in artworks(o1['id']).items()}
    payload = {'eventId': uuid.uuid4().hex, 'name': 'ld_partnerportal.reorder.placed', 'orderId': o2['id'], 'actorType': 'customer', 'actor': cid,
               'data': {'sourceOrderId': o1['id'],
                        'mapping': {ids[same]: old[src], ids[other]: old[src], ids[missing]: old[nodata]},
                        'artwork': {ids[same]: 'reuse', ids[other]: 'reuse', ids[missing]: 'reuse'}}}
    r = kernel({'action': 'reorderPlaced', 'payload': payload})
    ev = [e for e in r.get('events', []) if e['orderId'] == o2['id']]
    reused = {e['artworkId']: e for e in ev if e['name'] == 'reused'}
    a2 = artworks(o2['id'])
    R.check('gleiche Sollwerte (andere Menge): approved, neue Version', a2[same]['status'] == 'approved' and a2[same]['versionId'], a2[same])
    R.check('geänderte Höhe: manual_review', a2[other]['status'] == 'manual_review', a2[other])
    R.check('Quelle ohne freigegebene Daten: bleibt missing', a2[missing]['status'] == 'missing' and not a2[missing]['versionId'], a2[missing])
    e1 = reused.get(a2[same]['id'], {})
    R.check('Ereignis reused: Quelle, Version, Dateiname, sameTarget', (e1.get('reuse') or {}).get('sourceOrderNumber') == o1['orderNumber']
            and e1['reuse'].get('sameTarget') is True and e1['reuse'].get('changed') == [] and e1.get('fileName') == 'plakat-alt.pdf'
            and e1.get('status') == 'approved' and e1.get('versionNumber') == 1, e1)
    R.check('Ereignis reused (geändert): changed heightMm', (reused.get(a2[other]['id'], {}).get('reuse') or {}).get('changed') == ['heightMm'], reused.get(a2[other]['id']))
    R.check('kein Ereignis reused ohne Daten', a2[missing]['id'] not in reused, list(reused))
    sc = [e for e in ev if e['name'] == 'status_changed' and e['artworkId'] == a2[same]['id']]
    R.check('status_changed nach reused (approved, reason reorder_reused)', sc and sc[-1]['status'] == 'approved' and sc[-1].get('reason') == 'reorder_reused', sc)
    r = kernel({'action': 'reorderPlaced', 'payload': payload})
    R.check('dasselbe Ereignis nochmal: nichts doppelt', not [e for e in r.get('events', []) if e['orderId'] == o2['id']], r.get('events'))

    akte = kernel({'action': 'artwork', 'artworkId': a2[same]['id']}).get('result') or {}
    R.check('Akte: reuse mit Quelle, Datei als Version 1 (source reorder, alter Name)', (akte.get('reuse') or {}).get('sourceOrderNumber') == o1['orderNumber']
            and akte['reuse'].get('fileName') == 'plakat-alt.pdf' and akte['reuse'].get('sourceVersionNumber') == 1
            and any(f.get('source') == 'reorder' and f.get('fileName') == 'plakat-alt.pdf' for f in akte.get('files', [])), {k: akte.get(k) for k in ('reuse', 'files')})
    akte3 = kernel({'action': 'artwork', 'artworkId': a2[missing]['id']}).get('result') or {}
    R.check('Akte ohne Daten: reorderWithoutData, reuse null', (akte3.get('reorderWithoutData') or {}).get('sourceOrderNumber') == o1['orderNumber'] and akte3.get('reuse') is None, akte3.get('reorderWithoutData'))
    if valid:
        R.check('Schema Akte (0.10)', not valid(akte, 'admin-artwork.schema.json'), valid(akte, 'admin-artwork.schema.json'))
    lst = kernel({'action': 'list', 'area': 'freigabe', 'request': {'term': o2['orderNumber']}}).get('result') or {}
    row = next((i for i in lst.get('items', []) if i.get('artworkId') == a2[same]['id']), {})
    R.check('Liste Freigabe: Chip reuse', (row.get('reuse') or {}).get('sourceOrderNumber') == o1['orderNumber'] and row['reuse'].get('sameTarget') is True, row.get('reuse'))

    st, view = s('GET', f"/ld-proba/account/order/{o2['id']}/artwork")
    item = next((i for i in view.get('items', []) if i['orderLineItemId'] == ids[same]), {}) if st == 200 else {}
    R.check('Kundenkonto: reuse und alte Datei mit Namen (source reorder)', (item.get('reuse') or {}).get('sourceOrderNumber') == o1['orderNumber']
            and (item.get('currentFile') or {}).get('fileName') == 'plakat-alt.pdf' and item['currentFile'].get('source') == 'reorder', item)
    if valid and st == 200:
        R.check('Schema Kundenkonto (0.7.2)', not valid(view, 'account-artwork.schema.json'), valid(view, 'account-artwork.schema.json'))
    st, raw = s('GET', f"/ld-proba/account/line-item/{ids[same]}/file")
    R.check('übernommene Datei herunterladbar (PDF)', st == 200 and isinstance(raw, bytes) and raw.startswith(b'%PDF'), st)


def test_production_return():
    section('Zurück aus der Produktion: opus.step.rerouted mit toDataCheck (Q50, Opus 0.8)')
    valid = schema_validator()
    s = Store(KEY)
    CUSTOMERS.append(s.guest(ADMIN))
    li = s.mensura(FOLIE, 1000, 1000, per=2, datencheck='check')
    st, up = s.upload('folie.pdf', pdf(1000, 1000, bleed=2), {'lineItemId': li})
    s('PATCH', f'/ld-proba/cart/line-item/{li}/artwork', {'uploadIds': [up['id']], 'acknowledgements': [{'uploadId': up['id'], 'key': x['key']} for x in up['quickCheck']['results'] if x.get('customerApproval')]})
    o = order(s)
    if not o:
        return
    p = artworks(o['id'])[li]
    line = p['lineItemId']
    OPUS_LINES.append(line)

    def values(event_id, version, to_data_check=True):
        return {'name': 'opus.step.rerouted', 'eventId': event_id, 'occurredAt': '2026-12-04T09:30:00+01:00',
                'actor': {'type': 'user', 'name': 'Max Muster', 'userId': None}, 'jobId': uuid.uuid4().hex, 'jobNumber': o['orderNumber'] + '-1',
                'orderId': o['id'], 'lineItemId': line, 'stationName': 'Laminieren', 'note': 'Schnittkontur fehlt',
                'reroute': {'toStationName': 'Datenprüfung', 'reasonCode': 'data_error', 'reason': 'Daten fehlerhaft: Schnittkontur fehlt',
                            'toDataCheck': to_data_check, 'versionId': version}}

    ev1 = uuid.uuid4().hex
    r = kernel({'action': 'opusRerouted', 'values': values(ev1, p['versionId'])})
    R.check('noch nicht übergeben: nichts geändert', r['ok'] and artworks(o['id'])[li]['status'] == p['status'], r)
    if artworks(o['id'])[li]['status'] != 'approved':
        kernel({'action': 'approve', 'artworkId': p['id'], 'versionId': p['versionId']})
    ta = kernel({'action': 'target', 'artworkId': p['id']})['result']
    intern = None if by_ordo(ta) else next((x['id'] for x in ta.get('choices', []) if x['internal']), None)
    r = kernel({'action': 'release', 'artworkId': p['id'], 'versionId': p['versionId'], 'supplierId': intern})
    R.check('übergeben (released)', r['ok'] and artworks(o['id'])[li]['status'] == 'released', r)

    r = kernel({'action': 'opusRerouted', 'values': values(uuid.uuid4().hex, p['versionId'], to_data_check=False)})
    R.check('Umleiten ohne toDataCheck: bleibt released', artworks(o['id'])[li]['status'] == 'released', r.get('events'))
    r = kernel({'action': 'opusRerouted', 'values': values(uuid.uuid4().hex, 'ffff' + p['versionId'][4:])})
    R.check('fremde Version: bleibt released', artworks(o['id'])[li]['status'] == 'released', r.get('events'))

    ev2 = uuid.uuid4().hex
    r = kernel({'action': 'opusRerouted', 'values': values(ev2, p['versionId'])})
    sc = [e for e in r.get('events', []) if e['name'] == 'status_changed' and e['artworkId'] == p['id']]
    R.check('Rückmeldung: released → manual_review, status_changed (production_data_error)', artworks(o['id'])[li]['status'] == 'manual_review'
            and sc and sc[-1]['previousStatus'] == 'released' and sc[-1]['status'] == 'manual_review' and sc[-1].get('reason') == 'production_data_error', sc)
    R.check('keine Nachricht an den Kunden', not [e for e in r.get('events', []) if e['name'] in ('rejected', 'question')], r.get('events'))
    r = kernel({'action': 'opusRerouted', 'values': values(ev2, p['versionId'])})
    R.check('dasselbe Ereignis nochmal: nichts doppelt', not [e for e in r.get('events', []) if e.get('artworkId') == p['id']], r.get('events'))

    akte = kernel({'action': 'artwork', 'artworkId': p['id']}).get('result') or {}
    pr = akte.get('productionReturn') or {}
    R.check('Akte: productionReturn (Station, Grund, wer, Version 1, count 1)', pr.get('stationName') == 'Laminieren' and pr.get('reason') == 'Daten fehlerhaft: Schnittkontur fehlt'
            and pr.get('actorName') == 'Max Muster' and pr.get('versionNumber') == 1 and pr.get('count') == 1 and 'eventIds' not in pr, pr)
    acts = [x['action'] for x in akte.get('log', [])]
    R.check('Protokoll: production_returned einmal, production_return_ignored zweimal (nicht übergeben, fremde Version)', acts.count('artwork.production_returned') == 1
            and acts.count('artwork.production_return_ignored') == 2, acts)
    R.check('Akte: wieder freigeben erlaubt', 'approve' in akte.get('allowedActions', []), akte.get('allowedActions'))
    if valid:
        R.check('Schema Akte (0.11)', not valid(akte, 'admin-artwork.schema.json'), valid(akte, 'admin-artwork.schema.json'))
    lst = kernel({'action': 'list', 'area': 'pruefung', 'request': {'term': o['orderNumber']}}).get('result') or {}
    row = next((i for i in lst.get('items', []) if i.get('artworkId') == p['id']), {})
    R.check('Liste Prüfung: Chip productionReturn', (row.get('productionReturn') or {}).get('stationName') == 'Laminieren', row.get('productionReturn'))
    if valid and lst:
        R.check('Schema Liste (0.11)', not valid(lst, 'admin-queue.schema.json'), valid(lst, 'admin-queue.schema.json'))

    kernel({'action': 'approve', 'artworkId': p['id'], 'versionId': p['versionId']})
    r = kernel({'action': 'release', 'artworkId': p['id'], 'versionId': p['versionId'], 'supplierId': intern})
    rel = [e for e in r.get('events', []) if e['name'] == 'released']
    R.check('wieder übergeben ohne neue Datei: released, gleiche versionId', r['ok'] and rel and rel[0].get('versionId') == p['versionId'], r)
    akte = kernel({'action': 'artwork', 'artworkId': p['id']}).get('result') or {}
    lst = kernel({'action': 'list', 'area': 'freigabe', 'request': {'term': o['orderNumber']}}).get('result') or {}
    row = next((i for i in lst.get('items', []) if i.get('artworkId') == p['id']), {})
    R.check('danach: Akte behält productionReturn, Liste ohne Chip', (akte.get('productionReturn') or {}).get('count') == 1 and row.get('productionReturn') is None, (akte.get('productionReturn'), row))


def test_payment_hold():
    section('Zahlungstor bei Vorkasse: paymentHold (Q51, Admin-API 0.12, Ordo 1.1)')
    valid = schema_validator()
    s = Store(KEY)
    CUSTOMERS.append(s.guest(ADMIN))
    a = s.mensura(FOLIE, 1000, 1000, per=1, datencheck='check')   # später: missing, Prüfung nicht begonnen
    b = s.mensura(FOLIE, 1000, 1000, per=1, datencheck='kein')    # Datei ohne Beschnitt, kein Datencheck: manual_review, nie Tiefenprüfung
    c = s.mensura(FOLIE, 1000, 1000, per=1, datencheck='kein')    # Datei ok: approved (Prüfung beendet)
    s('PATCH', f'/ld-proba/cart/line-item/{a}/artwork', {'delivery': 'later'})
    for li, data in ((b, pdf(1000, 1000, bleed=0)), (c, pdf(1000, 1000, bleed=2))):
        st, up = s.upload('datei.pdf', data, {'lineItemId': li})
        s('PATCH', f'/ld-proba/cart/line-item/{li}/artwork', {'uploadIds': [up['id']], 'acknowledgements': [{'uploadId': up['id'], 'key': x['key']} for x in up['quickCheck']['results'] if x.get('customerApproval')]})
    o = order(s, clear_payment=False)   # nur hier soll das Zahlungstor greifen
    if not o:
        return
    arts = artworks(o['id'])
    R.check('Ausgangslage: missing, manual_review, approved', [arts[x]['status'] for x in (a, b, c)] == ['missing', 'manual_review', 'approved'], arts)

    def akte(li):
        return kernel({'action': 'artwork', 'artworkId': arts[li]['id']}).get('result') or {}

    def acts(li):
        return [x['action'] for x in akte(li).get('log', [])]

    def event(name, event_id, actor=None):
        return kernel({'action': 'paymentEvent', 'name': name, 'values': {
            'orderId': o['id'], 'eventId': event_id, 'occurredAt': '2026-12-05T10:15:00+01:00', 'cleared': name.endswith('cleared'),
            'reason': 'marked_paid' if name.endswith('cleared') else None, 'actor': actor or {'type': 'system', 'userId': None, 'name': None}}})

    # Lesedienst (nur über den Container): Ersatzdienst, wenn Ordo ihn (noch) nicht hat
    r = kernel({'action': 'paymentClearance', 'orderId': o['id'], 'fake': {'cleared': False, 'reason': None, 'at': None}})
    real = (r.get('result') or {}).get('realService') is True
    if real:
        print('  (Ordo liefert ordo.payment_clearance selbst: Ersatzdienst nicht geprüft)')
    else:
        R.check('Lesedienst cleared false → nicht geklärt', (r.get('result') or {}).get('clearance', {}).get('cleared') is False, r)
        r = kernel({'action': 'paymentClearance', 'orderId': o['id'], 'fake': 'throw'})
        R.check('Lesedienst wirft → gilt als geklärt', (r.get('result') or {}).get('clearance', {}).get('cleared') is True, r)
        r = kernel({'action': 'paymentClearance', 'orderId': o['id']})
        R.check('ohne Ordo-Dienst → geklärt', (r.get('result') or {}).get('clearance', {}).get('cleared') is True, r)

    first = akte(a).get('paymentHold')
    if first:
        # Ordo hält schon beim Bestellabschluss an (Vorkasse offen): alle Positionen, Protokoll payment_hold_set
        R.check('Bestellabschluss mit Ordo: alle Positionen angehalten', all(akte(x).get('paymentHold') for x in (a, b, c)), first)
        event('ordo.order.payment_cleared', uuid.uuid4().hex)
    else:
        R.check('ohne Ordo-Lesedienst: nichts angehalten', not any(akte(x).get('paymentHold') for x in (a, b, c)), None)

    ev1 = uuid.uuid4().hex
    r = event('ordo.order.payment_withdrawn', ev1)
    R.check('payment_withdrawn: Positionen ohne begonnene Prüfung angehalten (missing, manual_review), approved nicht',
            r['ok'] and akte(a).get('paymentHold') and akte(b).get('paymentHold') and akte(c).get('paymentHold') is None, r)
    R.check('kein Statuswechsel, keine Nachricht', not [e for e in r.get('events', []) if e.get('orderId') == o['id']], r.get('events'))
    R.check('Protokoll: payment_hold_set bzw. payment_hold_ignored', 'artwork.payment_hold_set' in acts(b) and 'artwork.payment_hold_ignored' in acts(c), (acts(b), acts(c)))
    ak = akte(b)
    R.check('Akte: paymentHold {since}, Bereich eingang, Status bleibt manual_review', (ak.get('paymentHold') or {}).get('since') and ak.get('area') == 'eingang'
            and ak.get('status') == 'manual_review', {k: ak.get(k) for k in ('paymentHold', 'area', 'status')})
    R.check('Akte: allowedActions nur note, upload', set(ak.get('allowedActions', [])) <= {'note', 'upload'} and 'note' in ak.get('allowedActions', []), ak.get('allowedActions'))
    if valid:
        R.check('Schema Akte (0.12)', not valid(ak, 'admin-artwork.schema.json'), valid(ak, 'admin-artwork.schema.json'))

    for name, cmd in (('Fehlermeldung', {'action': 'reject', 'text': 'Test'}), ('Rückfrage', {'action': 'question', 'text': 'Test'}),
                      ('Freigeben', {'action': 'approve'}), ('Korrekturabzug', {'action': 'approvalRequest'})):
        r = kernel({**cmd, 'artworkId': arts[b]['id'], 'versionId': arts[b]['versionId']})
        R.check(f'{name} gesperrt: 409 PROBA__PAYMENT_HOLD', not r['ok'] and r.get('code') == 'PROBA__PAYMENT_HOLD' and r.get('status') == 409, r)
    R.check('approved ohne Kennzeichen: Übergabe weiter möglich', 'release' in akte(c).get('allowedActions', []), akte(c).get('allowedActions'))
    r = kernel({'action': 'note', 'artworkId': arts[b]['id'], 'text': 'Kunde zahlt per Überweisung'})
    R.check('Notiz erlaubt', r['ok'], r)

    r = kernel({'action': 'staffUpload', 'artworkId': arts[a]['id'], 'versionId': None, 'fileName': 'folie.pdf', 'data': b64(pdf(1000, 1000, bleed=2)), 'reason': 'staff_correction'})
    na = artworks(o['id'])[a]
    R.check('neue Datei angenommen (Version, Schnellprüfung), noch angehalten', r['ok'] and na['versionId'] and akte(a).get('paymentHold'), r)
    rep = kernel({'action': 'fileReport', 'fileId': na['versionId']})['result']
    R.check('neue Datei: keine Tiefenprüfung eingeplant', rep['report'] is None, rep['report'])

    lst = kernel({'action': 'list', 'area': 'eingang', 'request': {'term': o['orderNumber']}}).get('result') or {}
    rows = {i['artworkId']: i for i in lst.get('items', [])}
    R.check('Liste Eingang: beide angehaltenen Positionen mit paymentHold und nextAction', all((rows.get(arts[x]['id']) or {}).get('paymentHold') for x in (a, b))
            and rows[arts[b]['id']].get('area') == 'eingang' and rows[arts[b]['id']].get('nextAction') in ('Zahlung abwarten', 'Wait for payment'), rows)
    if valid and lst:
        R.check('Schema Liste (0.12)', not valid(lst, 'admin-queue.schema.json'), valid(lst, 'admin-queue.schema.json'))
    lst = kernel({'action': 'list', 'area': 'pruefung', 'request': {'term': o['orderNumber']}}).get('result') or {}
    R.check('Liste Prüfung: angehaltene Positionen fehlen', not [i for i in lst.get('items', []) if i['artworkId'] in (arts[a]['id'], arts[b]['id'])], lst.get('items'))
    for area, flag, want in (('eingang', True, {a, b}), ('eingang', False, set()), ('archiv', True, {a, b}), ('archiv', False, {c})):
        lst = kernel({'action': 'list', 'area': area, 'request': {'term': o['orderNumber'], 'filter': {'paymentHold': flag}}}).get('result') or {}
        got = {li for li in (a, b, c) if arts[li]['id'] in {i['artworkId'] for i in lst.get('items', [])}}
        R.check(f'Filter paymentHold {flag} im Bereich {area}', got == want, got)
    cnt = kernel({'action': 'counts'}).get('result') or {}
    R.check('Zähler: areas.eingang.paymentHold ≥ 2', (cnt.get('areas', {}).get('eingang', {}).get('paymentHold') or 0) >= 2, cnt.get('areas', {}).get('eingang'))
    if valid and cnt:
        R.check('Schema Zähler (0.12)', not valid(cnt, 'admin-queue.schema.json#/$defs/counts'), valid(cnt, 'admin-queue.schema.json#/$defs/counts'))

    n = acts(b).count('artwork.payment_hold_set')
    event('ordo.order.payment_withdrawn', ev1)
    R.check('dasselbe Ereignis nochmal: nichts doppelt', acts(b).count('artwork.payment_hold_set') == n, acts(b))

    ev2 = uuid.uuid4().hex
    r = event('ordo.order.payment_cleared', ev2, {'type': 'user', 'userId': None, 'name': 'Erika Muster'})
    ka, kb = akte(a), akte(b)
    R.check('payment_cleared: Kennzeichen gelöscht, Positionen zurück in ihren Bereichen', r['ok'] and ka.get('paymentHold') is None and kb.get('paymentHold') is None
            and kb.get('area') == 'pruefung' and ka.get('area') == 'pruefung', (ka.get('area'), kb.get('area'), ka.get('status')))
    rel = next((x for x in kb.get('log', []) if x['action'] == 'artwork.payment_hold_released'), {})
    R.check('Protokoll payment_hold_released mit Akteur aus Ordo', rel.get('actor') == 'Erika Muster' and (rel.get('newValue') or {}).get('paymentReason') == 'marked_paid', rel)
    R.check('Akte: wieder alle Aktionen (z. B. reject, approve)', {'reject', 'approve'} <= set(kb.get('allowedActions', [])), kb.get('allowedActions'))
    rep = kernel({'action': 'fileReport', 'fileId': na['versionId']})['result']
    R.check('Tiefenprüfung für die vorhandene Datei nachgeholt (Mit Datencheck)', (rep['report'] or {}).get('status') in ('queued', 'done'), rep['report'])
    n = acts(b).count('artwork.payment_hold_released')
    event('ordo.order.payment_cleared', ev2)
    R.check('dasselbe Ereignis nochmal: nichts doppelt', acts(b).count('artwork.payment_hold_released') == n, acts(b))
    if valid:
        R.check('Schema Akte nach Klärung', not valid(kb, 'admin-artwork.schema.json'), valid(kb, 'admin-artwork.schema.json'))

    event('ordo.order.payment_withdrawn', uuid.uuid4().hex)
    # a: Mitarbeiter-Version und Tiefenprüfung = begonnen; b: kein Datencheck, nichts gearbeitet = nicht begonnen
    R.check('erneut zurückgenommen: Position mit Mitarbeiter-Version läuft weiter, unberührte wieder angehalten',
            akte(a).get('paymentHold') is None and 'artwork.payment_hold_ignored' in acts(a) and akte(b).get('paymentHold'),
            (acts(a), acts(b), [f.get('deepCheck') for f in akte(b).get('files', [])], akte(b).get('checkOption')))
    event('ordo.order.payment_cleared', uuid.uuid4().hex)


def test_opus():
    section('Durchlauf mit Opus: Job ohne Datenprüfung, Version vor dem Start, Datentausch nach dem Start (uebergabe.md 5.1)')
    mysql = lambda q: sh('mysql', '--default-character-set=utf8mb4', '-uroot', '-proot', 'shopware', '-N', '-e', q)   # Sperrgründe mit Umlauten
    if mysql("SELECT active FROM plugin WHERE name = 'LdOpus'").stdout.strip() != '1':
        print('  (LdOpus nicht aktiv – Durchlauf mit Opus übersprungen)')
        return
    supplier_setup()
    if not opus_stations():
        return
    s = Store(KEY)
    CUSTOMERS.append(s.guest(ADMIN))
    li = s.mensura(FOLIE, 1000, 1000, per=1, datencheck='check')
    st, up = s.upload('datei.pdf', pdf(1000, 1000, bleed=2), {'lineItemId': li})
    s('PATCH', f'/ld-proba/cart/line-item/{li}/artwork', {'uploadIds': [up['id']], 'acknowledgements': [{'uploadId': up['id'], 'key': x['key']} for x in up['quickCheck']['results'] if x.get('customerApproval')]})
    o = order(s)
    if not o:
        return
    p = artworks(o['id'])[li]
    line = p['lineItemId']
    OPUS_LINES.append(line)

    def job():
        row = mysql(f"SELECT LOWER(HEX(id)), status, COALESCE(JSON_UNQUOTE(JSON_EXTRACT(exchange, '$.state')), '') FROM ld_opus_job WHERE order_line_item_id = UNHEX('{line}')").stdout.split('\t')
        if len(row) < 2:
            return None
        jid = row[0].strip()
        steps = [dict(zip(('id', 'code', 'status', 'blockReason'), r.split('\t'))) for r in mysql(
            f"SELECT LOWER(HEX(s.id)), st.code, s.status, COALESCE(s.block_reason, '') FROM ld_opus_job_step s JOIN ld_opus_station st ON st.id = s.station_id "
            f"WHERE s.job_id = UNHEX('{jid}') ORDER BY s.position").stdout.strip().split('\n') if r]
        versions = mysql(f"SELECT DISTINCT LOWER(HEX(artwork_version_id)) FROM ld_opus_job_file WHERE job_id = UNHEX('{jid}') AND superseded_at IS NULL AND kind = 'artwork'").stdout.split()
        return {'id': jid, 'status': row[1].strip(), 'exchange': row[2].strip() if len(row) > 2 else '', 'steps': steps, 'versions': versions}

    def upload_new(name):
        r = kernel({'action': 'staffUpload', 'artworkId': p['id'], 'versionId': kernel({'action': 'artwork', 'artworkId': p['id']})['result']['currentVersionId'],
                    'fileName': name, 'data': b64(pdf(1000, 1000, bleed=2, content='0 0 0 1 k 10 10 50 50 re f')), 'reason': 'customer_by_mail'})
        return r['result'] if r['ok'] else None

    def release(version):
        kernel({'action': 'approve', 'artworkId': p['id'], 'versionId': version})
        return kernel({'action': 'release', 'artworkId': p['id'], 'versionId': version, 'supplierId': intern})

    t = kernel({'action': 'target', 'artworkId': p['id']})['result']
    intern = None if by_ordo(t) else next((x['id'] for x in t.get('choices', []) if x['internal']), None)
    r = release(p['versionId'])
    j = job()
    # Opus hat keine Station data_check (Datenprüfung macht Proba; Standardweg RIP → Druck …, sw6-opus STATIONEN-START.md):
    # gibt es doch einen data_check-Schritt, muss er erledigt sein; Produktionsstart = erster Schritt danach
    production = lambda job_: [x for x in (job_ or {}).get('steps', []) if x['code'] != 'data_check']
    R.check('übergeben an INTERN (target opus): Opus legt einen Job an, Version übernommen, data_check-Schritt (falls da) erledigt',
            r['ok'] and r['result']['target'] == 'opus' and j is not None and j['steps'] and j['versions'] == [p['versionId']]
            and all(x['status'] == 'done' for x in j['steps'] if x['code'] == 'data_check'), (r.get('message'), j))
    if j is None or not production(j):
        return
    first = j['id']
    info = kernel({'action': 'exchangeInfo', 'artworkId': p['id'], 'lineItemId': line})['result']
    R.check('vor dem Start: Datentausch direkt (replace, started false)', info['mode'] == 'replace' and info['started'] is False, info)

    # vor dem Produktionsstart: neue Version ersetzt direkt, nach der Übergabe übernimmt Opus sie am selben Job
    v2 = upload_new('neu-vor-start.pdf')
    akte = kernel({'action': 'artwork', 'artworkId': p['id']})['result']
    R.check('neue Version vor dem Start: direkt ersetzt, Übergabe superseded', v2 and akte['currentVersionId'] == v2 and akte['status'] == 'manual_review'
            and all(h['status'] == 'superseded' for h in akte['handovers']), (akte['status'], [h['status'] for h in akte['handovers']]))
    r = release(v2)
    j = job()
    R.check('erneut übergeben: derselbe Job übernimmt die neue Version', r['ok'] and j['id'] == first and j['versions'] == [v2], (r.get('message'), j))

    # Produktionsstart: ersten Schritt (meist RIP) über Opus starten, opus.job.started kommt beim ersten gestarteten Schritt
    step = production(j)[0]
    st, res = ADMIN('POST', f"/_action/ld-opus/step/{step['id']}/start", {'expectedStatus': step['status']})
    info = kernel({'action': 'exchangeInfo', 'artworkId': p['id'], 'lineItemId': line})['result']
    R.check(f"Produktionsstart über Opus (erster Schritt {step['code']} gestartet): started true, Datentausch nur noch als Anfrage",
            st == 200 and info['started'] is True and info['mode'] == 'request', (st, res, info))

    # nach dem Start: Anfrage hält den Schritt an, Ablehnen gibt frei
    v3 = upload_new('neu-nach-start.pdf')
    akte = kernel({'action': 'artwork', 'artworkId': p['id']})['result']
    j = job()
    cur = next(x for x in j['steps'] if x['id'] == step['id'])
    R.check('Upload nach dem Start: exchange_requested, Opus hält den Schritt an (Klärung Datentausch)',
            akte['status'] == 'exchange_requested' and cur['status'] == 'blocked' and 'Datentausch' in cur['blockReason'] and j['exchange'] == 'requested', (akte['status'], cur, j['exchange']))
    kernel({'action': 'exchangeDecide', 'artworkId': p['id'], 'versionId': v3, 'decision': 'decline', 'text': 'Die Produktion läuft schon.'})
    j = job()
    cur = next(x for x in j['steps'] if x['id'] == step['id'])
    R.check('abgelehnt: Opus gibt den Schritt frei (wieder in Arbeit), Version bleibt', cur['status'] == 'in_progress' and j['versions'] == [v2], (cur, j['versions']))

    # Annehmen: angehalten bis zur Übergabe der neuen Version, dann übernimmt Opus und gibt frei
    v4 = upload_new('neu-angenommen.pdf')
    kernel({'action': 'exchangeDecide', 'artworkId': p['id'], 'versionId': v4, 'decision': 'accept', 'note': 'mit Produktion geklärt'})
    j = job()
    cur = next(x for x in j['steps'] if x['id'] == step['id'])
    R.check('angenommen: Schritt bleibt angehalten (Neue Daten in Prüfung), alte Version noch am Job',
            cur['status'] == 'blocked' and 'Neue Daten' in cur['blockReason'] and j['exchange'] == 'accepted' and j['versions'] == [v2], (cur, j['exchange'], j['versions']))
    r = release(v4)
    j = job()
    cur = next(x for x in j['steps'] if x['id'] == step['id'])
    R.check('neue Version übergeben: Opus übernimmt sie am selben Job und gibt den Schritt frei',
            r['ok'] and j['id'] == first and j['versions'] == [v4] and cur['status'] == 'in_progress', (r.get('message'), cur, j['versions']))


OPUS_LINES = []   # Positionen mit Opus-Job: Aufräumen prüft, dass nichts übrig bleibt


def opus_stations():
    """Opus bringt den Standardweg (RIP → Druck …) mit; eine Station data_check gibt es dort mit Absicht nicht (die
    Datenprüfung macht Proba, Runde 8). Nur falls gar keine aktive Station da ist, legt der Test eine Druck-Station über die
    Admin-API von Opus an (Präfix proba_shoptest_), nie eine Datenprüfung. Aufräumen entfernt sie nach den Bestellungen samt
    Änderungsprotokoll, auch vor jedem Lauf."""
    mysql = lambda q: sh('mysql', '-uroot', '-proot', 'shopware', '-N', '-e', q)
    if mysql('SELECT COUNT(*) FROM ld_opus_station WHERE active = 1').stdout.strip() != '0':
        return True
    ok = True
    for name, short, pos in (('proba_shoptest_Druck', 'PSTDR', 20),):
        st, res = ADMIN('POST', '/_action/ld-opus/station', {'name': name, 'shortName': short, 'dataCheck': False, 'position': pos})
        ok = ok and st in (200, 201)
    R.check('Opus: Test-Station angelegt (Druck, ohne Datenprüfung)', ok, res)
    return ok


def opus_stations_cleanup():
    mysql = lambda q: sh('mysql', '-uroot', '-proot', 'shopware', '-N', '-e', q)
    ids = mysql("SELECT LOWER(HEX(id)) FROM ld_opus_station WHERE name LIKE 'proba\\_shoptest\\_%'").stdout.split()
    for sid in ids:
        st, res = ADMIN('DELETE', f'/_action/ld-opus/station/{sid}')
        if st not in (200, 204, 404):
            print(f'  Opus-Test-Station {sid} nicht gelöscht ({st}: {res})')
    # Einträge der Test-Stationen im Änderungsprotokoll von Opus (Anlegen, Löschen) – nur Testdaten (sw6-opus f941cf5)
    gone = [sid for sid in ids if mysql(f"SELECT COUNT(*) FROM ld_opus_station WHERE id = UNHEX('{sid}')").stdout.strip() == '0']
    if gone:
        mysql('DELETE FROM ld_opus_change_log WHERE subject_id IN (' + ','.join(f"UNHEX('{sid}')" for sid in gone) + ')')


def cleanup():
    section('Aufräumen')
    st, res = ADMIN('POST', '/search/customer', {'filter': [{'type': 'equals', 'field': 'lastName', 'value': 'Shoptest'}]})
    customers = [cu['id'] for cu in res.get('data', [])]
    st, res = ADMIN('POST', '/search/order', {'filter': [{'type': 'equals', 'field': 'orderCustomer.lastName', 'value': 'Shoptest'}]})
    orders = [o['id'] for o in res.get('data', [])]
    # Testbestellungen in allen Versionen (Shopware legt für jedes Dokument eine Version der Bestellung an)
    mysql = lambda q: sh('mysql', '-uroot', '-proot', 'shopware', '-N', '-e', q)
    all_orders = sorted(set(orders) | {x.lower() for x in mysql("SELECT DISTINCT HEX(order_id) FROM order_customer WHERE last_name = 'Shoptest'").stdout.split()})
    # Bestellungen der Umgebung für die Testphase (Kommentar „UMGEBUNG-…“, Gast ebenfalls „Shoptest“) bleiben samt Kunde stehen
    kept = {x.lower() for x in mysql("SELECT DISTINCT HEX(id) FROM `order` WHERE customer_comment LIKE 'UMGEBUNG-%'").stdout.split()}
    if kept:
        kept_customers = {x.lower() for x in mysql('SELECT DISTINCT HEX(customer_id) FROM order_customer WHERE order_id IN (' + ','.join(f"UNHEX('{k}')" for k in kept) + ')').stdout.split()}
        orders = [o for o in orders if o not in kept]
        all_orders = [o for o in all_orders if o not in kept]
        customers = [c for c in customers if c not in kept_customers]
        print(f'  {len(kept)} Bestellung(en) der Umgebung (UMGEBUNG-…) bleiben stehen')
    # Auftragsblätter (Dokumente samt PDF in media) zuerst, sonst bleiben sie an den Versionen hängen
    sheets = 0
    if all_orders:
        # alle Belege der Testbestellungen (auch Rechnung/Lieferschein anderer Plugins): document.order_id ist RESTRICT
        st, docs = ADMIN('POST', '/search/document', {'limit': 500, 'filter': [{'type': 'equalsAny', 'field': 'orderId', 'value': all_orders}]})
        for doc in (docs.get('data', []) if isinstance(docs, dict) else []):
            ADMIN('DELETE', f"/document/{doc['id']}")
            for media in {doc.get('documentMediaFileId'), doc.get('documentA11yMediaFileId')} - {None}:
                ADMIN('DELETE', f'/media/{media}')
            sheets += 1
    # Opus-Jobs der Testbestellungen ausdrücklich vor den Bestellungen löschen (Wunsch Opus), nicht nur über den Fremdschlüssel
    if all_orders and mysql("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = 'shopware' AND table_name = 'ld_opus_job'").stdout.strip() == '1':
        where = 'order_id IN (' + ','.join(f"UNHEX('{x}')" for x in all_orders) + ')'
        jobs = mysql(f'SELECT COUNT(*) FROM ld_opus_job WHERE {where}').stdout.strip()
        if jobs not in ('', '0'):
            mysql(f'DELETE FROM ld_opus_job WHERE {where}')
            print(f'  {jobs} Opus-Jobs der Testbestellungen gelöscht')
    for oid in orders:
        st, _ = ADMIN('DELETE', f'/order/{oid}')
        if st not in (204, 404):
            print(f'  Bestellung {oid} nicht gelöscht ({st})')
    if all_orders:
        # übrige Versionen der Testbestellungen (nur Kunde „Proba Shoptest“)
        mysql('DELETE FROM `order` WHERE id IN (' + ','.join(f"UNHEX('{o}')" for o in all_orders) + ')')
    if sheets:
        print(f'  {sheets} Belege (Auftragsblätter u. a.) entfernt')
    if OPUS_LINES:
        left = mysql('SELECT COUNT(*) FROM ld_opus_job WHERE order_line_item_id IN (' + ','.join(f"UNHEX('{x}')" for x in OPUS_LINES) + ')').stdout.strip()
        R.check('Aufräumen: kein Opus-Job der Testbestellungen übrig (Schritte, Dateien, Protokoll per Fremdschlüssel)', left == '0', left)
    opus_stations_cleanup()   # nach den Bestellungen, sonst 409 OPUS__STATION_IN_USE
    # nur Uploads dieses Testlaufs: Testkunden, Test-Tokens, Mitarbeiter-Uploads – nie fremde
    where = "u.context_token LIKE 'proba-shoptest-%' OR u.context_token LIKE 'staff:%'"
    if customers:
        where += ' OR u.customer_id IN (' + ','.join('0x' + c for c in customers) + ')'
    sh('bash', '-c', f'cd /var/www/html && mysql -uroot -proot shopware -e "DELETE u FROM ld_proba_upload u WHERE u.artwork_file_id IS NULL AND ({where})" 2>/dev/null')
    r = sh('bash', '-c', 'cd /var/www/html && bin/console proba:upload:cleanup')
    print('  ' + ' '.join(r.stdout.split()))
    for cu in customers:
        ADMIN('DELETE', f'/customer/{cu}')
    for f in FLOWS:
        ADMIN('DELETE', f'/flow/{f}')
    for t in TAGS:
        ADMIN('DELETE', f'/tag/{t}')
    supplier_cleanup()
    sh('rm', '-f', '/tmp/proba-shoptest-kernel.php')
    print('  Testbestellungen, Kunden, Uploads, Flows und Tags dieses Laufs entfernt')


if __name__ == '__main__':
    import signal
    for sig in (signal.SIGTERM, signal.SIGHUP):
        signal.signal(sig, lambda *_: sys.exit(130))
    supplier_cleanup()
    opus_stations_cleanup()
    # einzelne Abläufe: python3 -B run.py approval
    only = sys.argv[1:]
    if only:
        try:
            for name in only:
                if name != 'cleanup':   # run.py cleanup: nur aufräumen (Reste früherer Läufe)
                    globals()['test_' + name]()
        finally:
            cleanup()
        print(f'\n{R.passed} bestanden, {R.failed} fehlgeschlagen')
        sys.exit(1 if R.failed else 0)
    try:
        test_upload()
        test_quick_check()
        test_cart()
        o = test_order_and_workflow()
        if o:
            test_query(o)
        test_reminders()
        test_approval()
        test_approval_reminders()
        test_handover()
        test_exchange()
        test_supplier_order()
        test_account()
        test_parts()
        test_portal()
        test_reorder()
        test_production_return()
        test_payment_hold()
        test_opus()
    finally:
        cleanup()
    print(f'\n{R.passed} bestanden, {R.failed} fehlgeschlagen')
    sys.exit(1 if R.failed else 0)
