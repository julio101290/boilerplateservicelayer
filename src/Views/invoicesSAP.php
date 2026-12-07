<?= $this->include('julio101290\boilerplate\Views\load\datatables') ?>
<?= $this->include('julio101290\boilerplate\Views\load\select2') ?>
<?= $this->extend('julio101290\boilerplate\Views\layout\index') ?>

<?= $this->section('css') ?>
<style>
    .btn-purple, .badge-purple {
        background-color: #6f42c1 !important;
        border-color: #6f42c1 !important;
        color: #ffffff !important;
    }
    .btn-purple:hover {
        background-color: #5a32a3 !important;
        border-color: #5a32a3 !important;
    }
    .inv-header-bar {
        border-top: 3px solid #a82020;
    }
    #tblInvoicesSAP th {
        background-color: #a82020;
        color: #ffffff;
        white-space: nowrap;
        font-size: 0.82rem;
    }
    #tblInvoicesSAP td {
        vertical-align: middle;
        font-size: 0.82rem;
    }
    .uuid-chip {
        font-family: monospace;
        font-size: 0.74rem;
        cursor: pointer;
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
        border-left-color: #a82020;
        background: #fff5f5;
    }
    .rel-card.rel-up   {
        border-left-color: #17a2b8;
    }
    .rel-card.rel-dpm  {
        border-left-color: #6f42c1;
    }
    .rel-card.rel-down {
        border-left-color: #28a745;
    }
    .rel-card.rel-pay  {
        border-left-color: #ffc107;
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

    /* Select2 multi-etiqueta dentro de input-group en el modal de Envío Correo */
    #modalSendEmail .input-group > .select2-container--default {
        flex: 1 1 auto !important;
        width: 1% !important;
    }
    #modalSendEmail .select2-container--default .select2-selection--multiple {
        min-height: 38px !important;
        border-color: #ced4da !important;
        border-top-left-radius: 0 !important;
        border-bottom-left-radius: 0 !important;
        padding: 2px 6px !important;
    }
    #modalSendEmail .select2-container--default.select2-container--focus .select2-selection--multiple {
        border-color: #80bdff !important;
        box-shadow: 0 0 0 0.2rem rgba(0, 123, 255, 0.25) !important;
    }
    #modalSendEmail .select2-container--default .select2-selection--multiple .select2-selection__choice {
        background-color: #007bff !important;
        border-color: #0069d9 !important;
        color: #ffffff !important;
        font-size: 0.85rem;
        padding: 2px 8px;
        margin-top: 4px;
    }
    #modalSendEmail .select2-container--default .select2-selection--multiple .select2-selection__choice__remove {
        color: #ffffff !important;
        margin-right: 5px;
    }
    #modalSendEmail .select2-container--default .select2-selection--multiple .select2-selection__choice__remove:hover {
        color: #ffd6d6 !important;
    }
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="card inv-header-bar shadow-sm">
    <div class="card-header py-2">
        <div class="d-flex flex-wrap justify-content-between align-items-center">
            <div>
                <h5 class="mb-0 font-weight-bold text-dark">
                    <i class="fas fa-file-invoice-dollar text-danger mr-1"></i>
                    <?= esc($title ?? 'Facturación Clientes SAP') ?>
                </h5>
                <small class="text-muted"><?= esc($subtitle ?? '') ?></small>
            </div>

            <div class="btn-group flex-wrap mt-2 mt-md-0" role="group">
                <a href="<?= base_url('admin/invoicesSAP/newInvoice/INV') ?>" class="btn btn-primary btn-sm">
                    <i class="fas fa-plus-circle mr-1"></i> Factura Deudores
                </a>
                <a href="<?= base_url('admin/invoicesSAP/newInvoice/RES') ?>" class="btn btn-purple btn-sm ml-1">
                    <i class="fas fa-boxes mr-1"></i> Factura Reserva
                </a>
                <a href="<?= base_url('admin/invoicesSAP/newInvoice/DPM') ?>" class="btn btn-info btn-sm ml-1">
                    <i class="fas fa-hand-holding-usd mr-1"></i> Factura Anticipo
                </a>
                <a href="<?= base_url('admin/invoicesSAP/newInvoice/CN') ?>" class="btn btn-warning btn-sm ml-1 text-dark">
                    <i class="fas fa-undo-alt mr-1"></i> Nota de Crédito
                </a>
            </div>
        </div>
    </div>

    <div class="card-body pb-2">
        <!-- FILTROS -->
        <div class="row mb-3">
            <div class="col-md-2 col-sm-6 mb-2">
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
            <div class="col-md-2 col-sm-6 mb-2">
                <label class="small font-weight-bold mb-1">Sucursal</label>
                <select id="fSucursal" class="form-control form-control-sm" style="width:100%;">
                    <option value="0">-- Todas --</option>
                </select>
            </div>
            <div class="col-md-2 col-sm-6 mb-2">
                <label class="small font-weight-bold mb-1">Tipo Documento</label>
                <select id="fCategory" class="form-control form-control-sm select2-filter" style="width:100%;">
                    <option value="">-- Todos --</option>
                    <option value="INV">Factura de Deudores (OINV)</option>
                    <option value="RES">Factura de Reserva (OINV)</option>
                    <option value="DPM">Factura de Anticipo (ODPI)</option>
                    <option value="CN">Nota de Crédito (ORIN)</option>
                </select>
            </div>
            <div class="col-md-2 col-sm-6 mb-2">
                <label class="small font-weight-bold mb-1">Estatus</label>
                <select id="fStatus" class="form-control form-control-sm select2-filter" style="width:100%;">
                    <option value="ALL">-- Todos --</option>
                    <option value="BOR">Borrador Local</option>
                    <option value="ABI">Abierta SAP</option>
                    <option value="TIM">Timbrada SAT</option>
                    <option value="ERR">Error Timbrado</option>
                    <option value="PAG">Pagada</option>
                    <option value="CER">Cerrada</option>
                    <option value="CAN">Cancelada</option>
                </select>
            </div>
            <div class="col-md-2 col-sm-6 mb-2">
                <label class="small font-weight-bold mb-1">Desde</label>
                <input type="date" id="fDesde" class="form-control form-control-sm" value="<?= date('Y-m-01') ?>">
            </div>
            <div class="col-md-2 col-sm-6 mb-2">
                <label class="small font-weight-bold mb-1">Hasta</label>
                <div class="input-group input-group-sm">
                    <input type="date" id="fHasta" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>">
                    <div class="input-group-append">
                        <button type="button" id="btnFiltrar" class="btn btn-danger" title="Aplicar filtros">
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
            <table id="tblInvoicesSAP" class="table table-bordered table-striped table-hover table-sm w-100">
                <thead>
                    <tr>
                        <th>Web #</th>
                        <th>Tipo</th>
                        <th>Folio SAP</th>
                        <th>Sucursal</th>
                        <th>Cliente / RFC / C.P.</th>
                        <th>Fecha</th>
                        <th class="text-right">Total</th>
                        <th>Timbrado SAT</th>
                        <th>Estatus</th>
                        <th class="text-center">Acciones</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>

