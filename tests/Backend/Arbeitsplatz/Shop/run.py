#!/usr/bin/env python3
"""Shop-Tests des Arbeitsplatzes: Admin-API (docs/contract/admin-api.yaml 0.1) über HTTP gegen den lokalen Shop.

Prüft die Routen des ProbaWorkspaceController mit echten Benutzern und Rollen (ld_proba.viewer, ld_proba.editor,
ohne Proba-Rechte), die Antworten gegen die Vertrags-Schemas, 409 mit aktueller Akte (W5) und den Mitarbeiter-Upload.
Nutzt die Hilfen der Shop-Tests der Prüfung (tests/Backend/Pruefung/Shop/lib.py). Räumt am Ende immer auf.

    python3 -B tests/Backend/Arbeitsplatz/Shop/run.py
"""
import glob, json, os, sys, uuid

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, os.path.join(HERE, '../../Pruefung/Shop'))
from lib import ALU, FOLIE, SHOP, Admin, Report, Store, _http, access_key, kernel, pdf, sh  # noqa: E402

CONTRACT = os.path.join(HERE, '../../../../docs/contract/schema')
R = Report()
KEY = access_key()
ADMIN = Admin()
ORDERS, CUSTOMERS, USERS, ROLES = [], [], [], []


def verified_admin():
    """Benutzer und Rollen anlegen verlangt den Scope user-verified (wie die Passwort-Bestätigung im Admin)."""
    st, tok, _ = _http(SHOP + '/api/oauth/token', 'POST', {'grant_type': 'password', 'client_id': 'administration', 'username': 'admin', 'password': 'shopware',
                                                          'scope': 'write user-verified'}, headers={'Content-Type': 'application/json'})
    h = {'Authorization': 'Bearer ' + tok['access_token'], 'Accept': 'application/json', 'Content-Type': 'application/json'}
    return lambda method, path, body=None: _http(SHOP + '/api' + path, method, body, headers=h)[:2]


USER_ADMIN = verified_admin()

# Entity-Rechte wie in module/ld-proba/acl/index.js
READ = ['ld_proba_artwork:read', 'ld_proba_artwork_file:read', 'ld_proba_check_item:read', 'ld_proba_acknowledgement:read',
        'ld_proba_message:read', 'ld_proba_message_block:read', 'ld_proba_log:read', 'ld_proba_approval:read', 'ld_proba_handover:read',
        'order:read', 'order_customer:read', 'order_line_item:read']
EDIT = ['ld_proba_artwork:update', 'ld_proba_artwork_file:update', 'ld_proba_check_item:update', 'ld_proba_message:create',
        'ld_proba_log:create', 'ld_proba_upload:create', 'ld_proba_approval:create', 'ld_proba_approval:update']
RELEASE = ['ld_proba_handover:create', 'ld_proba_handover:update']


def section(name):
    print('\n== ' + name)


def schema_validator():
    try:
        from jsonschema import Draft202012Validator
        from referencing import Registry, Resource
    except ImportError:
        return lambda data, ref: ''
    base = 'https://lohndruckerei.eu/proba/contract/schema/'
    reg = Registry()
    for p in glob.glob(os.path.join(CONTRACT, '*.json')):
        reg = reg.with_resource(base + os.path.basename(p), Resource.from_contents(json.load(open(p))))

    def valid(data, ref):
        errs = list(Draft202012Validator({'$ref': base + ref}, registry=reg).iter_errors(data))
        return '; '.join(f"{list(e.path)}: {e.message[:120]}" for e in errs[:3])
    return valid


VALID = schema_validator()


