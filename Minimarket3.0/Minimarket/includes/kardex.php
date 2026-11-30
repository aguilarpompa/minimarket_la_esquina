<?php
// Todos los cambios de stock y sus movimientos se guardan en la misma transacción.
// El bloqueo de producto se toma antes de llamar a kardexRecord().

function kardexStatement(mysqli $db, string $sql, array $params = []): mysqli_stmt
{
    $stmt = $db->prepare($sql);
    if (!$stmt || !stmtExecute($stmt, $params)) {
        throw new RuntimeException('No se pudo completar una operación de inventario.');
    }
    return $stmt;
}

function kardexBegin(mysqli $db): void
{
    if (!$db->begin_transaction()) {
        throw new RuntimeException('No se pudo iniciar la operación de inventario.');
    }
}

function kardexCommit(mysqli $db): void
{
    if (!$db->commit()) {
        throw new RuntimeException('No se pudo confirmar la operación de inventario.');
    }
}

function kardexEnsure(mysqli $db): string
{
    // Debe ejecutarse ANTES de cualquier transacción de venta, compra o producto.
    // Nunca se ejecuta DDL dentro de la transacción que modifica el inventario.
    $result = $db->query("SHOW TABLES LIKE 'kardex_control'");
    $controlExists = $result && $result->num_rows > 0;
    if ($controlExists) {
        $row = kardexStatement($db, 'SELECT iniciado_en FROM kardex_control WHERE id = 1')->get_result()->fetch_assoc();
        if ($row) {
            return $row['iniciado_en'];
        }
    }

    $database = kardexStatement($db, 'SELECT DATABASE() AS nombre')->get_result()->fetch_assoc();
    $lockName = 'minimarket_kardex_' . substr(hash('sha256', (string) $database['nombre']), 0, 32);
    $lock = kardexStatement($db, 'SELECT GET_LOCK(?, 10) AS adquirido', [$lockName])->get_result()->fetch_assoc();
    if ((int) ($lock['adquirido'] ?? 0) !== 1) {
        throw new DomainException('Se está preparando el Kardex. Espera unos segundos y vuelve a intentar.');
    }

    $inTransaction = false;
    try {
        // Otra solicitud pudo terminar la inicialización mientras esperábamos.
        $result = $db->query("SHOW TABLES LIKE 'kardex_control'");
        if ($result && $result->num_rows > 0) {
            $row = kardexStatement($db, 'SELECT iniciado_en FROM kardex_control WHERE id = 1')->get_result()->fetch_assoc();
            if ($row) {
                return $row['iniciado_en'];
            }
        }
        $result = $db->query("SHOW TABLES LIKE 'kardex_movimiento'");
        $movementExists = $result && $result->num_rows > 0;
        if (!$controlExists || !$movementExists) {
            $schema = file_get_contents(__DIR__ . '/../agregar_kardex.sql');
            if ($schema === false) {
                throw new RuntimeException('Falta el archivo de instalación del Kardex.');
            }
            $schema = preg_replace('/^--.*$/m', '', $schema);
            foreach (explode(';', $schema) as $sql) {
                if (trim($sql) !== '' && !$db->query(trim($sql))) {
                    throw new RuntimeException('No se pudieron preparar las tablas del Kardex.');
                }
            }
        }

        kardexBegin($db);
        $inTransaction = true;
        $products = kardexStatement($db, 'SELECT id_producto, stock FROM producto ORDER BY id_producto FOR UPDATE')->get_result();
        $date = date('Y-m-d H:i:s');
        while ($product = $products->fetch_assoc()) {
            kardexRecord($db, (int) $product['id_producto'], 'APERTURA', 0, (int) $product['stock'], null,
                'Saldo de apertura', 'Stock existente al activar el Kardex. No representa una compra nueva.',
                'APERTURA:' . $product['id_producto'], $date);
        }
        kardexStatement($db, 'INSERT INTO kardex_control (id, iniciado_en) VALUES (1, ?)', [$date]);
        kardexCommit($db);
        $inTransaction = false;
        return $date;
    } catch (Throwable $exception) {
        if ($inTransaction) {
            $db->rollback();
        }
        error_log('Preparación de Kardex: ' . $exception->getMessage());
        throw new DomainException('No se pudo preparar el Kardex. El administrador puede importar agregar_kardex.sql en la base de datos existente y volver a intentar.');
    } finally {
        // GET_LOCK no se libera con COMMIT; siempre liberarlo, incluso tras un error.
        kardexStatement($db, 'SELECT RELEASE_LOCK(?)', [$lockName]);
    }
}

