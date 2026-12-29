<?= $this->include('julio101290\boilerplate\Views\load\select2') ?>
<?= $this->include('julio101290\boilerplate\Views\load\datatables') ?>
<?= $this->extend('julio101290\boilerplate\Views\layout\index') ?>

<?= $this->section('content') ?>

<style>
    :root {
        --corp-red: #a82020;
        --corp-red-dark: #821414;
    }
    .bg-corp-red {
        background-color: var(--corp-red) !important;
        color: #ffffff !important;
    }
    .btn-corp-red {
        background-color: var(--corp-red) !important;
        border-color: var(--corp-red-dark) !important;
        color: #ffffff !important;
    }
    .btn-corp-red:hover {
        background-color: var(--corp-red-dark) !important;
        color: #ffffff !important;
    }
    .card-corp-red.card-outline {
        border-top: 3px solid var(--corp-red) !important;
    }
    .select2-container--default .select2-results__option--highlighted[aria-selected] {
        background-color: var(--corp-red) !important;
    }
    .table-rem th {
        font-size: 0.76rem;
        vertical-align: middle !important;
        white-space: nowrap;
    }
    .table-rem td {
        font-size: 0.79rem;
        vertical-align: middle !important;
        white-space: nowrap;
    }
    #tableRemisiones tbody tr {
        cursor: pointer;
    }
</style>

<input type="hidden" class="txt_csrfname" name="<?= csrf_token() ?>" value="<?= csrf_hash() ?>">

<!-- KPIs -->
<div class="row mb-2">
    <div class="col-lg-3 col-sm-6 col-12">
        <div class="info-box shadow-sm">
            <span class="info-box-icon bg-corp-red"><i class="fas fa-file-invoice-dollar"></i></span>
            <div class="info-box-content">
                <span class="info-box-text font-weight-bold">Venta Total</span>
                <span class="info-box-number h5 mb-0" id="kpiVentaTotal">$ 0.00</span>
                <small class="text-muted">Partidas: <span id="kpiTotalRegistros">0</span></small>
            </div>
        </div>
    </div>
    <div class="col-lg-3 col-sm-6 col-12">
        <div class="info-box shadow-sm">
            <span class="info-box-icon bg-secondary"><i class="fas fa-boxes"></i></span>
            <div class="info-box-content">
                <span class="info-box-text font-weight-bold">Costo Total</span>
                <span class="info-box-number h5 mb-0" id="kpiCostoTotal">$ 0.00</span>
                <small class="text-muted">OINM / Producción</small>
            </div>
        </div>
    </div>
    <div class="col-lg-3 col-sm-6 col-12">
        <div class="info-box shadow-sm">
            <span class="info-box-icon bg-success"><i class="fas fa-chart-line"></i></span>
            <div class="info-box-content">
                <span class="info-box-text font-weight-bold text-success">Utilidad Bruta</span>
                <span class="info-box-number h5 mb-0 text-success" id="kpiUtilidad">$ 0.00</span>
                <small class="text-muted">Margen: <b id="kpiMargen">0.00%</b></small>
            </div>
        </div>
    </div>
    <div class="col-lg-3 col-sm-6 col-12">
        <div class="info-box shadow-sm">
            <span class="info-box-icon bg-info"><i class="fas fa-weight-hanging"></i></span>
            <div class="info-box-content">
                <span class="info-box-text font-weight-bold text-info">Cant. Cemento</span>
                <span class="info-box-number h5 mb-0 text-info" id="kpiCemento">0.00</span>
                <small class="text-muted">Salida OF (OIGE / OWOR)</small>
            </div>
        </div>
    </div>
</div>