class User:
    """Admin-Benutzer mit eigener Rolle (Test-Zugang nur für diesen Lauf, wird am Ende gelöscht)."""

    def __init__(self, name, privileges):
        self.password = uuid.uuid4().hex
        self.username = f'proba-arbeitsplatz-{name}-{uuid.uuid4().hex[:6]}'
        role, user = uuid.uuid4().hex, uuid.uuid4().hex
        st, loc = ADMIN('POST', '/search/locale', {'limit': 1, 'filter': [{'type': 'equals', 'field': 'code', 'value': 'de-DE'}]})
        if privileges is not None:
            st, res = USER_ADMIN('POST', '/acl-role', {'id': role, 'name': 'Proba-Arbeitsplatztest ' + name, 'privileges': privileges})
            R.check(f'Rolle {name} angelegt', st in (200, 204), res)
            ROLES.append(role)
        st, res = USER_ADMIN('POST', '/user',{'id': user, 'username': self.username, 'password': self.password, 'firstName': 'Proba', 'lastName': 'Arbeitsplatztest ' + name,
                                         'email': self.username + '@example.com', 'localeId': loc['data'][0]['id'], 'admin': False,
                                         'aclRoles': [{'id': role}] if privileges is not None else []})
        R.check(f'Benutzer {name} angelegt', st in (200, 204), res)
        USERS.append(user)
        self.id = user
        st, tok, _ = _http(SHOP + '/api/oauth/token', 'POST', {'grant_type': 'password', 'client_id': 'administration', 'username': self.username,
                                                              'password': self.password, 'scopes': 'write'}, headers={'Content-Type': 'application/json'})
        self.h = {'Authorization': 'Bearer ' + (tok or {}).get('access_token', ''), 'Accept': 'application/json', 'Content-Type': 'application/json'}

    def __call__(self, method, path, body=None, raw=None, ctype=None, full=False):
        h = dict(self.h)
        if ctype:
            h['Content-Type'] = ctype
        st, res, hdr = _http(SHOP + '/api/_action/ld-proba' + path, method, body, raw, h)
        return (st, res, hdr) if full else (st, res)


def code(res):
    return res['errors'][0]['code'] if isinstance(res, dict) and res.get('errors') else None


def setup_order():
    section('Testbestellung (Beschnitt fehlt → manual_review, später → missing)')
    s = Store(KEY)
    CUSTOMERS.append(s.guest(ADMIN))
    a = s.mensura(ALU, 1000, 700, per=5)
    b = s.mensura(ALU, 1000, 700, per=5)
    c = s.mensura(FOLIE, 1000, 1000, per=1, datencheck='check')   # Korrekturabzug (0.4)
    d = s.mensura(FOLIE, 1000, 1000, per=1, datencheck='check')   # freigeben und übergeben (0.2)
    e = s.mensura(ALU, 1000, 700, per=5)                          # Beschnitt fehlt: Freigabe gesperrt
    for li, data in ((a, pdf(trim=False)), (c, pdf(1000, 1000, bleed=2)), (d, pdf(1000, 1000, bleed=2)), (e, pdf(trim=False))):
        st, up = s.upload('datei.pdf', data, {'lineItemId': li})
        s('PATCH', f'/ld-proba/cart/line-item/{li}/artwork', {'uploadIds': [up['id']], 'acknowledgements': [{'uploadId': up['id'], 'key': x['key']} for x in up['quickCheck']['results'] if x.get('customerApproval')]})
    s('PATCH', f'/ld-proba/cart/line-item/{b}/artwork', {'delivery': 'later'})
    st, o = s('POST', '/checkout/order', {})
    if not R.check('Bestellung angelegt', st == 200 and isinstance(o, dict) and 'id' in o, o):
        return None, None, None, None
    ORDERS.append(o['id'])
    arts = {x['lineItem']: x for x in kernel({'action': 'artworks', 'orderId': o['id']})['result']}
    R.check('Einordnung: manual_review und missing', arts[a]['status'] == 'manual_review' and arts[b]['status'] == 'missing', arts)
    R.check('Mit Datencheck: manual_review (Korrekturabzug, Freigabe)', arts[c]['status'] == 'manual_review' and arts[d]['status'] == 'manual_review', (arts[c], arts[d]))
    return o, arts[a], arts[b], {'approval': arts[c], 'release': arts[d], 'blocked': arts[e]}


