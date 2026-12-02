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
    """Benutzer und Rollen anlegen verlangt den Scope user-verified (wie die Passwort-Bestätigung im Admin).
    Das Token gilt 10 Minuten; bei 401 einmal neu anmelden (lange Läufe unter Last, wie lib.Admin)."""
    headers = {}

    def login():
        st, tok, _ = _http(SHOP + '/api/oauth/token', 'POST', {'grant_type': 'password', 'client_id': 'administration', 'username': 'admin', 'password': 'shopware',
                                                              'scope': 'write user-verified'}, headers={'Content-Type': 'application/json'})
        headers.update({'Authorization': 'Bearer ' + tok['access_token'], 'Accept': 'application/json', 'Content-Type': 'application/json'})

    def call(method, path, body=None):
        st, res, _ = _http(SHOP + '/api' + path, method, body, headers=headers)
        if st == 401:
            login()
            st, res, _ = _http(SHOP + '/api' + path, method, body, headers=headers)
        return st, res

    login()
    return call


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

    def __init__(self, name, privileges, role_id=None):
        self.password = uuid.uuid4().hex
        self.username = f'proba-arbeitsplatz-{name}-{uuid.uuid4().hex[:6]}'
        role, user = role_id or uuid.uuid4().hex, uuid.uuid4().hex
        st, loc = ADMIN('POST', '/search/locale', {'limit': 1, 'filter': [{'type': 'equals', 'field': 'code', 'value': 'de-DE'}]})
        if role_id is not None:
            privileges = []   # vorhandene Rolle (z. B. aus der Migration) nutzen, nichts anlegen
        elif privileges is not None:
            st, res = USER_ADMIN('POST', '/acl-role', {'id': role, 'name': 'Proba-Arbeitsplatztest ' + name, 'privileges': privileges})
            R.check(f'Rolle {name} angelegt', st in (200, 204), res)
            ROLES.append(role)
        st, res = USER_ADMIN('POST', '/user',{'id': user, 'username': self.username, 'password': self.password, 'firstName': 'Proba', 'lastName': 'Arbeitsplatztest ' + name,
                                         'email': self.username + '@example.com', 'localeId': loc['data'][0]['id'], 'admin': False,
                                         'aclRoles': [{'id': role}] if privileges is not None else []})
        R.check(f'Benutzer {name} angelegt', st in (200, 204), res)
        USERS.append(user)
        self.id = user
        self.login()

    def login(self):
        st, tok, _ = _http(SHOP + '/api/oauth/token', 'POST', {'grant_type': 'password', 'client_id': 'administration', 'username': self.username,
                                                              'password': self.password, 'scopes': 'write'}, headers={'Content-Type': 'application/json'})
        self.h = {'Authorization': 'Bearer ' + (tok or {}).get('access_token', ''), 'Accept': 'application/json', 'Content-Type': 'application/json'}

    def __call__(self, method, path, body=None, raw=None, ctype=None, full=False):
        for attempt in (1, 2):
            h = dict(self.h)
            if ctype:
                h['Content-Type'] = ctype
            st, res, hdr = _http(SHOP + '/api/_action/ld-proba' + path, method, body, raw, h)
            # Token gilt 10 Minuten; unter Last dauert der Lauf länger → einmal neu anmelden (wie lib.Admin)
            if st != 401 or attempt == 2:
                break
            self.login()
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
    f = s.mensura(FOLIE, 1000, 1000, per=1, datencheck='check')   # an Test-Lieferanten übergeben, Datentausch (0.6)
    g = s.mensura(ALU, 1000, 700, per=5)                          # Material ohne Lieferanten: Ziel offen
    for li, data in ((a, pdf(trim=False)), (c, pdf(1000, 1000, bleed=2)), (d, pdf(1000, 1000, bleed=2)), (e, pdf(trim=False)),
                     (f, pdf(1000, 1000, bleed=2)), (g, pdf(bleed=5))):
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
    return o, arts[a], arts[b], {'approval': arts[c], 'release': arts[d], 'blocked': arts[e], 'supplier': arts[f], 'open': arts[g]}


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
    if not SUPPLIERS:
        print('  (keine Test-Lieferanten für „Folie“ – Übergeben übersprungen)')
        return
    st, akte = rel('GET', f"/artwork/{pos['id']}")
    if akte.get('destination') is None:
        # Ordo aktiv und Position noch nicht zugeordnet (ordo_open): keine Übergabe, das Ziel bestimmt Ordo
        st, res = rel('POST', f"/artwork/{pos['id']}/release", {'versionId': version})
        R.check('Ordo hat das Ziel offen: 409 TARGET_OPEN mit Akte (destination null)', st == 409 and code(res) == 'PROBA__TARGET_OPEN'
                and res['errors'][0]['meta']['artwork']['artworkId'] == pos['id'], (st, code(res)))
        st, res = rel('POST', f"/artwork/{pos['id']}/release", {'versionId': version, 'supplierId': SUPPLIERS['intern']})
        R.check('Ordo bestimmt das Ziel: supplierId 409 TARGET_FROM_ORDO', st == 409 and code(res) == 'PROBA__TARGET_FROM_ORDO', (st, code(res)))
        ORDO.append(True)
        print('  (Ordo bestimmt das Ziel und hat diese Position nicht zugeordnet – Übergaben übersprungen)')
        return
    # intern: Standard des Materials ist INTERN → Übergabe an Opus, ohne Link, nicht erneut sendbar
    R.check('Akte: release erlaubt, Ziel wählbar mit Standard', 'release' in akte['allowedActions'] and (akte.get('destination') or {}).get('chooseable') is True
            and (akte.get('destination') or {}).get('target') is not None, (akte['allowedActions'], akte.get('destination')))
    st, res = rel('POST', f"/artwork/{pos['id']}/release", {'versionId': version, 'note': 'intern drucken'})
    handover = res['handovers'][0] if st == 200 and res.get('handovers') else {}
    R.check('intern übergeben: released, Übergabe an opus ohne Link, Schema', st == 200 and res['status'] == 'released' and handover.get('target') == 'opus'
            and not handover.get('linkActive') and not VALID(res, 'admin-artwork.schema.json'), (st, VALID(res, 'admin-artwork.schema.json') if st == 200 else res, handover))
    if handover:
        st, res = rel('POST', f"/handover/{handover['id']}/resend", {})
        R.check('intern: erneut senden 409 NOT_RESENDABLE mit Akte (über die Übergabe)', st == 409 and code(res) == 'PROBA__HANDOVER_NOT_RESENDABLE'
                and res['errors'][0]['meta']['artwork']['artworkId'] == pos['id'], (st, res))
    st, res = rel('POST', '/handover/' + uuid.uuid4().hex + '/resend', {})
    R.check('unbekannte Übergabe: 404', st == 404 and code(res) == 'PROBA__HANDOVER_NOT_FOUND', (st, res))

    # Material ohne Lieferanten: Ziel offen
    opn = more['open']
    st, akte = ed('GET', f"/artwork/{opn['id']}")
    if akte['status'] in ('manual_review', 'in_work'):
        st, akte = ed('POST', f"/artwork/{opn['id']}/approve", {'versionId': akte['currentVersionId']})
    if ALU_HAS_SUPPLIERS:
        print('  (Material „Aluverbund“ hat Lieferanten – Fall „Ziel offen“ übersprungen)')
    else:
        st, res = rel('POST', f"/artwork/{opn['id']}/release", {'versionId': akte['currentVersionId']})
        R.check('Ziel offen: 409 TARGET_OPEN mit Akte', st == 409 and code(res) == 'PROBA__TARGET_OPEN' and res['errors'][0]['meta']['artwork']['artworkId'] == opn['id'], (st, res))


