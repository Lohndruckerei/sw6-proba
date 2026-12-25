/** Props für `ldd-move` bzw. `ldd-station-actions :move` (DESIGN 7.51); null = kein Knopf (ohne Ordo-Position oder nur Ansehen) */
export function moveProps(ordo, number, canEdit = true) {
    return canEdit && ordo?.positionId ? { positionIds: [ordo.positionId], labels: { [ordo.positionId]: number } } : null;
}