def test_read(ed, o, art, later):
    section('Lesen: Zähler, Listen, Akte, Datei, Textbausteine')
    st, counts = ed('GET', '/workspace/counts')
    R.check('counts 200 und Schema', st == 200 and not VALID(counts, 'admin-queue.schema.json#/$defs/counts'), (st, VALID(counts, 'admin-queue.schema.json#/$defs/counts') if st == 200 else counts))
    st, lst = ed('POST', '/workspace/pruefung', {'term': o['orderNumber'], 'limit': 50})
    R.check('Liste pruefung: Schema, enthält die Position', st == 200 and not VALID(lst, 'admin-queue.schema.json#/$defs/listResponse') and any(i['artworkId'] == art['id'] for i in lst['items']),
            (st, VALID(lst, 'admin-queue.schema.json#/$defs/listResponse') if st == 200 else lst))
    st, lst = ed('POST', '/workspace/eingang')
    R.check('Liste ohne Body: 200, enthält die fehlende Position', st == 200 and (any(i['artworkId'] == later['id'] for i in lst['items']) or lst['total'] > lst['limit']),(st, lst.get('total') if isinstance(lst, dict) else lst))
    st, res = ed('POST', '/workspace/unbekannt', {})
    R.check('unbekannter Bereich: 404 PROBA__AREA_UNKNOWN', st == 404 and code(res) == 'PROBA__AREA_UNKNOWN', (st, res))
    st, akte = ed('GET', f"/artwork/{art['id']}")
    R.check('Akte: Schema, Bearbeiter darf ablehnen', st == 200 and not VALID(akte, 'admin-artwork.schema.json') and 'reject' in akte['allowedActions'],
            (st, VALID(akte, 'admin-artwork.schema.json') if st == 200 else akte))
    st, res = ed('GET', '/artwork/' + uuid.uuid4().hex)
    R.check('unbekannte Akte: 404', st == 404 and code(res) == 'PROBA__ARTWORK_NOT_FOUND', (st, res))
    file = akte['files'][0]
    st, body, hdr = ed('GET', f"/artwork-file/{file['id']}/file", full=True)
    R.check('Datei inline als PDF', st == 200 and body[:5] == b'%PDF-' and hdr.get('Content-Type') == 'application/pdf' and hdr.get('Content-Disposition', '').startswith('inline'), (st, hdr and dict(hdr)))
    st, body, hdr = ed('GET', f"/artwork-file/{file['id']}/file?download=1", full=True)
    R.check('Download mit einheitlichem Namen', st == 200 and f"{o['orderNumber']}_" in hdr.get('Content-Disposition', '') and '_v1.pdf' in hdr.get('Content-Disposition', '')
            and hdr.get('Content-Disposition', '').startswith('attachment'), hdr and hdr.get('Content-Disposition'))
    st, blocks = ed('GET', '/message-blocks')
    R.check('Textbausteine', st == 200 and len(blocks['blocks']) > 0 and all(not VALID(b, 'admin-artwork.schema.json#/$defs/messageBlock') for b in blocks['blocks']), (st, blocks))
    return akte


