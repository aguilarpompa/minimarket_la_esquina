<?php
function activeCashShift(mysqli $db, bool $lock = false): ?array
{
    $sql = 'SELECT t.*, u.nombre AS operador FROM caja_turno t
            JOIN usuario u ON u.id_usuario = t.abierta_por WHERE t.activa = 1';
    // Los cobros y el cierre bloquean la misma fila de caja.
    if ($lock) {
        $sql = 'SELECT * FROM caja_turno WHERE activa = 1 FOR UPDATE';
    }
    return $db->query($sql)->fetch_assoc();
}

const NON_CASH_METHODS = ['Yape', 'Plin', 'Tarjeta', 'Transferencia'];

function cashShiftPayments(mysqli $db, int ...$shifts): array
{
    if (!$shifts) return [];

    $placeholders = implode(', ', array_fill(0, count($shifts), '?'));
    $stmt = $db->prepare("SELECT v.caja_turno_id, p.metodo_pago, SUM(ROUND(p.monto * 100)) AS centimos
        FROM venta v JOIN pago p ON p.VENTA_id_venta = v.id_venta
        WHERE v.caja_turno_id IN ($placeholders) AND v.estado = 'Completada'
        GROUP BY v.caja_turno_id, p.metodo_pago");
    stmtExecute($stmt, $shifts);
    $payments = [];
    foreach ($stmt->get_result() as $row) {
        $payments[$row['caja_turno_id']][$row['metodo_pago']] = (int) $row['centimos'];
    }
    return $payments;
}

function cashCents($amount): ?int
{
    if (!is_string($amount) || !preg_match('/^([0-9]{1,9})(?:[.,]([0-9]{1,2}))?$/D', trim($amount), $parts)) {
        return null;
    }
    return (int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '', 2, '0');
}

function expectedCashCents(array $shift, array $payments): int
{
    return (int) round($shift['fondo_inicial'] * 100) + ($payments['Efectivo'] ?? 0);
}

function cashLabel(int $cents): string
{
    return ($cents < 0 ? '−' : '') . 'S/ ' . number_format(abs($cents) / 100, 2);
}
