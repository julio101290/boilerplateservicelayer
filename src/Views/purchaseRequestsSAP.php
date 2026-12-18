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
        color: #fff !important;
    }
    .btn-corp-red {
        background-color: var(--corp-red) !important;
        border-color: var(--corp-red-dark) !important;
        color: #fff !important;
    }
    .btn-corp-red:hover {
        background-color: var(--corp-red-dark) !important;
        color: #fff !important;
    }
    .card-corp-red.card-outline {
        border-top: 3px solid var(--corp-red) !important;
    }

    /* Lienzo interactivo del Mapa de Relaciones */
    #relMapViewport {
        position: relative;
        width: 100%;
        height: 520px;
        overflow: auto;
        background-color: #f4f6f9;
        background-image: radial-gradient(#d2d6de 1px, transparent 1px);
        background-size: 18px 18px;
        border: 1px solid #dee2e6;
        border-radius: 6px;
    }
    #relMapCanvas {
        position: relative;
        min-width: 1200px;
        min-height: 490px;
    }
    #relMapSvg {
        position: absolute;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        pointer-events: none;
        z-index: 1;
    }
    .rel-node {
        position: absolute;
        width: 225px;
        background: #ffffff;
        border-radius: 6px;
        box-shadow: 0 3px 10px rgba(0, 0, 0, 0.12);
        border-top: 4px solid #6c757d;
        z-index: 2;
        cursor: grab;
        user-select: none;
        transition: box-shadow 0.15s ease;
    }
    .rel-node:active {
        cursor: grabbing;
        box-shadow: 0 6px 18px rgba(0, 0, 0, 0.22);
        z-index: 10;
    }
    .rel-node.rel-current {
        box-shadow: 0 0 0 2px #6f42c1, 0 5px 15px rgba(111, 66, 193, 0.28);
    }
    .rel-node-header {
        padding: 5px 8px;
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
        color: #fff;
        border-radius: 2px 2px 0 0;
        display: flex;
        justify-content: space-between;
        align-items: center;
    }
    .rel-node-body {
        padding: 7px 9px;
        font-size: 12px;
        line-height: 1.35;
    }
    .btn-preset-date.active {
        background-color: var(--corp-red) !important;
        border-color: var(--corp-red-dark) !important;
        color: #fff !important;
    }
</style>

<input type="hidden" class="txt_csrfname" name="<?= csrf_token() ?>" value="<?= csrf_hash() ?>">