def test_actions(ed, art, later, akte):
    section('Aktionen: abhaken, Rückfrage, fortsetzen, Notiz, Fehlermeldung (W5: 409 mit Akte)')
    version = akte['currentVersionId']
    item = next(i for i in akte['checklist'] if not i['done'])
    st, res = ed('POST', f"/artwork/{art['id']}/check-item/{item['id']}", {'versionId': '0' * 32, 'done': True})
    R.check('veraltete Version: 409 mit aktueller Akte in meta.artwork', st == 409 and code(res) == 'PROBA__VERSION_OUTDATED'
            and res['errors'][0]['meta']['artwork']['artworkId'] == art['id'] and not VALID(res['errors'][0]['meta']['artwork'], 'admin-artwork.schema.json'), (st, res))
    st, res = ed('POST', f"/artwork/{art['id']}/check-item/{item['id']}", {'done': True})
    R.check('ohne versionId: 400', st == 400 and code(res) == 'PROBA__REQUEST_INVALID', (st, res))
    st, res = ed('POST', f"/artwork/{art['id']}/check-item/{item['id']}", {'versionId': version, 'done': True, 'note': 'passt so'})
    R.check('abhaken: Punkt erledigt, mit Bearbeiter', st == 200 and res['item']['done'] is True and res['item']['doneBy'] and res['item']['note'] == 'passt so'
            and not VALID(res['item'], 'admin-artwork.schema.json#/$defs/checkItem'), (st, res))
    st, res = ed('POST', f"/artwork/{art['id']}/question", {'versionId': version, 'text': 'Logo am Rand gewollt?', 'notifyCustomer': False})
    R.check('Rückfrage: Status question, neue Akte', st == 200 and res['status'] == 'question' and res['area'] == 'ausgang', (st, res.get('status') if isinstance(res, dict) else res))
    st, res = ed('POST', f"/artwork/{art['id']}/question", {'versionId': version, 'text': 'nochmal'})
    R.check('Rückfrage im Status question: 409 STATUS_NOT_ALLOWED mit Akte', st == 409 and code(res) == 'PROBA__STATUS_NOT_ALLOWED' and res['errors'][0]['meta']['artwork']['status'] == 'question', (st, res))
    st, res = ed('POST', f"/artwork/{art['id']}/resume", {'versionId': version, 'note': 'telefonisch geklärt'})
    R.check('fortsetzen: zurück in manual_review', st == 200 and res['status'] == 'manual_review', (st, res))
    st, res = ed('POST', f"/artwork/{art['id']}/note", {'text': 'Kunde ruft zurück'})
    R.check('Notiz in der Akte', st == 200 and any(m['kind'] == 'note' and m['text'] == 'Kunde ruft zurück' for m in res['messages']), (st, res))
    st, res = ed('POST', f"/artwork/{art['id']}/note", {'text': '   '})
    R.check('leere Notiz: 422', st == 422 and code(res) == 'PROBA__MESSAGE_EMPTY', (st, res))
    st, res = ed('POST', f"/artwork/{art['id']}/reject", {'versionId': version})
    R.check('Fehlermeldung ohne Text und Baustein: 422', st == 422 and code(res) == 'PROBA__MESSAGE_EMPTY', (st, res))
    st, res = ed('POST', f"/artwork/{art['id']}/reject", {'versionId': version, 'text': 'x', 'linkValidDays': 366})
    R.check('Link-Gültigkeit über 365 Tage: 400', st == 400 and code(res) == 'PROBA__REQUEST_INVALID', (st, res))
    st, res = ed('POST', f"/artwork/{art['id']}/reject", {'versionId': version, 'text': 'x', 'linkValidDays': 0})
    R.check('Link-Gültigkeit 0 Tage: 400', st == 400, (st, res))
    st, res = ed('POST', f"/artwork/{later['id']}/reject", {'versionId': None, 'text': 'Bitte Druckdaten senden.', 'notifyCustomer': False, 'linkValidDays': 7})
    R.check('Fehlermeldung ohne Version (fehlende Daten): customer_action, Link in der Nachricht', st == 200 and res['status'] == 'customer_action'
            and any(m['kind'] == 'rejection' and m['link'] for m in res['messages']) and not VALID(res, 'admin-artwork.schema.json'), (st, res))