<!-- MODAL 1: DETALLE RÁPIDO -->
<div class="modal fade" id="modalInvoiceDetail" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-xl" role="document">
        <div class="modal-content">
            <div class="modal-header bg-dark text-white py-2">
                <h6 class="modal-title mb-0" id="detailModalTitle">
                    <i class="fas fa-file-invoice mr-1"></i> Detalle del Documento
                </h6>
                <button type="button" class="close text-white" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <div class="modal-body" id="detailModalBody">
                <div class="text-center py-4 text-muted">
                    <i class="fas fa-spinner fa-spin fa-2x"></i>
                </div>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<!-- MODAL 2: LOG DE MODIFICACIONES -->
<div class="modal fade" id="modalInvoiceLogs" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header bg-secondary text-white py-2">
                <h6 class="modal-title mb-0">
                    <i class="fas fa-history mr-1"></i> Historial de Modificaciones y Eventos
                </h6>
                <button type="button" class="close text-white" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <div class="modal-body" id="logsModalBody">
                <div class="text-center py-4 text-muted">
                    <i class="fas fa-spinner fa-spin fa-2x"></i>
                </div>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<!-- MODAL 3: MAPA DE RELACIONES SAP -->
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
                <div class="text-center py-4 text-muted">
                    <i class="fas fa-spinner fa-spin fa-2x"></i>
                </div>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<!-- MODAL 4: ENVÍO DE CORREO ELECTRÓNICO -->
<div class="modal fade" id="modalSendEmail" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header py-3">
                <h5 class="modal-title font-weight-normal mb-0">Envio Correo</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="emailInvoiceId" value="0">
                <div id="emailClientBanner" class="small text-muted mb-3"></div>

                <div class="form-group row align-items-center">
                    <label for="emailRecipients" class="col-sm-2 col-form-label font-weight-bold">Correos</label>
                    <div class="col-sm-10">
                        <div class="input-group">
                            <div class="input-group-prepend">
                                <span class="input-group-text"><i class="fas fa-pencil-alt"></i></span>
                            </div>
                            <select id="emailRecipients" name="emails[]" class="form-control" multiple="multiple"></select>
                        </div>
                        <small class="form-text text-muted">
                            Se precargan los correos del cliente en SAP. Puedes escribir direcciones adicionales y presionar <strong>Enter</strong> o coma para agregarlas.
                        </small>
                    </div>
                </div>

                <div class="form-group row align-items-center">
                    <label for="emailUuid" class="col-sm-2 col-form-label font-weight-bold">UUID</label>
                    <div class="col-sm-10">
                        <div class="input-group">
                            <div class="input-group-prepend">
                                <span class="input-group-text"><i class="fas fa-pencil-alt"></i></span>
                            </div>
                            <input type="text" id="emailUuid" class="form-control" readonly>
                        </div>
                    </div>
                </div>

                <div class="form-group row align-items-center mb-1">
                    <label for="emailFolio" class="col-sm-2 col-form-label font-weight-bold">Folio Venta</label>
                    <div class="col-sm-10">
                        <div class="input-group">
                            <div class="input-group-prepend">
                                <span class="input-group-text"><i class="fas fa-mobile-alt"></i></span>
                            </div>
                            <input type="text" id="emailFolio" class="form-control" readonly>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Cerrar</button>
                <button type="button" id="btnConfirmSendEmail" class="btn btn-primary">
                    <i class="fas fa-paper-plane mr-1"></i> Enviar
                </button>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('js') ?>
