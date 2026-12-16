/**
 * Stand einer Position (KONZEPT 3.3) → Darstellung in ldd-status (ok/warn/err/off, DESIGN.md 3).
 * „warn“ = jemand muss etwas tun (Mitarbeiter oder Kunde), „ok“ = freigegeben bzw. übergeben, „off“ = Automatik läuft.
 */
export const STATUS_STATE = {
    missing: 'warn',
    external_pending: 'warn',
    checking: 'off',
    manual_review: 'warn',
    in_work: 'warn',
    customer_action: 'err',
    question: 'warn',
    awaiting_approval: 'warn',
    approved: 'ok',
    released: 'ok',
    exchange_requested: 'warn',
    cancelled: 'off',
};

export const STATUSES = Object.keys(STATUS_STATE);

/** Ergebnis der Schnellprüfung (quickCheckStatus) → ldd-status */
export const CHECK_STATE = {
    ok: 'ok',
    warning: 'warn',
    error: 'err',
    not_checked: 'off',
    skipped: 'off',
};