def test_staff_upload(ed, art):
    section('Mitarbeiter-Upload (Datei zuordnen bzw. Korrektur)')
    st, akte = ed('GET', f"/artwork/{art['id']}")
    data = pdf(bleed=5)
    st, start = ed('POST', f"/artwork/{art['id']}/upload", {'fileName': 'korrigiert.pdf', 'size': len(data)})
    R.check('anmelden: 201 mit Teilstücken', st == 201 and start['chunks'] == 1, (st, start))
    st, res = ed('POST', f"/artwork/{art['id']}/upload", {'fileName': 'brief.docx', 'size': 10})
    R.check('offenes Format (DOCX) außerhalb von in_work: 415', st == 415 and code(res) == 'PROBA__FORMAT_NOT_ALLOWED', (st, res))
    st, res = ed('POST', f"/artwork/{art['id']}/upload", {'fileName': 'notiz.txt', 'size': 10})
    R.check('unbekanntes Format: 415', st == 415 and code(res) == 'PROBA__FORMAT_NOT_ALLOWED', (st, res))
    st, res = ed('PUT', f"/upload/{start['uploadId']}/chunk/0", raw=data, ctype='application/octet-stream')
    R.check('Teilstück angenommen', st == 200 and res['received'] == 1 and res['missing'] == [], (st, res))
    st, res = ed('POST', f"/upload/{start['uploadId']}/complete", {'artworkId': art['id'], 'versionId': '0' * 32, 'reason': 'staff_correction'})
    R.check('abschließen mit veralteter Version: 409', st == 409 and code(res) == 'PROBA__VERSION_OUTDATED', (st, res))
    st, res = ed('POST', f"/upload/{start['uploadId']}/complete", {'artworkId': art['id'], 'versionId': akte['currentVersionId'], 'reason': 'unbekannt'})
    R.check('unbekannter Grund: 422', st == 422 and code(res) == 'PROBA__REASON_INVALID', (st, res))
    st, res = ed('POST', f"/upload/{start['uploadId']}/complete", {'artworkId': art['id'], 'versionId': akte['currentVersionId'], 'reason': 'staff_correction',
                                                                  'note': 'PitStop: Beschnitt ergänzt', 'keepDoneManualItems': True})
    R.check('neue Version 2 (staff) aktuell, Version 1 ersetzt, Schema', st == 200 and [(f['versionNumber'], f['status'], f['source']) for f in res['files']][:2] == [(2, 'current', 'staff'), (1, 'superseded', 'customer')]
            and not VALID(res, 'admin-artwork.schema.json'), (st, res.get('files') if isinstance(res, dict) else res))


def link_days(akte):
    """Gültigkeit des neuesten Links aus der Fehlermeldung in Tagen (ab heute; ±1 wegen Zeitzone um Mitternacht)."""
    import datetime
    link = next(m['link'] for m in akte['messages'] if m['kind'] == 'rejection' and m['link'])
    return (datetime.date.fromisoformat(link['expiresAt'][:10]) - datetime.date.today()).days


def test_link_days(ed, art):
    section('Gültigkeit des Links (admin-api 0.2: null = Einstellung customerLinkDays, bis 365)')
    st, cfg = ADMIN('GET', '/_action/system-config?domain=LdProba.config')
    default = (cfg or {}).get('LdProba.config.customerLinkDays') or 14
    st, akte = ed('GET', f"/artwork/{art['id']}")
    st, res = ed('POST', f"/artwork/{art['id']}/reject", {'versionId': akte['currentVersionId'], 'text': 'Bitte neu senden.', 'notifyCustomer': False, 'linkValidDays': None})
    R.check(f'linkValidDays null: Einstellung ({default} Tage)', st == 200 and abs(link_days(res) - default) <= 1, (st, link_days(res) if st == 200 else res))
    st, res = ed('POST', f"/artwork/{art['id']}/resume", {'versionId': akte['currentVersionId']})
    st, res = ed('POST', f"/artwork/{art['id']}/reject", {'versionId': akte['currentVersionId'], 'text': 'Bitte neu senden.', 'notifyCustomer': False, 'linkValidDays': 120})
    R.check('linkValidDays 120: über die alte Grenze von 60 hinaus', st == 200 and abs(link_days(res) - 120) <= 1, (st, link_days(res) if st == 200 else res))
    st, res = ed('POST', f"/artwork/{art['id']}/resume", {'versionId': akte['currentVersionId']})
    st, res = ed('POST', f"/artwork/{art['id']}/reject", {'versionId': akte['currentVersionId'], 'text': 'Bitte neu senden.', 'notifyCustomer': False})
    R.check(f'ohne linkValidDays: Einstellung ({default} Tage)', st == 200 and abs(link_days(res) - default) <= 1, (st, link_days(res) if st == 200 else res))