<script>
    (function () {
        var csrfName = "<?= csrf_token() ?>";
        var csrfHash = "<?= csrf_hash() ?>";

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

        // Compatible con SweetAlert2 v8/v9 (r.value) y v10/v11 (r.isConfirmed)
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
                if (xhr.responseJSON.message)
                    return xhr.responseJSON.message;
            }
            if (xhr && xhr.responseText) {
                try {
                    var parsed = JSON.parse(xhr.responseText);
                    updateCsrf(parsed);
                    if (parsed && parsed.message)
                        return parsed.message;
                } catch (e) {
                }
                var clean = xhr.responseText.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim();
                if (clean)
                    return clean.substring(0, 350);
            }
            return fallback || 'Error de comunicación con el servidor.';
        }

        function escHtml(str) {
            if (str === null || str === undefined)
                return '';
            return String(str)
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#39;');
        }

        function isValidEmail(email) {
            return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(String(email || '').trim());
        }

        function fmtMoney(n, curr) {
            var val = parseFloat(n || 0);
            return '$' + val.toLocaleString('es-MX', {minimumFractionDigits: 2, maximumFractionDigits: 2})
                    + (curr ? ' <small class="text-muted">' + escHtml(curr) + '</small>' : '');
        }

        function renderCategoryBadge(cat) {
            switch (cat) {
                case 'RES':
                    return '<span class="badge badge-purple">Reserva</span>';
                case 'DPM':
                    return '<span class="badge badge-info">Anticipo</span>';
                case 'CN':
                    return '<span class="badge badge-warning text-dark">Nota Crédito</span>';
                default:
                    return '<span class="badge badge-primary">Factura</span>';
            }
        }

        function renderStatusBadge(st) {
            switch (st) {
                case 'BOR':
                    return '<span class="badge badge-warning text-dark"><i class="fas fa-edit mr-1"></i>Borrador</span>';
                case 'TIM':
                    return '<span class="badge badge-success"><i class="fas fa-stamp mr-1"></i>Timbrada</span>';
                case 'ERR':
                    return '<span class="badge badge-danger"><i class="fas fa-exclamation-triangle mr-1"></i>Error PAC</span>';
                case 'PAG':
                    return '<span class="badge badge-success"><i class="fas fa-check-double mr-1"></i>Pagada</span>';
                case 'CER':
                    return '<span class="badge badge-secondary"><i class="fas fa-lock mr-1"></i>Cerrada</span>';
                case 'CAN':
                    return '<span class="badge badge-dark"><i class="fas fa-ban mr-1"></i>Cancelada</span>';
                default:
                    return '<span class="badge badge-info"><i class="fas fa-cloud-upload-alt mr-1"></i>Abierta SAP</span>';
            }
        }

        function baseTypeLabel(bt) {
            switch (parseInt(bt || 0, 10)) {
                case 23:
                    return 'OQUT';
                case 17:
                    return 'ORDR';
                case 15:
                    return 'ODLN';
                case 13:
                    return 'OINV';
                default:
                    return '';
            }
        }

        // Inicializar Select2 en filtros y en el modal de Envío Correo
        if ($.fn.select2) {
            $('.select2-filter').select2({width: '100%'});

            $('#fSucursal').select2({
                width: '100%',
                ajax: {
                    url: "<?= base_url('admin/invoicesSAP/getBranchesAjax') ?>",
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

            $('#emailRecipients').select2({
                width: '100%',
                tags: true,
                tokenSeparators: [',', ';', ' '],
                placeholder: 'Agrega uno o más correos electrónicos...',
                dropdownParent: $('#modalSendEmail'),
                createTag: function (params) {
                    var term = $.trim(params.term || '').toLowerCase();
                    if (term === '') {
                        return null;
                    }
                    return {
                        id: term,
                        text: term,
                        newTag: true
                    };
                }
            });
        }

        var table = $('#tblInvoicesSAP').DataTable({
            processing: true,
            serverSide: true,
            responsive: false,
            order: [[0, 'desc']],
            pageLength: 25,
            language: {
                processing: 'Procesando...',
                search: 'Buscar:',
                lengthMenu: 'Mostrar _MENU_ registros',
                info: 'Mostrando _START_ a _END_ de _TOTAL_ registros',
                infoEmpty: 'Mostrando 0 a 0 de 0 registros',
                infoFiltered: '(filtrado de _MAX_ registros totales)',
                loadingRecords: 'Cargando...',
                zeroRecords: 'No se encontraron resultados',
                emptyTable: 'Ningún documento disponible en esta tabla',
                paginate: {
                    first: 'Primero',
                    previous: 'Anterior',
                    next: 'Siguiente',
                    last: 'Último'
                }
            },
            ajax: {
                url: "<?= base_url('admin/invoicesSAP') ?>",
                type: 'GET',
                data: function (d) {
                    d.idEmpresa = $('#fEmpresa').val();
                    d.idSucursal = $('#fSucursal').val();
                    d.docCategory = $('#fCategory').val();
                    d.status = $('#fStatus').val();
                    d.fechaDesde = $('#fDesde').val();
                    d.fechaHasta = $('#fHasta').val();
                },
                dataSrc: function (json) {
                    updateCsrf(json);
                    return json.data || [];
                }
            },
            columns: [
                {
                    data: 'codigo',
                    className: 'text-center font-weight-bold',
                    render: function (d, t, row) {
                        return '#' + escHtml(d) + '<br><small class="text-muted">' + escHtml(row.nombreVendedor) + '</small>';
                    }
                },
                {
                    data: 'docCategory',
                    className: 'text-center',
                    render: function (d) {
                        return renderCategoryBadge(d);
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
                            html += '<span class="text-muted">-</span>';
                        }
                        if (row.baseDocNum) {
                            var btLbl = baseTypeLabel(row.baseType);
                            html += '<br><span class="badge badge-light border text-muted mt-1">' + escHtml(btLbl ? btLbl + ' ' : 'Base ') + '#' + escHtml(row.baseDocNum) + '</span>';
                        }
                        return html;
                    }
                },
                {
                    data: 'sucursal',
                    render: function (d) {
                        return escHtml(d);
                    }
                },
                {
                    data: 'cardCode',
                    render: function (d, t, row) {
                        var cpHtml = row.billZipCode ? ' | <strong>CP:</strong> ' + escHtml(row.billZipCode) : '';
                        return '<strong>' + escHtml(d) + '</strong> - ' + escHtml(row.cardName)
                                + '<br><small class="text-muted">RFC: ' + escHtml(row.rfc || '-') + cpHtml + '</small>';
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
                        var out = '<strong>' + fmtMoney(d, row.moneda) + '</strong>';
                        if (parseFloat(row.anticipoTotal || 0) > 0) {
                            out += '<br><small style="color:#6f42c1;">Ant: -' + fmtMoney(row.anticipoTotal) + '</small>';
                        }
                        if (parseFloat(row.paidToDate || 0) > 0) {
                            out += '<br><small class="text-success">Pag: ' + fmtMoney(row.paidToDate) + '</small>';
                        }
                        return out;
                    }
                },
                {
                    data: 'folioFiscal',
                    render: function (d, t, row) {
                        if (parseInt(row.sapSynced, 10) !== 1) {
                            return '<small class="text-muted">Pend. envío SAP</small>';
                        }
                        if (d) {
                            var shortUuid = d.length > 18 ? (d.substring(0, 8) + '...' + d.substring(d.length - 6)) : d;
                            return '<span class="badge badge-success uuid-chip btnCopyUuid" data-uuid="' + escHtml(d) + '" title="Clic para copiar UUID: ' + escHtml(d) + '">'
                                    + '<i class="fas fa-copy mr-1"></i>' + escHtml(shortUuid) + '</span>';
                        }
                        if (row.errorTimbrado) {
                            return '<button type="button" class="btn btn-xs btn-outline-danger btnShowPacError" data-err="' + escHtml(row.errorTimbrado) + '">'
                                    + '<i class="fas fa-bug mr-1"></i>Ver error PAC</button>';
                        }
                        if (row.timbrar === 'N') {
                            return '<span class="badge badge-secondary">Sin Timbrar (N)</span>';
                        }
                        return '<span class="badge badge-light border text-info"><i class="fas fa-clock mr-1"></i>Esperando PAC</span>';
                    }
                },
                {
                    data: 'status',
                    className: 'text-center text-nowrap',
                    render: function (d) {
                        return renderStatusBadge(d);
                    }
                },
                {
                    data: null,
                    orderable: false,
                    className: 'text-center text-nowrap',
                    render: function (d, t, row) {
                        var synced = parseInt(row.sapSynced, 10) === 1;
                        var editUrl = "<?= base_url('admin/invoicesSAP/edit') ?>/" + encodeURIComponent(row.UUID);
                        var btns = '<div class="btn-group btn-group-sm">';
                        var printUrl = "<?= base_url('admin/invoicesSAP/printInvoice') ?>/" + row.id;

                        btns += '<button type="button" class="btn btn-outline-dark btnDetail" data-id="' + row.id + '" title="Detalle rápido">'
                                + '<i class="fas fa-eye"></i></button>';

                        if (!synced) {
                            btns += '<a href="' + editUrl + '" class="btn btn-outline-primary" title="Editar borrador">'
                                    + '<i class="fas fa-edit"></i></a>';
                            btns += '<button type="button" class="btn btn-success btnSendSap" data-id="' + row.id + '" data-cat="' + escHtml(row.categoryLabel) + '" title="Enviar a SAP">'
                                    + '<i class="fas fa-cloud-upload-alt"></i></button>';
                            btns += '<button type="button" class="btn btn-outline-danger btnDeleteDraft" data-id="' + row.id + '" title="Eliminar borrador">'
                                    + '<i class="fas fa-trash"></i></button>';
                        } else {
                            btns += '<a href="' + editUrl + '" class="btn btn-outline-secondary" title="Ver documento completo">'
                                    + '<i class="fas fa-external-link-alt"></i></a>';
                            btns += '<button type="button" class="btn btn-outline-success btnRefreshTimbrado" data-id="' + row.id + '" title="Refrescar timbrado SAT en vivo">'
                                    + '<i class="fas fa-sync-alt"></i></button>';
                            btns += '<a href="' + printUrl + '" target="_blank" class="btn btn-outline-danger" title="Imprimir PDF CFDI">'
                                    + '<i class="fas fa-file-pdf"></i></a>';
                            btns += '<button type="button" class="btn btn-outline-primary btnSendEmail" data-id="' + row.id + '" title="Enviar por correo">'
                                    + '<i class="fas fa-envelope"></i></button>';
                        }

                        btns += '<button type="button" class="btn btn-outline-info btnRelMap" data-id="' + row.id + '" title="Mapa de Relaciones SAP">'
                                + '<i class="fas fa-project-diagram"></i></button>';
                        btns += '<button type="button" class="btn btn-outline-secondary btnLogs" data-id="' + row.id + '" title="Historial / Log">'
                                + '<i class="fas fa-history"></i></button>';

                        btns += '</div>';
                        return btns;
                    }
                }
            ]
        });

        // Cascada Empresa -> reiniciar Sucursal Select2 AJAX y recargar listado
        $('#fEmpresa').on('change', function () {
            $('#fSucursal').html('<option value="0">-- Todas --</option>').val('0').trigger('change.select2');
            table.ajax.reload();
        });

        $('#fSucursal, #fCategory, #fStatus').on('change', function () {
            table.ajax.reload();
        });

        $('#btnFiltrar').on('click', function () {
            table.ajax.reload();
        });

        $('#btnLimpiarFiltros').on('click', function () {
            $('#fEmpresa').val('0').trigger('change.select2');
            $('#fSucursal').html('<option value="0">-- Todas --</option>').val('0').trigger('change.select2');
            $('#fCategory').val('').trigger('change.select2');
            $('#fStatus').val('ALL').trigger('change.select2');
            $('#fDesde').val("<?= date('Y-m-01') ?>");
            $('#fHasta').val("<?= date('Y-m-d') ?>");
            table.ajax.reload();
        });

        // Copiar UUID
        $(document).on('click', '.btnCopyUuid', function () {
            var u = $(this).data('uuid');
            if (navigator.clipboard && u) {
                navigator.clipboard.writeText(u);
                Swal.fire({toast: true, position: 'top-end', icon: 'success', title: 'UUID copiado', showConfirmButton: false, timer: 1600});
            }
        });

        // Ver error del PAC
        $(document).on('click', '.btnShowPacError', function () {
            Swal.fire('Error de Timbrado SAT / PAC', $(this).data('err'), 'error');
        });

        // Abrir modal de Envío Correo y precargar correos del cliente desde SAP
        $(document).on('click', '.btnSendEmail', function () {
            var id = $(this).data('id');
            var $select = $('#emailRecipients');

            $('#emailInvoiceId').val(id);
            $('#emailUuid').val('Cargando...');
            $('#emailFolio').val('Cargando...');
            $('#emailClientBanner').html('<i class="fas fa-spinner fa-spin mr-1"></i> Consultando correos del cliente en SAP...');
            $select.empty().trigger('change');
            $('#btnConfirmSendEmail').prop('disabled', true);
            $('#modalSendEmail').modal('show');

            $.ajax({
                url: "<?= base_url('admin/invoicesSAP/getClientEmailsAjax') ?>",
                type: 'POST',
                dataType: 'json',
                data: csrfData({idInvoice: id}),
                success: function (res) {
                    updateCsrf(res);
                    if (!res || res.error) {
                        $('#modalSendEmail').modal('hide');
                        Swal.fire('Error', (res && res.message) ? res.message : 'No se pudieron obtener los correos del cliente.', 'error');
                        return;
                    }

                    $('#emailInvoiceId').val(res.idInvoice || id);
                    $('#emailUuid').val(res.uuid || '');
                    $('#emailFolio').val(res.folio || '');
                    $('#emailClientBanner').html(
                        '<i class="fas fa-user-tag mr-1 text-primary"></i> <strong>' + escHtml(res.docLabel || 'Documento') + '</strong> &mdash; '
                        + escHtml(res.cardCode || '') + ' ' + escHtml(res.cardName || '')
                    );

                    $select.empty();
                    var emails = Array.isArray(res.emails) ? res.emails : [];
                    emails.forEach(function (mail) {
                        var opt = new Option(mail, mail, true, true);
                        $select.append(opt);
                    });
                    $select.trigger('change');
                    $('#btnConfirmSendEmail').prop('disabled', false);
                },
                error: function (xhr) {
                    $('#modalSendEmail').modal('hide');
                    Swal.fire('Error', extractAjaxError(xhr, 'No se pudo consultar el catálogo de clientes en SAP.'), 'error');
                }
            });
        });

        // Confirmar envío de correo electrónico
        $('#btnConfirmSendEmail').on('click', function () {
            var idInvoice = parseInt($('#emailInvoiceId').val() || '0', 10);
            var selectedEmails = $('#emailRecipients').val() || [];

            if (idInvoice <= 0) {
                Swal.fire('Atención', 'Documento inválido para envío.', 'warning');
                return;
            }
            if (!Array.isArray(selectedEmails) || selectedEmails.length === 0) {
                Swal.fire('Atención', 'Debes agregar al menos un correo electrónico destinatario.', 'warning');
                return;
            }

            var invalidos = selectedEmails.filter(function (m) {
                return !isValidEmail(m);
            });
            if (invalidos.length > 0) {
                Swal.fire('Correo inválido', 'Revisa las siguientes direcciones: ' + invalidos.join(', '), 'warning');
                return;
            }

            showSwalLoading('Generando PDF CFDI y enviando correo...');

            $.ajax({
                url: "<?= base_url('admin/invoicesSAP/sendInvoiceEmailAjax') ?>",
                type: 'POST',
                dataType: 'json',
                data: csrfData({
                    idInvoice: idInvoice,
                    emails: selectedEmails
                }),
                success: function (res) {
                    updateCsrf(res);
                    if (!res || res.error) {
                        Swal.fire('Error al enviar', (res && res.message) ? res.message : 'No se pudo enviar el correo.', 'error');
                        return;
                    }
                    $('#modalSendEmail').modal('hide');
                    Swal.fire('Correo enviado', res.message || 'El documento se envió correctamente.', 'success');
                },
                error: function (xhr) {
                    Swal.fire('Error al enviar', extractAjaxError(xhr, 'No se pudo comunicar con el servidor de correo.'), 'error');
                }
            });
        });

        // Enviar borrador a SAP
        $(document).on('click', '.btnSendSap', function () {
            var id = $(this).data('id');
            var cat = $(this).data('cat') || 'Documento';

            Swal.fire({
                title: '¿Enviar ' + cat + ' a SAP?',
                text: 'Se validará sucursal (CRD8), saldo abierto de documentos base y se creará el documento oficial en SAP B1.',
                icon: 'question',
                type: 'question',
                showCancelButton: true,
                confirmButtonColor: '#28a745',
                confirmButtonText: 'Sí, enviar a SAP',
                cancelButtonText: 'Cancelar'
            }).then(function (r) {
                if (!isSwalConfirmed(r))
                    return;

                showSwalLoading('Enviando a SAP Service Layer...');

                $.ajax({
                    url: "<?= base_url('admin/invoicesSAP/sendToSAP') ?>",
                    type: 'POST',
                    dataType: 'json',
                    data: csrfData({idInvoice: id}),
                    success: function (res) {
                        updateCsrf(res);
                        if (!res || res.error) {
                            Swal.fire('SAP rechazó el envío', (res && res.message) ? res.message : 'Error desconocido', 'error');
                        } else {
                            Swal.fire('Enviado a SAP', res.message, 'success');
                            table.ajax.reload(null, false);
                        }
                    },
                    error: function (xhr) {
                        Swal.fire('Error al enviar a SAP', extractAjaxError(xhr, 'No se pudo comunicar con el servidor.'), 'error');
                    }
                });
            });
        });

        // Refrescar estatus de timbrado SAT en vivo
        $(document).on('click', '.btnRefreshTimbrado', function () {
            var id = $(this).data('id');
            var btn = $(this);
            btn.prop('disabled', true).find('i').addClass('fa-spin');

            $.ajax({
                url: "<?= base_url('admin/invoicesSAP/refreshTimbradoAjax') ?>",
                type: 'POST',
                dataType: 'json',
                data: csrfData({idInvoice: id}),
                success: function (res) {
                    updateCsrf(res);
                    btn.prop('disabled', false).find('i').removeClass('fa-spin');
                    if (!res || res.error) {
                        Swal.fire('Error', (res && res.message) ? res.message : 'Error al consultar SAP.', 'error');
                        return;
                    }
                    var live = res.live || {};
                    var msg = live.folioFiscal
                            ? ('UUID Timbrado: ' + live.folioFiscal)
                            : (live.errorTimbrado ? ('Error PAC: ' + live.errorTimbrado) : 'Aún pendiente de timbrado en SAP.');
                    var ico = live.folioFiscal ? 'success' : (live.errorTimbrado ? 'error' : 'info');

                    Swal.fire('Estatus actualizado desde SAP', msg, ico);
                    table.ajax.reload(null, false);
                },
                error: function (xhr) {
                    btn.prop('disabled', false).find('i').removeClass('fa-spin');
                    Swal.fire('Error', extractAjaxError(xhr, 'No se pudo consultar SAP.'), 'error');
                }
            });
        });

        // Eliminar borrador
        $(document).on('click', '.btnDeleteDraft', function () {
            var id = $(this).data('id');
            Swal.fire({
                title: '¿Eliminar borrador local?',
                text: 'Esta acción solo elimina el borrador en web (aún no existe en SAP).',
                icon: 'warning',
                type: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#d33',
                confirmButtonText: 'Sí, eliminar',
                cancelButtonText: 'Cancelar'
            }).then(function (r) {
                if (!isSwalConfirmed(r))
                    return;
                $.ajax({
                    url: "<?= base_url('admin/invoicesSAP/delete') ?>/" + id,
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
                        Swal.fire('Error', extractAjaxError(xhr, 'No se pudo eliminar.'), 'error');
                    }
                });
            });
        });

        // Modal Detalle Rápido
        $(document).on('click', '.btnDetail', function () {
            var id = $(this).data('id');
            $('#detailModalBody').html('<div class="text-center py-4 text-muted"><i class="fas fa-spinner fa-spin fa-2x"></i></div>');
            $('#modalInvoiceDetail').modal('show');

            $.ajax({
                url: "<?= base_url('admin/invoicesSAP/showInvoiceDetails') ?>",
                type: 'POST',
                dataType: 'json',
                data: csrfData({idInvoice: id}),
                success: function (res) {
                    updateCsrf(res);
                    if (!res || res.error) {
                        $('#detailModalBody').html('<div class="alert alert-danger">' + escHtml((res && res.message) || 'Error') + '</div>');
                        return;
                    }
                    var inv = res.invoice || {};
                    var meta = res.docMeta || {};
                    var prods = res.productos || [];
                    var dpms = res.downPayments || [];

                    $('#detailModalTitle').html('<i class="fas fa-file-invoice mr-1"></i> ' + escHtml(meta.label || 'Documento')
                            + ' #' + escHtml(inv.sapDocNum || inv.codigo));

                    var addrFull = [inv.billStreet, inv.billStreetNo, inv.billBlock, inv.billCity, inv.billState, inv.billCountry]
                            .filter(Boolean).join(', ');

                    var html = '<div class="row">';
                    html += '<div class="col-md-6"><table class="table table-sm table-bordered mb-2">'
                            + '<tr><th width="35%">Cliente</th><td><strong>' + escHtml(inv.cardCode) + '</strong> - ' + escHtml(inv.cardName) + '</td></tr>'
                            + '<tr><th>RFC / Régimen</th><td>' + escHtml(inv.rfc || '-') + ' | Régimen: <strong>' + escHtml(inv.regimenFiscal || '-') + '</strong></td></tr>'
                            + '<tr><th>CFDI 4.0</th><td>Uso: <strong>' + escHtml(inv.usoCFDI || '-') + '</strong> | Método: <strong>' + escHtml(inv.metodoPago || '-') + '</strong> | Timbrar: <strong>' + escHtml(inv.timbrar) + '</strong></td></tr>'
                            + '<tr><th>Fechas</th><td>Contab: ' + escHtml(inv.fecha) + ' | Venc: ' + escHtml(inv.fechaVencimiento) + '</td></tr>'
                            + '</table></div>';

                    html += '<div class="col-md-6"><table class="table table-sm table-bordered mb-2">'
                            + '<tr><th width="35%">Logística / C.P.</th><td><span class="badge badge-danger">C.P. ' + escHtml(inv.billZipCode || 'N/D') + '</span> ' + escHtml(inv.payToCode || '') + '<br><small>' + escHtml(addrFull || '-') + '</small></td></tr>'
                            + '<tr><th>Factura Global</th><td>' + (inv.cfdiPeriod ? ('Período: ' + escHtml(inv.cfdiPeriod) + ' | Mes: ' + escHtml(inv.cfdiMonths) + ' | Año: ' + escHtml(inv.cfdiYear)) : '<span class="text-muted">No aplica</span>') + '</td></tr>'
                            + '<tr><th>Folio Fiscal (UUID)</th><td>' + (inv.folioFiscal ? '<code>' + escHtml(inv.folioFiscal) + '</code>' : '<span class="text-muted">Sin timbrar</span>') + '</td></tr>'
                            + '<tr><th>Error / Rutas</th><td>' + (inv.errorTimbrado ? '<span class="text-danger">' + escHtml(inv.errorTimbrado) + '</span>' : '<small class="text-muted">' + escHtml(inv.archivoXML || '-') + '</small>') + '</td></tr>'
                            + '</table></div></div>';

                    html += '<h6 class="font-weight-bold mt-2">Partidas (' + prods.length + ')</h6>';
                    html += '<div class="table-responsive"><table class="table table-sm table-bordered table-striped"><thead><tr class="bg-light">'
                            + '<th>Artículo</th><th>Descripción</th><th>Almacén</th><th class="text-right">Cant.</th><th class="text-right">Precio</th><th class="text-right">%Desc</th><th>Imp.</th><th class="text-right">Total</th>'
                            + '</tr></thead><tbody>';
                    prods.forEach(function (p) {
                        html += '<tr>'
                                + '<td><strong>' + escHtml(p.clave) + '</strong></td>'
                                + '<td>' + escHtml(p.descripcion) + '</td>'
                                + '<td>' + escHtml(p.whsCode || '-') + '</td>'
                                + '<td class="text-right">' + escHtml(p.cantidad) + ' ' + escHtml(p.uom || '') + '</td>'
                                + '<td class="text-right">' + fmtMoney(p.precio) + '</td>'
                                + '<td class="text-right">' + escHtml(p.descuento || 0) + '%</td>'
                                + '<td>' + escHtml(p.taxCode || '-') + '</td>'
                                + '<td class="text-right font-weight-bold">' + fmtMoney(p.total) + '</td>'
                                + '</tr>';
                    });
                    html += '</tbody></table></div>';

                    if (dpms.length > 0) {
                        html += '<h6 class="font-weight-bold mt-2">Anticipos Aplicados (' + dpms.length + ')</h6>'
                                + '<ul class="list-group list-group-flush mb-2">';
                        dpms.forEach(function (dp) {
                            html += '<li class="list-group-item py-1 px-2 d-flex justify-content-between">'
                                    + '<span>Anticipo SAP #' + escHtml(dp.docNum || dp.docEntry) + (dp.folioFiscal ? ' <small class="text-muted">(' + escHtml(dp.folioFiscal) + ')</small>' : '') + '</span>'
                                    + '<strong class="text-danger">-' + fmtMoney(dp.amountGross) + '</strong></li>';
                        });
                        html += '</ul>';
                    }

                    html += '<div class="row justify-content-end mt-2"><div class="col-md-4"><table class="table table-sm table-bordered mb-0">'
                            + '<tr><th>Subtotal</th><td class="text-right">' + fmtMoney(inv.neto) + '</td></tr>'
                            + '<tr><th>IVA</th><td class="text-right">' + fmtMoney(inv.impuesto) + '</td></tr>'
                            + (parseFloat(inv.anticipoTotal || 0) > 0 ? '<tr><th>Anticipo Aplicado</th><td class="text-right text-danger">-' + fmtMoney(inv.anticipoTotal) + '</td></tr>' : '')
                            + '<tr class="table-active"><th>Total</th><td class="text-right font-weight-bold">' + fmtMoney(inv.total, inv.moneda) + '</td></tr>'
                            + '</table></div></div>';

                    $('#detailModalBody').html(html);
                },
                error: function (xhr) {
                    $('#detailModalBody').html('<div class="alert alert-danger">' + escHtml(extractAjaxError(xhr)) + '</div>');
                }
            });
        });

        // Modal Log de Modificaciones
        $(document).on('click', '.btnLogs', function () {
            var id = $(this).data('id');
            $('#logsModalBody').html('<div class="text-center py-4 text-muted"><i class="fas fa-spinner fa-spin fa-2x"></i></div>');
            $('#modalInvoiceLogs').modal('show');

            $.ajax({
                url: "<?= base_url('admin/invoicesSAP/getInvoiceLogsAjax') ?>",
                type: 'POST',
                dataType: 'json',
                data: csrfData({idInvoice: id}),
                success: function (res) {
                    updateCsrf(res);
                    if (!res || res.error) {
                        $('#logsModalBody').html('<div class="alert alert-danger">' + escHtml((res && res.message) || 'Error') + '</div>');
                        return;
                    }
                    var logs = res.logs || [];
                    if (!logs.length) {
                        $('#logsModalBody').html('<p class="text-muted text-center my-3">Sin registros de historial.</p>');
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

        // Modal Mapa de Relaciones
        $(document).on('click', '.btnRelMap', function () {
            var id = $(this).data('id');
            $('#relMapModalBody').html('<div class="text-center py-4 text-muted"><i class="fas fa-spinner fa-spin fa-2x"></i></div>');
            $('#modalRelMap').modal('show');

            $.ajax({
                url: "<?= base_url('admin/invoicesSAP/getRelationshipMapAjax') ?>",
                type: 'POST',
                dataType: 'json',
                data: csrfData({idInvoice: id}),
                success: function (res) {
                    updateCsrf(res);
                    if (!res || res.error) {
                        $('#relMapModalBody').html('<div class="alert alert-danger">' + escHtml((res && res.message) || 'Error') + '</div>');
                        return;
                    }
                    var m = res.map || {};

                    function cardHtml(doc, cls, extra) {
                        var folio = (doc.seriesName ? (doc.seriesName + '-') : '') + (doc.docNum || doc.docEntry);
                        var st = doc.canceled === 'Y' ? '<span class="badge badge-dark">Cancelado</span>'
                                : (doc.status === 'C' || doc.status === 'CER' ? '<span class="badge badge-secondary">Cerrado</span>' : '<span class="badge badge-success">Abierto</span>');
                        return '<div class="rel-card ' + cls + '">'
                                + '<div class="d-flex justify-content-between"><strong>' + escHtml(doc.label) + ' #' + escHtml(folio) + '</strong>' + st + '</div>'
                                + '<div class="small text-muted">Fecha: ' + escHtml(doc.docDate || '-') + ' | Total: <strong>' + fmtMoney(doc.docTotal) + '</strong></div>'
                                + (doc.folioFiscal ? '<div class="small text-monospace text-success">UUID: ' + escHtml(doc.folioFiscal) + '</div>' : '')
                                + (extra || '')
                                + '</div>';
                    }

                    var html = '<div class="row">';
                    html += '<div class="col-md-4"><h6 class="font-weight-bold text-info"><i class="fas fa-arrow-left mr-1"></i> Documentos Base / Anticipos</h6>';
                    if ((m.upstream || []).length === 0 && (m.downPayments || []).length === 0) {
                        html += '<p class="text-muted small">Creado directamente (sin documento base).</p>';
                    }
                    (m.upstream || []).forEach(function (u) {
                        html += cardHtml(u, 'rel-up');
                    });
                    (m.downPayments || []).forEach(function (dp) {
                        html += cardHtml(dp, 'rel-dpm', '<div class="small font-weight-bold" style="color:#6f42c1;">Aplicado: ' + fmtMoney(dp.appliedAmount) + '</div>');
                    });
                    html += '</div>';

                    html += '<div class="col-md-4"><h6 class="font-weight-bold text-danger"><i class="fas fa-file-invoice-dollar mr-1"></i> Documento Actual</h6>';
                    if (m.current) {
                        var payInfo = parseFloat(m.current.paidToDate || 0) > 0
                                ? '<div class="small text-success">Pagado a la fecha: <strong>' + fmtMoney(m.current.paidToDate) + '</strong></div>'
                                : '';
                        html += cardHtml(m.current, 'rel-current', payInfo);
                    }
                    html += '</div>';

                    html += '<div class="col-md-4"><h6 class="font-weight-bold text-success"><i class="fas fa-arrow-right mr-1"></i> Destinos y Pagos (ORCT)</h6>';
                    if ((m.downstream || []).length === 0 && (m.payments || []).length === 0) {
                        html += '<p class="text-muted small">Sin documentos destino ni pagos registrados.</p>';
                    }
                    (m.downstream || []).forEach(function (dw) {
                        var note = dw.relationNote ? '<div class="small text-muted">' + escHtml(dw.relationNote) + '</div>' : '';
                        html += cardHtml(dw, 'rel-down', note);
                    });
                    (m.payments || []).forEach(function (p) {
                        html += '<div class="rel-card rel-pay">'
                                + '<div class="d-flex justify-content-between"><strong>' + escHtml(p.label) + ' #' + escHtml(p.docNum) + '</strong>'
                                + (p.canceled === 'Y' ? '<span class="badge badge-dark">Cancelado</span>' : '<span class="badge badge-success">Aplicado</span>') + '</div>'
                                + '<div class="small text-muted">Fecha: ' + escHtml(p.docDate) + ' | Monto: <strong>' + fmtMoney(p.sumApplied, p.currency) + '</strong></div>'
                                + (p.folioFiscal ? '<div class="small text-monospace text-success">REP UUID: ' + escHtml(p.folioFiscal) + '</div>' : '')
                                + '</div>';
                    });
                    html += '</div></div>';

                    $('#relMapModalBody').html(html);
                },
                error: function (xhr) {
                    $('#relMapModalBody').html('<div class="alert alert-danger">' + escHtml(extractAjaxError(xhr)) + '</div>');
                }
            });
        });
    })();
</script>
<?= $this->endSection() ?>