<!-- CARD PRINCIPAL -->
<div class="card card-corp-red card-outline shadow-sm">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center py-2">
        <h3 class="card-title font-weight-bold" style="color: var(--corp-red);">
            <i class="fas fa-truck-loading mr-1"></i> <?= esc($title) ?>
        </h3>
        <div class="card-tools ml-auto d-flex flex-wrap align-items-center" style="gap: 8px;">
            <button type="button" class="btn btn-outline-success btn-sm font-weight-bold" id="btnExportExcel">
                <i class="fas fa-file-excel mr-1"></i> Exportar Excel
            </button>
            <button type="button" class="btn btn-outline-danger btn-sm font-weight-bold" id="btnExportPdf">
                <i class="fas fa-file-pdf mr-1"></i> Exportar PDF
            </button>
            <span class="badge badge-secondary p-2">
                <i class="fas fa-eye mr-1"></i> Solo Lectura (SAP HANA)
            </span>
        </div>
    </div>

    <div class="card-body p-3">
        <!-- FILTROS -->
        <div class="bg-light p-2 rounded border mb-3">
            <div class="form-row align-items-end">
                <div class="form-group col-lg-2 col-md-4 col-sm-6 col-12 mb-2">
                    <label class="mb-1 font-weight-bold" style="color: var(--corp-red);">
                        <i class="fas fa-building mr-1"></i> Empresa
                    </label>
                    <select class="form-control form-control-sm select2" id="idEmpresa" style="width:100%;">
                        <?php foreach ($empresas as $emp) : ?>
                            <option value="<?= $emp['id'] ?>" <?= (int) $emp['id'] === (int) $idEmpresa ? 'selected' : '' ?>>
                                <?= $emp['id'] ?> - <?= esc($emp['nombre']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group col-lg-2 col-md-4 col-sm-6 col-12 mb-2">
                    <label class="mb-1 font-weight-bold" style="color: var(--corp-red);">
                        <i class="fas fa-store mr-1"></i> Sucursal
                    </label>
                    <select class="form-control form-control-sm select2" id="filtroSucursal" style="width:100%;">
                        <option value="TODOS">TODOS</option>
                    </select>
                </div>

                <div class="form-group col-lg-3 col-md-8 col-sm-12 col-12 mb-2">
                    <label class="mb-1 font-weight-bold" style="color: var(--corp-red);">
                        <i class="fas fa-user-tie mr-1"></i> Cliente (Opcional)
                    </label>
                    <select class="form-control form-control-sm" id="filtroCliente" style="width:100%;"></select>
                </div>

                <div class="form-group col-lg-2 col-md-4 col-sm-6 col-12 mb-2">
                    <label class="mb-1 font-weight-bold" style="color: var(--corp-red);">
                        <i class="fas fa-filter mr-1"></i> Filtrar Fecha Por
                    </label>
                    <select class="form-control form-control-sm" id="filtroTipoFecha">
                        <option value="REMISION" selected>Fecha Remisión (DocDate)</option>
                        <option value="PAGO">Fecha Pago / Cierre</option>
                    </select>
                </div>

                <div class="form-group col-lg-3 col-md-8 col-sm-12 col-12 mb-2">
                    <div class="form-row">
                        <div class="col-6">
                            <label class="mb-1 font-weight-bold" style="color: var(--corp-red);">
                                <i class="fas fa-calendar-alt mr-1"></i> Fecha Ini
                            </label>
                            <input type="date" class="form-control form-control-sm" id="fechaIni" value="<?= esc($fechaIni) ?>">
                        </div>
                        <div class="col-6">
                            <label class="mb-1 font-weight-bold" style="color: var(--corp-red);">
                                <i class="fas fa-calendar-check mr-1"></i> Fecha Fin
                            </label>
                            <input type="date" class="form-control form-control-sm" id="fechaFin" value="<?= esc($fechaFin) ?>">
                        </div>
                    </div>
                </div>
            </div>

            <div class="form-row align-items-end border-top pt-2 mt-1">
                <div class="form-group col-lg-2 col-md-4 col-sm-6 col-12 mb-1">
                    <label class="mb-1 small font-weight-bold">Tipo Movimiento</label>
                    <select class="form-control form-control-sm" id="filtroTipoVenta">
                        <option value="TODOS" selected>Todos (VENTA y SIN FACTURA)</option>
                        <option value="VENTA">Solo VENTA (ODLN)</option>
                        <option value="SIN FACTURA">Solo SIN FACTURA (OWTR)</option>
                    </select>
                </div>

                <div class="form-group col-lg-2 col-md-4 col-sm-6 col-12 mb-1">
                    <label class="mb-1 small font-weight-bold">¿Solo Concreto?</label>
                    <select class="form-control form-control-sm" id="filtroConcreto">
                        <option value="N" selected>No (Todos los artículos)</option>
                        <option value="Y">Sí (QryGroup12 = Y)</option>
                    </select>
                </div>

                <div class="form-group col-lg-5 col-md-8 col-sm-12 col-12 mb-1">
                    <label class="mb-1 small font-weight-bold">Buscar Remisión / Cliente / Artículo / Vendedor / Equipo / Chofer</label>
                    <input type="text" class="form-control form-control-sm" id="filtroTexto" placeholder="Ej. folio remisión, cliente, concreto, operador...">
                </div>

                <div class="form-group col-lg-3 col-md-4 col-sm-6 col-12 mb-1">
                    <button type="button" class="btn btn-corp-red btn-sm btn-block font-weight-bold" id="btnConsultar">
                        <i class="fas fa-search mr-1"></i> Consultar
                    </button>
                </div>
            </div>
        </div>

        <!-- TABLA -->
        <div class="table-responsive">
            <table id="tableRemisiones" class="table table-bordered table-hover table-sm w-100 table-rem">
                <thead class="bg-corp-red text-center">
                    <tr>
                        <th>Fecha Rem.</th>
                        <th>Fecha Pago</th>
                        <th>Tipo</th>
                        <th>Remisión</th>
                        <th>Almacén</th>
                        <th>Obra</th>
                        <th>Cliente</th>
                        <th>Vendedor</th>
                        <th>Artículo</th>
                        <th>Descripción</th>
                        <th>Cant.</th>
                        <th>Unidad</th>
                        <th>P. Unit.</th>
                        <th>% Desc.</th>
                        <th>P. Final</th>
                        <th>Total</th>
                        <th>Costo</th>
                        <th>Utilidad</th>
                        <th>Cemento</th>
                        <th>Factura</th>
                        <th>Pedido</th>
                        <th>Equipo</th>
                        <th>Chofer</th>
                        <th>Cierre</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>

<!-- MODAL DETALLE DE REGISTRO -->
<div class="modal fade" id="modalDetalleRemision" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header bg-dark text-white py-2">
                <h5 class="modal-title font-weight-bold">
                    <i class="fas fa-info-circle mr-1"></i> <span id="detRemTitulo">Detalle de Remisión</span>
                </h5>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Cerrar">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body p-3" id="detRemBody"></div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<?= $this->endSection() ?>

<?= $this->section('js') ?>
<script>
    var tableRemisiones = null;

    $(document).ready(function () {
        $('#idEmpresa, #filtroSucursal').select2();
        inicializarSelectCliente();
        inicializarDataTable();
        cargarSucursales();

        $('#idEmpresa').on('change', function () {
            $('#filtroCliente').val(null).trigger('change');
            cargarSucursales();
        });

        $('#btnConsultar').on('click', function () {
            consultarReporte();
        });

        $('#filtroTexto').on('keypress', function (e) {
            if (e.which === 13) {
                consultarReporte();
            }
        });

        $('#btnExportPdf').on('click', function () {
            exportarPDF();
        });

        $('#btnExportExcel').on('click', function () {
            exportarExcel();
        });

        $('#tableRemisiones tbody').on('click', 'tr', function () {
            var row = tableRemisiones.row(this).data();
            if (!row) return;
            mostrarDetalleFila(row);
        });
    });

    function fmtMoney(val) {
        var n = parseFloat(val || 0);
        return '$ ' + n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function fmtNum(val) {
        var n = parseFloat(val || 0);
        return n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function escHtml(str) {
        return String(str || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function obtenerFiltros() {
        return {
            idEmpresa:    $('#idEmpresa').val(),
            bplId:        $('#filtroSucursal').val(),
            cardCode:     $('#filtroCliente').val() || '',
            fechaIni:     $('#fechaIni').val(),
            fechaFin:     $('#fechaFin').val(),
            tipoFecha:    $('#filtroTipoFecha').val(),
            tipoVenta:    $('#filtroTipoVenta').val(),
            soloConcreto: $('#filtroConcreto').val(),
            filtroTexto:  $('#filtroTexto').val()
        };
    }

    function inicializarSelectCliente() {
        $('#filtroCliente').select2({
            placeholder: 'Todos los clientes (buscar por clave, nombre o RFC)...',
            allowClear: true,
            minimumInputLength: 2,
            ajax: {
                url: "<?= site_url('admin/salesRemissionsSAP/searchClientsAjax') ?>",
                dataType: 'json',
                delay: 300,
                data: function (params) {
                    return {
                        q: params.term || '',
                        idEmpresa: $('#idEmpresa').val()
                    };
                },
                processResults: function (data) {
                    return { results: data.results || [] };
                },
                cache: true
            }
        });
    }

    function cargarSucursales() {
        $.ajax({
            url: "<?= site_url('admin/salesRemissionsSAP/getBranchesAjax') ?>",
            method: "POST",
            dataType: "json",
            data: {
                idEmpresa: $('#idEmpresa').val(),
                [$('.txt_csrfname').attr('name')]: $('.txt_csrfname').val()
            },
            success: function (res) {
                if (res.token) $('.txt_csrfname').val(res.token);
                var $suc = $('#filtroSucursal').empty();
                $suc.append(new Option('TODOS', 'TODOS', true, true));
                if (res.sucursales && res.sucursales.length) {
                    res.sucursales.forEach(function (s) {
                        $suc.append(new Option(s.text, s.bplId, false, false));
                    });
                }
                $suc.trigger('change.select2');
            }
        });
    }

    function inicializarDataTable() {
        tableRemisiones = $('#tableRemisiones').DataTable({
            processing: true,
            serverSide: false,
            responsive: false,
            scrollX: true,
            autoWidth: false,
            ordering: true,
            pageLength: 25,
            lengthMenu: [[15, 25, 50, 100, -1], [15, 25, 50, 100, "Todos"]],
            data: [],
            columns: [
                { data: 'Fecha', className: 'text-center' },
                {
                    data: 'FechaPago',
                    className: 'text-center',
                    render: function (d) {
                        return d ? escHtml(d) : '<span class="text-muted">-</span>';
                    }
                },
                {
                    data: 'Venta',
                    className: 'text-center',
                    render: function (d) {
                        var cls = d === 'VENTA' ? 'badge-danger' : 'badge-warning';
                        return `<span class="badge ${cls}">${escHtml(d)}</span>`;
                    }
                },
                { data: 'FolioRemision', className: 'text-center font-weight-bold' },
                { data: 'Almacen', className: 'text-center' },
                { data: 'CveObra', className: 'text-center' },
                { data: 'Cliente' },
                { data: 'Vendedor' },
                { data: 'FolioArticulo', className: 'font-weight-bold' },
                { data: 'Descripcion' },
                { data: 'Cantidad', className: 'text-right', render: function (d) { return fmtNum(d); } },
                { data: 'Unidad', className: 'text-center' },
                { data: 'PrecioUnitario', className: 'text-right', render: function (d) { return fmtNum(d); } },
                { data: 'Descuento', className: 'text-right', render: function (d) { return fmtNum(d) + '%'; } },
                { data: 'PrecioUniFinal', className: 'text-right', render: function (d) { return fmtNum(d); } },
                { data: 'Total', className: 'text-right font-weight-bold', render: function (d) { return fmtNum(d); } },
                { data: 'Costo', className: 'text-right text-muted', render: function (d) { return fmtNum(d); } },
                {
                    data: 'Utilidad',
                    className: 'text-right font-weight-bold',
                    render: function (d) {
                        var v = parseFloat(d || 0);
                        var cls = v >= 0 ? 'text-success' : 'text-danger';
                        return `<span class="${cls}">${fmtNum(v)}</span>`;
                    }
                },
                { data: 'CantCemento', className: 'text-right text-info', render: function (d) { return fmtNum(d); } },
                { data: 'FolioFactura', className: 'text-center' },
                { data: 'FolioPedido', className: 'text-center' },
                { data: 'NombreEquipo' },
                { data: 'Chofer' },
                {
                    data: 'TipoCierre',
                    className: 'text-center',
                    render: function (d) {
                        var cls = (d === 'Pendiente' || !d) ? 'badge-secondary' : 'badge-success';
                        return `<span class="badge ${cls}">${escHtml(d || 'Pendiente')}</span>`;
                    }
                }
            ]
        });
    }

    function consultarReporte() {
        var $btn = $('#btnConsultar');
        $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin mr-1"></i> Consultando...');

        var payload = obtenerFiltros();
        payload[$('.txt_csrfname').attr('name')] = $('.txt_csrfname').val();

        $.ajax({
            url: "<?= site_url('admin/salesRemissionsSAP/getReportDataAjax') ?>",
            method: "POST",
            dataType: "json",
            data: payload,
            success: function (res) {
                $btn.prop('disabled', false).html('<i class="fas fa-search mr-1"></i> Consultar');
                if (res.token) $('.txt_csrfname').val(res.token);

                if (res.error) {
                    Swal.fire('Error', res.message || 'Error al consultar SAP HANA', 'error');
                    return;
                }

                var k = res.kpis || {};
                $('#kpiVentaTotal').text(fmtMoney(k.totalVenta));
                $('#kpiCostoTotal').text(fmtMoney(k.totalCosto));
                $('#kpiUtilidad').text(fmtMoney(k.utilidadBruta));
                $('#kpiMargen').text(fmtNum(k.margenPct) + '%');
                $('#kpiCemento').text(fmtNum(k.totalCemento));
                $('#kpiTotalRegistros').text(k.totalRegistros || 0);

                tableRemisiones.clear().rows.add(res.data || []).draw();
            },
            error: function (jqXHR) {
                $btn.prop('disabled', false).html('<i class="fas fa-search mr-1"></i> Consultar');
                Swal.fire('Error', jqXHR.responseText || 'Error de conexión con el servidor', 'error');
            }
        });
    }

    function exportarPDF() {
        var qs = $.param(obtenerFiltros());
        window.open("<?= site_url('admin/salesRemissionsSAP/report') ?>?" + qs, '_blank');
    }

    function exportarExcel() {
        var qs = $.param(obtenerFiltros());
        window.location.href = "<?= site_url('admin/salesRemissionsSAP/exportExcel') ?>?" + qs;
    }

    function mostrarDetalleFila(r) {
        $('#detRemTitulo').text(`${r.Venta} — Remisión #${r.FolioRemision}`);
        var fields = [
            ['Fecha Remisión', r.Fecha],
            ['Fecha Creación / Hora', `${r.FechaCreacion || ''} ${r.HoraReg || ''}`],
            ['Folio Interno', r.U_FolioInterno],
            ['Cliente', r.Cliente],
            ['Destino', r.Destino],
            ['Vendedor', `${r.CveVend ? r.CveVend + ' - ' : ''}${r.Vendedor}`],
            ['Condición Pago', r.PymntGroup],
            ['Almacén / Obra', `${r.Almacen} / ${r.CveObra}`],
            ['Artículo', `${r.FolioArticulo} - ${r.Descripcion}`],
            ['Cantidad / Unidad', `${fmtNum(r.Cantidad)} ${r.Unidad}`],
            ['Total / Costo / Utilidad', `${fmtMoney(r.Total)} / ${fmtMoney(r.Costo)} / ${fmtMoney(r.Utilidad)}`],
            ['Cant. Cemento', fmtNum(r.CantCemento)],
            ['Factura / Fecha', `${r.FolioFactura || '-'} (${r.FechaFactura || '-'})`],
            ['Pedido / Fecha', `${r.FolioPedido || '-'} (${r.FechaPedido || '-'})`],
            ['Cierre / Pago', `${r.TipoCierre || '-'} | Folio: ${r.FolioPago || '-'} (${r.FechaPago || '-'})`],
            ['Equipo / Chofer', `${r.NombreEquipo || '-'} / ${r.Chofer || '-'}`],
            ['Capturó', r.Capturo],
            ['Observación Remisión', r.ObservacionRemi],
            ['Observación Pedido', r.ObservacionePedido],
            ['Cancelación', r.Cancelado ? `${r.Cancelado} (${r.FechaCancel || ''}) - ${r.RazonCancel || ''}` : 'No']
        ];

        var html = '<div class="row small">';
        fields.forEach(function (pair) {
            html += `<div class="col-md-6 mb-2 border-bottom pb-1"><span class="text-muted">${escHtml(pair[0])}:</span><br><b>${escHtml(pair[1] || '-')}</b></div>`;
        });
        html += '</div>';
        $('#detRemBody').html(html);
        $('#modalDetalleRemision').modal('show');
    }
</script>
<?= $this->endSection() ?>