def test_approval_request(ed, viewer, art, more):
    section('Korrekturabzug senden, Erinnerungen neu starten (admin-api 0.4)')
    pos = more['approval']
    st, akte = ed('GET', f"/artwork/{pos['id']}")
    version = akte['currentVersionId']
    st, res = ed('POST', f"/artwork/{pos['id']}/approval", {'versionId': '0' * 32, 'text': 'Bitte prüfen.'})
    R.check('veraltete Version: 409 mit Akte', st == 409 and code(res) == 'PROBA__VERSION_OUTDATED' and res['errors'][0]['meta']['artwork']['artworkId'] == pos['id'], (st, res))
    st, res = ed('POST', f"/artwork/{pos['id']}/approval", {'text': 'ohne Version'})
    R.check('ohne versionId: 400', st == 400 and code(res) == 'PROBA__REQUEST_INVALID', (st, res))
    st, res = viewer('POST', f"/artwork/{pos['id']}/approval", {'versionId': version})
    R.check('Leser: Korrekturabzug 403', st == 403, (st, res))
    st, res = ed('POST', f"/artwork/{pos['id']}/approval", {'versionId': version, 'text': 'Bitte Farben prüfen.'})
    R.check('Korrekturabzug: awaiting_approval, approval offen, Schema', st == 200 and res['status'] == 'awaiting_approval' and (res.get('approval') or {}).get('state') == 'open'
            # neu starten bietet die Akte erst nach der dritten Erinnerung an (remindersStoppedAt), neu senden sofort
            and 'approval_request' in res['allowedActions'] and 'approval_reminders_restart' not in res['allowedActions']
            and not VALID(res, 'admin-artwork.schema.json'),
            (st, VALID(res, 'admin-artwork.schema.json') if st == 200 else res, res.get('approval') if isinstance(res, dict) else None))
    first = (res.get('approval') or {}).get('id') if st == 200 else None
    st, res = ed('POST', f"/artwork/{pos['id']}/approval", {'versionId': version})
    R.check('neu senden: neuer offener Abzug', st == 200 and res['approval']['state'] == 'open' and res['approval'].get('id') != first, (st, res.get('approval') if isinstance(res, dict) else res))
    st, res = ed('POST', f"/artwork/{pos['id']}/approval/reminders/restart", {'reason': 'Kunde im Urlaub'})
    R.check('Erinnerungen neu gestartet: Zähler 0', st == 200 and res['approval']['reminderCount'] == 0 and res['approval'].get('remindersStoppedAt') is None, (st, res.get('approval') if isinstance(res, dict) else res))
    st, res = ed('POST', f"/artwork/{pos['id']}/approval/reminders/restart")
    R.check('Erinnerungen ohne Body: 200', st == 200, (st, res))
    st, res = ed('POST', f"/artwork/{art['id']}/approval/reminders/restart", {})
    R.check('ohne offenen Abzug: 409 APPROVAL_NOT_OPEN mit Akte', st == 409 and code(res) == 'PROBA__APPROVAL_NOT_OPEN' and res['errors'][0]['meta']['artwork']['artworkId'] == art['id'], (st, res))
    st, res = ed('POST', '/artwork/' + uuid.uuid4().hex + '/approval/reminders/restart', {})
    R.check('unbekannte Position: 404', st == 404 and code(res) == 'PROBA__ARTWORK_NOT_FOUND', (st, res))