def test_supplier_exchange(ed, rel, more):
    section('Übergabe an den Test-Lieferanten (ohne Versand) und Datentausch (admin-api 0.6)')
    if not SUPPLIERS.get('external'):
        print('  (kein Lieferant ohne Schnittstelle artwork_out – übersprungen)')
        return
    if ORDO:
        print('  (Ordo bestimmt das Ziel – Übergabe an den Test-Lieferanten und Datentausch übersprungen)')
        return
    pos = more['supplier']
    st, akte = ed('GET', f"/artwork/{pos['id']}")
    st, akte = ed('POST', f"/artwork/{pos['id']}/approve", {'versionId': akte['currentVersionId']})
    v0 = akte['currentVersionId']
    st, res = rel('POST', f"/artwork/{pos['id']}/release", {'versionId': v0, 'supplierId': SUPPLIERS['external']})
    handover = res['handovers'][0] if st == 200 and res.get('handovers') else {}
    R.check('an Test-Lieferanten übergeben: released, Übergabe supplier mit aktivem Link, Schema', st == 200 and res['status'] == 'released'
            and handover.get('target') == 'supplier' and handover.get('supplierId') == SUPPLIERS['external']
            and handover.get('linkActive') is True and not VALID(res, 'admin-artwork.schema.json'), (st, res if st != 200 else handover))
    print(f"  (Weg der Übergabe: {handover.get('channel')}, Stand {handover.get('status')} – ohne artwork_out wird nichts versendet)")
    if not handover:
        return
    st, res = ed('POST', f"/handover/{handover['id']}/resend", {})
    R.check('Bearbeiter ohne Recht release: erneut senden 403', st == 403, (st, res))
    st, res = rel('POST', f"/handover/{handover['id']}/resend", {'extendLinkDays': 400})
    R.check('extendLinkDays über 365: 400', st == 400, (st, res))
    st, res = rel('POST', f"/handover/{handover['id']}/resend", {'extendLinkDays': 30})
    again = next((h for h in res.get('handovers', []) if h['id'] == handover['id']), {}) if st == 200 else {}
    R.check('erneut senden: 200 mit Akte, Link aktiv und verlängert', st == 200 and res['artworkId'] == pos['id'] and again.get('linkActive') is True
            and (again.get('linkExpiresAt') or '') >= (handover.get('linkExpiresAt') or ''), (st, res if st != 200 else again))

    def staff_version(name):
        data = pdf(1000, 1000, bleed=2, content='0 1 0 0 k 0 0 200 200 re f')
        st, start = ed('POST', f"/artwork/{pos['id']}/upload", {'fileName': name, 'size': len(data)})
        if st != 201:
            return st, start
        ed('PUT', f"/upload/{start['uploadId']}/chunk/0", raw=data, ctype='application/octet-stream')
        cur = ed('GET', f"/artwork/{pos['id']}")[1]['currentVersionId']
        return ed('POST', f"/upload/{start['uploadId']}/complete", {'artworkId': pos['id'], 'versionId': cur, 'reason': 'customer_by_mail'})

    st, res = staff_version('tausch-1.pdf')
    R.check('Upload nach der Übergabe an Lieferanten: Anfrage (exchange_requested), aktuelle Version bleibt, Schema',
            st == 200 and res['status'] == 'exchange_requested' and res['currentVersionId'] == v0 and (res.get('exchange') or {}).get('versionId')
            and not VALID(res, 'admin-artwork.schema.json'), (st, res if st != 200 else res.get('exchange')))
    v1 = (res.get('exchange') or {}).get('versionId') if st == 200 else None
    allowed_ed = res.get('allowedActions', []) if st == 200 else []
    allowed_rel = rel('GET', f"/artwork/{pos['id']}")[1].get('allowedActions', [])
    R.check('exchange_decide nur mit ld_proba.release angeboten', 'exchange_decide' in allowed_rel and 'exchange_decide' not in allowed_ed, (allowed_rel, allowed_ed))
    st, res = ed('POST', f"/artwork/{pos['id']}/exchange/decide", {'versionId': v1, 'decision': 'accept'})
    R.check('Bearbeiter ohne Recht release: entscheiden 403', st == 403, (st, res))
    st, res = rel('POST', f"/artwork/{pos['id']}/exchange/decide", {'versionId': v1, 'decision': 'vielleicht'})
    R.check('unbekannte Entscheidung: 422 DECISION_INVALID', st == 422 and code(res) == 'PROBA__DECISION_INVALID', (st, res))
    st, res = rel('POST', f"/artwork/{pos['id']}/exchange/decide", {'versionId': v1})
    R.check('ohne decision: 400', st == 400 and code(res) == 'PROBA__REQUEST_INVALID', (st, res))
    st, res = rel('POST', f"/artwork/{pos['id']}/exchange/decide", {'versionId': v0, 'decision': 'accept'})
    R.check('nicht die offene Anfrage: 409 VERSION_OUTDATED mit Akte', st == 409 and code(res) == 'PROBA__VERSION_OUTDATED' and res['errors'][0]['meta']['artwork']['artworkId'] == pos['id'], (st, res))
    st, res = rel('POST', f"/artwork/{pos['id']}/exchange/decide", {'versionId': v1, 'decision': 'decline', 'text': 'Die Produktion läuft schon.', 'note': 'Lieferant hat schon gedruckt'})
    R.check('ablehnen: zurück auf released, Anfrage rejected', st == 200 and res['status'] == 'released' and res.get('exchange') is None
            and next((f['status'] for f in res['files'] if f['id'] == v1), None) == 'rejected', (st, res if st != 200 else res['status']))
    st, res = rel('POST', f"/artwork/{pos['id']}/exchange/decide", {'versionId': v1, 'decision': 'accept'})
    R.check('nach der Entscheidung: 409 STATUS_NOT_ALLOWED', st == 409 and code(res) == 'PROBA__STATUS_NOT_ALLOWED', (st, res))
    st, res = staff_version('tausch-2.pdf')
    v2 = (res.get('exchange') or {}).get('versionId') if st == 200 else None
    st, res = rel('POST', f"/artwork/{pos['id']}/exchange/decide", {'versionId': v2, 'decision': 'accept', 'note': 'mit Lieferant geklärt'})
    R.check('annehmen: neue Version aktuell, neu eingeordnet, Übergaben gesperrt, Schema', st == 200 and res['currentVersionId'] == v2 and res['status'] not in ('released', 'exchange_requested')
            and all(h['status'] == 'superseded' and not h['linkActive'] for h in res['handovers']) and not VALID(res, 'admin-artwork.schema.json'),
            (st, res if st != 200 else (res['status'], [(h['status'], h['linkActive']) for h in res['handovers']])))


