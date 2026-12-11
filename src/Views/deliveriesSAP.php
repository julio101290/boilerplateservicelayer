<?= $this->include('julio101290\boilerplate\Views\load\datatables') ?>
<?= $this->include('julio101290\boilerplate\Views\load\select2') ?>
<?= $this->extend('julio101290\boilerplate\Views\layout\index') ?>

<?= $this->section('css') ?>
<style>
    .dln-header-bar {
        border-top: 3px solid #1f6f50;
    }
    #tblDeliveriesSAP th {
        background-color: #1f6f50;
        color: #ffffff;
        white-space: nowrap;
        font-size: 0.78rem;
    }
    #tblDeliveriesSAP td {
        vertical-align: middle;
        font-size: 0.78rem;
    }
    .badge-concreto {
        background-color: #343a40 !important;
        color: #ffffff !important;
    }
    .badge-base {
        background-color: #d97706 !important;
        color: #ffffff !important;
    }
    .badge-general {
        background-color: #6c757d !important;
        color: #ffffff !important;
    }
    .badge-origin-web {
        background-color: #0d6efd !important;
        color: #ffffff !important;
        font-size: 0.70rem;
    }
    .badge-origin-sap {
        background-color: #495057 !important;
        color: #ffffff !important;
        font-size: 0.70rem;
    }
    .badge-pay-paid {
        background-color: #198754 !important;
        color: #ffffff !important;
    }
    .badge-pay-partial {
        background-color: #fd7e14 !important;
        color: #ffffff !important;
    }
    .badge-pay-unpaid {
        background-color: #dc3545 !important;
        color: #ffffff !important;
    }
    .badge-pay-source {
        background-color: #e9ecef !important;
        color: #212529 !important;
        border: 1px solid #ced4da;
    }
    .badge-rec-yes {
        background-color: #0dcaf0 !important;
        color: #052c65 !important;
    }
    .badge-rec-bank {
        background-color: #146c43 !important;
        color: #ffffff !important;
    }
    .badge-rec-pending {
        background-color: #fff3cd !important;
        color: #664d03 !important;
        border: 1px solid #ffecb5;
    }
    .pay-cell-wrap {
        min-width: 155px;
        line-height: 1.32;
    }
    .pay-meta-line {
        font-size: 0.72rem;
        color: #495057;
        display: block;
    }
    .btn-of-chip {
        font-size: 0.74rem;
        padding: 2px 7px;
        line-height: 1.3;
    }
    .rel-card {
        border-left: 4px solid #6c757d;
        border-radius: 4px;
        padding: 8px 10px;
        margin-bottom: 8px;
        background: #f8f9fa;
        font-size: 0.82rem;
    }
    .rel-card.rel-current {
        border-left-color: #1f6f50;
        background: #f0fdf4;
    }
    .rel-card.rel-up {
        border-left-color: #17a2b8;
    }
    .rel-card.rel-prod {
        border-left-color: #6f42c1;
        background: #f8f5ff;
    }
    .rel-card.rel-down {
        border-left-color: #28a745;
    }
    .select2-container--default .select2-selection--single {
        height: calc(1.8125rem + 2px) !important;
        padding: 2px 4px !important;
        font-size: 0.82rem !important;
        border-color: #ced4da !important;
    }
    .select2-container--default .select2-selection--single .select2-selection__rendered {
        line-height: 22px !important;
    }
    .select2-container--default .select2-selection--single .select2-selection__arrow {
        height: 28px !important;
    }
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="card dln-header-bar shadow-sm">
    <div class="card-header py-2">
        <div class="d-flex flex-wrap justify-content-between align-items-center">
            <div>
                <h5 class="mb-0 font-weight-bold text-dark">
                    <i class="fas fa-truck text-success mr-1"></i>
                    <?= esc($title ?? 'Entregas de Mercancía SAP') ?>
                </h5>
                <small class="text-muted"><?= esc($subtitle ?? '') ?></small>
            </div>

            <div class="btn-group flex-wrap mt-2 mt-md-0" role="group">
                <button type="button" id="btnExportExcel" class="btn btn-outline-success btn-sm mr-1">
                    <i class="fas fa-file-excel mr-1"></i> Exportar Excel
                </button>
                <?php if (!empty($canCreate)): ?>
                    <a href="<?= base_url('admin/deliveriesSAP/newDelivery') ?>" class="btn btn-success btn-sm">
                        <i class="fas fa-plus-circle mr-1"></i> Nueva Entrega SAP
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="card-body pb-2">
        <!-- FILTROS HÍBRIDOS (WEB + SAP + PAGO / CONCILIACIÓN) -->
        <div class="row">
            <div class="col-lg-3 col-md-4 col-sm-6 mb-2">
                <label class="small font-weight-bold mb-1">Empresa</label>
                <select id="fEmpresa" class="form-control form-control-sm select2-filter" style="width:100%;">
                    <option value="0">-- Todas --</option>
                    <?php foreach (($empresas ?? []) as $emp): ?>
                        <option value="<?= (int) $emp['id'] ?>">
                            <?= (int) $emp['id'] ?> - <?= esc($emp['nombre']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-lg-3 col-md-4 col-sm-6 mb-2">
                <label class="small font-weight-bold mb-1">Sucursal</label>
                <select id="fSucursal" class="form-control form-control-sm" style="width:100%;">
                    <option value="0">-- Todas --</option>
                </select>
            </div>
            <div class="col-lg-3 col-md-4 col-sm-6 mb-2">
                <label class="small font-weight-bold mb-1">Pago / Conciliación</label>
                <select id="fPayment" class="form-control form-control-sm select2-filter" style="width:100%;">
                    <option value="ALL">-- Todos --</option>
                    <option value="PAID">Pagada (Total)</option>
                    <option value="PAID_PAYMENT">Pagada por Pago Cliente</option>
                    <option value="PAID_ADVANCE">Pagada por Anticipo</option>
                    <option value="PARTIAL">Pago Parcial</option>
                    <option value="UNPAID">Pendiente de Pago</option>
                    <option value="RECONCILED">Conciliado (SAP)</option>
                    <option value="UNRECONCILED">Pagada Sin Conciliar</option>
                    <option value="BANK_RECONCILED">Conciliación Bancaria OK</option>
                </select>
            </div>
            <div class="col-lg-3 col-md-4 col-sm-6 mb-2">
                <label class="small font-weight-bold mb-1">Tipo Material</label>
                <select id="fType" class="form-control form-control-sm select2-filter" style="width:100%;">
                    <option value="">-- Todos --</option>
                    <option value="CONCRETO">Concreto (OF)</option>
                    <option value="BASE">Base Triturada (Vales)</option>
                    <option value="GENERAL">General</option>
                </select>
            </div>
        </div>

        <div class="row mb-3">
            <div class="col-lg-2 col-md-4 col-sm-6 mb-2">
                <label class="small font-weight-bold mb-1">Origen</label>
                <select id="fOrigin" class="form-control form-control-sm select2-filter" style="width:100%;">
                    <option value="ALL">Todos</option>
                    <option value="WEB">Web</option>
                    <option value="SAP">SAP</option>
                </select>
            </div>
            <div class="col-lg-2 col-md-4 col-sm-6 mb-2">
                <label class="small font-weight-bold mb-1">Estatus</label>
                <select id="fStatus" class="form-control form-control-sm select2-filter" style="width:100%;">
                    <option value="ALL">Todos</option>
                    <option value="BOR">Borrador</option>
                    <option value="ABI">Abierta</option>
                    <option value="CER">Cerrada</option>
                    <option value="CAN">Cancelada</option>
                </select>
            </div>
            <div class="col-lg-4 col-md-6 col-sm-6 mb-2">
                <label class="small font-weight-bold mb-1">Desde</label>
                <input type="date" id="fDesde" class="form-control form-control-sm" value="<?= date('Y-m-01') ?>">
            </div>
            <div class="col-lg-4 col-md-6 col-sm-6 mb-2">
                <label class="small font-weight-bold mb-1">Hasta</label>
                <div class="input-group input-group-sm">
                    <input type="date" id="fHasta" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>">
                    <div class="input-group-append">
                        <button type="button" id="btnFiltrar" class="btn btn-success" title="Aplicar filtros">
                            <i class="fas fa-search"></i>
                        </button>
                        <button type="button" id="btnLimpiarFiltros" class="btn btn-outline-secondary" title="Limpiar">
                            <i class="fas fa-eraser"></i>
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- TABLA PRINCIPAL -->
        <div class="table-responsive">
            <table id="tblDeliveriesSAP" class="table table-bordered table-striped table-hover table-sm w-100">
                <thead>
                    <tr>
                        <th>Origen / #</th>
                        <th>Tipo</th>
                        <th>Folio SAP / Base</th>
                        <th>Referencia</th>
                        <th>Sucursal / Alm.</th>
                        <th>Cliente / Unidad</th>
                        <th>Fecha</th>
                        <th class="text-right">Total</th>
                        <th>Pago / Concil.</th>
                        <th>OF / Vales</th>
                        <th>Estatus / Imp.</th>
                        <th class="text-center">Acciones</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>

<!-- MODAL 1: DETALLE RÁPIDO DE ENTREGA (CON RESUMEN DE PAGO Y CONCILIACIÓN) -->
<div class="modal fade" id="modalDeliveryDetail" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-xl" role="document">
        <div class="modal-content">
            <div class="modal-header bg-dark text-white py-2">
                <h6 class="modal-title mb-0" id="detailModalTitle">
                    <i class="fas fa-truck mr-1"></i> Detalle de la Entrega
                </h6>
                <button type="button" class="close text-white" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <div class="modal-body" id="detailModalBody">
                <div class="text-center py-4 text-muted"><i class="fas fa-spinner fa-spin fa-2x"></i></div>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<!-- MODAL 2: ORDEN DE FABRICACIÓN ENLAZADA (OWOR / WOR1 / OIGN / OIGE) -->
<div class="modal fade" id="modalLinkedOF" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-xl" role="document">
        <div class="modal-content">
            <div class="modal-header text-white py-2" style="background-color:#5a32a3;">
                <h6 class="modal-title mb-0" id="ofModalTitle">
                    <i class="fas fa-industry mr-1"></i> Orden de Fabricación Enlazada (OWOR)
                </h6>
                <button type="button" class="close text-white" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <div class="modal-body" id="ofModalBody">
                <div class="text-center py-4 text-muted"><i class="fas fa-spinner fa-spin fa-2x"></i></div>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<!-- MODAL 3: VALES VINCULADOS (@VALESINFO) -->
<div class="modal fade" id="modalUsedVales" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header bg-warning text-dark py-2">
                <h6 class="modal-title mb-0" id="valesModalTitle">
                    <i class="fas fa-ticket-alt mr-1"></i> Vales Vinculados a la Entrega
                </h6>
                <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <div class="modal-body" id="valesModalBody">
                <div class="text-center py-4 text-muted"><i class="fas fa-spinner fa-spin fa-2x"></i></div>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<!-- MODAL 4: MAPA DE RELACIONES SAP -->
<div class="modal fade" id="modalRelMap" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-xl" role="document">
        <div class="modal-content">
            <div class="modal-header bg-info text-white py-2">
                <h6 class="modal-title mb-0">
                    <i class="fas fa-project-diagram mr-1"></i> Mapa de Relaciones SAP B1
                </h6>
                <button type="button" class="close text-white" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <div class="modal-body" id="relMapModalBody">
                <div class="text-center py-4 text-muted"><i class="fas fa-spinner fa-spin fa-2x"></i></div>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<!-- MODAL 5: LOG DE MODIFICACIONES / IMPRESIONES -->
<div class="modal fade" id="modalDeliveryLogs" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header bg-secondary text-white py-2">
                <h6 class="modal-title mb-0">
                    <i class="fas fa-history mr-1"></i> Historial de Modificaciones e Impresiones
                </h6>
                <button type="button" class="close text-white" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <div class="modal-body" id="logsModalBody">
                <div class="text-center py-4 text-muted"><i class="fas fa-spinner fa-spin fa-2x"></i></div>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('js') ?>
<script>
    (function () {
        var csrfName   = "<?= csrf_token() ?>";
        var csrfHash   = "<?= csrf_hash() ?>";
        var canReprint = <?= !empty($canReprint) ? 'true' : 'false' ?>;

        function csrfData(obj) {
            var out = obj ? Object.assign({}, obj) : {};
            out[csrfName] = csrfHash;
            return out;
        }

        function updateCsrf(res) {
            if (res && res.token) {
                csrfHash = res.token;
            }
        }

        function isSwalConfirmed(r) {
            return Boolean(r && (r.isConfirmed === true || r.value === true));
        }

        function showSwalLoading(titleText) {
            Swal.fire({
                title: titleText || 'Procesando...',
                allowOutsideClick: false,
                allowEscapeKey: false,
                showConfirmButton: false
            });
            if (typeof Swal.showLoading === 'function') {
                Swal.showLoading();
            }
        }

        function extractAjaxError(xhr, fallback) {
            if (xhr && xhr.responseJSON) {
                updateCsrf(xhr.responseJSON);
                if (xhr.responseJSON.message) return xhr.responseJSON.message;
            }
            if (xhr && xhr.responseText) {
                try {
                    var parsed = JSON.parse(xhr.responseText);
                    updateCsrf(parsed);
                    if (parsed && parsed.message) return parsed.message;
                } catch (e) {}
                var clean = xhr.responseText.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim();
                if (clean) return clean.substring(0, 350);
            }
            return fallback || 'Error de comunicación con el servidor.';
        }

        function escHtml(str) {
            if (str === null || str === undefined) return '';
            return String(str)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;');
        }

        function fmtMoney(n, curr) {
            var val = parseFloat(n || 0);
            return '$' + val.toLocaleString('es-MX', {minimumFractionDigits: 2, maximumFractionDigits: 2})
                + (curr ? ' <small class="text-muted">' + escHtml(curr) + '</small>' : '');
        }

        function fmtQty(n) {
            var val = parseFloat(n || 0);
            return val.toLocaleString('es-MX', {minimumFractionDigits: 2, maximumFractionDigits: 4});
        }

        function renderTypeBadge(tp) {
            switch (String(tp || '').toUpperCase()) {
                case 'CONCRETO':
                    return '<span class="badge badge-concreto"><i class="fas fa-industry mr-1"></i>Concreto</span>';
                case 'BASE':
                    return '<span class="badge badge-base"><i class="fas fa-ticket-alt mr-1"></i>Base / Vales</span>';
                default:
                    return '<span class="badge badge-general">General</span>';
            }
        }

        function renderStatusBadge(st) {
            switch (String(st || '').toUpperCase()) {
                case 'BOR':
                    return '<span class="badge badge-warning text-dark"><i class="fas fa-edit mr-1"></i>Borrador</span>';
                case 'CER':
                    return '<span class="badge badge-secondary"><i class="fas fa-lock mr-1"></i>Cerrada</span>';
                case 'CAN':
                    return '<span class="badge badge-dark"><i class="fas fa-ban mr-1"></i>Cancelada</span>';
                default:
                    return '<span class="badge badge-success"><i class="fas fa-check-circle mr-1"></i>Abierta SAP</span>';
            }
        }

        function renderOfStatusBadge(st) {
            switch (String(st || '').toUpperCase()) {
                case 'L': return '<span class="badge badge-success">Cerrada</span>';
                case 'R': return '<span class="badge badge-info">Liberada</span>';
                case 'P': return '<span class="badge badge-warning text-dark">Planif.</span>';
                case 'C': return '<span class="badge badge-dark">Cancelada</span>';
                default:  return st ? '<span class="badge badge-secondary">' + escHtml(st) + '</span>' : '';
            }
        }

        function renderPaymentCell(row) {
            var pSt = String(row.paymentStatus || 'NA').toUpperCase();
            if (pSt === 'NA') {
                return '<small class="text-muted">N/A</small>';
            }

            var html = '<div class="pay-cell-wrap">';

            // 1) Estatus principal de pago
            if (pSt === 'PAID') {
                html += '<span class="badge badge-pay-paid"><i class="fas fa-check-circle mr-1"></i>' + escHtml(row.paymentStatusLabel || 'Pagada') + '</span>';
            } else if (pSt === 'PARTIAL') {
                html += '<span class="badge badge-pay-partial"><i class="fas fa-adjust mr-1"></i>' + escHtml(row.paymentStatusLabel || 'Parcial') + '</span>';
            } else {
                html += '<span class="badge badge-pay-unpaid"><i class="fas fa-clock mr-1"></i>' + escHtml(row.paymentStatusLabel || 'Pendiente') + '</span>';
            }

            // 2) Origen: Pago Cliente / Anticipo / Pago + Anticipo
            if (row.paymentSourceLabel) {
                html += ' <span class="badge badge-pay-source">' + escHtml(row.paymentSourceLabel) + '</span>';
            }

            // 3) Forma de pago (Efectivo, Transferencia, Cheque, Tarjeta)
            if (row.paymentMethod) {
                html += '<span class="pay-meta-line"><i class="fas fa-wallet mr-1 text-muted"></i><strong>' + escHtml(row.paymentMethod) + '</strong></span>';
            }

            // 4) Fecha de pago o anticipo
            if (row.paymentDate) {
                html += '<span class="pay-meta-line"><i class="far fa-calendar-check mr-1 text-muted"></i>' + escHtml(row.paymentDate) + '</span>';
            }

            // 5) Folios de pago / anticipo / factura
            if (row.paymentDocs) {
                html += '<span class="pay-meta-line text-muted" title="Documentos de pago/anticipo">' + escHtml(row.paymentDocs) + '</span>';
            } else if (row.invoiceDocs && pSt === 'UNPAID') {
                html += '<span class="pay-meta-line text-muted" title="Factura vinculada">' + escHtml(row.invoiceDocs) + '</span>';
            }

            // 6) Conciliación interna (OITR) y bancaria (JDT1.ExtrMatch)
            var rSt = String(row.reconciledStatus || 'NA').toUpperCase();
            if (rSt !== 'NA') {
                var recTitle = row.reconciledDate ? ('Fecha concil.: ' + row.reconciledDate + (row.reconciledNum ? ' | #' + row.reconciledNum : '')) : '';
                if (rSt === 'SI') {
                    html += '<span class="badge badge-rec-yes mt-1" title="' + escHtml(recTitle) + '"><i class="fas fa-check-double mr-1"></i>Conciliado</span>';
                } else if (rSt === 'PARCIAL') {
                    html += '<span class="badge badge-rec-pending mt-1" title="' + escHtml(recTitle) + '"><i class="fas fa-exclamation-circle mr-1"></i>Concil. Parcial</span>';
                } else {
                    html += '<span class="badge badge-rec-pending mt-1"><i class="fas fa-hourglass-half mr-1"></i>Sin conciliar</span>';
                }

                if (row.bankReconciled === true) {
                    html += ' <span class="badge badge-rec-bank mt-1" title="Conciliado en banco (JDT1.ExtrMatch)"><i class="fas fa-university mr-1"></i>Banco OK</span>';
                } else if (row.bankReconciled === false) {
                    html += ' <span class="badge badge-light border text-muted mt-1" title="Pendiente de conciliación bancaria">Banco Pend.</span>';
                }
            }

            html += '</div>';
            return html;
        }

        function baseTypeLabel(bt) {
            switch (parseInt(bt || 0, 10)) {
                case 17: return 'OV';
                case 13: return 'RES';
                case 23: return 'OFV';
                default: return '';
            }
        }

        // Inicializar Select2 en filtros (sucursales estrictamente por empresa seleccionada + acceso del usuario)
        if ($.fn.select2) {
            $('.select2-filter').select2({width: '100%'});

            $('#fSucursal').select2({
                width: '100%',
                ajax: {
                    url: "<?= base_url('admin/deliveriesSAP/getBranchesAjax') ?>",
                    type: 'POST',
                    dataType: 'json',
                    delay: 250,
                    data: function (params) {
                        return csrfData({
                            searchTerm: params.term || '',
                            idEmpresa: $('#fEmpresa').val(),
                            allowAll: 1
                        });
                    },
                    processResults: function (response) {
                        updateCsrf(response);
                        var rows = (response && Array.isArray(response.results)) ? response.results : [];
                        return {
                            results: [{id: '0', text: '-- Todas --'}].concat(rows)
                        };
                    },
                    cache: false
                }
            });
        }

        var table = $('#tblDeliveriesSAP').DataTable({
            processing: true,
            serverSide: true,
            responsive: false,
            ordering: false,
            pageLength: 25,
            language: {
                processing: 'Consultando Web + SAP (incl. pagos y conciliación)...',
                search: 'Buscar:',
                lengthMenu: 'Mostrar _MENU_ registros',
                info: 'Mostrando _START_ a _END_ de _TOTAL_ registros',
                infoEmpty: 'Mostrando 0 a 0 de 0 registros',
                infoFiltered: '(filtrado de _MAX_ registros totales)',
                loadingRecords: 'Cargando...',
                zeroRecords: 'No se encontraron entregas en el rango seleccionado',
                emptyTable: 'Ninguna entrega disponible en esta tabla',
                paginate: {
                    first: 'Primero',
                    previous: 'Anterior',
                    next: 'Siguiente',
                    last: 'Último'
                }
            },
            ajax: {
                url: "<?= base_url('admin/deliveriesSAP') ?>",
                type: 'GET',
                data: function (d) {
                    d.idEmpresa     = $('#fEmpresa').val();
                    d.idSucursal    = $('#fSucursal').val();
                    d.paymentStatus = $('#fPayment').val();
                    d.origin        = $('#fOrigin').val();
                    d.deliveryType  = $('#fType').val();
                    d.status        = $('#fStatus').val();
                    d.fechaDesde    = $('#fDesde').val();
                    d.fechaHasta    = $('#fHasta').val();
                },
                dataSrc: function (json) {
                    updateCsrf(json);
                    return json.data || [];
                }
            },
            columns: [
                {
                    data: 'origin',
                    className: 'text-center text-nowrap',
                    render: function (d, t, row) {
                        var isWeb = (String(d || 'WEB').toUpperCase() === 'WEB');
                        var badge = isWeb
                            ? '<span class="badge badge-origin-web"><i class="fas fa-globe mr-1"></i>WEB #' + escHtml(row.codigo) + '</span>'
                            : '<span class="badge badge-origin-sap"><i class="fas fa-database mr-1"></i>SAP</span>';
                        return badge + '<br><small class="text-muted">' + escHtml(row.nombreVendedor || '-') + '</small>';
                    }
                },
                {
                    data: 'deliveryType',
                    className: 'text-center text-nowrap',
                    render: function (d) {
                        return renderTypeBadge(d);
                    }
                },
                {
                    data: 'sapDocNum',
                    render: function (d, t, row) {
                        var html = '';
                        if (parseInt(row.sapSynced, 10) === 1 && parseInt(d, 10) > 0) {
                            var pref = row.seriesName ? (escHtml(row.seriesName) + '-') : '';
                            html += '<span class="badge badge-dark">' + pref + escHtml(d) + '</span>';
                        } else {
                            html += '<span class="text-muted">Borrador</span>';
                        }
                        if (row.folioInterno && String(row.folioInterno) !== '0') {
                            html += '<br><small class="text-primary font-weight-bold">Int: ' + escHtml(row.folioInterno) + '</small>';
                        }
                        if (row.baseDocNum) {
                            var btLbl = baseTypeLabel(row.baseType);
                            html += '<br><span class="badge badge-light border text-muted mt-1">' + escHtml(btLbl ? btLbl + ' ' : 'Base ') + '#' + escHtml(row.baseDocNum) + '</span>';
                        }
                        return html;
                    }
                },
                {
                    data: 'numAtCard',
                    render: function (d) {
                        var ref = String(d || '').trim();
                        return ref !== ''
                            ? '<span class="font-weight-bold text-dark">' + escHtml(ref) + '</span>'
                            : '<small class="text-muted">-</small>';
                    }
                },
                {
                    data: 'sucursal',
                    render: function (d, t, row) {
                        var whs = row.whsCode ? ('<br><span class="badge badge-light border">Alm: ' + escHtml(row.whsCode) + '</span>') : '';
                        return escHtml(d) + whs;
                    }
                },
                {
                    data: 'cardCode',
                    render: function (d, t, row) {
                        var eq = row.activoF ? ('<br><small class="text-muted"><i class="fas fa-truck-monster mr-1"></i>Unidad: ' + escHtml(row.activoF) + '</small>') : '';
                        return '<strong>' + escHtml(d) + '</strong> - ' + escHtml(row.cardName) + eq;
                    }
                },
                {
                    data: 'fecha',
                    className: 'text-nowrap',
                    render: function (d) {
                        return escHtml(d);
                    }
                },
                {
                    data: 'total',
                    className: 'text-right text-nowrap',
                    render: function (d, t, row) {
                        return '<strong>' + fmtMoney(d, row.moneda) + '</strong>';
                    }
                },
                {
                    data: 'paymentStatus',
                    render: function (d, t, row) {
                        return renderPaymentCell(row);
                    }
                },
                {
                    data: 'docEntryOF',
                    className: 'text-center text-nowrap',
                    render: function (d, t, row) {
                        var out = [];
                        var ofEntry = parseInt(d || 0, 10);
                        var ofNum   = parseInt(row.docNumOF || 0, 10);
                        var valCnt  = parseInt(row.valesCount || 0, 10);
                        var dAttrs  = 'data-id="' + row.id + '" data-emp="' + row.idEmpresa + '" data-entry="' + row.sapDocEntry + '"';

                        if (ofEntry > 0) {
                            var labelOf = ofNum > 0 ? ('OF #' + ofNum) : ('FolioProd ' + ofEntry);
                            out.push(
                                '<button type="button" class="btn btn-outline-primary btn-of-chip btnShowOF" '
                                + dAttrs + ' data-of="' + ofEntry + '" title="Ver Orden de Fabricación enlazada (DocEntry: ' + ofEntry + ')">'
                                + '<i class="fas fa-industry mr-1"></i>' + escHtml(labelOf) + '</button>'
                                + (row.ofStatus ? '<br>' + renderOfStatusBadge(row.ofStatus) : '')
                            );
                        }
                        if (valCnt > 0) {
                            out.push(
                                '<button type="button" class="btn btn-outline-warning text-dark btn-of-chip btnShowVales mt-1" '
                                + dAttrs + ' title="Ver Vales vinculados">'
                                + '<i class="fas fa-ticket-alt mr-1"></i>' + valCnt + ' Vale(s)</button>'
                            );
                        }
                        return out.length ? out.join('') : '<small class="text-muted">-</small>';
                    }
                },
                {
                    data: 'status',
                    className: 'text-center text-nowrap',
                    render: function (d, t, row) {
                        var imp = parseInt(row.numImpresion || 0, 10);
                        var impBadge = '';
                        if (parseInt(row.sapSynced, 10) === 1 && String(d) !== 'CAN') {
                            impBadge = imp > 0
                                ? '<br><span class="badge badge-light border text-secondary mt-1" title="Veces impresa"><i class="fas fa-print mr-1"></i>Imp: ' + imp + '</span>'
                                : '<br><span class="badge badge-light border text-success mt-1">Sin imprimir</span>';
                        }
                        return renderStatusBadge(d) + impBadge;
                    }
                },
                {
                    data: null,
                    orderable: false,
                    className: 'text-center text-nowrap',
                    render: function (d, t, row) {
                        var synced   = parseInt(row.sapSynced, 10) === 1;
                        var hasLocal = parseInt(row.id || 0, 10) > 0;
                        var ofEntry  = parseInt(row.docEntryOF || 0, 10);
                        var valCnt   = parseInt(row.valesCount || 0, 10);
                        var impCount = parseInt(row.numImpresion || 0, 10);
                        var isCan    = String(row.status || '') === 'CAN';

                        var dAttrs = 'data-id="' + row.id + '" data-emp="' + row.idEmpresa + '" data-entry="' + row.sapDocEntry + '"';

                        var viewUrl = (hasLocal && row.UUID)
                            ? ("<?= base_url('admin/deliveriesSAP/edit') ?>/" + encodeURIComponent(row.UUID))
                            : ("<?= base_url('admin/deliveriesSAP/viewSAP') ?>/" + row.idEmpresa + "/" + row.sapDocEntry);

                        var printUrl = hasLocal
                            ? ("<?= base_url('admin/deliveriesSAP/printDelivery') ?>/" + row.id)
                            : ("<?= base_url('admin/deliveriesSAP/printSAP') ?>/" + row.idEmpresa + "/" + row.sapDocEntry);

                        var btns = '<div class="btn-group btn-group-sm">';

                        btns += '<button type="button" class="btn btn-outline-dark btnDetail" ' + dAttrs + ' title="Detalle rápido">'
                            + '<i class="fas fa-eye"></i></button>';

                        if (ofEntry > 0) {
                            btns += '<button type="button" class="btn btn-outline-primary btnShowOF" ' + dAttrs + ' data-of="' + ofEntry + '" title="Ver Orden de Fabricación enlazada">'
                                + '<i class="fas fa-industry"></i></button>';
                        }

                        if (valCnt > 0 || row.deliveryType === 'BASE') {
                            btns += '<button type="button" class="btn btn-outline-warning text-dark btnShowVales" ' + dAttrs + ' title="Ver Vales de esta entrega">'
                                + '<i class="fas fa-ticket-alt"></i></button>';
                        }

                        if (!synced) {
                            btns += '<a href="' + viewUrl + '" class="btn btn-outline-primary" title="Editar borrador">'
                                + '<i class="fas fa-edit"></i></a>';
                            btns += '<button type="button" class="btn btn-success btnSendSap" data-id="' + row.id + '" title="Enviar entrega a SAP">'
                                + '<i class="fas fa-cloud-upload-alt"></i></button>';
                            btns += '<button type="button" class="btn btn-outline-danger btnDeleteDraft" data-id="' + row.id + '" title="Eliminar borrador">'
                                + '<i class="fas fa-trash"></i></button>';
                        } else {
                            btns += '<a href="' + viewUrl + '" class="btn btn-outline-secondary" title="Ver documento completo">'
                                + '<i class="fas fa-external-link-alt"></i></a>';

                            if (!isCan) {
                                if (impCount === 0 || row.canPrint || canReprint) {
                                    var prtTitle = impCount > 0
                                        ? ('Reimprimir Remisión Media Carta (Imp. #' + (impCount + 1) + ')')
                                        : 'Imprimir Remisión Media Carta (1ra impresión)';
                                    var prtClass = impCount > 0 ? 'btn-outline-warning text-dark' : 'btn-outline-danger';
                                    btns += '<button type="button" class="btn ' + prtClass + ' btnPrintDelivery" '
                                        + 'data-url="' + printUrl + '" data-imp="' + impCount + '" title="' + escHtml(prtTitle) + '">'
                                        + '<i class="fas fa-print"></i></button>';
                                } else {
                                    btns += '<button type="button" class="btn btn-outline-secondary btnPrintBlocked" '
                                        + 'data-imp="' + impCount + '" title="Ya impresa (' + impCount + ' vez). Requiere permiso de reimpresión.">'
                                        + '<i class="fas fa-lock"></i></button>';
                                }
                            }
                        }

                        btns += '<button type="button" class="btn btn-outline-info btnRelMap" ' + dAttrs + ' title="Mapa de Relaciones SAP">'
                            + '<i class="fas fa-project-diagram"></i></button>';
                        btns += '<button type="button" class="btn btn-outline-secondary btnLogs" ' + dAttrs + ' title="Historial / Log">'
                            + '<i class="fas fa-history"></i></button>';

                        btns += '</div>';
                        return btns;
                    }
                }
            ]
        });

        // Filtros
        $('#fEmpresa').on('change', function () {
            $('#fSucursal').html('<option value="0">-- Todas --</option>').val('0').trigger('change.select2');
            table.ajax.reload();
        });
        $('#fSucursal, #fPayment, #fOrigin, #fType, #fStatus').on('change', function () {
            table.ajax.reload();
        });
        $('#btnFiltrar').on('click', function () {
            table.ajax.reload();
        });
        $('#btnLimpiarFiltros').on('click', function () {
            $('#fEmpresa').val('0').trigger('change.select2');
            $('#fSucursal').html('<option value="0">-- Todas --</option>').val('0').trigger('change.select2');
            $('#fPayment').val('ALL').trigger('change.select2');
            $('#fOrigin').val('ALL').trigger('change.select2');
            $('#fType').val('').trigger('change.select2');
            $('#fStatus').val('ALL').trigger('change.select2');
            $('#fDesde').val("<?= date('Y-m-01') ?>");
            $('#fHasta').val("<?= date('Y-m-d') ?>");
            table.search('').ajax.reload();
        });

        // Exportar a Excel con los filtros activos (incluyendo Pago/Conciliación y búsqueda)
        $('#btnExportExcel').on('click', function () {
            var qs = $.param({
                idEmpresa:     $('#fEmpresa').val() || 0,
                idSucursal:    $('#fSucursal').val() || 0,
                paymentStatus: $('#fPayment').val() || 'ALL',
                origin:        $('#fOrigin').val() || 'ALL',
                deliveryType:  $('#fType').val() || '',
                status:        $('#fStatus').val() || 'ALL',
                fechaDesde:    $('#fDesde').val() || '',
                fechaHasta:    $('#fHasta').val() || '',
                search:        table.search() || ''
            });
            window.location.href = "<?= base_url('admin/deliveriesSAP/exportExcel') ?>?" + qs;
        });

        // Impresión Media Carta
        $(document).on('click', '.btnPrintDelivery', function () {
            var url = $(this).data('url');
            var imp = parseInt($(this).data('imp') || 0, 10);

            var msg = imp > 0
                ? ('Esta remisión ya fue impresa ' + imp + ' vez/veces. Se registrará una reimpresión en SAP.')
                : 'Al imprimir se registrará la 1ra impresión en SAP. Después solo usuarios con permiso podrán reimprimir.';

            Swal.fire({
                title: imp > 0 ? '¿Reimprimir Remisión?' : '¿Imprimir Remisión Media Carta?',
                text: msg,
                icon: imp > 0 ? 'warning' : 'question',
                showCancelButton: true,
                confirmButtonColor: '#1f6f50',
                confirmButtonText: 'Sí, abrir PDF',
                cancelButtonText: 'Cancelar'
            }).then(function (r) {
                if (!isSwalConfirmed(r)) return;
                window.open(url, '_blank');
                setTimeout(function () {
                    table.ajax.reload(null, false);
                }, 2200);
            });
        });

        $(document).on('click', '.btnPrintBlocked', function () {
            var imp = parseInt($(this).data('imp') || 1, 10);
            Swal.fire(
                'Impresión bloqueada',
                'Esta remisión ya fue impresa (' + imp + ' vez). Necesitas el permiso "deliveriesSAP-reprint" para reimprimirla.',
                'warning'
            );
        });

        // Enviar borrador a SAP
        $(document).on('click', '.btnSendSap', function () {
            var id = $(this).data('id');
            Swal.fire({
                title: '¿Enviar Entrega a SAP?',
                text: 'Se validarán sucursal (CRD8), saldo abierto del documento base y vínculos (OF de concreto o Vales) antes de crear la Entrega en SAP B1.',
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#28a745',
                confirmButtonText: 'Sí, enviar a SAP',
                cancelButtonText: 'Cancelar'
            }).then(function (r) {
                if (!isSwalConfirmed(r)) return;

                showSwalLoading('Enviando Entrega a SAP Service Layer...');
                $.ajax({
                    url: "<?= base_url('admin/deliveriesSAP/sendToSAP') ?>",
                    type: 'POST',
                    dataType: 'json',
                    data: csrfData({idDelivery: id}),
                    success: function (res) {
                        updateCsrf(res);
                        if (!res || res.error) {
                            Swal.fire('SAP rechazó la Entrega', (res && res.message) ? res.message : 'Error desconocido', 'error');
                        } else {
                            Swal.fire('Enviada a SAP', res.message, 'success');
                            table.ajax.reload(null, false);
                        }
                    },
                    error: function (xhr) {
                        Swal.fire('Error al enviar a SAP', extractAjaxError(xhr), 'error');
                    }
                });
            });
        });

        // Eliminar borrador local
        $(document).on('click', '.btnDeleteDraft', function () {
            var id = $(this).data('id');
            Swal.fire({
                title: '¿Eliminar borrador de Entrega?',
                text: 'Esta acción solo elimina el borrador web (aún no existe en SAP).',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#d33',
                confirmButtonText: 'Sí, eliminar',
                cancelButtonText: 'Cancelar'
            }).then(function (r) {
                if (!isSwalConfirmed(r)) return;
                $.ajax({
                    url: "<?= base_url('admin/deliveriesSAP/delete') ?>/" + id,
                    type: 'DELETE',
                    headers: {'X-CSRF-TOKEN': csrfHash},
                    dataType: 'json',
                    success: function (res) {
                        updateCsrf(res);
                        if (!res || res.error) {
                            Swal.fire('Error', (res && res.message) ? res.message : 'No se pudo eliminar.', 'error');
                        } else {
                            Swal.fire('Eliminado', res.message, 'success');
                            table.ajax.reload(null, false);
                        }
                    },
                    error: function (xhr) {
                        Swal.fire('Error', extractAjaxError(xhr), 'error');
                    }
                });
            });
        });

        // Modal 1: Detalle Rápido (Web + SAP + Resumen de Pago y Conciliación)
        $(document).on('click', '.btnDetail', function () {
            var idDelivery  = $(this).data('id');
            var idEmpresa   = $(this).data('emp');
            var sapDocEntry = $(this).data('entry');

            $('#detailModalBody').html('<div class="text-center py-4 text-muted"><i class="fas fa-spinner fa-spin fa-2x"></i></div>');
            $('#modalDeliveryDetail').modal('show');

            $.ajax({
                url: "<?= base_url('admin/deliveriesSAP/showDeliveryDetails') ?>",
                type: 'POST',
                dataType: 'json',
                data: csrfData({idDelivery: idDelivery, idEmpresa: idEmpresa, sapDocEntry: sapDocEntry}),
                success: function (res) {
                    updateCsrf(res);
                    if (!res || res.error) {
                        $('#detailModalBody').html('<div class="alert alert-danger">' + escHtml((res && res.message) || 'Error') + '</div>');
                        return;
                    }
                    var d     = res.delivery || {};
                    var prods = res.productos || [];
                    var vales = res.vales || [];
                    var pay   = res.payment || {};

                    $('#detailModalTitle').html('<i class="fas fa-truck mr-1"></i> Entrega #' + escHtml(d.sapDocNum || d.codigo) + ' ' + renderTypeBadge(d.deliveryType));

                    var html = '<div class="row">';
                    html += '<div class="col-md-6"><table class="table table-sm table-bordered mb-2">'
                        + '<tr><th width="35%">Cliente</th><td><strong>' + escHtml(d.cardCode) + '</strong> - ' + escHtml(d.cardName) + '</td></tr>'
                        + '<tr><th>Referencia</th><td><strong>' + escHtml(d.numAtCard || '-') + '</strong></td></tr>'
                        + '<tr><th>Almacén / Proyecto</th><td><strong>' + escHtml(d.whsCode || '-') + '</strong> | Proy: ' + escHtml(d.proyecto || '-') + '</td></tr>'
                        + '<tr><th>Fechas / Hora</th><td>Contab: ' + escHtml(d.fecha) + ' | Ent: ' + escHtml(d.fechaEntrega) + ' | Hora Salida: <strong>' + escHtml(d.horaSalida || '-') + '</strong></td></tr>'
                        + '<tr><th>Folio Interno / Base</th><td>Int: <strong>' + escHtml(d.folioInterno || '0') + '</strong> | Base: ' + escHtml(d.baseDocNum || 'Directa') + '</td></tr>'
                        + '</table></div>';

                    html += '<div class="col-md-6"><table class="table table-sm table-bordered mb-2">'
                        + '<tr><th width="35%">Unidad / Olla / Chofer</th><td>Equipo: <strong>' + escHtml(d.activoF || '-') + '</strong> | Olla: ' + escHtml(d.nombreOlla || '-') + '<br>Chofer: ' + escHtml(d.nombreChofer || d.chofer || '-') + '</td></tr>'
                        + '<tr><th>Bomba / Concreto</th><td>Bomba: ' + escHtml(d.bomba || '-') + ' | Rev: ' + escHtml(d.reveni || '-') + ' | Grava: ' + escHtml(d.gravaMM || '-') + ' | Res: ' + escHtml(d.resistencia || '-') + '</td></tr>'
                        + '<tr><th>FolioProd (OF)</th><td>' + (parseInt(d.docEntryOF || 0, 10) > 0 ? '<span class="badge badge-primary">DocEntry: ' + escHtml(d.docEntryOF) + (d.docNumOF ? ' | OF #' + escHtml(d.docNumOF) : '') + '</span>' : '<span class="text-muted">Sin OF</span>') + '</td></tr>'
                        + '<tr><th>Vales / Impresiones</th><td>Vales: <strong>' + vales.length + '</strong> | Impresiones: <strong>' + escHtml(d.numImpresion || 0) + '</strong></td></tr>'
                        + '</table></div></div>';

                    // Bloque de Pago / Anticipo y Conciliación
                    if (pay && pay.paymentStatus && pay.paymentStatus !== 'NA') {
                        var bankLbl = pay.bankReconciled === true
                            ? '<span class="badge badge-rec-bank">Conciliado en Banco</span>'
                            : (pay.bankReconciled === false
                                ? '<span class="badge badge-rec-pending">Banco Pendiente</span>'
                                : '<span class="text-muted">-</span>');

                        html += '<div class="border rounded p-2 mb-2 bg-light">'
                            + '<div class="small font-weight-bold text-dark mb-1"><i class="fas fa-money-check-alt text-success mr-1"></i> Información de Pago / Anticipo y Conciliación</div>'
                            + '<table class="table table-sm table-bordered bg-white mb-0 small">'
                            + '<tr>'
                            + '<th width="16%">Estatus Pago</th><td width="18%">' + renderPaymentCell(pay) + '</td>'
                            + '<th width="16%">Forma / Fecha</th><td width="18%"><strong>' + escHtml(pay.paymentMethod || '-') + '</strong><br>' + escHtml(pay.paymentDate || '-') + '</td>'
                            + '<th width="16%">Docs / Factura</th><td width="16%">' + escHtml(pay.paymentDocs || '-') + (pay.invoiceDocs ? ('<br><small class="text-muted">' + escHtml(pay.invoiceDocs) + '</small>') : '') + '</td>'
                            + '</tr>'
                            + '<tr>'
                            + '<th>Importe Pagado</th><td class="font-weight-bold text-success">' + fmtMoney(pay.paidAmount || 0, d.moneda) + '</td>'
                            + '<th>Concil. Interna</th><td>' + escHtml(pay.reconciledLabel || '-') + (pay.reconciledDate ? (' (' + escHtml(pay.reconciledDate) + ')') : '') + (pay.reconciledNum ? (' <small class="text-muted">#' + escHtml(pay.reconciledNum) + '</small>') : '') + '</td>'
                            + '<th>Concil. Bancaria</th><td>' + bankLbl + '</td>'
                            + '</tr>'
                            + '</table></div>';
                    }

                    html += '<h6 class="font-weight-bold mt-2">Partidas (' + prods.length + ')</h6>';
                    html += '<div class="table-responsive"><table class="table table-sm table-bordered table-striped"><thead><tr class="bg-light">'
                        + '<th>Artículo</th><th>Descripción</th><th>Almacén</th><th class="text-right">Cant.</th><th class="text-right">Precio</th><th>Imp.</th><th class="text-right">Total</th>'
                        + '</tr></thead><tbody>';
                    prods.forEach(function (p) {
                        var tags = '';
                        if (p.isConcreto) tags += ' <span class="badge badge-concreto">Concreto</span>';
                        if (p.usesVales)  tags += ' <span class="badge badge-base">Vales</span>';
                        html += '<tr>'
                            + '<td><strong>' + escHtml(p.clave) + '</strong>' + tags + '</td>'
                            + '<td>' + escHtml(p.descripcion) + '</td>'
                            + '<td>' + escHtml(p.whsCode || '-') + '</td>'
                            + '<td class="text-right">' + fmtQty(p.cantidad) + ' ' + escHtml(p.uom || '') + '</td>'
                            + '<td class="text-right">' + fmtMoney(p.precio) + '</td>'
                            + '<td>' + escHtml(p.taxCode || '-') + '</td>'
                            + '<td class="text-right font-weight-bold">' + fmtMoney(p.total) + '</td>'
                            + '</tr>';
                    });
                    html += '</tbody></table></div>';

                    html += '<div class="row justify-content-between mt-2">'
                        + '<div class="col-md-7"><small class="text-muted"><strong>Comentarios:</strong> ' + escHtml(d.observaciones || '-') + '</small></div>'
                        + '<div class="col-md-4"><table class="table table-sm table-bordered mb-0">'
                        + '<tr><th>Subtotal</th><td class="text-right">' + fmtMoney(d.neto) + '</td></tr>'
                        + '<tr><th>IVA</th><td class="text-right">' + fmtMoney(d.impuesto) + '</td></tr>'
                        + '<tr class="table-active"><th>Total</th><td class="text-right font-weight-bold">' + fmtMoney(d.total, d.moneda) + '</td></tr>'
                        + '</table></div></div>';

                    $('#detailModalBody').html(html);
                },
                error: function (xhr) {
                    $('#detailModalBody').html('<div class="alert alert-danger">' + escHtml(extractAjaxError(xhr)) + '</div>');
                }
            });
        });

        // Modal 2: Orden de Fabricación Enlazada (Web + SAP)
        $(document).on('click', '.btnShowOF', function () {
            var idDelivery = $(this).data('id');
            var idEmpresa  = $(this).data('emp');
            var docEntryOF = $(this).data('of');

            $('#ofModalTitle').html('<i class="fas fa-industry mr-1"></i> Orden de Fabricación Enlazada (FolioProd: ' + escHtml(docEntryOF) + ')');
            $('#ofModalBody').html('<div class="text-center py-4 text-muted"><i class="fas fa-spinner fa-spin fa-2x"></i></div>');
            $('#modalLinkedOF').modal('show');

            $.ajax({
                url: "<?= base_url('admin/deliveriesSAP/getLinkedProductionOrderAjax') ?>",
                type: 'POST',
                dataType: 'json',
                data: csrfData({idDelivery: idDelivery, idEmpresa: idEmpresa, docEntryOF: docEntryOF}),
                success: function (res) {
                    updateCsrf(res);
                    if (!res || res.error) {
                        $('#ofModalBody').html('<div class="alert alert-danger">' + escHtml((res && res.message) || 'Error') + '</div>');
                        return;
                    }
                    var h     = res.header || {};
                    var comps = res.components || [];
                    var recs  = res.receipts || [];
                    var isss  = res.issues || [];
                    var folio = (h.seriesName ? (h.seriesName + '-') : '') + (h.docNum || h.docEntry);

                    $('#ofModalTitle').html('<i class="fas fa-industry mr-1"></i> Orden de Fabricación #' + escHtml(folio) + ' (DocEntry: ' + escHtml(h.docEntry) + ')');

                    var html = '<div class="row">';
                    html += '<div class="col-md-6"><table class="table table-sm table-bordered mb-2">'
                        + '<tr><th width="35%">Producto</th><td><strong>' + escHtml(h.itemCode) + '</strong> - ' + escHtml(h.prodName) + '</td></tr>'
                        + '<tr><th>Cantidad Planif. / Compl.</th><td>Planif: <strong>' + fmtQty(h.plannedQty) + '</strong> | Completada: <strong class="text-success">' + fmtQty(h.cmpltQty) + '</strong> ' + escHtml(h.uom) + '</td></tr>'
                        + '<tr><th>Almacén / Proyecto</th><td><strong>' + escHtml(h.warehouse) + '</strong> | Proyecto: ' + escHtml(h.project || '-') + '</td></tr>'
                        + '</table></div>';

                    html += '<div class="col-md-6"><table class="table table-sm table-bordered mb-2">'
                        + '<tr><th width="35%">Estado OF</th><td>' + renderOfStatusBadge(h.status) + ' <small class="text-muted ml-1">(' + escHtml(h.statusLabel) + ')</small></td></tr>'
                        + '<tr><th>Fechas</th><td>Orden: ' + escHtml(h.postDate) + ' | Inicio: ' + escHtml(h.startDate) + ' | Cierre: ' + escHtml(h.closeDate || '-') + '</td></tr>'
                        + '<tr><th>Usuario / Comentarios</th><td>' + escHtml(h.userName || '-') + '<br><small class="text-muted">' + escHtml(h.comments || '-') + '</small></td></tr>'
                        + '</table></div></div>';

                    html += '<h6 class="font-weight-bold mt-2">Componentes Consumidos (WOR1 &mdash; ' + comps.length + ')</h6>';
                    html += '<div class="table-responsive"><table class="table table-sm table-bordered table-striped"><thead><tr class="bg-light">'
                        + '<th>#</th><th>Artículo</th><th>Descripción</th><th class="text-right">Ratio Base</th><th class="text-right">Ctd. Req.</th><th class="text-right">Consumido</th><th>U.M.</th><th>Almacén</th><th>Emisión</th><th class="text-center">Desv.</th>'
                        + '</tr></thead><tbody>';
                    comps.forEach(function (c, idx) {
                        var desvBadge = c.autDesvia === 'Y'
                            ? '<span class="badge badge-warning text-dark">SI</span>'
                            : '<span class="badge badge-light border text-muted">NO</span>';
                        html += '<tr>'
                            + '<td>' + (idx + 1) + '</td>'
                            + '<td><strong>' + escHtml(c.itemCode) + '</strong></td>'
                            + '<td>' + escHtml(c.itemName) + '</td>'
                            + '<td class="text-right">' + fmtQty(c.baseQty) + '</td>'
                            + '<td class="text-right">' + fmtQty(c.plannedQty) + '</td>'
                            + '<td class="text-right font-weight-bold text-success">' + fmtQty(c.issuedQty) + '</td>'
                            + '<td>' + escHtml(c.uom) + '</td>'
                            + '<td>' + escHtml(c.warehouse) + '</td>'
                            + '<td><span class="badge badge-light border">' + escHtml(c.issueType) + '</span></td>'
                            + '<td class="text-center">' + desvBadge + '</td>'
                            + '</tr>';
                    });
                    html += '</tbody></table></div>';

                    html += '<div class="row mt-2">';
                    html += '<div class="col-md-6"><h6 class="font-weight-bold text-success"><i class="fas fa-arrow-down mr-1"></i> Recibos de Producción (OIGN)</h6>';
                    if (!recs.length) {
                        html += '<p class="text-muted small">Sin recibos registrados.</p>';
                    } else {
                        html += '<ul class="list-group list-group-flush small">';
                        recs.forEach(function (r) {
                            html += '<li class="list-group-item py-1 px-2 d-flex justify-content-between">'
                                + '<span>Recibo <strong>#' + escHtml(r.docNum) + '</strong> (' + escHtml(r.docDate) + ') &mdash; ' + escHtml(r.itemCode) + ' [' + escHtml(r.whsCode) + ']</span>'
                                + '<strong class="text-success">+' + fmtQty(r.quantity) + '</strong></li>';
                        });
                        html += '</ul>';
                    }
                    html += '</div>';

                    html += '<div class="col-md-6"><h6 class="font-weight-bold text-info"><i class="fas fa-arrow-up mr-1"></i> Emisiones para Producción (OIGE)</h6>';
                    if (!isss.length) {
                        html += '<p class="text-muted small">Sin emisiones registradas (o consumo por notificación).</p>';
                    } else {
                        html += '<ul class="list-group list-group-flush small">';
                        isss.forEach(function (i) {
                            html += '<li class="list-group-item py-1 px-2 d-flex justify-content-between">'
                                + '<span>Emisión <strong>#' + escHtml(i.docNum) + '</strong> (' + escHtml(i.docDate) + ')</span>'
                                + '<span class="badge badge-info">' + escHtml(i.lineCount) + ' línea(s)</span></li>';
                        });
                        html += '</ul>';
                    }
                    html += '</div></div>';

                    $('#ofModalBody').html(html);
                },
                error: function (xhr) {
                    $('#ofModalBody').html('<div class="alert alert-danger">' + escHtml(extractAjaxError(xhr)) + '</div>');
                }
            });
        });

        // Modal 3: Vales Vinculados (Web + SAP)
        $(document).on('click', '.btnShowVales', function () {
            var idDelivery  = $(this).data('id');
            var idEmpresa   = $(this).data('emp');
            var sapDocEntry = $(this).data('entry');

            $('#valesModalBody').html('<div class="text-center py-4 text-muted"><i class="fas fa-spinner fa-spin fa-2x"></i></div>');
            $('#modalUsedVales').modal('show');

            $.ajax({
                url: "<?= base_url('admin/deliveriesSAP/getUsedVouchersAjax') ?>",
                type: 'POST',
                dataType: 'json',
                data: csrfData({idDelivery: idDelivery, idEmpresa: idEmpresa, sapDocEntry: sapDocEntry}),
                success: function (res) {
                    updateCsrf(res);
                    if (!res || res.error) {
                        $('#valesModalBody').html('<div class="alert alert-danger">' + escHtml((res && res.message) || 'Error') + '</div>');
                        return;
                    }
                    var rows = res.vouchers || [];
                    if (!rows.length) {
                        $('#valesModalBody').html('<p class="text-muted text-center my-3">Esta entrega no tiene vales vinculados en @VALESINFO.</p>');
                        return;
                    }
                    var totalCant = 0;
                    var html = '<div class="table-responsive"><table class="table table-sm table-bordered table-striped"><thead><tr class="bg-light">'
                        + '<th>Code</th><th>Vale</th><th>Artículo</th><th>Descripción</th><th class="text-right">Cantidad</th><th class="text-center">Impreso</th><th class="text-center">Cancelado</th>'
                        + '</tr></thead><tbody>';
                    rows.forEach(function (v) {
                        totalCant += parseFloat(v.cantidad || 0);
                        html += '<tr>'
                            + '<td><code>' + escHtml(v.code) + '</code></td>'
                            + '<td class="font-weight-bold">' + escHtml(v.vale) + '</td>'
                            + '<td>' + escHtml(v.itemCode) + '</td>'
                            + '<td>' + escHtml(v.itemName) + '</td>'
                            + '<td class="text-right font-weight-bold">' + fmtQty(v.cantidad) + '</td>'
                            + '<td class="text-center">' + escHtml(v.impreso) + '</td>'
                            + '<td class="text-center">' + escHtml(v.cancelado) + '</td>'
                            + '</tr>';
                    });
                    html += '</tbody><tfoot><tr class="table-active"><th colspan="4" class="text-right">Total Vales (' + rows.length + '):</th>'
                        + '<th class="text-right">' + fmtQty(totalCant) + '</th><th colspan="2"></th></tr></tfoot></table></div>';

                    $('#valesModalBody').html(html);
                },
                error: function (xhr) {
                    $('#valesModalBody').html('<div class="alert alert-danger">' + escHtml(extractAjaxError(xhr)) + '</div>');
                }
            });
        });

        // Modal 4: Mapa de Relaciones (Web + SAP)
        $(document).on('click', '.btnRelMap', function () {
            var idDelivery  = $(this).data('id');
            var idEmpresa   = $(this).data('emp');
            var sapDocEntry = $(this).data('entry');

            $('#relMapModalBody').html('<div class="text-center py-4 text-muted"><i class="fas fa-spinner fa-spin fa-2x"></i></div>');
            $('#modalRelMap').modal('show');

            $.ajax({
                url: "<?= base_url('admin/deliveriesSAP/getRelationshipMapAjax') ?>",
                type: 'POST',
                dataType: 'json',
                data: csrfData({idDelivery: idDelivery, idEmpresa: idEmpresa, sapDocEntry: sapDocEntry}),
                success: function (res) {
                    updateCsrf(res);
                    if (!res || res.error) {
                        $('#relMapModalBody').html('<div class="alert alert-danger">' + escHtml((res && res.message) || 'Error') + '</div>');
                        return;
                    }
                    var m = res.map || {};

                    function cardHtml(doc, cls) {
                        var folio = (doc.seriesName ? (doc.seriesName + '-') : '') + (doc.docNum || doc.docEntry);
                        var st = doc.canceled === 'Y' ? '<span class="badge badge-dark">Cancelado</span>'
                            : (doc.status === 'C' || doc.status === 'CER' ? '<span class="badge badge-secondary">Cerrado</span>' : '<span class="badge badge-success">Abierto</span>');
                        return '<div class="rel-card ' + cls + '">'
                            + '<div class="d-flex justify-content-between"><strong>' + escHtml(doc.label) + ' #' + escHtml(folio) + '</strong>' + st + '</div>'
                            + '<div class="small text-muted">Fecha: ' + escHtml(doc.docDate || '-') + ' | Total: <strong>' + fmtMoney(doc.docTotal) + '</strong></div>'
                            + '</div>';
                    }

                    var html = '<div class="row">';
                    html += '<div class="col-md-4"><h6 class="font-weight-bold text-info"><i class="fas fa-arrow-left mr-1"></i> Documentos Base</h6>';
                    if ((m.upstream || []).length === 0) {
                        html += '<p class="text-muted small">Entrega directa (sin documento base).</p>';
                    }
                    (m.upstream || []).forEach(function (u) {
                        html += cardHtml(u, 'rel-up');
                    });
                    html += '</div>';

                    html += '<div class="col-md-4"><h6 class="font-weight-bold text-success"><i class="fas fa-truck mr-1"></i> Entrega Actual / Producción</h6>';
                    if (m.current) {
                        html += cardHtml(m.current, 'rel-current');
                    }
                    if (m.production) {
                        var p = m.production;
                        var pFolio = (p.seriesName ? (p.seriesName + '-') : '') + (p.docNum || p.docEntry);
                        html += '<div class="rel-card rel-prod">'
                            + '<div class="d-flex justify-content-between"><strong><i class="fas fa-industry mr-1"></i>OF #' + escHtml(pFolio) + '</strong>' + renderOfStatusBadge(p.status) + '</div>'
                            + '<div class="small"><strong>' + escHtml(p.itemCode) + '</strong> &mdash; ' + escHtml(p.prodName) + '</div>'
                            + '<div class="small text-muted">DocEntry: ' + escHtml(p.docEntry) + ' | Cant: ' + fmtQty(p.cmpltQty) + '/' + fmtQty(p.plannedQty) + ' | Fecha: ' + escHtml(p.postDate) + '</div>'
                            + '</div>';
                    }
                    html += '</div>';

                    html += '<div class="col-md-4"><h6 class="font-weight-bold text-primary"><i class="fas fa-arrow-right mr-1"></i> Documentos Destino</h6>';
                    if ((m.downstream || []).length === 0) {
                        html += '<p class="text-muted small">Sin facturas ni devoluciones enlazadas.</p>';
                    }
                    (m.downstream || []).forEach(function (dw) {
                        html += cardHtml(dw, 'rel-down');
                    });
                    html += '</div></div>';

                    $('#relMapModalBody').html(html);
                },
                error: function (xhr) {
                    $('#relMapModalBody').html('<div class="alert alert-danger">' + escHtml(extractAjaxError(xhr)) + '</div>');
                }
            });
        });

        // Modal 5: Historial / Log (Web + Impresiones de entregas SAP)
        $(document).on('click', '.btnLogs', function () {
            var idDelivery  = $(this).data('id');
            var sapDocEntry = $(this).data('entry');

            $('#logsModalBody').html('<div class="text-center py-4 text-muted"><i class="fas fa-spinner fa-spin fa-2x"></i></div>');
            $('#modalDeliveryLogs').modal('show');

            $.ajax({
                url: "<?= base_url('admin/deliveriesSAP/getDeliveryLogsAjax') ?>",
                type: 'POST',
                dataType: 'json',
                data: csrfData({idDelivery: idDelivery, sapDocEntry: sapDocEntry}),
                success: function (res) {
                    updateCsrf(res);
                    if (!res || res.error) {
                        $('#logsModalBody').html('<div class="alert alert-danger">' + escHtml((res && res.message) || 'Error') + '</div>');
                        return;
                    }
                    var logs = res.logs || [];
                    if (!logs.length) {
                        $('#logsModalBody').html('<p class="text-muted text-center my-3">Sin registros de historial web para esta entrega.</p>');
                        return;
                    }
                    var html = '<table class="table table-sm table-bordered"><thead><tr class="bg-light">'
                        + '<th>Fecha</th><th>Usuario</th><th>Acción</th><th>Detalle</th></tr></thead><tbody>';
                    logs.forEach(function (l) {
                        var diffHtml = '';
                        if (l.changes && typeof l.changes === 'object' && Object.keys(l.changes).length > 0) {
                            diffHtml += '<ul class="mb-0 pl-3 small text-muted">';
                            Object.keys(l.changes).forEach(function (k) {
                                var c = l.changes[k];
                                diffHtml += '<li><strong>' + escHtml(k) + ':</strong> '
                                    + '<span class="text-danger">' + escHtml(c.antes) + '</span> &rarr; '
                                    + '<span class="text-success">' + escHtml(c.despues) + '</span></li>';
                            });
                            diffHtml += '</ul>';
                        }
                        html += '<tr>'
                            + '<td class="text-nowrap small">' + escHtml(l.created_at) + '</td>'
                            + '<td class="small">' + escHtml(l.username) + '</td>'
                            + '<td><span class="badge badge-secondary">' + escHtml(l.action) + '</span></td>'
                            + '<td class="small">' + escHtml(l.description) + diffHtml + '</td>'
                            + '</tr>';
                    });
                    html += '</tbody></table>';
                    $('#logsModalBody').html(html);
                },
                error: function (xhr) {
                    $('#logsModalBody').html('<div class="alert alert-danger">' + escHtml(extractAjaxError(xhr)) + '</div>');
                }
            });
        });
    })();
</script>
<?= $this->endSection() ?>