def test_approve_release(ed, rel, viewer, more):
    section('Freigeben und übergeben (admin-api 0.2)')
    blocked = more['blocked']
    st, akte = ed('GET', f"/artwork/{blocked['id']}")
    st, res = ed('POST', f"/artwork/{blocked['id']}/approve", {'versionId': akte['currentVersionId']})
    R.check('offener Fehler in der Checkliste: 409 CHECKLIST_OPEN mit Punkten und Akte', st == 409 and code(res) == 'PROBA__CHECKLIST_OPEN'
            and res['errors'][0]['meta'].get('items') and res['errors'][0]['meta']['artwork']['artworkId'] == blocked['id'], (st, res))
    pos = more['release']
    st, akte = ed('GET', f"/artwork/{pos['id']}")
    version = akte['currentVersionId']
    st, res = viewer('POST', f"/artwork/{pos['id']}/approve", {'versionId': version})
    R.check('Leser: freigeben 403', st == 403, (st, res))
    st, res = ed('POST', f"/artwork/{pos['id']}/approve", {'versionId': '0' * 32})
    R.check('freigeben mit veralteter Version: 409', st == 409 and code(res) == 'PROBA__VERSION_OUTDATED', (st, res))
    st, res = ed('POST', f"/artwork/{pos['id']}/approve", {'versionId': version, 'note': 'alles geprüft'})
    R.check('freigeben: approved, Notiz, Schema', st == 200 and res['status'] == 'approved' and any(m['kind'] == 'note' and m['text'] == 'alles geprüft' for m in res['messages'])
            and not VALID(res, 'admin-artwork.schema.json'), (st, VALID(res, 'admin-artwork.schema.json') if st == 200 else res))
    st, res = ed('POST', f"/artwork/{pos['id']}/approve", {'versionId': version})
    R.check('nochmal freigeben: 409 STATUS_NOT_ALLOWED', st == 409 and code(res) == 'PROBA__STATUS_NOT_ALLOWED', (st, res))
    st, res = ed('POST', f"/artwork/{pos['id']}/release", {'versionId': version})
    R.check('Bearbeiter ohne Recht release: übergeben 403', st == 403, (st, res))
    st, res = rel('POST', f"/artwork/{pos['id']}/release", {'versionId': version, 'supplierId': 'kein-id'})
    R.check('supplierId ungültig: 400', st == 400 and code(res) == 'PROBA__REQUEST_INVALID', (st, res))
    st, akte = rel('GET', f"/artwork/{pos['id']}")
    dest = akte.get('destination')
    print(f"  (Ziel laut Akte: {json.dumps(dest, ensure_ascii=False)[:200]})")
    st, res = rel('POST', f"/artwork/{pos['id']}/release", {'versionId': version, 'note': 'per Klick übergeben'})
    if dest and dest.get('target'):
        R.check('übergeben: released, Übergabe in der Akte, Schema', st == 200 and res['status'] == 'released' and len(res['handovers']) == 1
                and not VALID(res, 'admin-artwork.schema.json'), (st, VALID(res, 'admin-artwork.schema.json') if st == 200 else res))
        handover = res['handovers'][0] if st == 200 else None
        if handover and handover.get('target') == 'supplier':
            st, res = rel('POST', f"/handover/{handover['id']}/resend", {'extendLinkDays': 10})
            R.check('Lieferant: erneut senden 200 mit Akte', st == 200 and res['artworkId'] == pos['id'], (st, res))
        elif handover:
            st, res = rel('POST', f"/handover/{handover['id']}/resend", {})
            R.check('intern: erneut senden 409 NOT_RESENDABLE mit Akte (über die Übergabe)', st == 409 and code(res) == 'PROBA__HANDOVER_NOT_RESENDABLE'
                    and res['errors'][0]['meta']['artwork']['artworkId'] == pos['id'], (st, res))
        if handover:
            st, res = ed('POST', f"/handover/{handover['id']}/resend", {})
            R.check('Bearbeiter ohne Recht release: erneut senden 403', st == 403, (st, res))
            st, res = rel('POST', f"/handover/{handover['id']}/resend", {'extendLinkDays': 400})
            R.check('extendLinkDays über 365: 400', st == 400, (st, res))
    else:
        R.check('Ziel offen: 409 TARGET_OPEN mit Akte', st == 409 and code(res) == 'PROBA__TARGET_OPEN' and res['errors'][0]['meta']['artwork']['artworkId'] == pos['id'], (st, res))
    st, res = rel('POST', '/handover/' + uuid.uuid4().hex + '/resend', {})
    R.check('unbekannte Übergabe: 404', st == 404 and code(res) == 'PROBA__HANDOVER_NOT_FOUND', (st, res))


