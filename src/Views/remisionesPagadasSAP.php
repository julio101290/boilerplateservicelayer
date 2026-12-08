<?= $this->extend('julio101290\boilerplate\Views\layout\index') ?>

<?= $this->section('content') ?>

<div class="content-header">
    <div class="container-fluid">
        <div class="row mb-2">
            <div class="col-sm-6">
                <h1 class="m-0"><?= esc($title ?? 'Remisiones Pagadas - Saldos Iniciales') ?></h1>
            </div>
            <div class="col-sm-6">
                <ol class="breadcrumb float-sm-right">
                    <li class="breadcrumb-item"><a href="<?= base_url('admin') ?>">Inicio</a></li>
                    <li class="breadcrumb-item active">Remisiones Pagadas SAP</li>
                </ol>
            </div>
        </div>
    </div>
</div>

<section class="content">
    <div class="container-fluid">

        <!-- Tarjeta de Filtros -->
        <div class="card card-outline card-danger">
            <div class="card-header">
                <h3 class="card-title"><i class="fas fa-filter mr-1"></i> Filtros de Consulta (Corte 2025-12-31)</h3>
                <div class="card-tools">
                    <button type="button" class="btn btn-tool" data-card-widget="collapse">
                        <i class="fas fa-minus"></i>
                    </button>
                </div>
            </div>
            <div class="card-body">
                <form id="formFiltrosRemisiones" onsubmit="return false;">
                    <div class="row">
                        <div class="col-md-3">
                            <div class="form-group">
                                <label for="idEmpresa">Empresa</label>
                                <select id="idEmpresa" name="idEmpresa" class="form-control select2">
                                    <?php foreach (($empresas ?? []) as $emp): ?>
                                        <option value="<?= (int) $emp['id'] ?>" <?= ((int) $emp['id'] === (int) ($idEmpresa ?? 1)) ? 'selected' : '' ?>>
                                            <?= esc($emp['nombre']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <div class="col-md-2">
                            <div class="form-group">
                                <label for="fechaIni">Fecha Inicial</label>
                                <input type="date" id="fechaIni" name="fechaIni" class="form-control" value="<?= esc($fechaIni ?? date('Y-m-01')) ?>">
                            </div>
                        </div>

                        <div class="col-md-2">
                            <div class="form-group">
                                <label for="fechaFin">Fecha Final</label>
                                <input type="date" id="fechaFin" name="fechaFin" class="form-control" value="<?= esc($fechaFin ?? date('Y-m-d')) ?>">
                            </div>
                        </div>

                        <div class="col-md-2">
                            <div class="form-group">
                                <label for="tipo">Tipo</label>
                                <select id="tipo" name="tipo" class="form-control">
                                    <option value="TODOS">Todos</option>
                                    <option value="FACTURA">Factura</option>
                                    <option value="SIN_FACTURA">Sin Factura</option>
                                </select>
                            </div>
                        </div>

                        <div class="col-md-3">
                            <div class="form-group">
                                <label for="filtroTexto">Buscar Folio / Ref. / Cliente / Partida</label>
                                <input type="text" id="filtroTexto" name="filtroTexto" class="form-control" placeholder="Ej. 1045, cliente, código...">
                            </div>
                        </div>
                    </div>

                    <div class="row mt-2">
                        <div class="col-md-12 d-flex justify-content-between align-items-center flex-wrap">
                            <small class="text-muted">
                                <i class="fas fa-info-circle mr-1"></i>
                                <?= esc($subtitle ?? 'Consulta de facturas pagadas y órdenes/remisiones sin factura con corte al 2025-12-31') ?>
                            </small>
                            <div class="btn-group mt-2 mt-md-0">
                                <button type="button" id="btnConsultar" class="btn btn-danger">
                                    <i class="fas fa-search mr-1"></i> Consultar
                                </button>
                                <button type="button" id="btnExportarCsv" class="btn btn-success">
                                    <i class="fas fa-file-csv mr-1"></i> Exportar CSV
                                </button>
                                <button type="button" id="btnLimpiar" class="btn btn-secondary">
                                    <i class="fas fa-eraser mr-1"></i> Limpiar
                                </button>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <!-- Resumen Rápido -->
        <div class="row">
            <div class="col-md-4">
                <div class="info-box shadow-sm">
                    <span class="info-box-icon bg-danger"><i class="fas fa-list"></i></span>
                    <div class="info-box-content">
                        <span class="info-box-text">Total Partidas</span>
                        <span class="info-box-number" id="kpiTotal">0</span>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="info-box shadow-sm">
                    <span class="info-box-icon bg-primary"><i class="fas fa-file-invoice"></i></span>
                    <div class="info-box-content">
                        <span class="info-box-text">Facturas</span>
                        <span class="info-box-number" id="kpiFacturas">0</span>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="info-box shadow-sm">
                    <span class="info-box-icon bg-warning"><i class="fas fa-file-alt"></i></span>
                    <div class="info-box-content">
                        <span class="info-box-text">Sin Factura</span>
                        <span class="info-box-number" id="kpiSinFactura">0</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Tabla de Resultados -->
        <div class="card card-outline card-dark">
            <div class="card-header">
                <h3 class="card-title"><i class="fas fa-table mr-1"></i> Detalle de Remisiones Pagadas (Saldos Iniciales)</h3>
            </div>
            <div class="card-body table-responsive">
                <table id="tablaRemisionesPagadas" class="table table-bordered table-striped table-hover table-sm w-100">
                    <thead class="thead-dark">
                        <tr>
                            <th>Tipo</th>
                            <th>DocNum</th>
                            <th>NumAtCard</th>
                            <th>CardCode</th>
                            <th>CardName</th>
                            <th>Dscription</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>

    </div>
</section>

<?= $this->endSection() ?>

<?= $this->section('js') ?>
<script>
(function ($) {
    'use strict';

    let csrfName = '<?= csrf_token() ?>';
    let csrfHash = '<?= csrf_hash() ?>';
    let tabla = null;

    function initDataTable() {
        tabla = $('#tablaRemisionesPagadas').DataTable({
            data: [],
            responsive: true,
            pageLength: 25,
            order: [[1, 'asc']],
            language: {
                url: '//cdn.datatables.net/plug-ins/1.13.7/i18n/es-ES.json'
            },
            columns: [
                {
                    data: 'Tipo',
                    className: 'text-center',
                    render: function (data) {
                        if (data === 'Factura') {
                            return '<span class="badge badge-primary">Factura</span>';
                        }
                        return '<span class="badge badge-warning">Sin Factura</span>';
                    }
                },
                { data: 'DocNum', className: 'text-center font-weight-bold' },
                { data: 'NumAtCard' },
                { data: 'CardCode', className: 'text-center' },
                { data: 'CardName' },
                { data: 'Dscription' }
            ]
        });
    }

    function updateKpis(rows) {
        let total = rows.length;
        let facturas = 0;
        let sinFactura = 0;

        rows.forEach(function (item) {
            if (item.Tipo === 'Factura') {
                facturas++;
            } else if (item.Tipo === 'Sin Factura') {
                sinFactura++;
            }
        });

        $('#kpiTotal').text(total);
        $('#kpiFacturas').text(facturas);
        $('#kpiSinFactura').text(sinFactura);
    }

    function consultarDatos() {
        const payload = {
            idEmpresa: $('#idEmpresa').val(),
            fechaIni: $('#fechaIni').val(),
            fechaFin: $('#fechaFin').val(),
            tipo: $('#tipo').val(),
            filtroTexto: $('#filtroTexto').val()
        };
        payload[csrfName] = csrfHash;

        const $btn = $('#btnConsultar');
        const originalHtml = $btn.html();
        $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin mr-1"></i> Consultando...');

        $.ajax({
            url: '<?= site_url('remisiones-pagadas-sap/getDataAjax') ?>',
            type: 'POST',
            dataType: 'json',
            data: payload,
            success: function (res) {
                if (res && res.token) {
                    csrfHash = res.token;
                }

                if (!res || res.error) {
                    tabla.clear().draw();
                    updateKpis([]);
                    if (typeof Swal !== 'undefined') {
                        Swal.fire('Aviso', (res && res.message) ? res.message : 'No se pudo obtener la información.', 'warning');
                    } else {
                        alert((res && res.message) ? res.message : 'No se pudo obtener la información.');
                    }
                    return;
                }

                const rows = Array.isArray(res.data) ? res.data : [];
                tabla.clear();
                tabla.rows.add(rows);
                tabla.draw();
                updateKpis(rows);
            },
            error: function (xhr) {
                tabla.clear().draw();
                updateKpis([]);
                const msg = xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : 'Error de comunicación con el servidor.';
                if (typeof Swal !== 'undefined') {
                    Swal.fire('Error', msg, 'error');
                } else {
                    alert(msg);
                }
            },
            complete: function () {
                $btn.prop('disabled', false).html(originalHtml);
            }
        });
    }

    function exportarCsv() {
        const query = new URLSearchParams({
            idEmpresa: $('#idEmpresa').val() || 1,
            fechaIni: $('#fechaIni').val() || '',
            fechaFin: $('#fechaFin').val() || '',
            tipo: $('#tipo').val() || 'TODOS',
            filtroTexto: $('#filtroTexto').val() || ''
        });

        window.location.href = '<?= site_url('remisiones-pagadas-sap/exportCsv') ?>?' + query.toString();
    }

    $(document).ready(function () {
        if ($.fn.select2) {
            $('.select2').select2({
                theme: 'bootstrap4',
                width: '100%'
            });
        }

        initDataTable();
        consultarDatos();

        $('#btnConsultar').on('click', consultarDatos);
        $('#btnExportarCsv').on('click', exportarCsv);

        $('#filtroTexto').on('keypress', function (e) {
            if (e.which === 13) {
                e.preventDefault();
                consultarDatos();
            }
        });

        $('#btnLimpiar').on('click', function () {
            $('#fechaIni').val('<?= date('Y-m-01') ?>');
            $('#fechaFin').val('<?= date('Y-m-d') ?>');
            $('#tipo').val('TODOS').trigger('change');
            $('#filtroTexto').val('');
            consultarDatos();
        });
    });
})(jQuery);
</script>
<?= $this->endSection() ?>