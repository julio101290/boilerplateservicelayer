<?= $this->include('julio101290\boilerplate\Views\load\datatables') ?>
<?= $this->include('julio101290\boilerplate\Views\load\select2') ?>
<?= $this->extend('julio101290\boilerplate\Views\layout\index') ?>

<?= $this->section('css') ?>
<style>
    .pay-header-bar {
        border-top: 3px solid #1e7e34;
    }
    #tblIncomingPaymentsSAP th {
        background-color: #1e7e34;
        color: #ffffff;
        white-space: nowrap;
        font-size: 0.82rem;
    }
    #tblIncomingPaymentsSAP td {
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
        border-left-color: #1e7e34;
        background: #f2fbf4;
    }
    .rel-card.rel-doc {
        border-left-color: #17a2b8;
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
<input type="hidden" class="txt_csrfname" name="<?= csrf_token() ?>" value="<?= csrf_hash() ?>">

<div class="card pay-header-bar shadow-sm">
    <div class="card-header py-2">
        <div class="d-flex flex-wrap justify-content-between align-items-center">
            <div>
                <h5 class="mb-0 font-weight-bold text-dark">
                    <i class="fas fa-hand-holding-usd text-success mr-1"></i>
                    <?= esc($title ?? 'Pagos Recibidos SAP') ?>
                </h5>
                <small class="text-muted"><?= esc($subtitle ?? '') ?></small>
            </div>

            <div class="mt-2 mt-md-0">
                <?php if (!empty($canCreatePayment) || !empty($canCreateAccount)): ?>
                    <a href="<?= base_url('admin/incomingPaymentsSAP/newPayment') ?>" class="btn btn-success btn-sm">
                        <i class="fas fa-plus-circle mr-1"></i> Nuevo Pago Recibido
                    </a>
                <?php endif; ?>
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
                <label class="small font-weight-bold mb-1">Tipo Pago</label>
                <select id="fDocType" class="form-control form-control-sm select2-filter" style="width:100%;">
                    <option value="">-- Todos --</option>
                    <option value="rCustomer">Cliente</option>
                    <option value="rSupplier">Proveedor</option>
                    <option value="rAccount">Cuenta Contable</option>
                </select>
            </div>
            <div class="col-md-2 col-sm-6 mb-2">
                <label class="small font-weight-bold mb-1">Estatus</label>
                <select id="fStatus" class="form-control form-control-sm select2-filter" style="width:100%;">
                    <option value="ALL">-- Todos --</option>
                    <option value="BOR">Borrador Local</option>
                    <option value="APL">Aplicado SAP</option>
                    <option value="TIM">REP Timbrado</option>
                    <option value="ERR">Error Timbrado</option>
                    <option value="CAN">Cancelado</option>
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
            <table id="tblIncomingPaymentsSAP" class="table table-bordered table-striped table-hover table-sm w-100">
                <thead>
                    <tr>
                        <th>Web #</th>
                        <th>Tipo</th>
                        <th>Folio SAP</th>
                        <th>Sucursal</th>
                        <th>Socio / Cuenta</th>
                        <th>Fecha</th>
                        <th>Medio / SAT</th>
                        <th class="text-right">Total Pago</th>
                        <th>Timbrado REP</th>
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
<div class="modal fade" id="modalPaymentDetail" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-xl" role="document">
        <div class="modal-content">
            <div class="modal-header bg-dark text-white py-2">
                <h6 class="modal-title mb-0" id="detailModalTitle">
                    <i class="fas fa-hand-holding-usd mr-1"></i> Detalle del Pago Recibido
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

<!-- MODAL 2: HISTORIAL / LOG DE MODIFICACIONES -->
<div class="modal fade" id="modalPaymentLogs" tabindex="-1" role="dialog" aria-hidden="true">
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

<!-- MODAL 3: MAPA DE RELACIONES SAP (ORCT <-> OINV / ODPI) -->
<div class="modal fade" id="modalRelMap" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-xl" role="document">
        <div class="modal-content">
            <div class="modal-header bg-info text-white py-2">
                <h6 class="modal-title mb-0">
                    <i class="fas fa-project-diagram mr-1"></i> Mapa de Relaciones — Pago Recibido (ORCT)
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
<?= $this->endSection() ?>

<?= $this->section('js') ?>
<script>
(function () {
    function csrfData(obj) {
        var out      = obj ? Object.assign({}, obj) : {};
        var csrfName = $('.txt_csrfname').attr('name');
        if (csrfName) {
            out[csrfName] = $('.txt_csrfname').val();
        }
        return out;
    }

    function updateCsrf(res) {
        if (res && res.token) {
            $('.txt_csrfname').val(res.token);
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
        return '$' + val.toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
            + (curr ? ' <small class="text-muted">' + escHtml(curr) + '</small>' : '');
    }

    function renderDocTypeBadge(dt, row) {
        var b = '<span class="badge badge-primary">Cliente</span>';
        if (dt === 'rSupplier') b = '<span class="badge badge-warning text-dark">Proveedor</span>';
        else if (dt === 'rAccount') b = '<span class="badge badge-info">Cuenta</span>';

        if (parseInt(row.payOnAccount || 0, 10) === 1 && parseInt(row.docsCount || 0, 10) === 0) {
            b += '<br><small class="text-muted">A cuenta</small>';
        } else if (parseInt(row.docsCount || 0, 10) > 0) {
            b += '<br><small class="text-muted">' + escHtml(row.docsCount) + ' doc(s)</small>';
        }
        return b;
    }

    function renderPaymentMean(mean, formaSat) {
        var lbl = 'Transferencia';
        var ico = 'fa-university text-primary';
        if (mean === 'CASH') {
            lbl = 'Efectivo';
            ico = 'fa-money-bill-wave text-success';
        } else if (mean === 'CHECK') {
            lbl = 'Cheque';
            ico = 'fa-money-check text-info';
        }
        return '<i class="fas ' + ico + ' mr-1"></i>' + lbl
            + (formaSat ? '<br><small class="text-muted">SAT: ' + escHtml(formaSat) + '</small>' : '');
    }

    function renderStatusBadge(st) {
        switch (st) {
            case 'BOR': return '<span class="badge badge-warning text-dark"><i class="fas fa-edit mr-1"></i>Borrador</span>';
            case 'TIM': return '<span class="badge badge-success"><i class="fas fa-stamp mr-1"></i>REP Timbrado</span>';
            case 'ERR': return '<span class="badge badge-danger"><i class="fas fa-exclamation-triangle mr-1"></i>Error PAC</span>';
            case 'CAN': return '<span class="badge badge-dark"><i class="fas fa-ban mr-1"></i>Cancelado</span>';
            default:    return '<span class="badge badge-info"><i class="fas fa-check-circle mr-1"></i>Aplicado SAP</span>';
        }
    }

    // Select2 en filtros (Sucursal AJAX idéntico a Reembolsos)
    if ($.fn.select2) {
        $('.select2-filter').select2({ width: '100%' });

        $('#fSucursal').select2({
            width: '100%',
            ajax: {
                url: "<?= site_url('admin/sucursales/getSucursalesAjax') ?>",
                type: "POST",
                dataType: 'json',
                delay: 250,
                data: function (params) {
                    return {
                        searchTerm: params.term,
                        idEmpresa: $('#fEmpresa').val(),
                        [$('.txt_csrfname').attr('name')]: $('.txt_csrfname').val()
                    };
                },
                processResults: function (response) {
                    if (response && response.token) $('.txt_csrfname').val(response.token);
                    var rows     = (response && Array.isArray(response.data)) ? response.data : [];
                    var filtered = rows.filter(function (r) { return String(r.id) !== '0'; });
                    return {
                        results: [{ id: '0', text: '-- Todas --' }].concat(filtered)
                    };
                },
                cache: false
            }
        });
    }

    var table = $('#tblIncomingPaymentsSAP').DataTable({
        processing: true,
        serverSide: true,
        responsive: false,
        order: [[0, 'desc']],
        pageLength: 25,
        language: {
            processing:     'Procesando...',
            search:         'Buscar:',
            lengthMenu:     'Mostrar _MENU_ registros',
            info:           'Mostrando _START_ a _END_ de _TOTAL_ registros',
            infoEmpty:      'Mostrando 0 a 0 de 0 registros',
            infoFiltered:   '(filtrado de _MAX_ registros totales)',
            loadingRecords: 'Cargando...',
            zeroRecords:    'No se encontraron pagos recibidos',
            emptyTable:     'Ningún pago recibido disponible en esta tabla',
            paginate: {
                first:    'Primero',
                previous: 'Anterior',
                next:     'Siguiente',
                last:     'Último'
            }
        },
        ajax: {
            url: "<?= base_url('admin/incomingPaymentsSAP') ?>",
            type: 'GET',
            data: function (d) {
                d.idEmpresa  = $('#fEmpresa').val();
                d.idSucursal = $('#fSucursal').val();
                d.docType    = $('#fDocType').val();
                d.status     = $('#fStatus').val();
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
                    return '#' + escHtml(d) + '<br><small class="text-muted">' + escHtml(row.nombreUsuario) + '</small>';
                }
            },
            {
                data: 'docType',
                className: 'text-center',
                render: function (d, t, row) { return renderDocTypeBadge(d, row); }
            },
            {
                data: 'sapDocNum',
                className: 'text-center',
                render: function (d, t, row) {
                    if (parseInt(row.sapSynced, 10) === 1 && parseInt(d, 10) > 0) {
                        var pref = row.seriesName ? (escHtml(row.seriesName) + '-') : '';
                        return '<span class="badge badge-dark">' + pref + escHtml(d) + '</span>';
                    }
                    return '<span class="text-muted">-</span>';
                }
            },
            {
                data: 'sucursal',
                render: function (d) { return escHtml(d); }
            },
            {
                data: 'cardCode',
                render: function (d, t, row) {
                    if (row.docType === 'rAccount') {
                        return '<span class="text-info font-weight-bold">Pago a Cuenta Contable</span>';
                    }
                    return '<strong>' + escHtml(d || '-') + '</strong> - ' + escHtml(row.cardName || '')
                        + (row.rfc ? '<br><small class="text-muted">RFC: ' + escHtml(row.rfc) + '</small>' : '');
                }
            },
            {
                data: 'fecha',
                className: 'text-nowrap',
                render: function (d, t, row) {
                    var out = escHtml(d);
                    if (row.fechaPago && row.fechaPago !== d) {
                        out += '<br><small class="text-muted">Pago: ' + escHtml(row.fechaPago) + '</small>';
                    }
                    return out;
                }
            },
            {
                data: 'paymentMean',
                className: 'text-nowrap',
                render: function (d, t, row) { return renderPaymentMean(d, row.formaPagoSAT); }
            },
            {
                data: 'totalPago',
                className: 'text-right text-nowrap',
                render: function (d, t, row) {
                    return '<strong>' + fmtMoney(d, row.docCurrency) + '</strong>';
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
                    if (row.timbrar !== 'Y') {
                        return '<span class="badge badge-secondary">Sin Timbrar (N)</span>';
                    }
                    return '<span class="badge badge-light border text-info"><i class="fas fa-clock mr-1"></i>Esperando PAC</span>';
                }
            },
            {
                data: 'status',
                className: 'text-center text-nowrap',
                render: function (d) { return renderStatusBadge(d); }
            },
            {
                data: null,
                orderable: false,
                className: 'text-center text-nowrap',
                render: function (d, t, row) {
                    var synced   = parseInt(row.sapSynced, 10) === 1;
                    var editUrl  = "<?= base_url('admin/incomingPaymentsSAP/edit') ?>/" + encodeURIComponent(row.UUID);
                    var printUrl = "<?= base_url('admin/incomingPaymentsSAP/printPayment') ?>/" + row.id;
                    var btns     = '<div class="btn-group btn-group-sm">';

                    btns += '<button type="button" class="btn btn-outline-dark btnDetail" data-id="' + row.id + '" title="Detalle rápido">'
                        + '<i class="fas fa-eye"></i></button>';

                    if (!synced) {
                        if (row.canEdit) {
                            btns += '<a href="' + editUrl + '" class="btn btn-outline-primary" title="Editar borrador">'
                                + '<i class="fas fa-edit"></i></a>';
                        } else {
                            btns += '<a href="' + editUrl + '" class="btn btn-outline-secondary" title="Solo consulta">'
                                + '<i class="fas fa-external-link-alt"></i></a>';
                        }
                        if (row.canSend) {
                            btns += '<button type="button" class="btn btn-success btnSendSap" data-id="' + row.id + '" title="Enviar a SAP (IncomingPayments)">'
                                + '<i class="fas fa-cloud-upload-alt"></i></button>';
                        }
                        if (row.canDelete) {
                            btns += '<button type="button" class="btn btn-outline-danger btnDeleteDraft" data-id="' + row.id + '" title="Eliminar borrador">'
                                + '<i class="fas fa-trash"></i></button>';
                        }
                    } else {
                        btns += '<a href="' + editUrl + '" class="btn btn-outline-secondary" title="Ver documento completo">'
                            + '<i class="fas fa-external-link-alt"></i></a>';
                        if (row.canPrint) {
                            btns += '<a href="' + printUrl + '" target="_blank" class="btn btn-outline-danger" title="Imprimir Recibo / REP PDF">'
                                + '<i class="fas fa-file-pdf"></i></a>';
                        }
                        btns += '<button type="button" class="btn btn-outline-success btnRefreshTimbrado" data-id="' + row.id + '" title="Refrescar timbrado REP desde SAP">'
                            + '<i class="fas fa-sync-alt"></i></button>';
                    }

                    btns += '<button type="button" class="btn btn-outline-info btnRelMap" data-id="' + row.id + '" title="Mapa de Relaciones">'
                        + '<i class="fas fa-project-diagram"></i></button>';
                    btns += '<button type="button" class="btn btn-outline-secondary btnLogs" data-id="' + row.id + '" title="Historial / Log">'
                        + '<i class="fas fa-history"></i></button>';

                    btns += '</div>';
                    return btns;
                }
            }
        ]
    });

    // Filtros
    $('#fEmpresa').on('change', function () {
        $('#fSucursal').empty().append('<option value="0">-- Todas --</option>').val('0').trigger('change.select2');
        table.ajax.reload();
    });

    $('#fSucursal, #fDocType, #fStatus').on('change', function () {
        table.ajax.reload();
    });

    $('#btnFiltrar').on('click', function () {
        table.ajax.reload();
    });

    $('#btnLimpiarFiltros').on('click', function () {
        $('#fEmpresa').val('0').trigger('change.select2');
        $('#fSucursal').empty().append('<option value="0">-- Todas --</option>').val('0').trigger('change.select2');
        $('#fDocType').val('').trigger('change.select2');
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
            Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: 'UUID REP copiado', showConfirmButton: false, timer: 1600 });
        }
    });

    // Ver error del PAC
    $(document).on('click', '.btnShowPacError', function () {
        Swal.fire('Error de Timbrado REP / PAC', $(this).data('err'), 'error');
    });

    // Enviar borrador a SAP
    $(document).on('click', '.btnSendSap', function () {
        var id = $(this).data('id');

        Swal.fire({
            title: '¿Enviar Pago Recibido a SAP?',
            text: 'Se validará sucursal (CRD8), saldo abierto de documentos seleccionados y se registrará el cobro oficial en SAP B1 (ORCT).',
            icon: 'question',
            type: 'question',
            showCancelButton: true,
            confirmButtonColor: '#28a745',
            confirmButtonText: 'Sí, enviar a SAP',
            cancelButtonText: 'Cancelar'
        }).then(function (r) {
            if (!isSwalConfirmed(r)) return;

            showSwalLoading('Enviando a SAP Service Layer (IncomingPayments)...');

            $.ajax({
                url: "<?= base_url('admin/incomingPaymentsSAP/sendToSAP') ?>",
                type: 'POST',
                dataType: 'json',
                data: csrfData({ idPayment: id }),
                success: function (res) {
                    updateCsrf(res);
                    if (!res || res.error) {
                        Swal.fire('SAP rechazó el envío', (res && res.message) ? res.message : 'Error desconocido', 'error');
                    } else {
                        Swal.fire('Pago creado en SAP', res.message, 'success');
                        table.ajax.reload(null, false);
                    }
                },
                error: function (xhr) {
                    Swal.fire('Error al enviar a SAP', extractAjaxError(xhr, 'No se pudo comunicar con el servidor.'), 'error');
                }
            });
        });
    });

    // Refrescar timbrado REP en vivo
    $(document).on('click', '.btnRefreshTimbrado', function () {
        var id  = $(this).data('id');
        var btn = $(this);
        btn.prop('disabled', true).find('i').addClass('fa-spin');

        $.ajax({
            url: "<?= base_url('admin/incomingPaymentsSAP/refreshTimbradoAjax') ?>",
            type: 'POST',
            dataType: 'json',
            data: csrfData({ idPayment: id }),
            success: function (res) {
                updateCsrf(res);
                btn.prop('disabled', false).find('i').removeClass('fa-spin');
                if (!res || res.error) {
                    Swal.fire('Error', (res && res.message) ? res.message : 'Error al consultar SAP.', 'error');
                    return;
                }
                var live = res.live || {};
                var msg  = live.folioFiscal
                    ? ('UUID REP Timbrado: ' + live.folioFiscal)
                    : (live.errorTimbrado ? ('Error PAC: ' + live.errorTimbrado) : 'Aún pendiente de timbrado REP en SAP.');
                var ico  = live.folioFiscal ? 'success' : (live.errorTimbrado ? 'error' : 'info');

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
            if (!isSwalConfirmed(r)) return;
            $.ajax({
                url: "<?= base_url('admin/incomingPaymentsSAP/delete') ?>/" + id,
                type: 'DELETE',
                headers: { 'X-CSRF-TOKEN': $('.txt_csrfname').val() },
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
        $('#modalPaymentDetail').modal('show');

        $.ajax({
            url: "<?= base_url('admin/incomingPaymentsSAP/showPaymentDetails') ?>",
            type: 'POST',
            dataType: 'json',
            data: csrfData({ idPayment: id }),
            success: function (res) {
                updateCsrf(res);
                if (!res || res.error) {
                    $('#detailModalBody').html('<div class="alert alert-danger">' + escHtml((res && res.message) || 'Error') + '</div>');
                    return;
                }
                var p      = res.payment || {};
                var invs   = res.invoices || [];
                var accs   = res.accounts || [];
                var checks = res.checks || [];

                $('#detailModalTitle').html('<i class="fas fa-hand-holding-usd mr-1"></i> Pago Recibido #' + escHtml(p.sapDocNum || p.codigo));

                var medioInfo = '';
                if (p.paymentMean === 'TRANSFER') {
                    medioInfo = 'Transferencia | Cta: <strong>' + escHtml(p.transferAccount || '-') + '</strong> | Ref: ' + escHtml(p.transferReference || '-') + ' | Fecha: ' + escHtml(p.transferDate || '-');
                } else if (p.paymentMean === 'CASH') {
                    medioInfo = 'Efectivo | Cta: <strong>' + escHtml(p.cashAccount || '-') + '</strong>';
                } else {
                    medioInfo = 'Cheque(s) (' + checks.length + ')';
                }

                var html = '<div class="row">';
                html += '<div class="col-md-6"><table class="table table-sm table-bordered mb-2">'
                    + '<tr><th width="35%">Socio / Tipo</th><td>' + (p.docType === 'rAccount' ? 'Cuenta Contable' : ('<strong>' + escHtml(p.cardCode) + '</strong> - ' + escHtml(p.cardName))) + '</td></tr>'
                    + '<tr><th>RFC</th><td>' + escHtml(p.rfc || '-') + '</td></tr>'
                    + '<tr><th>Fechas</th><td>Contab: ' + escHtml(p.fecha) + ' | Pago: ' + escHtml(p.fechaPago || '-') + ' ' + escHtml(p.horaPago || '') + '</td></tr>'
                    + '<tr><th>Medio de Pago</th><td>' + medioInfo + '</td></tr>'
                    + '</table></div>';

                html += '<div class="col-md-6"><table class="table table-sm table-bordered mb-2">'
                    + '<tr><th width="35%">Timbrado REP</th><td>Timbrar: <strong>' + escHtml(p.timbrar) + '</strong> | Forma SAT: <strong>' + escHtml(p.formaPagoSAT || '-') + '</strong> | En Pesos: <strong>' + escHtml(p.pagoPesos || 'N') + '</strong></td></tr>'
                    + '<tr><th>Folio Fiscal REP</th><td>' + (p.folioFiscal ? '<code>' + escHtml(p.folioFiscal) + '</code>' : '<span class="text-muted">Sin timbrar</span>') + '</td></tr>'
                    + '<tr><th>Banco Ordenante</th><td>RFC: ' + escHtml(p.rfcEmisorCtaOrd || '-') + ' | Cta: ' + escHtml(p.ctaOrdenante || '-') + '</td></tr>'
                    + '<tr><th>Error / Rutas</th><td>' + (p.errorTimbrado ? '<span class="text-danger">' + escHtml(p.errorTimbrado) + '</span>' : '<small class="text-muted">' + escHtml(p.archivoXML || '-') + '</small>') + '</td></tr>'
                    + '</table></div></div>';

                if (invs.length > 0) {
                    html += '<h6 class="font-weight-bold mt-2">Documentos Aplicados (' + invs.length + ')</h6>';
                    html += '<div class="table-responsive"><table class="table table-sm table-bordered table-striped"><thead><tr class="bg-light">'
                        + '<th>Folio SAP</th><th>Clase</th><th>Fecha</th><th>UUID</th><th class="text-right">Total Doc</th><th class="text-right">Saldo Prev.</th><th class="text-right">Pagado</th>'
                        + '</tr></thead><tbody>';
                    invs.forEach(function (i) {
                        html += '<tr>'
                            + '<td><strong>' + escHtml((i.seriesName ? i.seriesName + '-' : '') + i.docNum) + '</strong></td>'
                            + '<td>' + escHtml(i.docClass || 'RF') + '</td>'
                            + '<td>' + escHtml(i.docDate || '-') + '</td>'
                            + '<td class="small text-monospace">' + escHtml(i.folioFiscal ? (i.folioFiscal.substring(0, 14) + '...') : '-') + '</td>'
                            + '<td class="text-right">' + fmtMoney(i.docTotal, i.currency) + '</td>'
                            + '<td class="text-right">' + fmtMoney(i.balanceDue) + '</td>'
                            + '<td class="text-right font-weight-bold text-success">' + fmtMoney(i.sumApplied) + '</td>'
                            + '</tr>';
                    });
                    html += '</tbody></table></div>';
                }

                if (accs.length > 0) {
                    html += '<h6 class="font-weight-bold mt-2">Cuentas Contables (' + accs.length + ')</h6>';
                    html += '<div class="table-responsive"><table class="table table-sm table-bordered table-striped"><thead><tr class="bg-light">'
                        + '<th>Cuenta</th><th>Descripción</th><th>Equipo AF</th><th class="text-right">Importe</th>'
                        + '</tr></thead><tbody>';
                    accs.forEach(function (a) {
                        html += '<tr>'
                            + '<td><strong>' + escHtml(a.accountCode) + '</strong> - ' + escHtml(a.accountName || '') + '</td>'
                            + '<td>' + escHtml(a.description || '-') + '</td>'
                            + '<td>' + escHtml(a.ocrCode || '-') + '</td>'
                            + '<td class="text-right font-weight-bold">' + fmtMoney(a.sumPaid) + '</td>'
                            + '</tr>';
                    });
                    html += '</tbody></table></div>';
                }

                if (checks.length > 0) {
                    html += '<h6 class="font-weight-bold mt-2">Cheques (' + checks.length + ')</h6>';
                    html += '<div class="table-responsive"><table class="table table-sm table-bordered"><thead><tr class="bg-light">'
                        + '<th>Vencimiento</th><th>No. Cheque</th><th>Banco</th><th>Cuenta</th><th class="text-right">Importe</th>'
                        + '</tr></thead><tbody>';
                    checks.forEach(function (c) {
                        html += '<tr>'
                            + '<td>' + escHtml(c.dueDate) + '</td>'
                            + '<td>' + escHtml(c.checkNumber) + '</td>'
                            + '<td>' + escHtml(c.bankCode) + '</td>'
                            + '<td>' + escHtml(c.accountNum || '-') + '</td>'
                            + '<td class="text-right font-weight-bold">' + fmtMoney(c.checkSum) + '</td>'
                            + '</tr>';
                    });
                    html += '</tbody></table></div>';
                }

                html += '<div class="row justify-content-end mt-2"><div class="col-md-4"><table class="table table-sm table-bordered mb-0">'
                    + (parseFloat(p.invoicesTotal || 0) > 0 ? '<tr><th>Total Documentos</th><td class="text-right">' + fmtMoney(p.invoicesTotal) + '</td></tr>' : '')
                    + (parseInt(p.payOnAccount || 0, 10) === 1 ? '<tr><th>Pago a Cuenta</th><td class="text-right">' + fmtMoney(p.onAccountSum) + '</td></tr>' : '')
                    + '<tr class="table-success"><th>Total Pago</th><td class="text-right font-weight-bold">' + fmtMoney(p.totalPago, p.docCurrency) + '</td></tr>'
                    + '</table></div></div>';

                $('#detailModalBody').html(html);
            },
            error: function (xhr) {
                $('#detailModalBody').html('<div class="alert alert-danger">' + escHtml(extractAjaxError(xhr)) + '</div>');
            }
        });
    });

    // Modal Historial / Logs
    $(document).on('click', '.btnLogs', function () {
        var id = $(this).data('id');
        $('#logsModalBody').html('<div class="text-center py-4 text-muted"><i class="fas fa-spinner fa-spin fa-2x"></i></div>');
        $('#modalPaymentLogs').modal('show');

        $.ajax({
            url: "<?= base_url('admin/incomingPaymentsSAP/getPaymentLogsAjax') ?>",
            type: 'POST',
            dataType: 'json',
            data: csrfData({ idPayment: id }),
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

    // Modal Mapa de Relaciones (ORCT <-> OINV / ODPI)
    $(document).on('click', '.btnRelMap', function () {
        var id = $(this).data('id');
        $('#relMapModalBody').html('<div class="text-center py-4 text-muted"><i class="fas fa-spinner fa-spin fa-2x"></i></div>');
        $('#modalRelMap').modal('show');

        $.ajax({
            url: "<?= base_url('admin/incomingPaymentsSAP/getRelationshipMapAjax') ?>",
            type: 'POST',
            dataType: 'json',
            data: csrfData({ idPayment: id }),
            success: function (res) {
                updateCsrf(res);
                if (!res || res.error) {
                    $('#relMapModalBody').html('<div class="alert alert-danger">' + escHtml((res && res.message) || 'Error') + '</div>');
                    return;
                }
                var m    = res.map || {};
                var cur  = m.current || {};
                var docs = m.documents || [];
                var fol  = (cur.seriesName ? cur.seriesName + '-' : '') + (cur.docNum || cur.docEntry);

                var html = '<div class="row">';
                html += '<div class="col-md-5"><h6 class="font-weight-bold text-success"><i class="fas fa-hand-holding-usd mr-1"></i> Pago Recibido (ORCT)</h6>';
                html += '<div class="rel-card rel-current">'
                    + '<div class="d-flex justify-content-between"><strong>Pago #' + escHtml(fol) + '</strong>' + renderStatusBadge(cur.status) + '</div>'
                    + '<div class="small text-muted">Fecha: ' + escHtml(cur.docDate || '-') + ' | Total: <strong>' + fmtMoney(cur.docTotal, cur.currency) + '</strong></div>'
                    + (cur.folioFiscal ? '<div class="small text-monospace text-success">REP UUID: ' + escHtml(cur.folioFiscal) + '</div>' : '')
                    + '</div></div>';

                html += '<div class="col-md-7"><h6 class="font-weight-bold text-info"><i class="fas fa-file-invoice-dollar mr-1"></i> Documentos Cubiertos (RCT2)</h6>';
                if (!docs.length) {
                    html += '<p class="text-muted small">Sin facturas asociadas (Pago a cuenta o cuenta contable).</p>';
                } else {
                    docs.forEach(function (doc) {
                        html += '<div class="rel-card rel-doc">'
                            + '<div class="d-flex justify-content-between"><strong>' + escHtml(doc.label) + ' #' + escHtml(doc.docNum) + '</strong>'
                            + '<span class="badge badge-success">Aplicado: ' + fmtMoney(doc.sumApplied, doc.currency) + '</span></div>'
                            + '<div class="small text-muted">Fecha: ' + escHtml(doc.docDate || '-') + ' | Total Doc: ' + fmtMoney(doc.docTotal, doc.currency) + '</div>'
                            + (doc.folioFiscal ? '<div class="small text-monospace text-muted">UUID: ' + escHtml(doc.folioFiscal) + '</div>' : '')
                            + '</div>';
                    });
                }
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