SM_IDS = ['5053' + 'f' * 28, '5053' + 'e' * 28]   # eigene Test-Zeilen in ld_supplier_material (Prüfung nutzt 5052…)
SUPPLIERS = {}
ALU_HAS_SUPPLIERS = False
ORDO = []   # gesetzt, wenn Ordo das Ziel bestimmt und die Testpositionen nicht zugeordnet hat (destination null)
TEST_SUPPLIER = '5053' + 'd' * 28   # eigener Test-Lieferant, wird beim Aufräumen gelöscht


def mysql(q):
    return sh('mysql', '-uroot', '-proot', 'shopware', '-N', '-e', q).stdout.strip()


def setup_suppliers():
    """Folie: INTERN als Standard und ein Lieferant ohne aktive Schnittstelle artwork_out (es geht nichts raus)."""
    global ALU_HAS_SUPPLIERS
    section('Lieferanten für „Folie“ (vorübergehend, ohne Versand)')
    ALU_HAS_SUPPLIERS = mysql(f"SELECT COUNT(*) FROM ld_supplier_material WHERE material_id = UNHEX('{ALU['materialId']}')") not in ('', '0')
    intern = mysql('SELECT HEX(id) FROM ld_supplier WHERE internal = 1 AND active = 1 ORDER BY name LIMIT 1')
    if mysql(f"SELECT COUNT(*) FROM ld_supplier_material WHERE material_id = UNHEX('{FOLIE['materialId']}')") != '0':
        print('  (Material „Folie“ hat schon Lieferanten – Übergeben übersprungen, damit nichts an echte Schnittstellen geht)')
        return
    if not intern:
        print('  (kein interner Lieferant im LieferLotse)')
        return
    # eigener Test-Lieferant ohne Schnittstellen (also ohne artwork_out): Übergabe von Hand, es wird nichts versendet
    st, res = ADMIN('POST', '/ld-supplier', {'id': TEST_SUPPLIER, 'supplierNumber': 'PROBA-AP-TEST', 'name': 'Proba Arbeitsplatztest (Lieferant)', 'active': True, 'internal': False})
    external = TEST_SUPPLIER.upper() if R.check('Test-Lieferant ohne Schnittstelle angelegt', st in (200, 204), (st, res)) else None
    rows = [(SM_IDS[0], intern, 1, 0)] + ([(SM_IDS[1], external, 0, 1)] if external else [])
    mysql('INSERT INTO ld_supplier_material (id, supplier_id, material_id, is_default, priority, active, created_at) VALUES '
          + ', '.join(f"(UNHEX('{i}'), UNHEX('{sup}'), UNHEX('{FOLIE['materialId']}'), {d}, {p}, 1, NOW(3))" for i, sup, d, p in rows))
    SUPPLIERS.update({'intern': intern.lower(), 'external': external.lower() if external else None})
    R.check('Test-Lieferanten angelegt (INTERN Standard, Lieferant ohne artwork_out)', True)


