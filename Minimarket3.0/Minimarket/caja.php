<?php
require __DIR__ . '/includes/session.php';
requireLogin();
require_once __DIR__ . '/conexion.php';
require __DIR__ . '/includes/caja.php';

$shift = null;
$payments = [];
$history = [];
$paymentsByShift = [];
$hasOlder = false;
$before = filter_input(INPUT_GET, 'antes', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$cashAvailable = true;
$error = '';
$pendingOpening = false;
$flash = $_SESSION['caja_aviso'] ?? '';
unset($_SESSION['caja_aviso']);

if (!$db_error) {
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $transaction = false;
        try {
            if (!validFormToken($_POST['csrf'] ?? null)) {
                throw new DomainException('El formulario venció. Vuelve a intentarlo desde esta página.');
            }
            $action = $_POST['accion'] ?? '';
            $user = (int) $_SESSION['id_usuario'];
            $now = date('Y-m-d H:i:s');
            if ($action === 'abrir') {
                $pendingOpening = true;
                $amount = cashCents($_POST['monto'] ?? null);
                if ($amount === null) {
                    throw new DomainException('Revisa el monto del fondo inicial e inténtalo de nuevo.');
                }
                $stmt = $conexion->prepare('INSERT INTO caja_turno (abierta_en, abierta_por, fondo_inicial) VALUES (?, ?, ?)');
                stmtExecute($stmt, [$now, $user, $amount / 100]);
                $_SESSION['caja_aviso'] = 'Caja abierta. Ya puedes registrar ventas.';
            } elseif ($action === 'cerrar' || $action === 'cerrar_auto') {
                $automatic = $action === 'cerrar_auto';
                $conexion->begin_transaction();
                $transaction = true;
                $active = activeCashShift($conexion, true);
                if (!$active || (string) $active['id_turno'] !== ($_POST['turno'] ?? null)) {
                    throw new DomainException('Ese turno ya terminó. Revisa el estado actual de la caja.');
                }
                $activeId = (int) $active['id_turno'];
                $counted = null;
                if (!$automatic) {
                    $counted = cashCents($_POST['monto'] ?? null);
                    if ($counted === null) {
                        throw new DomainException('Ingresa el efectivo contado, con hasta dos decimales.');
                    }
                }
                $recordedPayments = cashShiftPayments($conexion, $activeId);
                $expected = expectedCashCents($active, $recordedPayments[$activeId] ?? []);
                if (!$automatic && (string) $expected !== ($_POST['esperado'] ?? null)) {
                    throw new DomainException('El efectivo esperado cambió. Revisa la diferencia actualizada y vuelve a confirmar el cierre.');
                }
                $stmt = $conexion->prepare('UPDATE caja_turno SET cerrada_en = ?, cerrada_por = ?,
                    efectivo_esperado = ?, efectivo_contado = ? WHERE id_turno = ?');
                stmtExecute($stmt, [date('Y-m-d H:i:s'), $user, $expected / 100, $counted === null ? null : $counted / 100, $activeId]);
                $conexion->commit();
                $_SESSION['caja_aviso'] = $automatic
                    ? 'Caja cerrada con un efectivo esperado de ' . cashLabel($expected) . '. El historial muestra el importe como estimado y el estado «Cuadra (automático)».'
                    : 'Caja cerrada. El conteo y la diferencia están en el historial.';
            } elseif ($action === 'registrar_conteo') {
                $closedId = filter_input(INPUT_POST, 'turno', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                $counted = cashCents($_POST['monto'] ?? null);
                if (!$closedId || $counted === null) {
                    throw new DomainException('Selecciona un cierre e ingresa el efectivo contado con hasta dos decimales.');
                }
                $stmt = $conexion->prepare('UPDATE caja_turno SET efectivo_contado = ?
                    WHERE id_turno = ? AND cerrada_en IS NOT NULL
                    AND efectivo_esperado IS NOT NULL AND efectivo_contado IS NULL
                    AND (? = 1 OR abierta_por = ? OR cerrada_por = ?)');
                stmtExecute($stmt, [$counted / 100, $closedId, (int) isAdmin(), $user, $user]);
                if ($stmt->affected_rows !== 1) {
                    throw new DomainException('Este cierre ya tiene un conteo o no está disponible para tu cuenta.');
                }
                $_SESSION['caja_aviso'] = 'Conteo guardado. El historial muestra la diferencia real del turno #' . $closedId . '.';
                header('Location: caja.php' . ($before ? '?antes=' . $before : '') . '#turno-' . $closedId, true, 303);
                exit;
            } else {
                throw new DomainException('Selecciona una operación de caja válida.');
            }
            header('Location: caja.php', true, 303);
            exit;
        } catch (DomainException $exception) {
            if ($transaction) $conexion->rollback();
            $error = $exception->getMessage();
        } catch (mysqli_sql_exception $exception) {
            if ($transaction) $conexion->rollback();
            $error = $exception->getCode() === 1062
                ? 'Ya hay un turno abierto.'
                : 'No se pudo guardar la operación de caja.';
            if ($exception->getCode() !== 1062) error_log($exception->getMessage());
        }
    }

    try {
        $shift = activeCashShift($conexion);
        $cashierId = isAdmin() ? null : (int) $_SESSION['id_usuario'];
        $stmt = $conexion->prepare('SELECT t.*, a.nombre AS quien_abre, c.nombre AS quien_cierra
            FROM caja_turno t JOIN usuario a ON a.id_usuario = t.abierta_por
            JOIN usuario c ON c.id_usuario = t.cerrada_por
            WHERE t.cerrada_en IS NOT NULL AND t.id_turno < ?
                AND (? IS NULL OR t.abierta_por = ? OR t.cerrada_por = ?)
            ORDER BY t.id_turno DESC LIMIT 21');
        stmtExecute($stmt, [$before ?: PHP_INT_MAX, $cashierId, $cashierId, $cashierId]);
        $history = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $hasOlder = count($history) > 20;
        if ($hasOlder) array_pop($history);

        $shiftIds = array_map('intval', array_column($history, 'id_turno'));
        if ($shift) $shiftIds[] = (int) $shift['id_turno'];
        $paymentsByShift = cashShiftPayments($conexion, ...$shiftIds);
        $payments = $shift ? ($paymentsByShift[$shift['id_turno']] ?? []) : [];
    } catch (mysqli_sql_exception $exception) {
        error_log($exception->getMessage());
        $error = 'No se pudo cargar la caja. Si acabas de actualizar el sistema, importa agregar_caja.sql.';
        $cashAvailable = false;
    }
    mysqli_report(MYSQLI_REPORT_OFF);
}
require __DIR__ . '/includes/header.php';
$retryOpening = $cashAvailable && !$shift && $pendingOpening;
?>
<header class="modern-card bg-dark text-white p-4 mb-4">
    <div class="d-flex flex-wrap gap-3 justify-content-between align-items-center">
        <div>
            <span class="small text-white-50 fw-semibold text-uppercase">Operación diaria</span>
            <h1 class="h3 text-white mt-1 mb-2"><i class="fa-solid fa-wallet me-2" aria-hidden="true"></i>Control de caja y turno diario</h1>
            <?php if ($cashAvailable): ?>
                <?php if ($shift): ?>
                    <span class="badge-custom badge-success-soft">Caja abierta · Turno #<?= (int) $shift['id_turno'] ?></span>
                    <span class="small text-white-50 ms-2"><?= e($shift['operador']) ?> · <?= e(date('d/m/Y H:i', strtotime($shift['abierta_en']))) ?></span>
                <?php else: ?>
                    <span class="badge-custom badge-neutral-soft">Caja cerrada</span>
                <?php endif; ?>
            <?php endif; ?>
        </div>
        <a href="ventas.php" class="btn btn-outline-light"><i class="fa-solid fa-cash-register me-2" aria-hidden="true"></i>Punto de venta</a>
    </div>
</header>

<?php if ($error && !$retryOpening): ?><p class="alert alert-warning" role="alert"><?= e($error) ?></p><?php endif; ?>
<?php if ($flash): ?><p class="alert alert-success" role="status"><?= e($flash) ?></p><?php endif; ?>

<?php if ($cashAvailable): ?>
    <?php if ($shift): ?>
        <?php
        $expected = expectedCashCents($shift, $payments);
        $cashSales = $payments['Efectivo'] ?? 0;
        $totalSales = array_sum($payments);
        ?>
        <div class="row g-3 mb-4">
            <div class="col-lg-7">
                <section class="modern-card h-100 p-4">
                    <h2 class="h5 mb-3">Resumen del turno</h2>
                    <div class="row g-2 mb-3">
                        <div class="col-sm-4">
                            <div class="rounded-3 bg-light p-3 h-100">
                                <div class="small text-muted">Ventas en efectivo</div>
                                <strong class="fs-5"><?= cashLabel($cashSales) ?></strong>
                            </div>
                        </div>
                        <div class="col-sm-4">
                            <div class="rounded-3 bg-light p-3 h-100">
                                <div class="small text-muted">Cobros sin efectivo</div>
                                <strong class="fs-5"><?= cashLabel($totalSales - $cashSales) ?></strong>
                            </div>
                        </div>
                        <div class="col-sm-4">
                            <div class="rounded-3 bg-primary-subtle p-3 h-100">
                                <div class="small text-primary-emphasis">Total vendido</div>
                                <strong class="fs-5"><?= cashLabel($totalSales) ?></strong>
                            </div>
                        </div>
                    </div>
                    <h3 class="h6">Desglose de cobros sin efectivo</h3>
                    <dl class="mb-0">
                        <?php foreach (NON_CASH_METHODS as $method): ?>
                            <div class="d-flex justify-content-between gap-2"><dt><?= e($method) ?></dt><dd><?= cashLabel($payments[$method] ?? 0) ?></dd></div>
                        <?php endforeach; ?>
                    </dl>
                </section>
            </div>
            <div class="col-lg-5">
                <section class="modern-card h-100 p-4">
                    <h2 class="h5">Cerrar caja</h2>
                    <p class="text-muted small">El efectivo esperado se calcula con el fondo inicial y las ventas en efectivo.</p>
                    <dl class="bg-light rounded-3 p-3">
                        <div class="d-flex justify-content-between gap-2"><dt>Fondo inicial</dt><dd><?= cashLabel((int) round($shift['fondo_inicial'] * 100)) ?></dd></div>
                        <div class="d-flex justify-content-between gap-2"><dt>Ventas en efectivo</dt><dd><?= cashLabel($cashSales) ?></dd></div>
                        <div class="d-flex justify-content-between gap-2 border-top pt-2"><dt>Efectivo esperado</dt><dd class="fw-bold mb-0"><?= cashLabel($expected) ?></dd></div>
                    </dl>
                    <form method="post" class="mt-2">
                        <input type="hidden" name="csrf" value="<?= e(formToken()) ?>">
                        <input type="hidden" name="accion" value="cerrar_auto">
                        <input type="hidden" name="turno" value="<?= (int) $shift['id_turno'] ?>">
                        <button class="btn btn-brand-primary" type="submit">Cerrar caja</button>
                    </form>
                    <p class="form-text mb-0">El cierre automático registra el saldo estimado y queda identificado en el historial.</p>
                </section>
            </div>
        </div>
    <?php else: ?>
        <section class="modern-card p-4 mb-4">
            <h2 class="h5">Abrir caja</h2>
            <p class="text-muted small">Registra cuánto efectivo hay en caja antes de vender.</p>
            <button class="btn btn-brand-success" type="button" data-bs-toggle="modal" data-bs-target="#openingModal">Abrir turno</button>
        </section>
        <div class="modal fade" id="openingModal" tabindex="-1" aria-labelledby="openingTitle" aria-hidden="true" <?= $retryOpening ? 'data-reopen' : '' ?>>
            <div class="modal-dialog modal-dialog-centered">
                <form method="post" class="modal-content">
                    <div class="modal-header bg-dark text-white">
                        <h2 class="modal-title h5 text-white" id="openingTitle">Apertura de caja</h2>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>
                    <div class="modal-body">
                        <?php if ($retryOpening && $error): ?><p class="alert alert-warning" role="alert"><?= e($error) ?></p><?php endif; ?>
                        <input type="hidden" name="csrf" value="<?= e(formToken()) ?>">
                        <input type="hidden" name="accion" value="abrir">
                        <label class="form-label" for="monto">Fondo inicial (S/)</label>
                        <input class="form-control" id="monto" name="monto" type="text" inputmode="decimal"
                            pattern="[0-9]{1,9}([.,][0-9]{1,2})?" maxlength="12" required>
                    </div>
                    <div class="modal-footer">
                        <button class="btn btn-light" type="button" data-bs-dismiss="modal">Cancelar</button>
                        <button class="btn btn-brand-success" type="submit">Confirmar apertura</button>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>

    <section class="modern-card">
        <h2 class="h5 p-3 mb-0 border-bottom"><?= isAdmin() ? 'Historial de cierres' : 'Cierres en los que participaste' ?></h2>
        <?php if (!$history): ?>
            <p class="text-muted p-3 mb-0">Aún no hay turnos cerrados.</p>
        <?php else: ?>
            <p class="small text-muted px-3 pt-3 mb-3">«Cuadra (automático)» usa el saldo estimado del sistema. Si contaste el efectivo al finalizar el turno, puedes guardar ese monto después desde el historial.</p>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Turno</th><th>Apertura</th><th>Cierre</th>
                            <th class="text-end">Ventas en efectivo</th><th class="text-end">Cobros sin efectivo</th><th class="text-end">Total vendido</th>
                            <th class="text-end">Fondo</th><th class="text-end">Efectivo esperado</th><th class="text-end">Contado o estimado</th><th class="text-end">Diferencia</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($history as $row): ?>
                            <?php
                            $recorded = $row['efectivo_contado'] === null ? null : (int) round($row['efectivo_contado'] * 100);
                            $estimated = $row['efectivo_esperado'] === null ? null : (int) round($row['efectivo_esperado'] * 100);
                            $difference = $recorded === null || $estimated === null ? null : $recorded - $estimated;
                            $closedPayments = $paymentsByShift[$row['id_turno']] ?? [];
                            $closedCashSales = $closedPayments['Efectivo'] ?? 0;
                            $closedTotal = array_sum($closedPayments);
                            ?>
                            <tr id="turno-<?= (int) $row['id_turno'] ?>">
                                <td>#<?= (int) $row['id_turno'] ?></td>
                                <td class="text-nowrap"><?= e(date('d/m/Y H:i', strtotime($row['abierta_en']))) ?><br><small><?= e($row['quien_abre']) ?></small></td>
                                <td class="text-nowrap"><?= e(date('d/m/Y H:i', strtotime($row['cerrada_en']))) ?><br><small><?= e($row['quien_cierra']) ?></small></td>
                                <td class="text-end text-nowrap"><?= cashLabel($closedCashSales) ?></td>
                                <td class="text-end">
                                    <details class="text-nowrap">
                                        <summary class="text-primary"><?= cashLabel($closedTotal - $closedCashSales) ?></summary>
                                        <dl class="small mb-0 mt-1">
                                            <?php foreach (NON_CASH_METHODS as $method): ?>
                                                <div class="d-flex justify-content-between gap-2">
                                                    <dt><?= e($method) ?></dt><dd class="mb-0"><?= cashLabel($closedPayments[$method] ?? 0) ?></dd>
                                                </div>
                                            <?php endforeach; ?>
                                        </dl>
                                    </details>
                                </td>
                                <td class="text-end text-nowrap fw-bold"><?= cashLabel($closedTotal) ?></td>
                                <td class="text-end text-nowrap"><?= cashLabel((int) round($row['fondo_inicial'] * 100)) ?></td>
                                <td class="text-end text-nowrap"><?= $estimated === null ? '—' : cashLabel($estimated) ?></td>
                                <td class="text-end text-nowrap">
                                    <?php if ($recorded !== null): ?>
                                        <?= cashLabel($recorded) ?>
                                    <?php elseif ($estimated !== null): ?>
                                        <?= cashLabel($estimated) ?><br><small class="text-muted">Estimado</small>
                                        <details class="mt-1">
                                            <summary class="small text-primary">Registrar conteo</summary>
                                            <form method="post" class="mt-2">
                                                <input type="hidden" name="csrf" value="<?= e(formToken()) ?>">
                                                <input type="hidden" name="accion" value="registrar_conteo">
                                                <input type="hidden" name="turno" value="<?= (int) $row['id_turno'] ?>">
                                                <label class="small form-label" for="historicalCount-<?= (int) $row['id_turno'] ?>">Efectivo al cierre (S/)</label>
                                                <input class="form-control form-control-sm text-end mb-2" id="historicalCount-<?= (int) $row['id_turno'] ?>" name="monto"
                                                    type="text" inputmode="decimal" pattern="[0-9]{1,9}([.,][0-9]{1,2})?" maxlength="12" required>
                                                <button class="btn btn-sm btn-outline-primary" type="submit">Guardar conteo</button>
                                            </form>
                                        </details>
                                    <?php else: ?>
                                        <span class="text-muted">—</span>
                                    <?php endif; ?>
                                </td>
                                <?php if ($estimated === null): ?>
                                    <td class="text-end text-nowrap text-muted">—</td>
                                <?php elseif ($difference === null): ?>
                                    <td class="text-end text-nowrap text-success">
                                        <?= cashLabel(0) ?><br><small>Cuadra (automático)</small>
                                    </td>
                                <?php else: ?>
                                    <td class="text-end text-nowrap <?= $difference < 0 ? 'text-danger' : 'text-success' ?>">
                                        <?= cashLabel($difference) ?><br><small><?= $difference === 0 ? 'Cuadra' : ($difference < 0 ? 'Faltante' : 'Sobrante') ?></small>
                                    </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
        <?php if ($before || $hasOlder): ?>
            <nav class="p-3 border-top d-flex gap-2 flex-wrap" aria-label="Páginas del historial de cierres">
                <?php if ($before): ?><a href="caja.php" class="btn btn-sm btn-outline-primary">Cierres más recientes</a><?php endif; ?>
                <?php if ($hasOlder): ?><a href="caja.php?antes=<?= (int) end($history)['id_turno'] ?>" class="btn btn-sm btn-outline-primary">Cierres anteriores</a><?php endif; ?>
            </nav>
        <?php endif; ?>
    </section>
<?php endif; ?>
<?php if ($cashAvailable && !$shift): ?>
<script>
    const cashModal = document.getElementById('openingModal');
    cashModal.addEventListener('shown.bs.modal', () => cashModal.querySelector('input[name="monto"]').focus());
    if (cashModal.hasAttribute('data-reopen')) {
        document.addEventListener('DOMContentLoaded', () => bootstrap.Modal.getOrCreateInstance(cashModal).show());
    }
</script>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
