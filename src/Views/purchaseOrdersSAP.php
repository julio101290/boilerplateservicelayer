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

    /* Chips azules para Select2 de correos (estilo Facturación Clientes SAP) */
    #modalSendOrderEmail .select2-container--default .select2-selection--multiple {
        min-height: 44px;
        border: 1px solid #ced4da;
        border-radius: 0 4px 4px 0;
        padding: 3px 6px;
    }
    #modalSendOrderEmail .select2-container--default .select2-selection--multiple .select2-selection__choice {
        background-color: #007bff;
        border-color: #0069d9;
        color: #ffffff;
        font-size: 13px;
        padding: 3px 8px;
        border-radius: 4px;
    }
    #modalSendOrderEmail .select2-container--default .select2-selection--multiple .select2-selection__choice__remove {
        color: #ffffff;
        margin-left: 6px;
        float: right;
        font-weight: bold;
    }
    #modalSendOrderEmail .select2-container--default .select2-selection--multiple .select2-selection__choice__remove:hover {
        color: #ffe6e6;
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
        box-shadow: 0 0 0 2px #a82020, 0 5px 15px rgba(168, 32, 32, 0.25);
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
                    <i class="fas fa-file-signature mr-1"></i>
                    <?= esc($title ?? 'Órdenes de Compra Pedidos SAP') ?>
                </h3>
                <div class="card-tools ml-auto">
                    <?php if (!empty($canCreate)): ?>
                        <a href="<?= base_url('admin/purchaseOrdersSAP/newOrder') ?>" class="btn btn-corp-red btn-sm">
                            <i class="fas fa-plus-circle mr-1"></i> Nueva Orden de Compra
                        </a>
                    <?php endif; ?>
                </div>
            </div>

            <div class="card-body">
                <!-- Pestañas: SAP en vivo (incluye histórico + Web) vs Borradores Web -->
                <ul class="nav nav-tabs mb-3" id="poTabs" role="tablist">
                    <li class="nav-item">
                        <a class="nav-link active font-weight-bold" id="tab-sap-link" data-toggle="tab" href="#tabSapOrders" role="tab">
                            <i class="fas fa-database mr-1 text-danger"></i> Órdenes de Compra en SAP (OPOR / Histórico)
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link font-weight-bold" id="tab-web-link" data-toggle="tab" href="#tabWebOrders" role="tab">
                            <i class="fas fa-edit mr-1 text-primary"></i> Borradores / Captura Web
                        </a>
                    </li>
                </ul>

                <div class="tab-content">
                    <!-- =========================================================
                         TAB 1: ÓRDENES DE COMPRA EN VIVO EN SAP (OPOR + HISTÓRICO)
                         ========================================================= -->
                    <div class="tab-pane fade show active" id="tabSapOrders" role="tabpanel">
                        <!-- Accesos rápidos de periodo -->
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
                                    <i class="fas fa-history mr-1"></i> Histórico completo (Anteriores)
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
                                    <option value="SAP">SAP Nativo</option>
                                </select>
                            </div>
                            <div class="col-md-1 col-sm-4 mb-2">
                                <label class="mb-1 small font-weight-bold">Autoriz.</label>
                                <select id="sapFilterAuth" class="form-control form-control-sm">
                                    <option value="ALL">Todas</option>
                                    <option value="Y">Autorizadas (Y)</option>
                                    <option value="U">Sin definir (U)</option>
                                    <option value="N">No autoriz. (N)</option>
                                </select>
                            </div>
                            <div class="col-md-2 col-sm-4 mb-2">
                                <label class="mb-1 small font-weight-bold">Estatus SAP</label>
                                <div class="input-group input-group-sm">
                                    <select id="sapFilterStatus" class="form-control form-control-sm">
                                        <option value="ALL">Todos</option>
                                        <option value="O">Abiertas</option>
                                        <option value="C">Cerradas</option>
                                        <option value="CAN">Canceladas</option>
                                    </select>
                                    <div class="input-group-append">
                                        <button type="button" id="btnFilterSapOrders" class="btn btn-corp-red" title="Buscar en SAP">
                                            <i class="fas fa-search"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="table-responsive">
                            <table id="tableSapPurchaseOrders" class="table table-bordered table-striped table-hover table-sm text-nowrap w-100">
                                <thead class="bg-navy text-white text-center">
                                    <tr>
                                        <th>DocEntry</th>
                                        <th>Folio SAP</th>
                                        <th>Origen</th>
                                        <th>Sucursal</th>
                                        <th>Proveedor</th>
                                        <th>Fecha</th>
                                        <th>Entrega</th>
                                        <th>Comprador / Autorizador</th>
                                        <th class="text-right">Total</th>
                                        <th>Autorización</th>
                                        <th>Estatus / Flujo</th>
                                        <th style="width: 245px;">Acciones</th>
                                    </tr>
                                </thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>

                    <!-- =========================================================
                         TAB 2: BORRADORES / ÓRDENES CREADAS DESDE WEB (MARIADB)
                         ========================================================= -->
                    <div class="tab-pane fade" id="tabWebOrders" role="tabpanel">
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
                                    <option value="ENT">ENT - Con Entrada (OPDN)</option>
                                    <option value="FAC">FAC - Facturada (OPCH)</option>
                                    <option value="CER">CER - Cerrada en SAP</option>
                                    <option value="CAN">CAN - Cancelada</option>
                                </select>
                            </div>
                            <div class="col-md-3 col-sm-6 d-flex align-items-end mb-2">
                                <button type="button" id="btnFilterWebOrders" class="btn btn-navy bg-navy btn-sm btn-block">
                                    <i class="fas fa-search mr-1"></i> Filtrar Borradores Web
                                </button>
                            </div>
                        </div>

                        <div class="table-responsive">
                            <table id="tableWebPurchaseOrders" class="table table-bordered table-striped table-hover table-sm text-nowrap w-100">
                                <thead class="bg-navy text-white text-center">
                                    <tr>
                                        <th>ID</th>
                                        <th>Folio Web</th>
                                        <th>DocNum SAP</th>
                                        <th>Doc. Base</th>
                                        <th>Proveedor</th>
                                        <th>Comprador</th>
                                        <th>Almacén</th>
                                        <th class="text-right">Subtotal</th>
                                        <th class="text-right">Total</th>
                                        <th>Fecha</th>
                                        <th>Entrega</th>
                                        <th>Autoriz.</th>
                                        <th>Estatus / Flujo</th>
                                        <th>SAP</th>
                                        <th style="width: 245px;">Acciones</th>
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
     MODAL 1: VER PARTIDAS DE LA ORDEN DE COMPRA
     ========================================================================= -->
