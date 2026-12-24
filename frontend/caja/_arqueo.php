<?php
// frontend/caja/_arqueo.php
// Tabla para contar billetes y monedas (arqueo). La usan la apertura y el cierre de caja.
//
// Antes de incluirla, definir (opcional):
//   $arqueo_id      string  prefijo de los ids HTML (por defecto 'arqueo')
//   $arqueo_inicial array   [denominacion => cantidad] para precargar
//   $arqueo_esperado float  si se define, muestra la diferencia contra este monto en vivo
require_once __DIR__ . '/../../backend/caja/_caja.php';

$arqueo_id = $arqueo_id ?? 'arqueo';
$arqueo_inicial = $arqueo_inicial ?? [];
$arqueo_esperado = $arqueo_esperado ?? null;
?>
<div class="table-responsive">
    <table class="table table-sm align-middle mb-2" id="<?php echo $arqueo_id; ?>_tabla">
        <thead class="table-light">
            <tr>
                <th>Denominación</th>
                <th style="width: 130px;">Cantidad</th>
                <th class="text-end">Subtotal</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach (CAJA_DENOMINACIONES as $den): ?>
                <tr>
                    <td>
                        <span class="fw-semibold">RD$ <?php echo number_format($den); ?></span>
                        <small class="text-muted ms-1"><?php echo $den >= 20 && $den != 25 ? 'billete' : 'moneda'; ?></small>
                    </td>
                    <td>
                        <input type="number" min="0" step="1" inputmode="numeric"
                               class="form-control form-control-sm <?php echo $arqueo_id; ?>_cant"
                               data-den="<?php echo $den; ?>"
                               value="<?php echo (int) ($arqueo_inicial[$den] ?? 0) ?: ''; ?>" placeholder="0">
                    </td>
                    <td class="text-end <?php echo $arqueo_id; ?>_sub" data-den="<?php echo $den; ?>">0.00</td>
                </tr>
            <?php endforeach; ?>
        </tbody>
        <tfoot>
            <tr class="table-active">
                <th colspan="2">Total contado</th>
                <th class="text-end" id="<?php echo $arqueo_id; ?>_total">RD$ 0.00</th>
            </tr>
            <?php if ($arqueo_esperado !== null): ?>
                <tr>
                    <td colspan="2">Efectivo esperado</td>
                    <td class="text-end">RD$ <?php echo number_format($arqueo_esperado, 2); ?></td>
                </tr>
                <tr>
                    <th colspan="2">Diferencia</th>
                    <th class="text-end" id="<?php echo $arqueo_id; ?>_dif">RD$ 0.00</th>
                </tr>
            <?php endif; ?>
        </tfoot>
    </table>
</div>
<div class="d-flex justify-content-between align-items-center">
    <small class="text-muted">Escribe cuántos billetes o monedas hay de cada tipo.</small>
    <button type="button" class="btn btn-sm btn-outline-secondary" id="<?php echo $arqueo_id; ?>_limpiar">Limpiar conteo</button>
</div>

<script>
(function () {
    const id = '<?php echo $arqueo_id; ?>';
    const esperado = <?php echo $arqueo_esperado === null ? 'null' : json_encode((float) $arqueo_esperado); ?>;
    const fmt = n => n.toLocaleString('es-DO', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    function calcular() {
        let total = 0;
        document.querySelectorAll('.' + id + '_cant').forEach(inp => {
            const den = parseInt(inp.dataset.den, 10);
            const cant = Math.max(0, parseInt(inp.value, 10) || 0);
            const sub = den * cant;
            total += sub;
            document.querySelector('.' + id + '_sub[data-den="' + den + '"]').textContent = fmt(sub);
        });
        document.getElementById(id + '_total').textContent = 'RD$ ' + fmt(total);
        if (esperado !== null) {
            const dif = Math.round((total - esperado) * 100) / 100;
            const el = document.getElementById(id + '_dif');
            el.textContent = (dif > 0 ? '+' : '') + 'RD$ ' + fmt(dif) + (dif > 0 ? '  (sobrante)' : dif < 0 ? '  (faltante)' : '  (cuadra)');
            el.className = 'text-end ' + (dif === 0 ? 'text-success' : dif > 0 ? 'text-primary' : 'text-danger');
        }
        document.dispatchEvent(new CustomEvent('arqueo:cambio', { detail: { id: id, total: total } }));
        return total;
    }

    // Devuelve [{denominacion, cantidad}, ...] solo con lo que tiene cantidad
    window['obtenerDesglose_' + id] = function () {
        const lista = [];
        document.querySelectorAll('.' + id + '_cant').forEach(inp => {
            const cant = Math.max(0, parseInt(inp.value, 10) || 0);
            if (cant > 0) lista.push({ denominacion: parseInt(inp.dataset.den, 10), cantidad: cant });
        });
        return lista;
    };
    window['totalArqueo_' + id] = calcular;

    document.querySelectorAll('.' + id + '_cant').forEach(inp => inp.addEventListener('input', calcular));
    document.getElementById(id + '_limpiar').addEventListener('click', () => {
        document.querySelectorAll('.' + id + '_cant').forEach(inp => inp.value = '');
        calcular();
    });
    calcular();
})();
</script>