def test_rights(viewer, nobody, art):
    section('Rechte: nur lesen, ohne Proba-Rechte')
    st, akte = viewer('GET', f"/artwork/{art['id']}")
    R.check('Leser: Akte ohne erlaubte Aktionen', st == 200 and akte['allowedActions'] == [], (st, akte))
    st, res = viewer('POST', f"/artwork/{art['id']}/note", {'text': 'darf nicht'})
    R.check('Leser: Notiz 403', st == 403, (st, res))
    st, res = viewer('POST', f"/artwork/{art['id']}/upload", {'fileName': 'a.pdf', 'size': 10})
    R.check('Leser: Upload 403', st == 403, (st, res))
    st, res = viewer('GET', '/workspace/counts')
    R.check('Leser: Zähler 200', st == 200, (st, res))
    st, res = nobody('GET', '/workspace/counts')
    R.check('ohne Proba-Rechte: Zähler 403', st == 403, (st, res))
    st, res = nobody('GET', f"/artwork/{art['id']}")
    R.check('ohne Proba-Rechte: Akte 403', st == 403, (st, res))


def cleanup():
    section('Aufräumen')
    for o in ORDERS:
        ADMIN('DELETE', f'/order/{o}')
    tokens = ','.join(f"'staff:{u}'" for u in USERS)
    if tokens:
        sh('bash', '-c', f'cd /var/www/html && mysql -uroot -proot shopware -e "DELETE FROM ld_proba_upload WHERE artwork_file_id IS NULL AND context_token IN ({tokens})" 2>/dev/null')
    for cu in CUSTOMERS:
        if cu:
            ADMIN('DELETE', f'/customer/{cu}')
    for u in USERS:
        USER_ADMIN('DELETE', f'/user/{u}')
    for r in ROLES:
        USER_ADMIN('DELETE', f'/acl-role/{r}')
    sh('bash', '-c', 'cd /var/www/html && bin/console proba:upload:cleanup >/dev/null')
    sh('rm', '-f', '/tmp/proba-shoptest-kernel.php')
    print('  Testbestellung, Kunde, Benutzer, Rollen und Uploads dieses Laufs entfernt')


if __name__ == '__main__':
    try:
        editor = User('editor', ['ld_proba.viewer', 'ld_proba.editor'] + READ + EDIT)
        viewer = User('viewer', ['ld_proba.viewer'] + READ)
        nobody = User('ohne', ['order:read'])
        releaser = User('release', ['ld_proba.viewer', 'ld_proba.editor', 'ld_proba.release'] + READ + EDIT + RELEASE)
        o, art, later, more = setup_order() if R.failed == 0 else (None, None, None, None)
        if o:
            akte = test_read(editor, o, art, later)
            test_actions(editor, art, later, akte)
            test_staff_upload(editor, art)
            test_rights(viewer, nobody, art)
            test_link_days(editor, art)
            test_approval_request(editor, viewer, art, more)
            test_approve_release(editor, releaser, viewer, more)
    finally:
        cleanup()
    print(f'\n{R.passed} bestanden, {R.failed} fehlgeschlagen')
    sys.exit(1 if R.failed else 0)