<div class="modal fade" id="modalOrderDetails" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-xl" role="document">
        <div class="modal-content">
            <div class="modal-header bg-navy text-white py-2">
                <h5 class="modal-title">
                    <i class="fas fa-boxes mr-1"></i> Partidas de Orden de Compra: <span id="lblModalOrderFolio" class="font-weight-bold"></span>
                </h5>
                <button type="button" class="close text-white" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <div class="modal-body">
                <div class="table-responsive">
                    <table id="tableModalOrderDetails" class="table table-sm table-bordered table-striped w-100">
                        <thead class="bg-light text-center">
                            <tr>
                                <th>#</th>
                                <th>Clave SAP</th>
                                <th>Descripción</th>
                                <th>Almacén</th>
                                <th>UoM</th>
                                <th class="text-right">Cant.</th>
                                <th class="text-right">Precio</th>
                                <th class="text-right">% Desc</th>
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
     MODAL 2: ENVÍO CORREO (MISMO FUNCIONAMIENTO Y ESTILO QUE FACTURAS SAP)
     ========================================================================= -->
<div class="modal fade" id="modalSendOrderEmail" tabindex="-1" role="dialog" aria-hidden="true" data-backdrop="static">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header py-3">
                <h4 class="modal-title font-weight-normal">Envío Correo</h4>
                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="emailIdOrder" value="0">
                <input type="hidden" id="emailIdEmpresa" value="0">
                <input type="hidden" id="emailSapDocEntry" value="0">

                <div class="mb-3 text-muted small">
                    <i class="fas fa-user-tie text-primary mr-1"></i>
                    <strong class="text-dark">Orden de Compra</strong> —
                    <span id="emailHeaderProveedor">Cargando proveedor...</span>
                </div>

                <div id="emailAlertNotAuth" class="alert alert-warning py-2 px-3 small mb-3" style="display: none;">
                    <i class="fas fa-exclamation-triangle mr-1"></i>
                    Esta Orden de Compra aparece como <strong>NO AUTORIZADA</strong> en SAP. El PDF adjunto incluirá la marca de agua <strong>NO AUTORIZADO</strong> y no mostrará firma de autorizador.
                </div>

                <div class="form-group row align-items-start">
                    <label for="emailSelectDestinatarios" class="col-sm-3 col-form-label font-weight-bold">Correos</label>
                    <div class="col-sm-9">
                        <div class="input-group flex-nowrap">
                            <div class="input-group-prepend">
                                <span class="input-group-text"><i class="fas fa-pen"></i></span>
                            </div>
                            <select id="emailSelectDestinatarios" class="form-control" multiple="multiple" style="width: 100%;"></select>
                        </div>
                        <small class="form-text text-muted mt-1">
                            Se precargan los correos del proveedor en SAP. Puedes escribir direcciones adicionales y presionar <strong>Enter</strong> o <strong>coma</strong> para agregarlas.
                        </small>
                    </div>
                </div>

                <div class="form-group row align-items-center">
                    <label class="col-sm-3 col-form-label font-weight-bold">Autorización</label>
                    <div class="col-sm-9">
                        <div class="input-group">
                            <div class="input-group-prepend">
                                <span class="input-group-text"><i class="fas fa-signature"></i></span>
                            </div>
                            <input type="text" id="emailAuthDisplay" class="form-control bg-light" readonly>
                        </div>
                    </div>
                </div>

                <div class="form-group row align-items-center mb-0">
                    <label class="col-sm-3 col-form-label font-weight-bold">Folio OC</label>
                    <div class="col-sm-9">
                        <div class="input-group">
                            <div class="input-group-prepend">
                                <span class="input-group-text"><i class="fas fa-file-pdf"></i></span>
                            </div>
                            <input type="text" id="emailFolioDisplay" class="form-control bg-light" readonly>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Cerrar</button>
                <button type="button" id="btnConfirmSendOrderEmail" class="btn btn-primary">
                    <i class="fas fa-paper-plane mr-1"></i> Enviar
                </button>
            </div>
        </div>
    </div>