<div class="row">
    <div class="col-12">
        <div class="card card-corp-red card-outline">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-center">
                <h3 class="card-title font-weight-bold mb-1 mb-md-0" style="color: var(--corp-red);">
                    <i class="fas fa-clipboard-list mr-1"></i>
                    <?= esc($title ?? 'Requisiciones / Solicitudes de Compra SAP') ?>
                </h3>
                <div class="card-tools ml-auto">
                    <?php if (!empty($canCreate)): ?>
                        <a href="<?= base_url('admin/purchaseRequestsSAP/newRequest') ?>" class="btn btn-corp-red btn-sm">
                            <i class="fas fa-plus-circle mr-1"></i> Nueva Requisición de Compra
                        </a>
                    <?php endif; ?>
                </div>
            </div>

            <div class="card-body">
                <?php if (session()->getFlashdata('error')): ?>
                    <div class="alert alert-danger alert-dismissible fade show py-2" role="alert">
                        <i class="fas fa-exclamation-triangle mr-1"></i> <?= esc(session()->getFlashdata('error')) ?>
                        <button type="button" class="close py-1" data-dismiss="alert"><span>&times;</span></button>
                    </div>
                <?php endif; ?>

                <!-- Pestañas: SAP en vivo (OPRQ / Histórico) vs Borradores Web -->
                <ul class="nav nav-tabs mb-3" id="prTabs" role="tablist">
                    <li class="nav-item">
                        <a class="nav-link active font-weight-bold" id="tab-sap-link" data-toggle="tab" href="#tabSapRequests" role="tab">
                            <i class="fas fa-database mr-1 text-danger"></i> Requisiciones en SAP (OPRQ / Histórico)
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link font-weight-bold" id="tab-web-link" data-toggle="tab" href="#tabWebRequests" role="tab">
                            <i class="fas fa-edit mr-1 text-primary"></i> Borradores / Captura Web
                        </a>
                    </li>
                </ul>

                <div class="tab-content">
                    <!-- =========================================================
                         TAB 1: REQUISICIONES EN VIVO EN SAP (OPRQ + HISTÓRICO)
                         ========================================================= -->
                    <div class="tab-pane fade show active" id="tabSapRequests" role="tabpanel">
                        <div class="d-flex flex-wrap justify-content-between align-items-center mb-2">
                            <div class="btn-group btn-group-xs mb-1 mb-md-0" role="group" aria-label="Rangos rápidos">
                                <button type="button" class="btn btn-outline-secondary btn-preset-date active" data-preset="month">
                                    <i class="far fa-calendar-alt mr-1"></i> Mes actual
                                </button>
                                <button type="button" class="btn btn-outline-secondary btn-preset-date" data-preset="90d">
                                    Últimos 90 días
                                </button>
                                <button type="button" class="btn btn-outline-secondary btn-preset-date" data-preset="year">
                                    Este año
                                </button>
                                <button type="button" class="btn btn-outline-secondary btn-preset-date" data-preset="all">
                                    <i class="fas fa-history mr-1"></i> Histórico completo
                                </button>
                            </div>
                            <small class="text-muted">
                                <span class="badge badge-info mr-1"><i class="fas fa-globe mr-1"></i>Web</span> Creada desde este sistema
                                &nbsp;|&nbsp;
                                <span class="badge badge-secondary mr-1"><i class="fas fa-desktop mr-1"></i>SAP Nativo</span> Creada directo en SAP
                            </small>
                        </div>

                        <div class="row mb-3">
                            <div class="col-md-2 col-sm-6 mb-2">
                                <label class="mb-1 small font-weight-bold">Empresa</label>
                                <select id="sapFilterEmpresa" class="form-control form-control-sm">
                                    <?php foreach ($empresas as $emp): ?>
                                        <option value="<?= (int) $emp['id'] ?>" <?= ((int) $emp['id'] === (int) ($idEmpresaDefault ?? 1)) ? 'selected' : '' ?>>
                                            <?= esc($emp['nombre'] ?? $emp['razonSocial'] ?? ('Empresa #' . $emp['id'])) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-2 col-sm-6 mb-2">
                                <label class="mb-1 small font-weight-bold">Sucursal SAP</label>
                                <select id="sapFilterBpl" class="form-control form-control-sm">
                                    <option value="0">Todas las permitidas</option>
                                    <?php foreach ($sucursalesSAP ?? [] as $suc): ?>
                                        <option value="<?= (int) $suc['bplIdSAP'] ?>"><?= esc($suc['text']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-2 col-sm-6 mb-2">
                                <label class="mb-1 small font-weight-bold">Desde (opcional)</label>
                                <input type="date" id="sapFilterFechaIni" class="form-control form-control-sm" value="<?= date('Y-m-01') ?>">
                            </div>
                            <div class="col-md-2 col-sm-6 mb-2">
                                <label class="mb-1 small font-weight-bold">Hasta (opcional)</label>
                                <input type="date" id="sapFilterFechaFin" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>">
                            </div>
                            <div class="col-md-1 col-sm-4 mb-2">
                                <label class="mb-1 small font-weight-bold">Origen</label>
                                <select id="sapFilterOrigin" class="form-control form-control-sm">
                                    <option value="ALL">Todos</option>
                                    <option value="WEB">Web</option>
                                    <option value="SAP">SAP</option>
                                </select>
                            </div>
                            <div class="col-md-1 col-sm-4 mb-2">
                                <label class="mb-1 small font-weight-bold">Clase</label>
                                <select id="sapFilterDocType" class="form-control form-control-sm">
                                    <option value="ALL">Todas</option>
                                    <option value="I">Artículo</option>
                                    <option value="S">Servicio</option>
                                </select>
                            </div>
                            <div class="col-md-1 col-sm-4 mb-2">
                                <label class="mb-1 small font-weight-bold">Autoriz.</label>
                                <select id="sapFilterAuth" class="form-control form-control-sm">
                                    <option value="ALL">Todas</option>
                                    <option value="Y">Sí (Y)</option>
                                    <option value="U">Sin def. (U)</option>
                                    <option value="N">No (N)</option>
                                </select>
                            </div>
                            <div class="col-md-1 col-sm-12 mb-2">
                                <label class="mb-1 small font-weight-bold">Estatus</label>
                                <div class="input-group input-group-sm">
                                    <select id="sapFilterStatus" class="form-control form-control-sm px-1">
                                        <option value="ALL">Todos</option>
                                        <option value="O">Abier.</option>
                                        <option value="C">Cerra.</option>
                                        <option value="CAN">Canc.</option>
                                    </select>
                                    <div class="input-group-append">
                                        <button type="button" id="btnFilterSapRequests" class="btn btn-corp-red" title="Buscar en SAP">
                                            <i class="fas fa-search"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="table-responsive">
                            <table id="tableSapPurchaseRequests" class="table table-bordered table-striped table-hover table-sm text-nowrap w-100">
                                <thead class="bg-navy text-white text-center">
                                    <tr>
                                        <th>DocEntry</th>
                                        <th>Folio SAP</th>
                                        <th>Origen / Clase</th>
                                        <th>Sucursal</th>
                                        <th>Almacén</th>
                                        <th>Solicitante / Depto</th>
                                        <th>Fecha</th>
                                        <th>Fecha Nec.</th>
                                        <th>Autorizador / Prop.</th>
                                        <th class="text-right">Total Info</th>
                                        <th>Autorización</th>
                                        <th>Estatus / Flujo</th>
                                        <th style="width: 215px;">Acciones</th>
                                    </tr>
                                </thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>

                    <!-- =========================================================
                         TAB 2: BORRADORES / REQUISICIONES CREADAS DESDE WEB (MARIADB)
                         ========================================================= -->
                    <div class="tab-pane fade" id="tabWebRequests" role="tabpanel">
                        <div class="row mb-3">
                            <div class="col-md-3 col-sm-6 mb-2">
                                <label class="mb-1 small font-weight-bold">Fecha Inicial</label>
                                <input type="date" id="webFilterFechaIni" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-3 col-sm-6 mb-2">
                                <label class="mb-1 small font-weight-bold">Fecha Final</label>
                                <input type="date" id="webFilterFechaFin" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-3 col-sm-6 mb-2">
                                <label class="mb-1 small font-weight-bold">Estatus</label>
                                <select id="webFilterStatus" class="form-control form-control-sm">
                                    <option value="ALL">Todos los estatus</option>
                                    <option value="BOR">BOR - Borrador Local</option>
                                    <option value="ABI">ABI - Abierta en SAP</option>
                                    <option value="COT">COT - Con Oferta (OPQT)</option>
                                    <option value="ODC">ODC - Con Orden Compra (OPOR)</option>
                                    <option value="CER">CER - Cerrada en SAP</option>
                                    <option value="CAN">CAN - Cancelada</option>
                                </select>
                            </div>
                            <div class="col-md-3 col-sm-6 d-flex align-items-end mb-2">
                                <button type="button" id="btnFilterWebRequests" class="btn btn-navy bg-navy btn-sm btn-block">
                                    <i class="fas fa-search mr-1"></i> Filtrar Borradores Web
                                </button>
                            </div>
                        </div>

                        <div class="table-responsive">
                            <table id="tableWebPurchaseRequests" class="table table-bordered table-striped table-hover table-sm text-nowrap w-100">
                                <thead class="bg-navy text-white text-center">
                                    <tr>
                                        <th>ID</th>
                                        <th>Folio Web</th>
                                        <th>DocNum SAP</th>
                                        <th>Clase</th>
                                        <th>Solicitante</th>
                                        <th>Almacén</th>
                                        <th>Autorizador</th>
                                        <th class="text-right">Total Info</th>
                                        <th>Fecha</th>
                                        <th>Fecha Nec.</th>
                                        <th>Autoriz.</th>
                                        <th>Estatus / Flujo</th>
                                        <th>SAP</th>
                                        <th style="width: 225px;">Acciones</th>
                                    </tr>
                                </thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- =========================================================================
     MODAL 1: VER PARTIDAS DE LA REQUISICIÓN
     ========================================================================= -->
<div class="modal fade" id="modalRequestDetails" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-xl" role="document">
        <div class="modal-content">
            <div class="modal-header bg-navy text-white py-2">
                <h5 class="modal-title">
                    <i class="fas fa-boxes mr-1"></i> Partidas de Requisición: <span id="lblModalReqFolio" class="font-weight-bold"></span>
                </h5>
                <button type="button" class="close text-white" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <div class="modal-body">
                <div class="table-responsive">
                    <table id="tableModalRequestDetails" class="table table-sm table-bordered table-striped w-100">
                        <thead class="bg-light text-center">
                            <tr>
                                <th>#</th>
                                <th>Artículo / Cuenta</th>
                                <th>Descripción</th>
                                <th>Proveedor Sug.</th>
                                <th>Almacén</th>
                                <th>UoM</th>
                                <th class="text-right">Cant.</th>
                                <th class="text-right">Abierta</th>
                                <th class="text-right">Precio Info</th>
                                <th>Impuesto</th>
                                <th>Proy / Dimensiones</th>
                                <th class="text-right">Importe</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<!-- =========================================================================
     MODAL 2: BITÁCORA WEB E HISTORIAL NATIVO SAP (ADOC)
     ========================================================================= -->
<div class="modal fade" id="modalRequestLogs" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-xl" role="document">
        <div class="modal-content">
            <div class="modal-header bg-dark text-white py-2">
                <h5 class="modal-title">
                    <i class="fas fa-history mr-1"></i> Bitácora e Historial: <span id="lblLogReqFolio" class="font-weight-bold"></span>
                </h5>
                <button type="button" class="close text-white" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <div class="modal-body">
                <ul class="nav nav-tabs mb-3" role="tablist">
                    <li class="nav-item">
                        <a class="nav-link active" data-toggle="tab" href="#tabLogLocal" role="tab">
                            <i class="fas fa-database mr-1"></i> Bitácora Web
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" data-toggle="tab" href="#tabLogSAP" role="tab">
                            <i class="fas fa-server mr-1"></i> Historial Nativo SAP (ADOC)
                        </a>
                    </li>
                </ul>

                <div class="tab-content">
                    <div class="tab-pane fade show active" id="tabLogLocal" role="tabpanel">
                        <div class="table-responsive" style="max-height: 400px; overflow-y: auto;">
                            <table id="tableLogLocal" class="table table-sm table-bordered table-striped w-100">
                                <thead class="bg-light text-center">
                                    <tr>
                                        <th>Fecha</th>
                                        <th>Acción</th>
                                        <th>Usuario</th>
                                        <th>Descripción</th>
                                        <th>Detalle</th>
                                    </tr>
                                </thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>

                    <div class="tab-pane fade" id="tabLogSAP" role="tabpanel">
                        <div class="table-responsive" style="max-height: 400px; overflow-y: auto;">
                            <table id="tableLogSAP" class="table table-sm table-bordered table-striped w-100">
                                <thead class="bg-light text-center">
                                    <tr>
                                        <th>Instancia</th>
                                        <th>Fecha / Hora</th>
                                        <th>Usuario SAP</th>
                                        <th>Estatus / Aut.</th>
                                        <th class="text-right">Total</th>
                                        <th>Comentarios</th>
                                    </tr>
                                </thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<!-- =========================================================================
     MODAL 3: MAPA DE RELACIONES INTERACTIVO DE COMPRAS SAP
     ========================================================================= -->
<div class="modal fade" id="modalRelationshipMap" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-xl" role="document" style="max-width: 92%;">
        <div class="modal-content">
            <div class="modal-header bg-navy text-white py-2">
                <h5 class="modal-title">
                    <i class="fas fa-project-diagram mr-1"></i> Mapa de Relaciones Compras SAP: <span id="lblRelMapFolio" class="font-weight-bold"></span>
                </h5>
                <button type="button" class="close text-white" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <div class="modal-body p-2">
                <div class="d-flex flex-wrap justify-content-between align-items-center mb-2 px-1">
                    <small class="text-muted">
                        <i class="fas fa-hand-paper mr-1"></i> Arrastra libremente cualquier tarjeta para acomodar el flujo visual (OPRQ &rarr; OPQT &rarr; OPOR &rarr; OPDN &rarr; OPCH &rarr; OVPM).
                    </small>
                    <button type="button" id="btnResetRelMap" class="btn btn-outline-secondary btn-xs">
                        <i class="fas fa-sync-alt mr-1"></i> Reacomodar Mapa
                    </button>
                </div>

                <div id="relMapViewport">
                    <div id="relMapCanvas">
                        <svg id="relMapSvg"></svg>
                        <div id="relMapNodes"></div>
                    </div>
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
    var canSendToSAP = <?= !empty($canSendToSAP) ? 'true' : 'false' ?>;
    var canAuthorizePR = <?= !empty($canAuthorize) ? 'true' : 'false' ?>;

    var tableSapRequests = null;
    var tableWebRequests = null;
    var webTableInitialized = false;
    var relMapState = {nodes: [], edges: [], positions: {}};

    function csrfData(extra) {
        var data = extra || {};
        data[$('.txt_csrfname').attr('name')] = $('.txt_csrfname').val();
        return data;
    }

    function updateCsrf(res) {
        if (res && res.token) {
            $('.txt_csrfname').val(res.token);
        }
    }

    function escHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function fmtMoney(val) {
        return '$' + parseFloat(val || 0).toLocaleString('es-MX', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    }

    function fmtIsoDate(d) {
        var yyyy = d.getFullYear();
        var mm = String(d.getMonth() + 1).padStart(2, '0');
        var dd = String(d.getDate()).padStart(2, '0');
        return `${yyyy}-${mm}-${dd}`;
    }

    function renderAuthBadge(uAuth, comment) {
        var st = String(uAuth || 'U').toUpperCase();
        var titleAttr = comment ? ` title="${escHtml(comment)}"` : '';
        if (st === 'Y') {
            return `<span class="badge badge-success"${titleAttr}><i class="fas fa-check-circle mr-1"></i>Autorizada</span>`;
        }
        if (st === 'N') {
            return `<span class="badge badge-danger"${titleAttr}><i class="fas fa-times-circle mr-1"></i>Rechazada</span>`;
        }
        return `<span class="badge badge-warning"${titleAttr}><i class="fas fa-hourglass-half mr-1"></i>Sin definir</span>`;
    }

    function renderDocTypeBadge(docType) {
        if (String(docType || 'I').toUpperCase() === 'S') {
            return '<span class="badge badge-purple" style="background-color:#6f42c1; color:#fff;"><i class="fas fa-concierge-bell mr-1"></i>Servicio</span>';
        }
        return '<span class="badge badge-light border text-dark"><i class="fas fa-box mr-1"></i>Artículo</span>';
    }

    $(document).ready(function () {

        // Botones de rango rápido
        $('.btn-preset-date').on('click', function () {
            var preset = $(this).data('preset');
            var today = new Date();
            var ini = '';
            var fin = '';

            if (preset === 'month') {
                ini = fmtIsoDate(new Date(today.getFullYear(), today.getMonth(), 1));
                fin = fmtIsoDate(today);
            } else if (preset === '90d') {
                var d90 = new Date(today.getTime());
                d90.setDate(d90.getDate() - 90);
                ini = fmtIsoDate(d90);
                fin = fmtIsoDate(today);
            } else if (preset === 'year') {
                ini = fmtIsoDate(new Date(today.getFullYear(), 0, 1));
                fin = fmtIsoDate(today);
            } else if (preset === 'all') {
                ini = '';
                fin = '';
            }

            $('.btn-preset-date').removeClass('active');
            $(this).addClass('active');
            $('#sapFilterFechaIni').val(ini);
            $('#sapFilterFechaFin').val(fin);

            if (tableSapRequests) {
                tableSapRequests.ajax.reload();
            }
        });

        $('#sapFilterFechaIni, #sapFilterFechaFin').on('change', function () {
            $('.btn-preset-date').removeClass('active');
        });

        // Recargar sucursales SAP al cambiar de empresa
        $('#sapFilterEmpresa').on('change', function () {
            var idEmp = $(this).val();
            $.post("<?= base_url('admin/purchaseRequestsSAP/getUserContextAjax') ?>", csrfData({idEmpresa: idEmp}), function (res) {
                updateCsrf(res);
                var $bpl = $('#sapFilterBpl').empty().append('<option value="0">Todas las permitidas</option>');
                if (!res.error && res.sucursales) {
                    res.sucursales.forEach(function (s) {
                        $bpl.append(new Option(s.text, s.bplIdSAP));
                    });
                }
                if (tableSapRequests) {
                    tableSapRequests.ajax.reload();
                }
            }, 'json');
        });

        // =====================================================================
        // 1. DATATABLE EN VIVO: REQUISICIONES EN SAP (OPRQ + HISTÓRICO)
        // =====================================================================
        tableSapRequests = $('#tableSapPurchaseRequests').DataTable({
            processing: true,
            serverSide: true,
            responsive: false,
            pageLength: 25,
            order: [[0, 'desc']],
            ajax: {
                url: "<?= base_url('admin/purchaseRequestsSAP/getSapRequestsAjax') ?>",
                type: "POST",
                data: function (d) {
                    d[$('.txt_csrfname').attr('name')] = $('.txt_csrfname').val();
                    d.idEmpresa = $('#sapFilterEmpresa').val();
                    d.bplIdSAP = $('#sapFilterBpl').val();
                    d.fechaInicial = $('#sapFilterFechaIni').val();
                    d.fechaFinal = $('#sapFilterFechaFin').val();
                    d.origin = $('#sapFilterOrigin').val();
                    d.docType = $('#sapFilterDocType').val();
                    d.status = $('#sapFilterStatus').val();
                    d.authStatus = $('#sapFilterAuth').val();
                },
                dataSrc: function (json) {
                    updateCsrf(json);
                    if (json.error) {
                        Swal.fire('Error SAP', json.error, 'error');
                        return [];
                    }
                    return json.data || [];
                }
            },
            createdRow: function (row, data) {
                if (String(data.CANCELED || 'N').toUpperCase() === 'Y') {
                    $(row).addClass('table-danger');
                }
            },
            columns: [
                {data: 'DocEntry', className: 'text-center small text-muted'},
                {
                    data: 'DocNum',
                    className: 'text-center',
                    render: function (data, type, row) {
                        var ser = row.SeriesName ? row.SeriesName + '-' : '';
                        var html = `<span class="badge badge-dark font-weight-bold">${escHtml(ser + data)}</span>`;
                        if (parseInt(row.U_DocEntryLLS || 0, 10) > 0) {
                            html += `<br><small class="text-muted" title="Folio Ent.Taller">Taller: ${row.U_DocEntryLLS}</small>`;
                        }
                        return html;
                    }
                },
                {
                    data: 'origin',
                    orderable: false,
                    className: 'text-center',
                    render: function (val, type, row) {
                        var origBadge = String(val || '').toUpperCase() === 'WEB'
                            ? `<span class="badge badge-info" title="Creada desde el sistema Web"><i class="fas fa-globe mr-1"></i>Web${row.webCodigo ? ' #' + row.webCodigo : ''}</span>`
                            : `<span class="badge badge-secondary" title="Creada directo en SAP"><i class="fas fa-desktop mr-1"></i>SAP</span>`;
                        return origBadge + '<br>' + renderDocTypeBadge(row.DocType);
                    }
                },
                {data: 'BPLName', className: 'small'},
                {
                    data: 'WhsCode',
                    className: 'text-center small',
                    render: function (d, t, row) {
                        if (!d) return '<span class="text-muted">-</span>';
                        return `<span class="badge badge-light border font-weight-bold" title="${escHtml(row.WhsName || '')}">${escHtml(d)}</span>`;
                    }
                },
                {
                    data: 'ReqName',
                    render: function (d, t, row) {
                        var html = `<strong>${escHtml(row.ReqName || row.Requester || '-')}</strong>`;
                        if (row.DepartmentName) {
                            html += `<br><small class="text-info"><i class="fas fa-sitemap mr-1"></i>${escHtml(row.DepartmentName)}</small>`;
                        }
                        if (row.Comments) {
                            var shortCmt = row.Comments.length > 52 ? row.Comments.substring(0, 52) + '...' : row.Comments;
                            html += `<br><small class="text-muted" title="${escHtml(row.Comments)}">${escHtml(shortCmt)}</small>`;
                        }
                        return html;
                    }
                },
                {data: 'DocDate', className: 'text-center'},
                {
                    data: 'ReqDate',
                    className: 'text-center',
                    render: function (d, t, row) {
                        var html = d ? escHtml(d) : '<span class="text-muted">-</span>';
                        if (row.U_Prioridad && row.U_Prioridad !== 'Normal') {
                            var pCls = row.U_Prioridad === 'Urgente' ? 'badge-danger' : 'badge-warning';
                            html += `<br><span class="badge ${pCls}">${escHtml(row.U_Prioridad)}</span>`;
                        }
                        return html;
                    }
                },
                {
                    data: 'Autorizador',
                    className: 'small',
                    render: function (d, t, row) {
                        var html = row.Autorizador ? `<i class="fas fa-user-check text-info mr-1"></i>${escHtml(row.Autorizador)}` : '<span class="text-muted">-</span>';
                        if (row.Propietario) {
                            html += `<br><small class="text-muted"><i class="fas fa-user mr-1"></i>${escHtml(row.Propietario)}</small>`;
                        }
                        return html;
                    }
                },
                {
                    data: 'DocTotal',
                    className: 'text-right',
                    render: function (data, type, row) {
                        var cur = row.DocCur || 'MXP';
                        var html = `<strong>${fmtMoney(data)}</strong> <small class="text-muted">${escHtml(cur)}</small>`;
                        if (String(cur).toUpperCase() !== 'MXP' && parseFloat(row.DocTotalMXP || 0) > 0) {
                            html += `<br><small class="text-info">${fmtMoney(row.DocTotalMXP)} MXP</small>`;
                        }
                        return html;
                    }
                },
                {
                    data: 'U_Authorized',
                    className: 'text-center',
                    render: function (val, type, row) {
                        return renderAuthBadge(val, row.U_AuthrzdCmmnt);
                    }
                },
                {
                    data: 'DocStatus',
                    className: 'text-center',
                    render: function (st, type, row) {
                        var html = '';
                        if (String(row.CANCELED || 'N').toUpperCase() === 'Y') {
                            html = '<span class="badge badge-danger"><i class="fas fa-ban mr-1"></i>Cancelada</span>';
                        } else if (row.orderNums) {
                            html = '<span class="badge badge-success"><i class="fas fa-shopping-cart mr-1"></i>Con Pedido</span>';
                        } else if (row.quoteNums) {
                            html = '<span class="badge badge-primary"><i class="fas fa-file-alt mr-1"></i>Con Oferta</span>';
                        } else if (String(st).toUpperCase() === 'C') {
                            html = '<span class="badge badge-secondary"><i class="fas fa-lock mr-1"></i>Cerrada</span>';
                        } else {
                            html = '<span class="badge badge-info"><i class="fas fa-folder-open mr-1"></i>Abierta</span>';
                        }

                        if (row.quoteNums) {
                            html += `<br><small class="text-primary">Of: ${escHtml(row.quoteNums)}</small>`;
                        }
                        if (row.orderNums) {
                            html += `<br><small class="text-success">OC: ${escHtml(row.orderNums)}</small>`;
                        }
                        return html;
                    }
                },
                {
                    data: null,
                    orderable: false,
                    className: 'text-center',
                    render: function (d, t, row) {
                        var idEmp = row.idEmpresa;
                        var docEntry = row.DocEntry;
                        var webRequestId = parseInt(row.webRequestId || 0, 10);
                        var folio = (row.SeriesName ? row.SeriesName + '-' : '') + row.DocNum;
                        var isCanceled = String(row.CANCELED || 'N').toUpperCase() === 'Y';
                        var isOpen = String(row.DocStatus || 'O').toUpperCase() === 'O' && !isCanceled;
                        var authVal = String(row.U_Authorized || 'U').toUpperCase();

                        var btns = `<div class="btn-group">`;

                        btns += `<button type="button" class="btn btn-info btn-xs btnViewSapDetails" data-empresa="${idEmp}" data-docentry="${docEntry}" data-folio="${escHtml(folio)}" title="Ver Partidas">
                                    <i class="fas fa-eye"></i>
                                 </button>`;

                        if (row.origin === 'WEB' && row.webUuid) {
                            btns += `<a href="<?= base_url('admin/purchaseRequestsSAP/edit') ?>/${escHtml(row.webUuid)}" class="btn btn-outline-info btn-xs" title="Consultar registro Web #${row.webCodigo}">
                                        <i class="fas fa-file-alt"></i>
                                     </a>`;
                        }

                        btns += `<a href="<?= base_url('admin/purchaseRequestsSAP/printSapRequest') ?>/${idEmp}/${docEntry}" target="_blank" class="btn btn-danger btn-xs" title="Imprimir Requisición PDF">
                                    <i class="fas fa-file-pdf"></i>
                                 </a>`;

                        if (canAuthorizePR && isOpen) {
                            var authBtnClass = authVal === 'Y' ? 'btn-outline-success' : 'btn-success';
                            btns += `<button type="button" class="btn ${authBtnClass} btn-xs btnAuthorizePR" data-idrequest="${webRequestId}" data-empresa="${idEmp}" data-docentry="${docEntry}" data-folio="${escHtml(folio)}" data-auth="${authVal}" title="Autorizar / Cambiar Estatus U_Authorized">
                                        <i class="fas fa-user-check"></i>
                                     </button>`;
                        }

                        btns += `<button type="button" class="btn btn-dark btn-xs btnOpenRelMap" data-idrequest="${webRequestId}" data-empresa="${idEmp}" data-docentry="${docEntry}" data-folio="${escHtml(folio)}" title="Mapa de Relaciones">
                                    <i class="fas fa-project-diagram"></i>
                                 </button>`;

                        btns += `<button type="button" class="btn btn-secondary btn-xs btnOpenReqLogs" data-idrequest="${webRequestId}" data-empresa="${idEmp}" data-docentry="${docEntry}" data-folio="${escHtml(folio)}" title="Bitácora e Historial ADOC">
                                    <i class="fas fa-history"></i>
                                 </button>`;

                        btns += `</div>`;
                        return btns;
                    }
                }
            ]
        });

        $('#btnFilterSapRequests').on('click', function () {
            tableSapRequests.ajax.reload();
        });

        $('#sapFilterOrigin, #sapFilterDocType, #sapFilterAuth, #sapFilterStatus, #sapFilterBpl').on('change', function () {
            tableSapRequests.ajax.reload();
        });

        // =====================================================================
        // 2. DATATABLE BORRADORES / CAPTURA WEB (MARIADB) - CARGA DIFERIDA
        // =====================================================================
        $('a[data-toggle="tab"][href="#tabWebRequests"]').on('shown.bs.tab', function () {
            if (!webTableInitialized) {
                initWebRequestsTable();
                webTableInitialized = true;
            } else if (tableWebRequests) {
                tableWebRequests.columns.adjust();
                tableWebRequests.ajax.reload(null, false);
            }
        });

        function initWebRequestsTable() {
            tableWebRequests = $('#tableWebPurchaseRequests').DataTable({
                processing: true,
                serverSide: true,
                responsive: false,
                order: [[0, 'desc']],
                ajax: {
                    url: "<?= base_url('admin/purchaseRequestsSAP') ?>",
                    type: "GET",
                    data: function (d) {
                        d.fechaInicial = $('#webFilterFechaIni').val();
                        d.fechaFinal = $('#webFilterFechaFin').val();
                        d.status = $('#webFilterStatus').val();
                    }
                },
                createdRow: function (row, data) {
                    if (String(data.sapCanceled || 'N').toUpperCase() === 'Y' || String(data.status || '').toUpperCase() === 'CAN') {
                        $(row).addClass('table-danger');
                    }
                },
                columns: [
                    {data: 'id', className: 'text-center'},
                    {data: 'codigo', className: 'text-center font-weight-bold'},
                    {
                        data: 'sapDocNum',
                        className: 'text-center',
                        render: function (data, type, row) {
                            if (!data || parseInt(data) === 0) return '<span class="text-muted">-</span>';
                            var ser = row.seriesName ? row.seriesName + '-' : '';
                            return `<span class="badge badge-dark">${escHtml(ser + data)}</span>`;
                        }
                    },
                    {
                        data: 'docType',
                        className: 'text-center',
                        render: d => renderDocTypeBadge(d)
                    },
                    {
                        data: 'requesterName',
                        render: function (d, t, row) {
                            var html = `<strong>${escHtml(row.requesterName || row.requesterCode || '-')}</strong>`;
                            if (row.departmentName) {
                                html += `<br><small class="text-muted">${escHtml(row.departmentName)}</small>`;
                            }
                            return html;
                        }
                    },
                    {data: 'whsCode', className: 'text-center font-weight-bold', defaultContent: '-'},
                    {data: 'nombreAutorizador', className: 'small', defaultContent: '-'},
                    {
                        data: 'total',
                        className: 'text-right font-weight-bold',
                        render: function (d, t, row) {
                            return `${fmtMoney(d)} <small class="text-muted">${escHtml(row.moneda || 'MXP')}</small>`;
                        }
                    },
                    {data: 'fecha', className: 'text-center'},
                    {data: 'fechaNecesaria', className: 'text-center'},
                    {
                        data: 'authorizedStatus',
                        className: 'text-center',
                        render: function (val, type, row) {
                            return renderAuthBadge(val, row.authorizedComment);
                        }
                    },
                    {
                        data: 'status',
                        className: 'text-center',
                        render: function (st, type, row) {
                            var html = '';
                            if (st === 'ODC') html = '<span class="badge badge-success">Con Pedido</span>';
                            else if (st === 'COT') html = '<span class="badge badge-primary">Con Oferta</span>';
                            else if (st === 'ABI') html = '<span class="badge badge-info">Abierta SAP</span>';
                            else if (st === 'CER') html = '<span class="badge badge-secondary">Cerrada</span>';
                            else if (st === 'CAN') html = '<span class="badge badge-danger">Cancelada</span>';
                            else html = '<span class="badge badge-warning">Borrador</span>';

                            if (row.sapQuoteNum) html += `<br><small class="text-primary">Of: ${escHtml(row.sapQuoteNum)}</small>`;
                            if (row.sapOrderNum) html += `<br><small class="text-success">OC: ${escHtml(row.sapOrderNum)}</small>`;
                            return html;
                        }
                    },
                    {
                        data: 'sapSynced',
                        className: 'text-center',
                        render: function (data) {
                            return parseInt(data) === 1
                                ? '<span class="badge badge-success"><i class="fas fa-check"></i> En SAP</span>'
                                : '<span class="badge badge-secondary"><i class="fas fa-clock"></i> Local</span>';
                        }
                    },
                    {
                        data: null,
                        orderable: false,
                        className: 'text-center',
                        render: function (d, t, row) {
                            var id = row.id;
                            var uuid = row.UUID;
                            var synced = parseInt(row.sapSynced || 0) === 1;
                            var folio = row.sapDocNum ? ('SAP #' + row.sapDocNum) : ('#' + row.codigo);
                            var btns = `<div class="btn-group">`;

                            btns += `<button type="button" class="btn btn-info btn-xs btnViewWebDetails" data-id="${id}" data-folio="${escHtml(folio)}" title="Ver Partidas">
                                        <i class="fas fa-eye"></i>
                                     </button>`;

                            btns += `<button type="button" class="btn btn-dark btn-xs btnOpenRelMap" data-idrequest="${id}" data-empresa="${row.idEmpresa}" data-docentry="${row.sapDocEntry || 0}" data-folio="${escHtml(folio)}" title="Mapa de Relaciones">
                                        <i class="fas fa-project-diagram"></i>
                                     </button>`;

                            btns += `<button type="button" class="btn btn-secondary btn-xs btnOpenReqLogs" data-idrequest="${id}" data-empresa="${row.idEmpresa}" data-docentry="${row.sapDocEntry || 0}" data-folio="${escHtml(folio)}" title="Bitácora">
                                        <i class="fas fa-history"></i>
                                     </button>`;

                            if (!synced) {
                                btns += `<a href="<?= base_url('admin/purchaseRequestsSAP/edit') ?>/${uuid}" class="btn btn-warning btn-xs" title="Editar Borrador">
                                            <i class="fas fa-edit"></i>
                                         </a>`;
                                if (canSendToSAP) {
                                    btns += `<button type="button" class="btn btn-success btn-xs btnSendReqSAP" data-id="${id}" data-codigo="${row.codigo}" title="Enviar a SAP (OPRQ)">
                                                <i class="fas fa-cloud-upload-alt"></i>
                                             </button>`;
                                }
                                btns += `<button type="button" class="btn btn-danger btn-xs btnDeleteReq" data-id="${id}" data-codigo="${row.codigo}" title="Eliminar Borrador">
                                            <i class="fas fa-trash"></i>
                                         </button>`;
                            } else {
                                btns += `<a href="<?= base_url('admin/purchaseRequestsSAP/edit') ?>/${uuid}" class="btn btn-outline-secondary btn-xs" title="Consultar Requisición">
                                            <i class="fas fa-file-alt"></i>
                                         </a>`;
                                btns += `<a href="<?= base_url('admin/purchaseRequestsSAP/printRequest') ?>/${id}" target="_blank" class="btn btn-danger btn-xs" title="Imprimir Requisición PDF">
                                            <i class="fas fa-file-pdf"></i>
                                         </a>`;
                                if (canAuthorizePR && String(row.sapCanceled || 'N') !== 'Y' && String(row.sapDocStatus || 'O') === 'O') {
                                    btns += `<button type="button" class="btn btn-success btn-xs btnAuthorizePR" data-idrequest="${id}" data-empresa="${row.idEmpresa}" data-docentry="${row.sapDocEntry}" data-folio="${escHtml(folio)}" data-auth="${escHtml(row.authorizedStatus || 'U')}" title="Autorizar Requisición en SAP">
                                                <i class="fas fa-user-check"></i>
                                             </button>`;
                                }
                            }

                            btns += `</div>`;
                            return btns;
                        }
                    }
                ]
            });
        }

        $('#btnFilterWebRequests').on('click', function () {
            if (tableWebRequests) {
                tableWebRequests.ajax.reload();
            }
        });

        // =====================================================================
        // 3. VER PARTIDAS (TANTO SAP EN VIVO COMO BORRADOR WEB)
        // =====================================================================
        function abrirModalPartidas(payload, folio) {
            $('#lblModalReqFolio').text(folio);
            $('#tableModalRequestDetails tbody').html('<tr><td colspan="12" class="text-center">Cargando partidas...</td></tr>');
            $('#modalRequestDetails').modal('show');

            $.post("<?= base_url('admin/purchaseRequestsSAP/showRequestDetails') ?>", csrfData(payload), function (res) {
                updateCsrf(res);
                var tbody = $('#tableModalRequestDetails tbody').empty();
                if (res.error) {
                    tbody.append(`<tr><td colspan="12" class="text-center text-danger">${escHtml(res.message)}</td></tr>`);
                    return;
                }
                if (!res.data || !res.data.length) {
                    tbody.append('<tr><td colspan="12" class="text-center text-muted">Sin partidas.</td></tr>');
                    return;
                }
                res.data.forEach(function (it) {
                    tbody.append(`
                        <tr>
                            <td class="text-center">${it.renglon}</td>
                            <td class="text-center font-weight-bold">${escHtml(it.clave)}</td>
                            <td>${escHtml(it.descripcion)}</td>
                            <td class="text-center small">${escHtml(it.proveedor)}</td>
                            <td class="text-center">${escHtml(it.almacen)}</td>
                            <td class="text-center">${escHtml(it.unidad)}</td>
                            <td class="text-right">${it.cantidad}</td>
                            <td class="text-right">${it.abierta}</td>
                            <td class="text-right">${it.precio}</td>
                            <td class="text-center">${escHtml(it.impuesto)}</td>
                            <td class="small">${escHtml(it.dimensiones)}</td>
                            <td class="text-right font-weight-bold">${it.total}</td>
                        </tr>
                    `);
                });
            }, 'json');
        }

        $(document).on('click', '.btnViewSapDetails', function () {
            abrirModalPartidas({
                idEmpresa: $(this).data('empresa'),
                sapDocEntry: $(this).data('docentry')
            }, $(this).data('folio'));
        });

        $(document).on('click', '.btnViewWebDetails', function () {
            abrirModalPartidas({
                idRequest: $(this).data('id')
            }, $(this).data('folio'));
        });

        // =====================================================================
        // 4. AUTORIZAR / RECHAZAR REQUISICIÓN EN SAP (U_Authorized)
        // =====================================================================
        $(document).on('click', '.btnAuthorizePR', function () {
            var idRequest = parseInt($(this).data('idrequest') || 0, 10);
            var idEmpresa = parseInt($(this).data('empresa') || 0, 10);
            var sapDocEntry = parseInt($(this).data('docentry') || 0, 10);
            var folio = $(this).data('folio');
            var currentAuth = String($(this).data('auth') || 'U').toUpperCase();

            Swal.fire({
                title: `Autorización Requisición ${folio}`,
                html: `
                    <div class="text-left">
                        <div class="form-group mb-2">
                            <label class="small font-weight-bold">Estatus U_Authorized en SAP</label>
                            <select id="swalAuthDecision" class="form-control form-control-sm">
                                <option value="Y" ${currentAuth === 'Y' ? 'selected' : ''}>Y - Autorizada (Habilita firma, quita marca de agua y permite copiar a OC)</option>
                                <option value="N" ${currentAuth === 'N' ? 'selected' : ''}>N - No autorizada / Rechazada</option>
                                <option value="U" ${currentAuth === 'U' ? 'selected' : ''}>U - Sin definir</option>
                            </select>
                        </div>
                        <div class="form-group mb-0">
                            <label class="small font-weight-bold">Comentario de autorización (U_AuthrzdCmmnt)</label>
                            <input type="text" id="swalAuthComment" class="form-control form-control-sm" maxlength="100" placeholder="Opcional...">
                        </div>
                    </div>
                `,
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#28a745',
                confirmButtonText: 'Guardar en SAP',
                cancelButtonText: 'Cancelar',
                preConfirm: function () {
                    return {
                        decision: document.getElementById('swalAuthDecision').value,
                        comment: document.getElementById('swalAuthComment').value
                    };
                }
            }).then(function (r) {
                if (!r.isConfirmed && !r.value) return;
                Swal.fire({title: 'Actualizando en SAP...', allowOutsideClick: false, didOpen: () => Swal.showLoading()});

                $.post("<?= base_url('admin/purchaseRequestsSAP/authorizeRequest') ?>", csrfData({
                    idRequest: idRequest,
                    idEmpresa: idEmpresa,
                    sapDocEntry: sapDocEntry,
                    decision: r.value.decision,
                    comment: r.value.comment
                }), function (res) {
                    updateCsrf(res);
                    if (!res.error) {
                        Swal.fire('¡Actualizada!', res.message, 'success');
                        if (tableSapRequests) tableSapRequests.ajax.reload(null, false);
                        if (tableWebRequests) tableWebRequests.ajax.reload(null, false);
                    } else {
                        Swal.fire('Error SAP', res.message, 'error');
                    }
                }, 'json').fail(function (xhr) {
                    Swal.fire('Error', xhr.responseText || 'Error de comunicación con el servidor.', 'error');
                });
            });
        });

        // =====================================================================
        // 5. ENVIAR BORRADOR WEB A SAP Y ELIMINAR BORRADOR
        // =====================================================================
        $(document).on('click', '.btnSendReqSAP', function () {
            var id = $(this).data('id');
            var codigo = $(this).data('codigo');

            Swal.fire({
                title: `¿Enviar Requisición #${codigo} a SAP?`,
                text: 'Se creará la Solicitud de Compra (OPRQ) en SAP Business One vía Service Layer.',
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: 'Sí, enviar a SAP',
                cancelButtonText: 'Cancelar'
            }).then(function (r) {
                if (!r.isConfirmed && !r.value) return;
                Swal.fire({title: 'Enviando a SAP...', allowOutsideClick: false, didOpen: () => Swal.showLoading()});

                $.post("<?= base_url('admin/purchaseRequestsSAP/sendToSAP') ?>", csrfData({idRequest: id}), function (res) {
                    updateCsrf(res);
                    if (!res.error) {
                        Swal.fire('¡Sincronizada!', res.message, 'success');
                        if (tableWebRequests) tableWebRequests.ajax.reload(null, false);
                        if (tableSapRequests) tableSapRequests.ajax.reload(null, false);
                    } else {
                        Swal.fire('Error SAP', res.message, 'error');
                    }
                }, 'json').fail(function (xhr) {
                    Swal.fire('Error', xhr.responseText || 'Error de comunicación.', 'error');
                });
            });
        });

        $(document).on('click', '.btnDeleteReq', function () {
            var id = $(this).data('id');
            var codigo = $(this).data('codigo');

            Swal.fire({
                title: `¿Eliminar borrador Requisición #${codigo}?`,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#d33',
                confirmButtonText: 'Sí, eliminar'
            }).then(function (r) {
                if (!r.isConfirmed && !r.value) return;
                $.ajax({
                    url: "<?= base_url('admin/purchaseRequestsSAP/delete') ?>/" + id,
                    method: "DELETE",
                    headers: {'X-CSRF-TOKEN': $('.txt_csrfname').val()},
                    success: function () {
                        if (typeof Toast !== 'undefined') {
                            Toast.fire({icon: 'success', title: 'Borrador eliminado.'});
                        } else {
                            Swal.fire('Eliminado', 'Borrador eliminado.', 'success');
                        }
                        if (tableWebRequests) tableWebRequests.ajax.reload(null, false);
                    },
                    error: function (jqXHR) {
                        Swal.fire('Error', jqXHR.responseJSON?.messages?.error || 'No se pudo eliminar.', 'error');
                    }
                });
            });
        });

        // =====================================================================
        // 6. BITÁCORA (MARIADB + HISTORIAL NATIVO ADOC SAP)
        // =====================================================================
        $(document).on('click', '.btnOpenReqLogs', function () {
            var idRequest = $(this).data('idrequest') || 0;
            var idEmpresa = $(this).data('empresa') || 0;
            var sapDocEntry = $(this).data('docentry') || 0;
            var folio = $(this).data('folio');

            $('#lblLogReqFolio').text(folio);
            $('#tableLogLocal tbody').html('<tr><td colspan="5" class="text-center">Cargando...</td></tr>');
            $('#tableLogSAP tbody').html('<tr><td colspan="6" class="text-center">Cargando...</td></tr>');
            $('#modalRequestLogs').modal('show');

            $.post("<?= base_url('admin/purchaseRequestsSAP/getRequestLogsAjax') ?>", csrfData({
                idRequest: idRequest,
                idEmpresa: idEmpresa,
                sapDocEntry: sapDocEntry
            }), function (res) {
                updateCsrf(res);
                var tbLoc = $('#tableLogLocal tbody').empty();
                var tbSap = $('#tableLogSAP tbody').empty();

                if (!res.localLogs || !res.localLogs.length) {
                    tbLoc.append('<tr><td colspan="5" class="text-center text-muted">Sin eventos registrados en web.</td></tr>');
                } else {
                    res.localLogs.forEach(function (l) {
                        var diffHtml = '<span class="text-muted">-</span>';
                        if (l.changes && Object.keys(l.changes).length) {
                            diffHtml = '<ul class="mb-0 pl-3 small">';
                            Object.keys(l.changes).forEach(function (k) {
                                var v = l.changes[k];
                                diffHtml += `<li><strong>${escHtml(k)}:</strong> ${escHtml(typeof v === 'object' ? JSON.stringify(v) : v)}</li>`;
                            });
                            diffHtml += '</ul>';
                        }
                        var actBadge = l.action === 'AUTHORIZE' ? 'badge-success' : (l.action === 'REJECT_AUTH' ? 'badge-danger' : 'badge-info');
                        tbLoc.append(`
                            <tr>
                                <td class="text-nowrap small">${escHtml(l.created_at)}</td>
                                <td class="text-center"><span class="badge ${actBadge}">${escHtml(l.action)}</span></td>
                                <td>${escHtml(l.username)}</td>
                                <td>${escHtml(l.description)}</td>
                                <td>${diffHtml}</td>
                            </tr>
                        `);
                    });
                }

                if (!res.sapHistory || !res.sapHistory.length) {
                    tbSap.append('<tr><td colspan="6" class="text-center text-muted">Sin modificaciones registradas en ADOC de SAP.</td></tr>');
                } else {
                    res.sapHistory.forEach(function (h) {
                        tbSap.append(`
                            <tr>
                                <td class="text-center font-weight-bold">${h.instancia}</td>
                                <td class="text-center">${escHtml(h.fecha)}</td>
                                <td>${escHtml(h.usuario)}</td>
                                <td class="text-center">${escHtml(h.estatus)}</td>
                                <td class="text-right">${fmtMoney(h.total)} <small class="text-muted">${escHtml(h.moneda || 'MXP')}</small></td>
                                <td>${escHtml(h.comentarios)}</td>
                            </tr>
                        `);
                    });
                }
            }, 'json');
        });

        // =====================================================================
        // 7. MAPA DE RELACIONES INTERACTIVO DE COMPRAS SAP
        // =====================================================================
        $(document).on('click', '.btnOpenRelMap', function () {
            var idRequest = $(this).data('idrequest') || 0;
            var idEmpresa = $(this).data('empresa') || 0;
            var sapDocEntry = $(this).data('docentry') || 0;
            var folio = $(this).data('folio');

            $('#lblRelMapFolio').text(folio);
            $('#relMapNodes').html('<div class="p-4 text-center text-muted"><i class="fas fa-spinner fa-spin mr-1"></i> Construyendo mapa de relaciones...</div>');
            $('#relMapSvg').empty();
            $('#modalRelationshipMap').modal('show');

            $.post("<?= base_url('admin/purchaseRequestsSAP/getRelationshipMapAjax') ?>", csrfData({
                idRequest: idRequest,
                idEmpresa: idEmpresa,
                sapDocEntry: sapDocEntry
            }), function (res) {
                updateCsrf(res);
                if (res.error) {
                    $('#relMapNodes').html(`<div class="p-4 text-danger">${escHtml(res.message)}</div>`);
                    return;
                }
                relMapState.nodes = res.nodes || [];
                relMapState.edges = res.edges || [];
                layoutAndRenderRelMap();
            }, 'json');
        });

        $('#btnResetRelMap').on('click', function () {
            layoutAndRenderRelMap();
        });

        function getRelColumnIndex(objType) {
            var map = {
                1470000113: 0, // OPRQ Requisición
                540000006: 1,  // OPQT Oferta Compra
                22: 2,         // OPOR Orden de Compra
                20: 3,         // OPDN Entrada Mercancías
                21: 4,         // ORPD Devolución
                18: 4,         // OPCH Factura Proveedor
                19: 5,         // ORPC Nota Crédito
                46: 5          // OVPM Pago Efectuado
            };
            return (objType in map) ? map[objType] : 0;
        }

        function layoutAndRenderRelMap() {
            $(document).off('.relmap');
            var $container = $('#relMapNodes').empty();
            relMapState.positions = {};

            if (!relMapState.nodes.length) {
                $container.html('<div class="p-4 text-center text-muted">No se encontraron documentos relacionados.</div>');
                $('#relMapSvg').empty();
                return;
            }

            var columns = {};
            relMapState.nodes.forEach(function (n) {
                var col = getRelColumnIndex(parseInt(n.objType, 10));
                if (!columns[col]) columns[col] = [];
                columns[col].push(n);
            });

            var colKeys = Object.keys(columns).map(Number).sort((a, b) => a - b);
            var colGap = 270;
            var rowGap = 150;
            var maxX = 1200;
            var maxY = 490;

            colKeys.forEach(function (colKey, visualColIdx) {
                columns[colKey].forEach(function (node, rowIdx) {
                    var x = 25 + visualColIdx * colGap;
                    var y = 25 + rowIdx * rowGap;
                    relMapState.positions[node.id] = {x: x, y: y};
                    if (x + 270 > maxX) maxX = x + 270;
                    if (y + 170 > maxY) maxY = y + 170;

                    var cur = node.moneda || 'MXP';
                    var totalRow = '';
                    if (parseFloat(node.total || 0) > 0) {
                        totalRow = `<div class="font-weight-bold text-dark">${fmtMoney(node.total)} <small class="text-muted">${escHtml(cur)}</small></div>`;
                        if (String(cur).toUpperCase() !== 'MXP' && parseFloat(node.totalMXP || 0) > 0) {
                            totalRow += `<div class="small text-info">${fmtMoney(node.totalMXP)} MXP (TC: ${parseFloat(node.tipoCambio || 1).toFixed(4)})</div>`;
                        }
                    }

                    var $el = $(`
                        <div class="rel-node ${node.current ? 'rel-current' : ''}" data-node-id="${escHtml(node.id)}"
                             style="left:${x}px; top:${y}px; border-top-color:${escHtml(node.color || '#6c757d')};">
                            <div class="rel-node-header" style="background:${escHtml(node.color || '#6c757d')};">
                                <span>${escHtml(node.group)}</span>
                                <span class="badge badge-light text-dark">${escHtml(node.status || '')}</span>
                            </div>
                            <div class="rel-node-body">
                                <div class="font-weight-bold">Folio: ${escHtml(node.docNum)}</div>
                                <div class="text-muted small">DocEntry: ${escHtml(node.docEntry)}${node.fecha ? ' | ' + escHtml(node.fecha) : ''}</div>
                                ${totalRow}
                            </div>
                        </div>
                    `);

                    enableNodeDrag($el, node.id);
                    $container.append($el);
                });
            });

            $('#relMapCanvas').css({width: maxX + 'px', height: maxY + 'px'});
            drawRelMapEdges();
        }

        function enableNodeDrag($el, nodeId) {
            var dragging = false, startX = 0, startY = 0, origX = 0, origY = 0;

            $el.on('mousedown', function (e) {
                dragging = true;
                startX = e.clientX;
                startY = e.clientY;
                origX = parseFloat($el.css('left')) || 0;
                origY = parseFloat($el.css('top')) || 0;
                e.preventDefault();
            });

            $(document).on('mousemove.relmap', function (e) {
                if (!dragging) return;
                var nx = Math.max(8, origX + (e.clientX - startX));
                var ny = Math.max(8, origY + (e.clientY - startY));
                $el.css({left: nx + 'px', top: ny + 'px'});
                relMapState.positions[nodeId] = {x: nx, y: ny};
                drawRelMapEdges();
            });

            $(document).on('mouseup.relmap', function () {
                dragging = false;
            });
        }

        function drawRelMapEdges() {
            var svg = document.getElementById('relMapSvg');
            if (!svg) return;
            var w = $('#relMapCanvas').width();
            var h = $('#relMapCanvas').height();
            svg.setAttribute('width', w);
            svg.setAttribute('height', h);

            var html = `
                <defs>
                    <marker id="relArrow" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="7" markerHeight="7" orient="auto-start-reverse">
                        <path d="M 0 0 L 10 5 L 0 10 z" fill="#495057"></path>
                    </marker>
                </defs>
            `;

            relMapState.edges.forEach(function (edge) {
                var $from = $(`.rel-node[data-node-id="${edge.from}"]`);
                var $to = $(`.rel-node[data-node-id="${edge.to}"]`);
                if (!$from.length || !$to.length) return;

                var x1 = (parseFloat($from.css('left')) || 0) + $from.outerWidth();
                var y1 = (parseFloat($from.css('top')) || 0) + ($from.outerHeight() / 2);
                var x2 = (parseFloat($to.css('left')) || 0);
                var y2 = (parseFloat($to.css('top')) || 0) + ($to.outerHeight() / 2);

                if (x2 < x1 - 40) {
                    x1 = (parseFloat($from.css('left')) || 0);
                    x2 = (parseFloat($to.css('left')) || 0) + $to.outerWidth();
                }

                var cx = (x1 + x2) / 2;
                html += `<path d="M ${x1} ${y1} C ${cx} ${y1}, ${cx} ${y2}, ${x2} ${y2}" stroke="#495057" stroke-width="2" fill="none" marker-end="url(#relArrow)" />`;
                if (edge.label) {
                    var lx = (x1 + x2) / 2;
                    var ly = (y1 + y2) / 2 - 6;
                    html += `<text x="${lx}" y="${ly}" text-anchor="middle" font-size="10" font-weight="bold" fill="#343a40">${escHtml(edge.label)}</text>`;
                }
            });

            svg.innerHTML = html;
        }
    });
</script>
<?= $this->endSection() ?>