def test_role(more):
    section('Rollenvorschlag „Proba – Datenprüfung“ (Migration1795550000ProbaRole)')
    st, res = ADMIN('POST', '/search/acl-role', {'filter': [{'type': 'equals', 'field': 'name', 'value': 'Proba – Datenprüfung'}]})
    roles = res.get('data', []) if isinstance(res, dict) else []
    if not R.check('Rolle genau einmal vorhanden', st == 200 and len(roles) == 1, (st, len(roles))):
        return
    priv = roles[0].get('privileges') or roles[0].get('attributes', {}).get('privileges') or []
    R.check('Rolle: viewer, editor, release mit Entity-Rechten, ohne admin', all(k in priv for k in ('ld_proba.viewer', 'ld_proba.editor', 'ld_proba.release', 'ld_proba_handover:create'))
            and 'ld_proba.admin' not in priv, priv)
    worker = User('rolle', None, role_id=roles[0]['id'])
    st, res = worker('GET', '/workspace/counts')
    R.check('Benutzer mit der Rolle: Zähler 200', st == 200, (st, res))
    st, akte = worker('GET', f"/artwork/{more['blocked']['id']}")
    R.check('Benutzer mit der Rolle: Akte mit Bearbeiten-Aktionen (reject, note)', st == 200 and 'reject' in akte['allowedActions'] and 'note' in akte['allowedActions'], (st, akte.get('allowedActions') if isinstance(akte, dict) else akte))
    st, res = worker('POST', '/handover/' + uuid.uuid4().hex + '/resend', {})
    R.check('Benutzer mit der Rolle: Übergabe-Route erlaubt (404 statt 403)', st == 404, (st, res))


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


def cleanup_suppliers():
    """Test-Lieferant und seine Material-Zeilen entfernen (auch Reste eines abgebrochenen Laufs)."""
    mysql('DELETE FROM ld_supplier_material WHERE id IN (' + ', '.join(f"UNHEX('{i}')" for i in SM_IDS) + f") OR supplier_id = UNHEX('{TEST_SUPPLIER}')")
    mysql(f"DELETE FROM ld_supplier WHERE id = UNHEX('{TEST_SUPPLIER}')")


def cleanup():
    section('Aufräumen')
    cleanup_suppliers()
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
    import signal

    def _stop(signum, frame):
        raise SystemExit(f'abgebrochen (Signal {signum})')   # damit finally aufräumt
    for sig in (signal.SIGTERM, signal.SIGHUP):
        signal.signal(sig, _stop)
    cleanup_suppliers()   # Reste eines abgebrochenen Laufs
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
            test_role(more)
            test_approval_request(editor, viewer, art, more)
            setup_suppliers()
            test_approve_release(editor, releaser, viewer, more)
            test_supplier_exchange(editor, releaser, more)
    finally:
        cleanup()
    print(f'\n{R.passed} bestanden, {R.failed} fehlgeschlagen')
    sys.exit(1 if R.failed else 0)