</div>

<!-- =========================================================================
     MODAL 3: LOG DE MODIFICACIONES Y ENVÍOS (MARIADB + ADOC SAP)
     ========================================================================= -->
<div class="modal fade" id="modalOrderLogs" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-xl" role="document">
        <div class="modal-content">
            <div class="modal-header bg-dark text-white py-2">
                <h5 class="modal-title">
                    <i class="fas fa-history mr-1"></i> Bitácora e Historial: <span id="lblLogOrderFolio" class="font-weight-bold"></span>
                </h5>
                <button type="button" class="close text-white" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <div class="modal-body">
                <ul class="nav nav-tabs mb-3" role="tablist">
                    <li class="nav-item">
                        <a class="nav-link active" data-toggle="tab" href="#tabLogLocal" role="tab">
                            <i class="fas fa-database mr-1"></i> Bitácora Web / Envíos Correo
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
                                        <th>Estatus</th>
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
     MODAL 4: MAPA DE RELACIONES INTERACTIVO DE COMPRAS SAP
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
    var canSendEmail = <?= !empty($canSendEmail) ? 'true' : 'false' ?>;
    var canAuthorizePO = <?= !empty($canAuthorize) ? 'true' : 'false' ?>;

    var tableSapOrders = null;
    var tableWebOrders = null;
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

    $(document).ready(function () {

        // Inicializar Select2 con chips en el modal de Envío Correo
        $('#emailSelectDestinatarios').select2({
            dropdownParent: $('#modalSendOrderEmail'),
            tags: true,
            tokenSeparators: [',', ';', ' '],
            placeholder: 'Escribe correos y presiona Enter o coma...',
            width: '100%'
        });

        // Botones de rango rápido (Mes actual / 90 días / Este año / Histórico completo)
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

            if (tableSapOrders) {
                tableSapOrders.ajax.reload();
            }
        });

        $('#sapFilterFechaIni, #sapFilterFechaFin').on('change', function () {
            $('.btn-preset-date').removeClass('active');
        });

        // Recargar sucursales SAP al cambiar de empresa
        $('#sapFilterEmpresa').on('change', function () {
            var idEmp = $(this).val();
            $.post("<?= base_url('admin/purchaseOrdersSAP/getUserContextAjax') ?>", csrfData({idEmpresa: idEmp}), function (res) {
                updateCsrf(res);
                var $bpl = $('#sapFilterBpl').empty().append('<option value="0">Todas las permitidas</option>');
                if (!res.error && res.sucursales) {
                    res.sucursales.forEach(function (s) {
                        $bpl.append(new Option(s.text, s.bplIdSAP));
                    });
                }
                if (tableSapOrders) {
                    tableSapOrders.ajax.reload();
                }
            }, 'json');
        });

        // =====================================================================
        // 1. DATATABLE EN VIVO: ÓRDENES DE COMPRA EN SAP (OPOR + HISTÓRICO)
        // =====================================================================
        tableSapOrders = $('#tableSapPurchaseOrders').DataTable({
            processing: true,
            serverSide: true,
            responsive: false,
            pageLength: 25,
            order: [[0, 'desc']],
            ajax: {
                url: "<?= base_url('admin/purchaseOrdersSAP/getSapOrdersAjax') ?>",
                type: "POST",
                data: function (d) {
                    d[$('.txt_csrfname').attr('name')] = $('.txt_csrfname').val();
                    d.idEmpresa = $('#sapFilterEmpresa').val();
                    d.bplIdSAP = $('#sapFilterBpl').val();
                    d.fechaInicial = $('#sapFilterFechaIni').val();
                    d.fechaFinal = $('#sapFilterFechaFin').val();
                    d.origin = $('#sapFilterOrigin').val();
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
                        return `<span class="badge badge-dark font-weight-bold">${escHtml(ser + data)}</span>`;
                    }
                },
                {
                    data: 'origin',
                    orderable: false,
                    className: 'text-center',
                    render: function (val, type, row) {
                        if (String(val || '').toUpperCase() === 'WEB') {
                            var fol = row.webCodigo ? ` #${row.webCodigo}` : '';
                            return `<span class="badge badge-info" title="Creada desde el sistema Web"><i class="fas fa-globe mr-1"></i>Web${escHtml(fol)}</span>`;
                        }
                        return `<span class="badge badge-secondary" title="Creada directamente en SAP Business One"><i class="fas fa-desktop mr-1"></i>SAP Nativo</span>`;
                    }
                },
                {data: 'BPLName', className: 'small'},
                {
                    data: 'CardName',
                    render: function (d, t, row) {
                        var html = `<strong>${escHtml(row.CardCode)}</strong> - ${escHtml(row.CardName || '')}`;
                        if (row.NumAtCard) {
                            html += `<br><small class="text-muted">Ref: ${escHtml(row.NumAtCard)}</small>`;
                        }
                        return html;
                    }
                },
                {data: 'DocDate', className: 'text-center'},
                {data: 'DocDueDate', className: 'text-center'},
                {
                    data: 'Comprador',
                    className: 'small',
                    render: function (d, t, row) {
                        var html = row.Comprador ? `<i class="fas fa-user text-muted mr-1"></i>${escHtml(row.Comprador)}` : '<span class="text-muted">-</span>';
                        if (row.AutorizadorOC) {
                            html += `<br><small class="text-info"><i class="fas fa-user-check mr-1"></i>${escHtml(row.AutorizadorOC)}</small>`;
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
                            html += `<br><small class="text-info">${fmtMoney(row.DocTotalMXP)} MXP (TC: ${parseFloat(row.DocRate || 1).toFixed(4)})</small>`;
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
                        } else if (row.invoiceNums) {
                            html = '<span class="badge badge-success"><i class="fas fa-file-invoice-dollar mr-1"></i>Facturada</span>';
                        } else if (row.grpoNums) {
                            html = '<span class="badge badge-primary"><i class="fas fa-dolly mr-1"></i>Con Entrada</span>';
                        } else if (String(st).toUpperCase() === 'C') {
                            html = '<span class="badge badge-secondary"><i class="fas fa-lock mr-1"></i>Cerrada</span>';
                        } else {
                            html = '<span class="badge badge-info"><i class="fas fa-folder-open mr-1"></i>Abierta</span>';
                        }

                        if (row.grpoNums) {
                            html += `<br><small class="text-primary">Ent: ${escHtml(row.grpoNums)}</small>`;
                        }
                        if (row.invoiceNums) {
                            html += `<br><small class="text-success">Fac: ${escHtml(row.invoiceNums)}</small>`;
                        }
                        if (parseInt(row.mailCount || 0) > 0 || String(row.U_MailSend || 'N').toUpperCase() === 'Y') {
                            var cntTxt = parseInt(row.mailCount || 0) > 0 ? ` (${row.mailCount})` : '';
                            var tip = row.lastMailAt ? `Último envío: ${row.lastMailAt}` : 'Correo enviado';
                            html += `<br><span class="badge badge-light border text-primary mt-1" title="${escHtml(tip)}"><i class="fas fa-envelope-open-text mr-1"></i>Enviado${cntTxt}</span>`;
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
                        var webOrderId = parseInt(row.webOrderId || 0, 10);
                        var folio = (row.SeriesName ? row.SeriesName + '-' : '') + row.DocNum;
                        var isCanceled = String(row.CANCELED || 'N').toUpperCase() === 'Y';
                        var isOpen = String(row.DocStatus || 'O').toUpperCase() === 'O' && !isCanceled;
                        var authVal = String(row.U_Authorized || 'U').toUpperCase();

                        var btns = `<div class="btn-group">`;

                        btns += `<button type="button" class="btn btn-info btn-xs btnViewSapDetails" data-empresa="${idEmp}" data-docentry="${docEntry}" data-folio="${escHtml(folio)}" title="Ver Partidas">
                                    <i class="fas fa-eye"></i>
                                 </button>`;

                        if (row.origin === 'WEB' && row.webUuid) {
                            btns += `<a href="<?= base_url('admin/purchaseOrdersSAP/edit') ?>/${escHtml(row.webUuid)}" class="btn btn-outline-info btn-xs" title="Consultar registro Web #${row.webCodigo}">
                                        <i class="fas fa-file-alt"></i>
                                     </a>`;
                        }

                        btns += `<a href="<?= base_url('admin/purchaseOrdersSAP/printSapOrder') ?>/${idEmp}/${docEntry}" target="_blank" class="btn btn-danger btn-xs" title="Imprimir Orden de Compra PDF">
                                    <i class="fas fa-file-pdf"></i>
                                 </a>`;

                        if (canSendEmail) {
                            btns += `<button type="button" class="btn btn-primary btn-xs btnOpenEmailModal" data-idorder="${webOrderId}" data-empresa="${idEmp}" data-docentry="${docEntry}" title="Enviar Orden de Compra por Correo">
                                        <i class="fas fa-envelope"></i>
                                     </button>`;
                        }

                        if (canAuthorizePO && isOpen) {
                            var authBtnClass = authVal === 'Y' ? 'btn-outline-success' : 'btn-success';
                            btns += `<button type="button" class="btn ${authBtnClass} btn-xs btnAuthorizePO" data-idorder="${webOrderId}" data-empresa="${idEmp}" data-docentry="${docEntry}" data-folio="${escHtml(folio)}" data-auth="${authVal}" title="Autorizar / Cambiar Estatus U_Authorized">
                                        <i class="fas fa-user-check"></i>
                                     </button>`;
                        }

                        btns += `<button type="button" class="btn btn-dark btn-xs btnOpenRelMap" data-idorder="${webOrderId}" data-empresa="${idEmp}" data-docentry="${docEntry}" data-folio="${escHtml(folio)}" title="Mapa de Relaciones">
                                    <i class="fas fa-project-diagram"></i>
                                 </button>`;

                        btns += `<button type="button" class="btn btn-secondary btn-xs btnOpenOrderLogs" data-idorder="${webOrderId}" data-empresa="${idEmp}" data-docentry="${docEntry}" data-folio="${escHtml(folio)}" title="Bitácora e Historial ADOC">
                                    <i class="fas fa-history"></i>
                                 </button>`;

                        btns += `</div>`;
                        return btns;
                    }
                }
            ]
        });

        $('#btnFilterSapOrders').on('click', function () {
            tableSapOrders.ajax.reload();
        });

        $('#sapFilterOrigin, #sapFilterAuth, #sapFilterStatus, #sapFilterBpl').on('change', function () {
            tableSapOrders.ajax.reload();
        });

        // =====================================================================
        // 2. DATATABLE BORRADORES / CAPTURA WEB (MARIADB) - CARGA DIFERIDA
        // =====================================================================
        $('a[data-toggle="tab"][href="#tabWebOrders"]').on('shown.bs.tab', function () {
            if (!webTableInitialized) {
                initWebOrdersTable();
                webTableInitialized = true;
            } else if (tableWebOrders) {
                tableWebOrders.columns.adjust();
                tableWebOrders.ajax.reload(null, false);
            }
        });

        function initWebOrdersTable() {
            tableWebOrders = $('#tableWebPurchaseOrders').DataTable({
                processing: true,
                serverSide: true,
                responsive: false,
                order: [[0, 'desc']],
                ajax: {
                    url: "<?= base_url('admin/purchaseOrdersSAP') ?>",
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
                        data: 'baseDocNum',
                        className: 'text-center',
                        render: function (data, type, row) {
                            if (!data) return '<span class="text-muted">-</span>';
                            var pref = parseInt(row.baseType || 0) === 540000006 ? 'OPQT' : 'OPRQ';
                            return `<span class="badge badge-info">${pref} #${escHtml(data)}</span>`;
                        }
                    },
                    {
                        data: null,
                        render: function (d, t, row) {
                            return `<strong>${escHtml(row.cardCode)}</strong> - ${escHtml(row.cardName || '')}`;
                        }
                    },
                    {data: 'nombreComprador', defaultContent: ''},
                    {data: 'whsCode', className: 'text-center', defaultContent: '-'},
                    {data: 'neto', className: 'text-right', render: d => fmtMoney(d)},
                    {
                        data: 'total',
                        className: 'text-right font-weight-bold',
                        render: function (d, t, row) {
                            return `${fmtMoney(d)} <small class="text-muted">${escHtml(row.moneda || 'MXP')}</small>`;
                        }
                    },
                    {data: 'fecha', className: 'text-center'},
                    {data: 'fechaEntrega', className: 'text-center'},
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
                            if (st === 'FAC') html = '<span class="badge badge-success">Facturada</span>';
                            else if (st === 'ENT') html = '<span class="badge badge-primary">Con Entrada</span>';
                            else if (st === 'ABI') html = '<span class="badge badge-info">Abierta SAP</span>';
                            else if (st === 'CER') html = '<span class="badge badge-secondary">Cerrada</span>';
                            else if (st === 'CAN') html = '<span class="badge badge-danger">Cancelada</span>';
                            else html = '<span class="badge badge-warning">Borrador</span>';

                            if (row.sapGrpoNum) html += `<br><small class="text-primary">Ent: ${escHtml(row.sapGrpoNum)}</small>`;
                            if (row.sapInvoiceNum) html += `<br><small class="text-success">Fac: ${escHtml(row.sapInvoiceNum)}</small>`;
                            return html;
                        }
                    },
                    {
                        data: 'sapSynced',
                        className: 'text-center',
                        render: function (data, type, row) {
                            var html = parseInt(data) === 1
                                ? '<span class="badge badge-success"><i class="fas fa-check"></i> En SAP</span>'
                                : '<span class="badge badge-secondary"><i class="fas fa-clock"></i> Local</span>';
                            if (parseInt(row.mailSent || 0) === 1) {
                                html += `<br><span class="badge badge-light border text-primary mt-1" title="${escHtml(row.lastMailSentAt || '')}"><i class="fas fa-envelope-open-text"></i></span>`;
                            }
                            return html;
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

                            btns += `<button type="button" class="btn btn-dark btn-xs btnOpenRelMap" data-idorder="${id}" data-empresa="${row.idEmpresa}" data-docentry="${row.sapDocEntry || 0}" data-folio="${escHtml(folio)}" title="Mapa de Relaciones">
                                        <i class="fas fa-project-diagram"></i>
                                     </button>`;

                            btns += `<button type="button" class="btn btn-secondary btn-xs btnOpenOrderLogs" data-idorder="${id}" data-empresa="${row.idEmpresa}" data-docentry="${row.sapDocEntry || 0}" data-folio="${escHtml(folio)}" title="Bitácora">
                                        <i class="fas fa-history"></i>
                                     </button>`;

                            if (!synced) {
                                btns += `<a href="<?= base_url('admin/purchaseOrdersSAP/edit') ?>/${uuid}" class="btn btn-warning btn-xs" title="Editar Borrador">
                                            <i class="fas fa-edit"></i>
                                         </a>`;
                                if (canSendToSAP) {
                                    btns += `<button type="button" class="btn btn-success btn-xs btnSendOrderSAP" data-id="${id}" data-codigo="${row.codigo}" title="Enviar a SAP (OPOR)">
                                                <i class="fas fa-cloud-upload-alt"></i>
                                             </button>`;
                                }
                                btns += `<button type="button" class="btn btn-danger btn-xs btnDeleteOrder" data-id="${id}" data-codigo="${row.codigo}" title="Eliminar Borrador">
                                            <i class="fas fa-trash"></i>
                                         </button>`;
                            } else {
                                btns += `<a href="<?= base_url('admin/purchaseOrdersSAP/edit') ?>/${uuid}" class="btn btn-outline-secondary btn-xs" title="Consultar Orden">
                                            <i class="fas fa-file-alt"></i>
                                         </a>`;
                                btns += `<a href="<?= base_url('admin/purchaseOrdersSAP/printOrder') ?>/${id}" target="_blank" class="btn btn-danger btn-xs" title="Imprimir Orden de Compra PDF">
                                            <i class="fas fa-file-pdf"></i>
                                         </a>`;
                                if (canSendEmail) {
                                    btns += `<button type="button" class="btn btn-primary btn-xs btnOpenEmailModal" data-idorder="${id}" data-empresa="${row.idEmpresa}" data-docentry="${row.sapDocEntry}" title="Enviar por Correo">
                                                <i class="fas fa-envelope"></i>
                                             </button>`;
                                }
                                if (canAuthorizePO && String(row.sapCanceled || 'N') !== 'Y') {
                                    btns += `<button type="button" class="btn btn-success btn-xs btnAuthorizePO" data-idorder="${id}" data-empresa="${row.idEmpresa}" data-docentry="${row.sapDocEntry}" data-folio="${escHtml(folio)}" data-auth="${escHtml(row.authorizedStatus || 'U')}" title="Autorizar OC en SAP">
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

        $('#btnFilterWebOrders').on('click', function () {
            if (tableWebOrders) {
                tableWebOrders.ajax.reload();
            }
        });

        // =====================================================================
        // 3. VER PARTIDAS (TANTO SAP EN VIVO COMO BORRADOR WEB)
        // =====================================================================
        function abrirModalPartidas(payload, folio) {
            $('#lblModalOrderFolio').text(folio);
            $('#tableModalOrderDetails tbody').html('<tr><td colspan="11" class="text-center">Cargando partidas...</td></tr>');
            $('#modalOrderDetails').modal('show');

            $.post("<?= base_url('admin/purchaseOrdersSAP/showOrderDetails') ?>", csrfData(payload), function (res) {
                updateCsrf(res);
                var tbody = $('#tableModalOrderDetails tbody').empty();
                if (res.error) {
                    tbody.append(`<tr><td colspan="11" class="text-center text-danger">${escHtml(res.message)}</td></tr>`);
                    return;
                }
                if (!res.data || !res.data.length) {
                    tbody.append('<tr><td colspan="11" class="text-center text-muted">Sin partidas.</td></tr>');
                    return;
                }
                res.data.forEach(function (it) {
                    tbody.append(`
                        <tr>
                            <td class="text-center">${it.renglon}</td>
                            <td class="text-center font-weight-bold">${escHtml(it.clave)}</td>
                            <td>${escHtml(it.descripcion)}</td>
                            <td class="text-center">${escHtml(it.almacen)}</td>
                            <td class="text-center">${escHtml(it.unidad)}</td>
                            <td class="text-right">${it.cantidad}</td>
                            <td class="text-right">${it.precio}</td>
                            <td class="text-right">${it.descuento}</td>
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
                idOrder: $(this).data('id')
            }, $(this).data('folio'));
        });

        // =====================================================================
        // 4. MODAL ENVÍO CORREO (PRECARGA CORREOS PROVEEDOR + ENVÍO PDF)
        // =====================================================================
        $(document).on('click', '.btnOpenEmailModal', function () {
            var idOrder = parseInt($(this).data('idorder') || 0, 10);
            var idEmpresa = parseInt($(this).data('empresa') || 0, 10);
            var sapDocEntry = parseInt($(this).data('docentry') || 0, 10);

            $('#emailIdOrder').val(idOrder);
            $('#emailIdEmpresa').val(idEmpresa);
            $('#emailSapDocEntry').val(sapDocEntry);
            $('#emailHeaderProveedor').text('Consultando correos del proveedor en SAP...');
            $('#emailAuthDisplay').val('');
            $('#emailFolioDisplay').val('');
            $('#emailAlertNotAuth').hide();
            $('#emailSelectDestinatarios').empty().trigger('change');
            $('#modalSendOrderEmail').modal('show');

            $.post("<?= base_url('admin/purchaseOrdersSAP/getOrderEmailsAjax') ?>", csrfData({
                idOrder: idOrder,
                idEmpresa: idEmpresa,
                sapDocEntry: sapDocEntry
            }), function (res) {
                updateCsrf(res);
                if (res.error) {
                    $('#modalSendOrderEmail').modal('hide');
                    Swal.fire('Error', res.message, 'error');
                    return;
                }

                var info = res.info || {};
                $('#emailHeaderProveedor').text(`${info.cardCode || ''} ${info.cardName || ''}`);
                $('#emailFolioDisplay').val(`${info.serieFolio || ''}  |  ${fmtMoney(info.docTotal)} ${info.docCur || 'MXP'}`);

                var isAuth = String(info.uAuthorized || 'U').toUpperCase() === 'Y';
                $('#emailAuthDisplay').val(isAuth ? 'AUTORIZADA (Incluye firma de autorizador)' : 'NO AUTORIZADA (Incluye marca de agua NO AUTORIZADO)');
                $('#emailAlertNotAuth').toggle(!isAuth);

                var $sel = $('#emailSelectDestinatarios').empty();
                (res.emails || []).forEach(function (mail) {
                    var opt = new Option(mail, mail, true, true);
                    $sel.append(opt);
                });
                $sel.trigger('change');
            }, 'json').fail(function (xhr) {
                $('#modalSendOrderEmail').modal('hide');
                Swal.fire('Error', xhr.responseText || 'Error consultando correos del proveedor.', 'error');
            });
        });

        $('#btnConfirmSendOrderEmail').on('click', function () {
            var emails = $('#emailSelectDestinatarios').val() || [];
            if (!emails.length) {
                Swal.fire('Atención', 'Debes agregar al menos un correo electrónico válido.', 'warning');
                return;
            }

            var $btn = $(this);
            $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin mr-1"></i> Enviando...');

            Swal.fire({
                title: 'Generando PDF y enviando correo...',
                allowOutsideClick: false,
                didOpen: () => Swal.showLoading()
            });

            $.post("<?= base_url('admin/purchaseOrdersSAP/sendOrderEmailAjax') ?>", csrfData({
                idOrder: $('#emailIdOrder').val(),
                idEmpresa: $('#emailIdEmpresa').val(),
                sapDocEntry: $('#emailSapDocEntry').val(),
                emails: emails
            }), function (res) {
                updateCsrf(res);
                $btn.prop('disabled', false).html('<i class="fas fa-paper-plane mr-1"></i> Enviar');

                if (!res.error) {
                    $('#modalSendOrderEmail').modal('hide');
                    Swal.fire('¡Correo enviado!', res.message, 'success');
                    if (tableSapOrders) tableSapOrders.ajax.reload(null, false);
                    if (tableWebOrders) tableWebOrders.ajax.reload(null, false);
                } else {
                    Swal.fire('Error al enviar', res.message, 'error');
                }
            }, 'json').fail(function (xhr) {
                $btn.prop('disabled', false).html('<i class="fas fa-paper-plane mr-1"></i> Enviar');
                Swal.fire('Error', xhr.responseText || 'Error de comunicación con el servidor.', 'error');
            });
        });

        // =====================================================================
        // 5. AUTORIZAR / RECHAZAR ORDEN DE COMPRA EN SAP (U_Authorized)
        // =====================================================================
        $(document).on('click', '.btnAuthorizePO', function () {
            var idOrder = parseInt($(this).data('idorder') || 0, 10);
            var idEmpresa = parseInt($(this).data('empresa') || 0, 10);
            var sapDocEntry = parseInt($(this).data('docentry') || 0, 10);
            var folio = $(this).data('folio');
            var currentAuth = String($(this).data('auth') || 'U').toUpperCase();

            Swal.fire({
                title: `Autorización OC ${folio}`,
                html: `
                    <div class="text-left">
                        <div class="form-group mb-2">
                            <label class="small font-weight-bold">Estatus U_Authorized en SAP</label>
                            <select id="swalAuthDecision" class="form-control form-control-sm">
                                <option value="Y" ${currentAuth === 'Y' ? 'selected' : ''}>Y - Autorizada (Muestra firma y quita marca de agua)</option>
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

                $.post("<?= base_url('admin/purchaseOrdersSAP/authorizeOrder') ?>", csrfData({
                    idOrder: idOrder,
                    idEmpresa: idEmpresa,
                    sapDocEntry: sapDocEntry,
                    decision: r.value.decision,
                    comment: r.value.comment
                }), function (res) {
                    updateCsrf(res);
                    if (!res.error) {
                        Swal.fire('¡Actualizada!', res.message, 'success');
                        if (tableSapOrders) tableSapOrders.ajax.reload(null, false);
                        if (tableWebOrders) tableWebOrders.ajax.reload(null, false);
                    } else {
                        Swal.fire('Error SAP', res.message, 'error');
                    }
                }, 'json').fail(function (xhr) {
                    Swal.fire('Error', xhr.responseText || 'Error de comunicación con el servidor.', 'error');
                });
            });
        });

        // =====================================================================
        // 6. ENVIAR BORRADOR WEB A SAP Y ELIMINAR BORRADOR
        // =====================================================================
        $(document).on('click', '.btnSendOrderSAP', function () {
            var id = $(this).data('id');
            var codigo = $(this).data('codigo');

            Swal.fire({
                title: `¿Enviar Orden de Compra #${codigo} a SAP?`,
                text: 'Se creará el Pedido de Compra (OPOR) en SAP Business One vía Service Layer.',
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: 'Sí, enviar a SAP',
                cancelButtonText: 'Cancelar'
            }).then(function (r) {
                if (!r.isConfirmed && !r.value) return;
                Swal.fire({title: 'Enviando a SAP...', allowOutsideClick: false, didOpen: () => Swal.showLoading()});

                $.post("<?= base_url('admin/purchaseOrdersSAP/sendToSAP') ?>", csrfData({idOrder: id}), function (res) {
                    updateCsrf(res);
                    if (!res.error) {
                        Swal.fire('¡Sincronizada!', res.message, 'success');
                        if (tableWebOrders) tableWebOrders.ajax.reload(null, false);
                        if (tableSapOrders) tableSapOrders.ajax.reload(null, false);
                    } else {
                        Swal.fire('Error SAP', res.message, 'error');
                    }
                }, 'json').fail(function (xhr) {
                    Swal.fire('Error', xhr.responseText || 'Error de comunicación.', 'error');
                });
            });
        });

        $(document).on('click', '.btnDeleteOrder', function () {
            var id = $(this).data('id');
            var codigo = $(this).data('codigo');

            Swal.fire({
                title: `¿Eliminar borrador OC #${codigo}?`,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#d33',
                confirmButtonText: 'Sí, eliminar'
            }).then(function (r) {
                if (!r.isConfirmed && !r.value) return;
                $.ajax({
                    url: "<?= base_url('admin/purchaseOrdersSAP/delete') ?>/" + id,
                    method: "DELETE",
                    headers: {'X-CSRF-TOKEN': $('.txt_csrfname').val()},
                    success: function () {
                        Toast.fire({icon: 'success', title: 'Borrador eliminado.'});
                        if (tableWebOrders) tableWebOrders.ajax.reload(null, false);
                    },
                    error: function (jqXHR) {
                        Swal.fire('Error', jqXHR.responseJSON?.messages?.error || 'No se pudo eliminar.', 'error');
                    }
                });
            });
        });

        // =====================================================================
        // 7. LOGS (MARIADB + HISTORIAL NATIVO ADOC SAP)
        // =====================================================================
        $(document).on('click', '.btnOpenOrderLogs', function () {
            var idOrder = $(this).data('idorder') || 0;
            var idEmpresa = $(this).data('empresa') || 0;
            var sapDocEntry = $(this).data('docentry') || 0;
            var folio = $(this).data('folio');

            $('#lblLogOrderFolio').text(folio);
            $('#tableLogLocal tbody').html('<tr><td colspan="5" class="text-center">Cargando...</td></tr>');
            $('#tableLogSAP tbody').html('<tr><td colspan="6" class="text-center">Cargando...</td></tr>');
            $('#modalOrderLogs').modal('show');

            $.post("<?= base_url('admin/purchaseOrdersSAP/getOrderLogsAjax') ?>", csrfData({
                idOrder: idOrder,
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
                        var actBadge = l.action === 'SEND_EMAIL' ? 'badge-primary' : (l.action === 'AUTHORIZE' ? 'badge-success' : 'badge-info');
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
        // 8. MAPA DE RELACIONES INTERACTIVO DE COMPRAS SAP
        // =====================================================================
        $(document).on('click', '.btnOpenRelMap', function () {
            var idOrder = $(this).data('idorder') || 0;
            var idEmpresa = $(this).data('empresa') || 0;
            var sapDocEntry = $(this).data('docentry') || 0;
            var folio = $(this).data('folio');

            $('#lblRelMapFolio').text(folio);
            $('#relMapNodes').html('<div class="p-4 text-center text-muted"><i class="fas fa-spinner fa-spin mr-1"></i> Construyendo mapa de relaciones...</div>');
            $('#relMapSvg').empty();
            $('#modalRelationshipMap').modal('show');

            $.post("<?= base_url('admin/purchaseOrdersSAP/getRelationshipMapAjax') ?>", csrfData({
                idOrder: idOrder,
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
            return (objType in map) ? map[objType] : 2;
        }

        function layoutAndRenderRelMap() {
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

            $(document).on('mousemove.rel_' + nodeId, function (e) {
                if (!dragging) return;
                var nx = Math.max(8, origX + (e.clientX - startX));
                var ny = Math.max(8, origY + (e.clientY - startY));
                $el.css({left: nx + 'px', top: ny + 'px'});
                relMapState.positions[nodeId] = {x: nx, y: ny};
                drawRelMapEdges();
            });

            $(document).on('mouseup.rel_' + nodeId, function () {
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