function kardexRecord(mysqli $db, int $product, string $type, int $before, int $after, ?int $user,
    string $reference, string $description, string $origin, ?string $date = null): void
{
    $types = ['APERTURA', 'COMPRA', 'VENTA', 'AJUSTE_ENTRADA', 'AJUSTE_SALIDA'];
    if (!in_array($type, $types, true) || $product < 1 || ($after < 0 && $type !== 'APERTURA') || $after < -2147483648 || $after > 2147483647) {
        throw new DomainException('Revisa las cantidades del inventario. No se permiten saldos negativos.');
    }
    if ($before === $after && $type !== 'APERTURA') {
        return;
    }
    $delta = $after - $before;
    $entry = max(0, $delta);
    $exit = max(0, -$delta);
    kardexStatement($db, 'INSERT INTO kardex_movimiento
        (PRODUCTO_id_producto, fecha_hora, tipo, referencia, detalle, entrada, salida, saldo, USUARIO_id_usuario, clave_origen)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [$product, $date ?? date('Y-m-d H:i:s'), $type, $reference, $description, $entry, $exit, $after, $user, $origin]);
}

function kardexDate($value): ?string
{
    if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)) {
        return null;
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $date && $date->format('Y-m-d') === $value && $date->format('Y') >= '1000' && $date->format('Y') <= '9998' ? $value : null;
}

function kardexTypeLabel(string $type): string
{
    return [
        'APERTURA' => 'Saldo de apertura', 'COMPRA' => 'Compra', 'VENTA' => 'Venta',
        'AJUSTE_ENTRADA' => 'Ajuste de entrada', 'AJUSTE_SALIDA' => 'Ajuste de salida',
    ][$type] ?? $type;
}

function kardexSummary(mysqli $db, string $start, string $end, int $product = 0): array
{
    // Un único resumen cubre todo el rango, sin depender de la página visible.
    $sql = 'SELECT p.id_producto, p.nombre, p.codigo_barra, p.estado, p.stock, p.stock_minimo,
        COALESCE(SUM(CASE WHEN m.fecha_hora < ? THEN CAST(m.entrada AS SIGNED) - CAST(m.salida AS SIGNED) ELSE 0 END), 0) AS saldo_inicial,
        COALESCE(SUM(CASE WHEN m.fecha_hora >= ? AND m.fecha_hora < ? THEN m.entrada ELSE 0 END), 0) AS entradas,
        COALESCE(SUM(CASE WHEN m.fecha_hora >= ? AND m.fecha_hora < ? THEN m.salida ELSE 0 END), 0) AS salidas,
        COALESCE(SUM(CASE WHEN m.fecha_hora < ? THEN CAST(m.entrada AS SIGNED) - CAST(m.salida AS SIGNED) ELSE 0 END), 0) AS saldo_final,
        SUM(CASE WHEN m.fecha_hora >= ? AND m.fecha_hora < ? THEN 1 ELSE 0 END) AS movimientos
        FROM producto p LEFT JOIN kardex_movimiento m ON m.PRODUCTO_id_producto = p.id_producto';
    $params = [$start, $start, $end, $start, $end, $end, $start, $end];
    if ($product > 0) {
        $sql .= ' WHERE p.id_producto = ?';
        $params[] = $product;
    }
    $sql .= ' GROUP BY p.id_producto, p.nombre, p.codigo_barra, p.estado, p.stock, p.stock_minimo ORDER BY p.nombre, p.id_producto';
    return kardexStatement($db, $sql, $params)->get_result()->fetch_all(MYSQLI_ASSOC);
}
