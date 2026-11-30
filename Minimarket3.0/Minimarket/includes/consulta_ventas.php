<?php
// La tabla, el resumen y la impresión usan los mismos filtros y permisos.
function saleHistoryDate($value): ?string
{
    if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)) return null;
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $date && $date->format('Y-m-d') === $value
        && $date->format('Y') >= '1000' && $date->format('Y') <= '9998' ? $value : null;
}

function saleHistoryFilters(array $query, ?DateTimeImmutable $today = null): array
{
    $today = $today ?? new DateTimeImmutable('today');
    $legacyMonth = ($query['imprimir'] ?? '') === 'mes';
    $startInput = $query['inicio'] ?? $today->format('Y-m-01');
    $endInput = $query['fin'] ?? ($legacyMonth ? $today->format('Y-m-t') : $today->format('Y-m-d'));
    $start = saleHistoryDate($startInput);
    $end = saleHistoryDate($endInput);
    $product = filter_var($query['producto'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 2147483647]]);
    $search = is_string($query['buscar'] ?? '') ? trim($query['buscar'] ?? '') : '';
    $errors = [];
    if ($start === null || $end === null) {
        $errors[] = 'Ingresa fechas válidas en Desde y Hasta.';
    } elseif ($start > $end) {
        $errors[] = 'La fecha Hasta debe ser igual o posterior a la fecha Desde.';
    }
    if ($product === false || $product === null) $errors[] = 'Selecciona un producto válido de la lista.';
    if (!is_string($query['buscar'] ?? '') || preg_match('/^.{0,100}$/usD', $search) !== 1) {
        $errors[] = 'La búsqueda debe ser un texto de hasta 100 caracteres.';
    }
    return [
        'inicio' => $start, 'fin' => $end,
        'inicio_input' => is_string($startInput) ? $startInput : '',
        'fin_input' => is_string($endInput) ? $endInput : '',
        'producto' => $product !== false && $product !== null ? $product : 0,
        'buscar' => $search, 'errores' => $errors,
        'imprimir' => in_array($query['imprimir'] ?? '', ['consulta', 'mes'], true),
    ];
}

function saleHistoryWhere(array $filters, ?int $cashier = null): array
{
    if ($filters['errores'] || !$filters['inicio'] || !$filters['fin'] || ($cashier !== null && $cashier < 1)) {
        throw new InvalidArgumentException('No se puede consultar con filtros inválidos.');
    }
    $until = (new DateTimeImmutable($filters['fin']))->modify('+1 day')->format('Y-m-d') . ' 00:00:00';
    $where = 'v.fecha_hora >= ? AND v.fecha_hora < ?';
    $params = [$filters['inicio'] . ' 00:00:00', $until];
    // El cajero proviene de la sesión validada, nunca de parámetros enviados por el navegador.
    if ($cashier !== null) {
        $where .= ' AND v.USUARIO_id_usuario = ?';
        $params[] = $cashier;
    }
    if ($filters['producto'] > 0) {
        $where .= ' AND EXISTS (SELECT 1 FROM venta_detalle vd
            WHERE vd.VENTA_id_venta = v.id_venta AND vd.PRODUCTO_id_producto = ?)';
        $params[] = $filters['producto'];
    }
    if ($filters['buscar'] !== '') {
        $literal = strtr($filters['buscar'], ['!' => '!!', '%' => '!%', '_' => '!_']);
        $like = '%' . $literal . '%';
        $where .= " AND (v.numero_comprobante LIKE ? ESCAPE '!' OR c.nombre LIKE ? ESCAPE '!')";
        array_push($params, $like, $like);
    }
    return ['sql' => $where, 'params' => $params];
}

function saleHistoryStatement(mysqli $db, string $sql, array $params = []): mysqli_stmt
{
    $stmt = $db->prepare($sql);
    if (!$stmt || !stmtExecute($stmt, $params)) throw new RuntimeException('No se pudo consultar el historial de ventas.');
    return $stmt;
}
