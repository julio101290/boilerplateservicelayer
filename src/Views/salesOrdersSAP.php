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

    /* Lienzo interactivo del Mapa de Relaciones (tarjetas arrastrables + SVG) */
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
        min-width: 1100px;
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
        width: 220px;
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
</style>

<input type="hidden" class="txt_csrfname" name="<?= csrf_token() ?>" value="<?= csrf_hash() ?>">

<div class="row">
    <div class="col-12">
        <div class="card card-corp-red card-outline">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h3 class="card-title font-weight-bold" style="color: var(--corp-red);">
                    <i class="fas fa-shopping-cart mr-1"></i>
                    <?= esc($title ?? 'Administración de Órdenes de Venta SAP') ?>
                </h3>
                <div class="card-tools ml-auto">
                    <a href="<?= base_url('admin/salesOrdersSAP/newOrder') ?>" class="btn btn-corp-red btn-sm">
                        <i class="fas fa-plus-circle mr-1"></i> Nueva Orden de Venta SAP
                    </a>
                </div>
            </div>

            <div class="card-body">
                <div class="row mb-3">
                    <div class="col-md-3 col-sm-6 mb-2 mb-md-0">
                        <label class="mb-1">Fecha Inicial</label>
                        <input type="date" id="filterFechaIni" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-3 col-sm-6 mb-2 mb-md-0">
                        <label class="mb-1">Fecha Final</label>
                        <input type="date" id="filterFechaFin" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-3 col-sm-6 mb-2 mb-md-0">
                        <label class="mb-1">Estatus</label>
                        <select id="filterStatus" class="form-control form-control-sm">
                            <option value="ALL">Todos los estatus</option>
                            <option value="BOR">BOR - Borrador Local</option>
                            <option value="AUT">AUT - Pendiente de Autorización</option>
                            <option value="APR">APR - Descuento Autorizado</option>
                            <option value="REJ">REJ - Descuento Rechazado</option>
                            <option value="ABI">ABI - Abierta en SAP</option>
                            <option value="ENT">ENT - Con Entrega (ODLN)</option>
                            <option value="FAC">FAC - Facturada (OINV)</option>
                            <option value="CER">CER - Cerrada en SAP</option>
                            <option value="CAN">CAN - Cancelada</option>
                        </select>
                    </div>
                    <div class="col-md-3 col-sm-6 d-flex align-items-end">
                        <button type="button" id="btnFilterOrders" class="btn btn-navy bg-navy btn-sm btn-block">
                            <i class="fas fa-search mr-1"></i> Filtrar Órdenes
                        </button>
                    </div>
                </div>

                <div class="table-responsive">
                    <table id="tableSalesOrdersSAP" class="table table-bordered table-striped table-hover table-sm text-nowrap w-100">
                        <thead class="bg-navy text-white text-center">
                            <tr>
                                <th>ID</th>
                                <th>Folio Web</th>
                                <th>DocNum SAP</th>
                                <th>Oferta Base</th>
                                <th>Cliente</th>
                                <th>Vendedor</th>
                                <th>Almacén</th>
                                <th class="text-right">Subtotal</th>
                                <th class="text-right">Total</th>
                                <th>Contab.</th>
                                <th>Entrega</th>
                                <th>Estatus / Flujo</th>
                                <th>Cancelada SAP</th>
                                <th>SAP / Vales</th>
                                <th style="width: 295px;">Acciones</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- =========================================================================
     MODAL 1: VER PARTIDAS DE LA ORDEN DE VENTA
     ========================================================================= -->
<div class="modal fade" id="modalOrderDetails" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-xl" role="document">
        <div class="modal-content">
            <div class="modal-header bg-navy text-white py-2">
                <h5 class="modal-title">
                    <i class="fas fa-boxes mr-1"></i> Partidas de la Orden: <span id="lblModalOrderFolio" class="font-weight-bold"></span>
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
     MODAL 2: GENERAR / CANCELAR / REIMPRIMIR VALES (@VALESINFO)
     ========================================================================= -->
<div class="modal fade" id="modalGenerarVales" tabindex="-1" role="dialog" aria-hidden="true" data-backdrop="static">
    <div class="modal-dialog modal-xl" role="document">
        <div class="modal-content">
            <div class="modal-header bg-navy text-white py-2">
                <h5 class="modal-title">
                    <i class="fas fa-ticket-alt mr-1"></i> Vales de Orden de Venta SAP <span id="lblValesOrden" class="badge badge-warning ml-1"></span>
                </h5>
                <button type="button" class="close text-white" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="valesIdOrder" value="0">
                <input type="hidden" id="valesBaseFolio" value="0">

                <div class="form-row">
                    <div class="form-group col-md-2 col-6">
                        <label class="mb-1">Tipo</label>
                        <input type="text" id="valesTipo" class="form-control form-control-sm text-center font-weight-bold" value="17" readonly>
                    </div>
                    <div class="form-group col-md-2 col-6">
                        <label class="mb-1">Folio Movimiento</label>
                        <input type="text" id="valesFolioMov" class="form-control form-control-sm text-center font-weight-bold" readonly>
                    </div>
                    <div class="form-group col-md-2 col-6">
                        <label class="mb-1">Almacén</label>
                        <input type="text" id="valesAlmacen" class="form-control form-control-sm text-center font-weight-bold" readonly>
                    </div>
                    <div class="form-group col-md-6 col-6">
                        <label class="mb-1">Artículos elegibles (`QryGroup4 = Y`)</label>
                        <select id="valesCbArt" class="form-control form-control-sm"></select>
                    </div>
                </div>

                <div class="form-row align-items-end mb-3">
                    <div class="form-group col-md-2 col-4 mb-0">
                        <label class="mb-1">Num. Vales</label>
                        <input type="number" id="valesNumVal" class="form-control form-control-sm text-right" min="1" step="1" placeholder="Ej. 5">
                    </div>
                    <div class="form-group col-md-2 col-4 mb-0">
                        <label class="mb-1">Cant. por Vale</label>
                        <input type="number" id="valesCantVal" class="form-control form-control-sm text-right" min="0.01" step="any" placeholder="Ej. 10">
                    </div>
                    <div class="form-group col-md-3 col-4 mb-0">
                        <button type="button" id="btnAgrVales" class="btn btn-primary btn-sm btn-block">
                            <i class="fas fa-plus mr-1"></i> Agregar al Grid
                        </button>
                    </div>
                    <div class="form-group col-md-5 col-12 mb-0 text-md-right mt-2 mt-md-0">
                        <small class="text-muted d-block">
                            Consecutivo actual en <code>OWHS.U_folioVale</code>: <strong id="lblValesConsec">0</strong>
                            | Límite artículo: <strong id="lblValesMaxArt">0</strong>
                        </small>
                    </div>
                </div>

                <div class="table-responsive" style="max-height: 310px; overflow-y: auto;">
                    <table id="tableValesGrid" class="table table-sm table-bordered table-hover mb-0">
                        <thead class="bg-light text-center">
                            <tr>
                                <th style="width: 36px;"><input type="checkbox" id="chkAllVales"></th>
                                <th>Folio Artículo</th>
                                <th>Descripción</th>
                                <th>Vale</th>
                                <th class="text-right">Cantidad</th>
                                <th>Impreso</th>
                                <th>Cancelado</th>
                                <th>Usado</th>
                                <th>Origen</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>

                <div class="d-flex flex-wrap justify-content-between align-items-center mt-3">
                    <div class="mb-2 mb-md-0">
                        <button type="button" id="btnElimVales" class="btn btn-danger btn-sm mr-1">
                            <i class="fas fa-trash-alt mr-1"></i> Eliminar / Cancelar
                        </button>
                        <button type="button" id="btnReimpVales" class="btn btn-warning btn-sm">
                            <i class="fas fa-print mr-1"></i> Habilitar Reimpresión
                        </button>
                        <button type="button" id="btnImprimirValesPDF" class="btn btn-info btn-sm ml-1">
                            <i class="fas fa-file-pdf mr-1"></i> Imprimir Vales PDF
                        </button>
                    </div>
                    <div class="form-inline">
                        <label class="mr-2 font-weight-bold mb-0">Total activo:</label>
                        <input type="text" id="valesTxtTotal" class="form-control form-control-sm text-right font-weight-bold" style="width: 115px;" value="0.00" readonly>
                    </div>
                </div>
            </div>
            <div class="modal-footer py-2 d-flex justify-content-between">
                <button type="button" id="btnCrearValesSAP" class="btn btn-success btn-sm">
                    <i class="fas fa-cloud-upload-alt mr-1"></i> Crear Vales Nuevos en SAP
                </button>
                <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<!-- =========================================================================
     MODAL 3: COPIAR A ENTREGA (ODLN) O FACTURA DE DEUDORES (OINV)
     ========================================================================= -->
<div class="modal fade" id="modalCopyToSAP" tabindex="-1" role="dialog" aria-hidden="true" data-backdrop="static">
    <div class="modal-dialog modal-xl" role="document">
        <div class="modal-content">
            <div class="modal-header bg-corp-red text-white py-2">
                <h5 class="modal-title">
                    <i class="fas fa-copy mr-1"></i> Copiar Orden SAP <span id="lblCopyToOrder" class="font-weight-bold"></span> a <span id="lblCopyToTarget" class="badge badge-light text-dark ml-1"></span>
                </h5>
                <button type="button" class="close text-white" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="copyToIdOrder" value="0">
                <input type="hidden" id="copyToTargetType" value="15">

                <div class="form-row">
                    <div class="form-group col-md-4">
                        <label class="mb-1">Cliente</label>
                        <input type="text" id="copyToCliente" class="form-control form-control-sm" readonly>
                    </div>
                    <div class="form-group col-md-3">
                        <label class="mb-1">Serie Destino (`NNM1`)</label>
                        <select id="copyToSeries" class="form-control form-control-sm"></select>
                    </div>
                    <div class="form-group col-md-2">
                        <label class="mb-1">Fecha Documento</label>
                        <input type="date" id="copyToFecha" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>">
                    </div>
                    <div class="form-group col-md-3">
                        <label class="mb-1">Comentarios</label>
                        <input type="text" id="copyToComments" class="form-control form-control-sm" placeholder="Comentarios en SAP...">
                    </div>
                </div>

                <!-- Sección Datos Fiscales / Timbrado (visible solo cuando destino = Factura OINV 13) -->
                <div id="copyToFiscalSection" class="border rounded p-2 mb-3 bg-light" style="display:none;">
                    <h6 class="font-weight-bold text-danger mb-2"><i class="fas fa-file-invoice mr-1"></i> Datos Fiscales / Timbrado para Factura (OINV)</h6>
                    <div class="form-row">
                        <div class="form-group col-md-2 col-6 mb-1">
                            <label class="mb-0 small">Timbrar</label>
                            <select id="copyToTimbrar" class="form-control form-control-sm">
                                <option value="Y">SI</option>
                                <option value="N">NO</option>
                            </select>
                        </div>
                        <div class="form-group col-md-3 col-6 mb-1">
                            <label class="mb-0 small">Uso CFDI</label>
                            <input type="text" id="copyToUsoCFDI" class="form-control form-control-sm">
                        </div>
                        <div class="form-group col-md-2 col-6 mb-1">
                            <label class="mb-0 small">Régimen Fiscal</label>
                            <input type="text" id="copyToRegimen" class="form-control form-control-sm">
                        </div>
                        <div class="form-group col-md-2 col-6 mb-1">
                            <label class="mb-0 small">Método Pago</label>
                            <select id="copyToMetodoPago" class="form-control form-control-sm">
                                <option value="PUE">PUE</option>
                                <option value="PPD">PPD</option>
                                <option value="NA">NA</option>
                            </select>
                        </div>
                        <div class="form-group col-md-3 col-12 mb-1">
                            <label class="mb-0 small">Forma Pago (`PeyMethod`)</label>
                            <input type="text" id="copyToFormaPago" class="form-control form-control-sm">
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group col-md-3 mb-0">
                            <label class="mb-0 small">CFDI Tipo Relación</label>
                            <input type="text" id="copyToTipoRel" class="form-control form-control-sm" placeholder="Ej. 04">
                        </div>
                        <div class="form-group col-md-9 mb-0">
                            <label class="mb-0 small">CFDI UUID Relacionado</label>
                            <input type="text" id="copyToRelUUID" class="form-control form-control-sm" placeholder="UUID previo si aplica...">
                        </div>
                    </div>
                </div>

                <!-- Tabla de Partidas Abiertas a Copiar -->
                <h6 class="font-weight-bold mb-1"><i class="fas fa-list-ol mr-1"></i> Partidas Abiertas en SAP (`RDR1`)</h6>
                <div class="table-responsive mb-3" style="max-height: 230px; overflow-y: auto;">
                    <table id="tableCopyToLines" class="table table-sm table-bordered table-striped mb-0">
                        <thead class="bg-navy text-white text-center">
                            <tr>
                                <th>Línea</th>
                                <th>Artículo</th>
                                <th>Descripción</th>
                                <th>Almacén</th>
                                <th class="text-right">Existencia</th>
                                <th class="text-right">Pendiente</th>
                                <th style="width: 130px;">Cant. a Copiar</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>

                <!-- Sección Selección de Vales (visible solo cuando destino = Entrega ODLN 15) -->
                <div id="copyToValesSection" class="border rounded p-2 bg-light" style="display:none;">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <h6 class="font-weight-bold text-primary mb-0">
                            <i class="fas fa-ticket-alt mr-1"></i> Seleccionar Vales para esta Entrega (`U_JsonVales`)
                        </h6>
                        <input type="text" id="copyToSearchVale" class="form-control form-control-sm" style="width: 220px;" placeholder="Filtrar folio de vale...">
                    </div>
                    <div class="table-responsive" style="max-height: 170px; overflow-y: auto;">
                        <table id="tableCopyToVales" class="table table-sm table-bordered mb-0">
                            <thead class="bg-white text-center">
                                <tr>
                                    <th style="width: 35px;">Sel</th>
                                    <th>Artículo</th>
                                    <th>Descripción</th>
                                    <th>Vale</th>
                                    <th class="text-right">Cantidad</th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                    <div class="text-right mt-1 small">
                        Vales seleccionados: <strong id="lblCopyToValesCount">0</strong> | Suma cantidad: <strong id="lblCopyToValesSum">0.00</strong>
                    </div>
                </div>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Cancelar</button>
                <button type="button" id="btnConfirmCopyToSAP" class="btn btn-corp-red btn-sm">
                    <i class="fas fa-check-circle mr-1"></i> Generar Documento en SAP
                </button>
            </div>
        </div>
    </div>
</div>

<!-- =========================================================================
     MODAL 4: LOG DE MODIFICACIONES (MARIADB + HISTORIAL ADOC SAP)
     ========================================================================= -->
<div class="modal fade" id="modalOrderLogs" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-xl" role="document">
        <div class="modal-content">
            <div class="modal-header bg-dark text-white py-2">
                <h5 class="modal-title">
                    <i class="fas fa-history mr-1"></i> Log de Modificaciones: <span id="lblLogOrderFolio" class="font-weight-bold"></span>
                </h5>
                <button type="button" class="close text-white" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <div class="modal-body">
                <ul class="nav nav-tabs mb-3" role="tablist">
                    <li class="nav-item">
                        <a class="nav-link active" data-toggle="tab" href="#tabLogLocal" role="tab">
                            <i class="fas fa-database mr-1"></i> Bitácora Web (MariaDB)
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" data-toggle="tab" href="#tabLogSAP" role="tab">
                            <i class="fas fa-server mr-1"></i> Historial Nativo SAP (`ADOC`)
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
                                        <th>Detalle de Cambios</th>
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
     MODAL 5: MAPA DE RELACIONES INTERACTIVO (CAJAS ARRASTRABLES + FLECHAS SVG)
     ========================================================================= -->
<div class="modal fade" id="modalRelationshipMap" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-xl" role="document" style="max-width: 92%;">
        <div class="modal-content">
            <div class="modal-header bg-navy text-white py-2">
                <h5 class="modal-title">
                    <i class="fas fa-project-diagram mr-1"></i> Mapa de Relaciones SAP: <span id="lblRelMapFolio" class="font-weight-bold"></span>
                </h5>
                <button type="button" class="close text-white" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <div class="modal-body p-2">
                <div class="d-flex flex-wrap justify-content-between align-items-center mb-2 px-1">
                    <small class="text-muted">
                        <i class="fas fa-hand-paper mr-1"></i> Puedes arrastrar libremente cualquier tarjeta para acomodar el flujo visual.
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
    var canAuthorizeDiscount = <?= !empty($canAuthorizeDiscount) ? 'true' : 'false' ?>;
    var tableSalesOrdersSAP = null;
    var valesState = {idOrder: 0, baseFolio: 0, itemsMap: {}, rows: []};
    var relMapState = {nodes: [], edges: [], positions: {}};
    var copyToValesAll = [];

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

    $(document).ready(function () {

        // =====================================================================
        // 1. DATATABLE PRINCIPAL DE ÓRDENES DE VENTA
        // =====================================================================
        tableSalesOrdersSAP = $('#tableSalesOrdersSAP').DataTable({
            processing: true,
            serverSide: true,
            responsive: false,
            order: [[0, 'desc']],
            ajax: {
                url: "<?= base_url('admin/salesOrdersSAP') ?>",
                type: "GET",
                data: function (d) {
                    d.fechaInicial = $('#filterFechaIni').val();
                    d.fechaFinal = $('#filterFechaFin').val();
                    d.status = $('#filterStatus').val();
                }
            },
            createdRow: function (row, data) {
                var st = String(data.status || '').toUpperCase();
                if (String(data.sapCanceled || 'N').toUpperCase() === 'Y' || st === 'CAN') {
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
                        if (!data) return '<span class="text-muted">-</span>';
                        var ser = row.seriesName ? row.seriesName + '-' : '';
                        return `<span class="badge badge-primary">${escHtml(ser + data)}</span>`;
                    }
                },
                {
                    data: 'baseDocNum',
                    className: 'text-center',
                    render: function (data) {
                        return data ? `<span class="badge badge-info">OQUT #${escHtml(data)}</span>` : '<span class="text-muted">-</span>';
                    }
                },
                {
                    data: null,
                    render: function (d, t, row) {
                        return `<strong>${escHtml(row.cardCode)}</strong> - ${escHtml(row.cardName || '')}`;
                    }
                },
                {data: 'nombreVendedor', defaultContent: ''},
                {data: 'whsCode', className: 'text-center', defaultContent: '-'},
                {
                    data: 'neto',
                    className: 'text-right',
                    render: function (data) { return fmtMoney(data); }
                },
                {
                    data: 'total',
                    className: 'text-right font-weight-bold',
                    render: function (data) { return fmtMoney(data); }
                },
                {data: 'fecha', className: 'text-center'},
                {data: 'fechaEntrega', className: 'text-center'},
                {
                    data: 'status',
                    className: 'text-center',
                    render: function (st, type, row) {
                        var html = '';
                        if (st === 'FAC') {
                            html = `<span class="badge badge-success"><i class="fas fa-file-invoice-dollar mr-1"></i>Facturada</span>`;
                        } else if (st === 'ENT') {
                            html = `<span class="badge badge-primary"><i class="fas fa-truck mr-1"></i>Con Entrega</span>`;
                        } else if (st === 'ABI') {
                            html = `<span class="badge badge-info"><i class="fas fa-folder-open mr-1"></i>Abierta SAP</span>`;
                        } else if (st === 'CER') {
                            html = `<span class="badge badge-secondary"><i class="fas fa-lock mr-1"></i>Cerrada</span>`;
                        } else if (st === 'CAN') {
                            html = `<span class="badge badge-danger"><i class="fas fa-ban mr-1"></i>Cancelada</span>`;
                        } else if (st === 'AUT') {
                            var detailAut = (row.auth_max_applied && row.auth_max_allowed !== null && row.auth_max_allowed !== undefined)
                                ? `${parseFloat(row.auth_max_applied).toFixed(1)}% > ${parseFloat(row.auth_max_allowed).toFixed(1)}%`
                                : 'Requiere autorización';
                            html = `<span class="badge badge-danger" title="${escHtml(row.auth_notes || '')}"><i class="fas fa-user-shield mr-1"></i>Pend. Autoriz.</span>`
                                 + `<br><small class="text-danger">${escHtml(detailAut)}</small>`;
                        } else if (st === 'APR') {
                            html = `<span class="badge badge-success" title="${escHtml(row.auth_notes || '')}"><i class="fas fa-check-double mr-1"></i>Autorizada</span>`;
                            if (row.authorized_by_name) {
                                html += `<br><small class="text-success">${escHtml(row.authorized_by_name)}</small>`;
                            }
                        } else if (st === 'REJ') {
                            html = `<span class="badge badge-dark" title="${escHtml(row.auth_notes || '')}"><i class="fas fa-times-circle mr-1"></i>Rechazada</span>`;
                        } else {
                            html = `<span class="badge badge-warning"><i class="fas fa-edit mr-1"></i>Borrador</span>`;
                        }

                        if (row.sapDeliveryNum) {
                            html += `<br><small class="text-primary">Ent: ${escHtml(row.sapDeliveryNum)}</small>`;
                        }
                        if (row.sapInvoiceNum) {
                            html += `<br><small class="text-success">Fac: ${escHtml(row.sapInvoiceNum)}</small>`;
                        }
                        return html;
                    }
                },
                {
                    data: 'sapCanceled',
                    className: 'text-center',
                    render: function (val, type, row) {
                        var synced = parseInt(row.sapSynced || 0) === 1;
                        var st = String(row.status || '').toUpperCase();
                        var isCanceled = (String(val || 'N').toUpperCase() === 'Y' || st === 'CAN');

                        if (!synced && !isCanceled) {
                            return '<span class="text-muted">-</span>';
                        }
                        if (isCanceled) {
                            return '<span class="badge badge-danger"><i class="fas fa-ban mr-1"></i>Cancelada</span>';
                        }
                        return '<span class="badge badge-light border text-success"><i class="fas fa-check mr-1"></i>Activa</span>';
                    }
                },
                {
                    data: 'sapSynced',
                    className: 'text-center',
                    render: function (data, type, row) {
                        var badge = parseInt(data) === 1
                            ? '<span class="badge badge-success"><i class="fas fa-check"></i> En SAP</span>'
                            : '<span class="badge badge-secondary"><i class="fas fa-clock"></i> Local</span>';
                        if (parseInt(row.valesCount || 0) > 0) {
                            badge += ` <span class="badge badge-purple" style="background:#6f42c1;color:#fff;" title="Vales activos">${row.valesCount} Vales</span>`;
                        }
                        return badge;
                    }
                },
                {
                    data: null,
                    orderable: false,
                    className: 'text-center',
                    render: function (d, t, row) {
                        var id = row.id;
                        var uuid = row.UUID;
                        var folio = row.sapDocNum ? ('SAP #' + row.sapDocNum) : ('#' + row.codigo);
                        var synced = parseInt(row.sapSynced) === 1;
                        var st = String(row.status || 'BOR').toUpperCase();
                        var isCanceled = (String(row.sapCanceled || 'N').toUpperCase() === 'Y' || st === 'CAN');
                        var isOpen = synced && (row.sapDocStatus === 'O' || st === 'ABI' || st === 'ENT') && !isCanceled;

                        var btns = `<div class="btn-group">`;

                        btns += `<button type="button" class="btn btn-info btn-xs btnViewOrderDetails" data-id="${id}" data-folio="${escHtml(folio)}" title="Ver Partidas">
                                    <i class="fas fa-eye"></i>
                                 </button>`;

                        btns += `<button type="button" class="btn btn-dark btn-xs btnOpenRelMap" data-id="${id}" data-folio="${escHtml(folio)}" title="Mapa de Relaciones">
                                    <i class="fas fa-project-diagram"></i>
                                 </button>`;

                        btns += `<button type="button" class="btn btn-secondary btn-xs btnOpenOrderLogs" data-id="${id}" data-folio="${escHtml(folio)}" title="Log de Modificaciones">
                                    <i class="fas fa-history"></i>
                                 </button>`;

                        if (!synced) {
                            btns += `<a href="<?= base_url('admin/salesOrdersSAP/edit') ?>/${uuid}" class="btn btn-warning btn-xs" title="Editar Borrador">
                                        <i class="fas fa-edit"></i>
                                     </a>`;

                            if (st === 'AUT' && canAuthorizeDiscount) {
                                btns += `<button type="button" class="btn btn-primary btn-xs btnAuthorizeOrder" data-id="${id}" data-codigo="${row.codigo}" title="Autorizar Descuento">
                                            <i class="fas fa-user-check"></i>
                                         </button>`;
                                btns += `<button type="button" class="btn btn-outline-danger btn-xs btnRejectOrder" data-id="${id}" data-codigo="${row.codigo}" title="Rechazar Descuento">
                                            <i class="fas fa-user-times"></i>
                                         </button>`;
                            }

                            var sendBlocked = (!canAuthorizeDiscount && (st === 'AUT' || st === 'REJ'));
                            if (sendBlocked) {
                                var blockTitle = st === 'REJ'
                                    ? 'Descuento rechazado: edita el borrador para ajustar el descuento'
                                    : 'Pendiente de autorización de descuento (U_DesMax)';
                                btns += `<button type="button" class="btn btn-secondary btn-xs" disabled title="${escHtml(blockTitle)}">
                                            <i class="fas fa-lock"></i>
                                         </button>`;
                            } else {
                                btns += `<button type="button" class="btn btn-success btn-xs btnSendOrderSAP" data-id="${id}" data-codigo="${row.codigo}" title="Enviar a SAP (ORDR)">
                                            <i class="fas fa-cloud-upload-alt"></i>
                                         </button>`;
                            }

                            btns += `<button type="button" class="btn btn-danger btn-xs btnDeleteOrder" data-id="${id}" data-codigo="${row.codigo}" title="Eliminar Borrador">
                                        <i class="fas fa-trash"></i>
                                     </button>`;
                        } else {
                            btns += `<a href="<?= base_url('admin/salesOrdersSAP/edit') ?>/${uuid}" class="btn btn-outline-secondary btn-xs" title="Consultar Orden">
                                        <i class="fas fa-file-alt"></i>
                                     </a>`;
                            btns += `<a href="<?= base_url('admin/salesOrdersSAP/printOrder') ?>/${id}" target="_blank" class="btn btn-danger btn-xs" title="Imprimir Orden de Venta PDF">
                                        <i class="fas fa-file-pdf"></i>
                                     </a>`;
                            btns += `<button type="button" class="btn btn-xs btnOpenVales" style="background:#6f42c1;color:#fff;" data-id="${id}" data-folio="${escHtml(folio)}" title="Generar / Administrar Vales">
                                        <i class="fas fa-ticket-alt"></i>
                                     </button>`;
                            if (isOpen) {
                                btns += `<div class="btn-group">
                                            <button type="button" class="btn btn-corp-red btn-xs dropdown-toggle" data-toggle="dropdown" title="Copiar a documento SAP">
                                                <i class="fas fa-copy"></i>
                                            </button>
                                            <div class="dropdown-menu dropdown-menu-right">
                                                <a class="dropdown-item btnCopyToDoc" href="#" data-id="${id}" data-target="15">
                                                    <i class="fas fa-truck text-primary mr-1"></i> Copiar a Entrega (ODLN)
                                                </a>
                                                <a class="dropdown-item btnCopyToDoc" href="#" data-id="${id}" data-target="13">
                                                    <i class="fas fa-file-invoice-dollar text-success mr-1"></i> Copiar a Factura (OINV)
                                                </a>
                                            </div>
                                         </div>`;
                            }
                        }

                        btns += `</div>`;
                        return btns;
                    }
                }
            ]
        });

        $('#btnFilterOrders').on('click', function () {
            tableSalesOrdersSAP.ajax.reload();
        });

        // =====================================================================
        // 2. VER PARTIDAS, AUTORIZAR/RECHAZAR, ENVIAR A SAP Y ELIMINAR BORRADOR
        // =====================================================================
        $(document).on('click', '.btnViewOrderDetails', function () {
            var id = $(this).data('id');
            var folio = $(this).data('folio');
            $('#lblModalOrderFolio').text(folio);
            $('#tableModalOrderDetails tbody').html('<tr><td colspan="11" class="text-center">Cargando...</td></tr>');
            $('#modalOrderDetails').modal('show');

            $.post("<?= base_url('admin/salesOrdersSAP/showOrderDetails') ?>", csrfData({idOrder: id}), function (res) {
                updateCsrf(res);
                var tbody = $('#tableModalOrderDetails tbody').empty();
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
        });

        $(document).on('click', '.btnAuthorizeOrder', function () {
            var id = $(this).data('id');
            var codigo = $(this).data('codigo');

            Swal.fire({
                title: `¿Autorizar descuento de la Orden #${codigo}?`,
                input: 'text',
                inputLabel: 'Comentario de autorización (opcional)',
                inputPlaceholder: 'Ej. Autorizado por gerencia',
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#28a745',
                confirmButtonText: 'Sí, autorizar',
                cancelButtonText: 'Cancelar'
            }).then(function (r) {
                if (r.dismiss || (!r.isConfirmed && r.value === undefined)) return;
                Swal.fire({title: 'Autorizando...', allowOutsideClick: false, didOpen: () => Swal.showLoading()});
                $.post("<?= base_url('admin/salesOrdersSAP/authorizeOrder') ?>", csrfData({
                    idOrder: id,
                    notes: r.value || ''
                }), function (res) {
                    updateCsrf(res);
                    if (!res.error) {
                        Swal.fire('¡Autorizada!', res.message, 'success');
                        tableSalesOrdersSAP.ajax.reload(null, false);
                    } else {
                        Swal.fire('Error', res.message, 'error');
                    }
                }, 'json').fail(function (xhr) {
                    Swal.fire('Error', xhr.responseText || 'Error de comunicación con el servidor.', 'error');
                });
            });
        });

        $(document).on('click', '.btnRejectOrder', function () {
            var id = $(this).data('id');
            var codigo = $(this).data('codigo');

            Swal.fire({
                title: `Rechazar descuento de Orden #${codigo}`,
                input: 'textarea',
                inputLabel: 'Motivo del rechazo (obligatorio)',
                inputPlaceholder: 'Indica al vendedor qué descuento ajustar...',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#d33',
                confirmButtonText: 'Rechazar',
                cancelButtonText: 'Cancelar',
                inputValidator: function (value) {
                    if (!value || !value.trim()) {
                        return 'Debes escribir el motivo del rechazo.';
                    }
                }
            }).then(function (r) {
                if (r.dismiss || (!r.isConfirmed && !r.value)) return;
                Swal.fire({title: 'Registrando rechazo...', allowOutsideClick: false, didOpen: () => Swal.showLoading()});
                $.post("<?= base_url('admin/salesOrdersSAP/rejectOrder') ?>", csrfData({
                    idOrder: id,
                    notes: r.value || ''
                }), function (res) {
                    updateCsrf(res);
                    if (!res.error) {
                        Swal.fire('Rechazada', res.message, 'info');
                        tableSalesOrdersSAP.ajax.reload(null, false);
                    } else {
                        Swal.fire('Error', res.message, 'error');
                    }
                }, 'json').fail(function (xhr) {
                    Swal.fire('Error', xhr.responseText || 'Error de comunicación con el servidor.', 'error');
                });
            });
        });

        $(document).on('click', '.btnSendOrderSAP', function () {
            var id = $(this).data('id');
            var codigo = $(this).data('codigo');

            Swal.fire({
                title: `¿Enviar Orden #${codigo} a SAP?`,
                text: 'Se validará que la oferta base (si existe) siga libre, el límite de descuento y se creará la Orden de Venta (ORDR) por Service Layer.',
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: 'Sí, enviar a SAP',
                cancelButtonText: 'Cancelar'
            }).then(function (result) {
                if (result.isConfirmed || result.value) {
                    Swal.fire({title: 'Enviando a SAP...', allowOutsideClick: false, didOpen: () => Swal.showLoading()});
                    $.post("<?= base_url('admin/salesOrdersSAP/sendToSAP') ?>", csrfData({idOrder: id}), function (res) {
                        updateCsrf(res);
                        if (!res.error) {
                            Swal.fire('¡Sincronizada!', res.message, 'success');
                            tableSalesOrdersSAP.ajax.reload(null, false);
                        } else {
                            Swal.fire('Validación / Error SAP', res.message, 'error');
                            tableSalesOrdersSAP.ajax.reload(null, false);
                        }
                    }, 'json').fail(function (xhr) {
                        Swal.fire('Error', xhr.responseText || 'Error de comunicación con el servidor.', 'error');
                    });
                }
            });
        });

        $(document).on('click', '.btnDeleteOrder', function () {
            var id = $(this).data('id');
            var codigo = $(this).data('codigo');

            Swal.fire({
                title: `¿Eliminar borrador #${codigo}?`,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#d33',
                confirmButtonText: 'Sí, eliminar'
            }).then(function (result) {
                if (result.isConfirmed || result.value) {
                    $.ajax({
                        url: "<?= base_url('admin/salesOrdersSAP/delete') ?>/" + id,
                        method: "DELETE",
                        headers: {'X-CSRF-TOKEN': $('.txt_csrfname').val()},
                        success: function () {
                            Toast.fire({icon: 'success', title: 'Borrador eliminado.'});
                            tableSalesOrdersSAP.ajax.reload(null, false);
                        },
                        error: function (jqXHR) {
                            Swal.fire('Error', jqXHR.responseJSON?.messages?.error || 'No se pudo eliminar.', 'error');
                        }
                    });
                }
            });
        });

        // =====================================================================
        // 3. MÓDULO DE VALES (@VALESINFO + OWHS.U_folioVale)
        // =====================================================================
        $(document).on('click', '.btnOpenVales', function () {
            var id = $(this).data('id');
            var folio = $(this).data('folio');
            cargarModalVales(id, folio);
        });

        function cargarModalVales(idOrder, folioLabel) {
            valesState = {idOrder: idOrder, baseFolio: 0, itemsMap: {}, rows: []};
            $('#valesIdOrder').val(idOrder);
            if (folioLabel) $('#lblValesOrden').text(folioLabel);
            $('#valesNumVal, #valesCantVal').val('');
            $('#valesCbArt').empty().append('<option value="">Cargando artículos...</option>');
            $('#tableValesGrid tbody').html('<tr><td colspan="9" class="text-center">Consultando SAP...</td></tr>');
            $('#modalGenerarVales').modal('show');

            $.post("<?= base_url('admin/salesOrdersSAP/getValesItemsAjax') ?>", csrfData({idOrder: idOrder}), function (res) {
                updateCsrf(res);
                if (res.error) {
                    Swal.fire('Error', res.message, 'error');
                    $('#modalGenerarVales').modal('hide');
                    return;
                }

                valesState.baseFolio = parseInt(res.baseFolio || 0);
                $('#valesBaseFolio').val(valesState.baseFolio);
                $('#valesFolioMov').val(res.docNum);
                $('#valesAlmacen').val(res.almacen);
                $('#lblValesConsec').text(valesState.baseFolio);

                var $cb = $('#valesCbArt').empty();
                if (!res.items || !res.items.length) {
                    $cb.append('<option value="">Sin artículos con QryGroup4 = Y en esta orden</option>');
                    $('#lblValesMaxArt').text('0');
                    $('#tableValesGrid tbody').html('<tr><td colspan="9" class="text-center text-muted">El folio no cuenta con artículos válidos para vales.</td></tr>');
                    $('#valesTxtTotal').val('0.00');
                    return;
                }

                res.items.forEach(function (it) {
                    valesState.itemsMap[it.ItemCode] = it;
                    $cb.append(new Option(it.text, it.ItemCode));
                });

                $cb.trigger('change');
            }, 'json');
        }

        $('#valesCbArt').on('change', function () {
            var itemCode = $(this).val();
            var info = valesState.itemsMap[itemCode];
            $('#lblValesMaxArt').text(info ? info.Quantity : '0');
            $('#chkAllVales').prop('checked', false);

            if (!itemCode) {
                valesState.rows = [];
                renderValesGrid();
                return;
            }

            $('#tableValesGrid tbody').html('<tr><td colspan="9" class="text-center">Cargando vales...</td></tr>');
            $.post("<?= base_url('admin/salesOrdersSAP/getValesListAjax') ?>", csrfData({
                idOrder: valesState.idOrder,
                itemCode: itemCode
            }), function (res) {
                updateCsrf(res);
                if (res.error) {
                    Swal.fire('Error', res.message, 'error');
                    return;
                }
                valesState.rows = (res.vales || []).map(function (v) {
                    return {
                        sel: false,
                        code: v.Code,
                        itemCode: v.ItemCode,
                        itemName: v.ItemName,
                        vale: String(v.Vale),
                        cant: parseFloat(v.Cant || 0),
                        impreso: v.Impreso || 'N',
                        cancelado: v.Cancelado || 'N',
                        docEntryUso: parseInt(v.DocEntryUso || 0),
                        usado: v.Usado || '',
                        esNuevo: 0
                    };
                });
                renderValesGrid();
            }, 'json');
        });

        function renderValesGrid() {
            var tbody = $('#tableValesGrid tbody').empty();
            var total = 0;

            if (!valesState.rows.length) {
                tbody.append('<tr><td colspan="9" class="text-center text-muted">Sin vales registrados para este artículo.</td></tr>');
                $('#valesTxtTotal').val('0.00');
                return;
            }

            valesState.rows.forEach(function (r, idx) {
                if (r.cancelado !== 'Y') {
                    total += parseFloat(r.cant || 0);
                }
                var rowCls = r.cancelado === 'Y' ? 'table-danger' : (r.esNuevo === 1 ? 'table-success' : '');
                var badgeOrig = r.esNuevo === 1
                    ? '<span class="badge badge-success">Nuevo</span>'
                    : '<span class="badge badge-secondary">SAP</span>';

                tbody.append(`
                    <tr class="${rowCls}">
                        <td class="text-center">
                            <input type="checkbox" class="chk-vale-row" data-idx="${idx}" ${r.sel ? 'checked' : ''}>
                        </td>
                        <td class="text-center font-weight-bold">${escHtml(r.itemCode)}</td>
                        <td>${escHtml(r.itemName)}</td>
                        <td class="text-center font-weight-bold">${escHtml(r.vale)}</td>
                        <td class="text-right">${parseFloat(r.cant || 0).toFixed(2)}</td>
                        <td class="text-center">${escHtml(r.impreso)}</td>
                        <td class="text-center">${escHtml(r.cancelado)}</td>
                        <td class="text-center">${escHtml(r.usado)}</td>
                        <td class="text-center">${badgeOrig}</td>
                    </tr>
                `);
            });

            $('#valesTxtTotal').val(total.toFixed(2));
        }

        $('#chkAllVales').on('change', function () {
            var checked = $(this).is(':checked');
            valesState.rows.forEach(r => { r.sel = checked; });
            $('.chk-vale-row').prop('checked', checked);
        });

        $(document).on('change', '.chk-vale-row', function () {
            var idx = parseInt($(this).data('idx'));
            if (valesState.rows[idx]) {
                valesState.rows[idx].sel = $(this).is(':checked');
            }
        });

        $('#btnAgrVales').on('click', function () {
            var itemCode = $('#valesCbArt').val();
            var info = valesState.itemsMap[itemCode];
            var almacen = $('#valesAlmacen').val().trim();
            var numVales = parseInt($('#valesNumVal').val(), 10) || 0;
            var cantVale = parseFloat($('#valesCantVal').val()) || 0;

            if (!info) {
                Swal.fire('Atención', 'Seleccione un artículo válido antes de agregar.', 'warning');
                return;
            }
            if (!almacen) {
                Swal.fire('Atención', 'La orden no tiene almacén válido para obtener el consecutivo de vales.', 'warning');
                return;
            }
            if (numVales <= 0 || cantVale <= 0) {
                Swal.fire('Atención', 'Capture un número de vales y una cantidad válidos.', 'warning');
                return;
            }

            var acumulado = 0;
            var maxVale = valesState.baseFolio;
            valesState.rows.forEach(function (r) {
                if (r.cancelado !== 'Y') acumulado += parseFloat(r.cant || 0);
                var v = parseInt(r.vale, 10) || 0;
                if (v > maxVale) maxVale = v;
            });

            var cantNueva = numVales * cantVale;
            if ((acumulado + cantNueva) > (parseFloat(info.Quantity) + 0.0001)) {
                Swal.fire(
                    'Validación denegada',
                    `El total acumulado (${(acumulado + cantNueva).toFixed(2)}) excede el límite permitido [${parseFloat(info.Quantity).toFixed(2)}].`,
                    'warning'
                );
                return;
            }

            for (var x = 0; x < numVales; x++) {
                maxVale++;
                valesState.rows.push({
                    sel: false,
                    code: '',
                    itemCode: info.ItemCode,
                    itemName: info.ItemName,
                    vale: String(maxVale),
                    cant: cantVale,
                    impreso: 'N',
                    cancelado: 'N',
                    docEntryUso: 0,
                    usado: '',
                    esNuevo: 1
                });
            }

            $('#valesNumVal, #valesCantVal').val('');
            renderValesGrid();
        });

        function recalcularFoliosNuevos() {
            var base = valesState.baseFolio;
            valesState.rows.forEach(function (r) {
                if (r.esNuevo === 0) {
                    var v = parseInt(r.vale, 10) || 0;
                    if (v > base) base = v;
                }
            });
            valesState.rows.forEach(function (r) {
                if (r.esNuevo === 1) {
                    base++;
                    r.vale = String(base);
                }
            });
        }

        $('#btnElimVales').on('click', function () {
            var selected = valesState.rows.filter(r => r.sel);
            if (!selected.length) {
                Toast.fire({icon: 'warning', title: 'Selecciona al menos un vale.'});
                return;
            }

            var existingCodes = [];
            var removedLocal = 0;

            for (var i = valesState.rows.length - 1; i >= 0; i--) {
                var r = valesState.rows[i];
                if (!r.sel) continue;
                if (r.esNuevo === 1) {
                    valesState.rows.splice(i, 1);
                    removedLocal++;
                } else {
                    existingCodes.push(r.code);
                }
            }

            if (removedLocal > 0) {
                recalcularFoliosNuevos();
                renderValesGrid();
            }

            if (existingCodes.length > 0) {
                Swal.fire({
                    title: `¿Cancelar ${existingCodes.length} vale(s) en SAP?`,
                    text: 'Se marcará U_CANCEL = Y en @VALESINFO (los vales ya usados no se cancelarán).',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#d33',
                    confirmButtonText: 'Sí, cancelar en SAP'
                }).then(function (resSwal) {
                    if (resSwal.isConfirmed || resSwal.value) {
                        Swal.fire({title: 'Cancelando en SAP...', allowOutsideClick: false, didOpen: () => Swal.showLoading()});
                        $.post("<?= base_url('admin/salesOrdersSAP/cancelValesAjax') ?>", csrfData({
                            idOrder: valesState.idOrder,
                            codes: JSON.stringify(existingCodes)
                        }), function (res) {
                            updateCsrf(res);
                            if (!res.error) {
                                Swal.fire('Listo', res.message, 'success');
                                cargarModalVales(valesState.idOrder);
                                tableSalesOrdersSAP.ajax.reload(null, false);
                            } else {
                                Swal.fire('Aviso', res.message, 'warning');
                                $('#valesCbArt').trigger('change');
                            }
                        }, 'json');
                    }
                });
            } else if (removedLocal > 0) {
                Toast.fire({icon: 'success', title: `Se quitaron ${removedLocal} fila(s) nueva(s) del grid.`});
            }
        });

        $('#btnReimpVales').on('click', function () {
            var codes = valesState.rows.filter(r => r.sel && r.esNuevo === 0).map(r => r.code);
            if (!codes.length) {
                Toast.fire({icon: 'warning', title: 'Selecciona al menos un vale guardado en SAP.'});
                return;
            }

            Swal.fire({title: 'Actualizando impresión...', allowOutsideClick: false, didOpen: () => Swal.showLoading()});
            $.post("<?= base_url('admin/salesOrdersSAP/reprintValesAjax') ?>", csrfData({
                idOrder: valesState.idOrder,
                codes: JSON.stringify(codes)
            }), function (res) {
                updateCsrf(res);
                if (!res.error) {
                    Swal.fire('Listo', res.message, 'success');
                    $('#valesCbArt').trigger('change');
                } else {
                    Swal.fire('Validación', res.message, 'warning');
                }
            }, 'json');
        });

        $('#btnImprimirValesPDF').on('click', function () {
            var idOrder = valesState.idOrder;
            if (!idOrder) return;

            var selCodes = valesState.rows
                .filter(r => r.sel && r.esNuevo === 0 && r.cancelado !== 'Y')
                .map(r => r.code);

            var params = ['markPrinted=1', 'v=' + Date.now()];
            if (selCodes.length > 0) {
                params.push('codes=' + encodeURIComponent(selCodes.join(',')));
            } else {
                var itemCode = $('#valesCbArt').val();
                if (itemCode) {
                    params.push('itemCode=' + encodeURIComponent(itemCode));
                }
            }

            var url = "<?= base_url('admin/salesOrdersSAP/printVales') ?>/" + idOrder + '?' + params.join('&');
            window.open(url, '_blank');

            setTimeout(function () {
                $('#valesCbArt').trigger('change');
            }, 2200);
        });

        $('#btnCrearValesSAP').on('click', function () {
            var nuevos = valesState.rows.filter(r => r.esNuevo === 1).map(r => ({cant: r.cant}));
            var itemCode = $('#valesCbArt').val();
            var almacen = $('#valesAlmacen').val().trim();

            if (!nuevos.length) {
                Toast.fire({icon: 'warning', title: 'No hay vales nuevos por crear en el grid.'});
                return;
            }

            Swal.fire({title: 'Creando vales en SAP...', allowOutsideClick: false, didOpen: () => Swal.showLoading()});
            $.post("<?= base_url('admin/salesOrdersSAP/createValesAjax') ?>", csrfData({
                idOrder: valesState.idOrder,
                itemCode: itemCode,
                almacen: almacen,
                nuevosVales: JSON.stringify(nuevos)
            }), function (res) {
                updateCsrf(res);
                if (!res.error) {
                    Swal.fire('¡Creados!', res.message, 'success');
                    cargarModalVales(valesState.idOrder);
                    tableSalesOrdersSAP.ajax.reload(null, false);
                } else {
                    Swal.fire('Error', res.message, 'error');
                }
            }, 'json');
        });

        // =====================================================================
        // 4. COPIAR A ENTREGA (ODLN / 15) O FACTURA DE DEUDORES (OINV / 13)
        // =====================================================================
        $(document).on('click', '.btnCopyToDoc', function (e) {
            e.preventDefault();
            var idOrder = $(this).data('id');
            var targetType = parseInt($(this).data('target'), 10);

            $('#copyToIdOrder').val(idOrder);
            $('#copyToTargetType').val(targetType);
            $('#lblCopyToTarget').text(targetType === 15 ? 'Entrega de Mercancías (ODLN)' : 'Factura de Deudores (OINV)');
            $('#copyToComments').val('');
            $('#copyToSearchVale').val('');
            $('#tableCopyToLines tbody').html('<tr><td colspan="7" class="text-center">Consultando partidas abiertas en SAP...</td></tr>');
            $('#copyToFiscalSection').toggle(targetType === 13);
            $('#copyToValesSection').toggle(targetType === 15);
            $('#modalCopyToSAP').modal('show');

            $.post("<?= base_url('admin/salesOrdersSAP/getCopyToPreviewAjax') ?>", csrfData({
                idOrder: idOrder,
                targetType: targetType
            }), function (res) {
                updateCsrf(res);
                if (res.error) {
                    $('#modalCopyToSAP').modal('hide');
                    Swal.fire('No se puede copiar', res.message, 'warning');
                    return;
                }

                $('#lblCopyToOrder').text('#' + res.docNum);
                $('#copyToCliente').val(`${res.cardCode} - ${res.cardName}`);

                var $ser = $('#copyToSeries').empty();
                (res.series || []).forEach(function (s) {
                    $ser.append(new Option(s.text, s.id));
                });

                if (targetType === 13 && res.fiscal) {
                    $('#copyToTimbrar').val(res.fiscal.timbrar || 'Y');
                    $('#copyToUsoCFDI').val(res.fiscal.usoCFDI || 'G01');
                    $('#copyToRegimen').val(res.fiscal.regimenFiscal || '601');
                    $('#copyToMetodoPago').val(res.fiscal.metodoPago || 'PUE');
                    $('#copyToFormaPago').val(res.fiscal.paymentMethod || '03');
                    $('#copyToTipoRel').val(res.fiscal.cfdiTipoRel || '');
                    $('#copyToRelUUID').val(res.fiscal.cfdiRelUUID || '');
                }

                var tbodyL = $('#tableCopyToLines tbody').empty();
                (res.lines || []).forEach(function (l) {
                    tbodyL.append(`
                        <tr data-linenum="${l.LineNum}" data-itemcode="${escHtml(l.ItemCode)}" data-whs="${escHtml(l.WhsCode)}">
                            <td class="text-center">${l.LineNum}</td>
                            <td class="text-center font-weight-bold">${escHtml(l.ItemCode)}</td>
                            <td>${escHtml(l.Dscription)}</td>
                            <td class="text-center">${escHtml(l.WhsCode)}</td>
                            <td class="text-right">${parseFloat(l.Stock).toFixed(2)}</td>
                            <td class="text-right font-weight-bold">${parseFloat(l.OpenQty).toFixed(2)}</td>
                            <td>
                                <input type="number" step="any" min="0" max="${l.OpenQty}"
                                       class="form-control form-control-sm text-right copyto-qty"
                                       value="${l.OpenQty}">
                            </td>
                        </tr>
                    `);
                });

                copyToValesAll = (res.valesDisponibles || []).map(v => Object.assign({}, v, {checked: false}));
                if (targetType === 15) {
                    renderCopyToValesTable('');
                }
            }, 'json');
        });

        function renderCopyToValesTable(filterText) {
            var q = String(filterText || '').toLowerCase();
            var tbody = $('#tableCopyToVales tbody').empty();
            var filtered = copyToValesAll.filter(v =>
                !q || v.ValeFolio.toLowerCase().includes(q) || v.ItemCode.toLowerCase().includes(q)
            );

            if (!filtered.length) {
                tbody.append('<tr><td colspan="5" class="text-center text-muted">Sin vales impresos disponibles.</td></tr>');
            } else {
                filtered.forEach(function (v) {
                    tbody.append(`
                        <tr>
                            <td class="text-center">
                                <input type="checkbox" class="chk-copyto-vale" data-code="${escHtml(v.Code)}" ${v.checked ? 'checked' : ''}>
                            </td>
                            <td class="text-center font-weight-bold">${escHtml(v.ItemCode)}</td>
                            <td>${escHtml(v.ItemName)}</td>
                            <td class="text-center font-weight-bold">${escHtml(v.ValeFolio)}</td>
                            <td class="text-right">${parseFloat(v.Cant).toFixed(2)}</td>
                        </tr>
                    `);
                });
            }
            actualizarResumenCopyToVales();
        }

        function actualizarResumenCopyToVales() {
            var sel = copyToValesAll.filter(v => v.checked);
            var sum = sel.reduce((acc, v) => acc + parseFloat(v.Cant || 0), 0);
            $('#lblCopyToValesCount').text(sel.length);
            $('#lblCopyToValesSum').text(sum.toFixed(2));
        }

        $('#copyToSearchVale').on('keyup', function () {
            renderCopyToValesTable($(this).val());
        });

        $(document).on('change', '.chk-copyto-vale', function () {
            var code = String($(this).data('code'));
            var checked = $(this).is(':checked');
            var obj = copyToValesAll.find(v => String(v.Code) === code);
            if (!obj) return;

            obj.checked = checked;

            if (checked) {
                var maxQtyArt = 0;
                $('#tableCopyToLines tbody tr').each(function () {
                    if ($(this).data('itemcode') === obj.ItemCode) {
                        maxQtyArt += parseFloat($(this).find('.copyto-qty').val()) || 0;
                    }
                });
                var sumArt = copyToValesAll
                    .filter(v => v.checked && v.ItemCode === obj.ItemCode)
                    .reduce((acc, v) => acc + parseFloat(v.Cant || 0), 0);

                if (sumArt > maxQtyArt + 0.0001) {
                    obj.checked = false;
                    $(this).prop('checked', false);
                    Swal.fire(
                        'Validación de Vales',
                        `Los vales seleccionados para ${obj.ItemCode} (${sumArt.toFixed(2)}) superan la cantidad a entregar (${maxQtyArt.toFixed(2)}).`,
                        'warning'
                    );
                }
            }
            actualizarResumenCopyToVales();
        });

        $('#btnConfirmCopyToSAP').on('click', function () {
            var targetType = parseInt($('#copyToTargetType').val(), 10);
            var lines = [];

            $('#tableCopyToLines tbody tr').each(function () {
                var qty = parseFloat($(this).find('.copyto-qty').val()) || 0;
                if (qty > 0) {
                    lines.push({
                        LineNum: parseInt($(this).data('linenum'), 10),
                        WhsCode: $(this).data('whs'),
                        Quantity: qty
                    });
                }
            });

            if (!lines.length) {
                Swal.fire('Atención', 'Indica al menos una partida con cantidad mayor a cero.', 'warning');
                return;
            }

            var payload = csrfData({
                idOrder: $('#copyToIdOrder').val(),
                targetType: targetType,
                seriesSAP: $('#copyToSeries').val(),
                docDate: $('#copyToFecha').val(),
                comments: $('#copyToComments').val(),
                lines: JSON.stringify(lines),
                valesIds: JSON.stringify(copyToValesAll.filter(v => v.checked).map(v => v.Code))
            });

            if (targetType === 13) {
                payload.timbrar = $('#copyToTimbrar').val();
                payload.usoCFDI = $('#copyToUsoCFDI').val();
                payload.regimenFiscal = $('#copyToRegimen').val();
                payload.metodoPago = $('#copyToMetodoPago').val();
                payload.paymentMethod = $('#copyToFormaPago').val();
                payload.cfdiTipoRel = $('#copyToTipoRel').val();
                payload.cfdiRelUUID = $('#copyToRelUUID').val();
            }

            Swal.fire({title: 'Creando documento en SAP...', allowOutsideClick: false, didOpen: () => Swal.showLoading()});
            $.post("<?= base_url('admin/salesOrdersSAP/copyToSAPDocument') ?>", payload, function (res) {
                updateCsrf(res);
                if (!res.error) {
                    $('#modalCopyToSAP').modal('hide');
                    Swal.fire('¡Documento creado!', res.message, 'success');
                    tableSalesOrdersSAP.ajax.reload(null, false);
                } else {
                    Swal.fire('Error en SAP', res.message, 'error');
                }
            }, 'json');
        });

        // =====================================================================
        // 5. LOG DE MODIFICACIONES (MARIADB + ADOC SAP)
        // =====================================================================
        $(document).on('click', '.btnOpenOrderLogs', function () {
            var id = $(this).data('id');
            var folio = $(this).data('folio');
            $('#lblLogOrderFolio').text(folio);
            $('#tableLogLocal tbody').html('<tr><td colspan="5" class="text-center">Cargando...</td></tr>');
            $('#tableLogSAP tbody').html('<tr><td colspan="6" class="text-center">Cargando...</td></tr>');
            $('#modalOrderLogs').modal('show');

            $.post("<?= base_url('admin/salesOrdersSAP/getOrderLogsAjax') ?>", csrfData({idOrder: id}), function (res) {
                updateCsrf(res);
                var tbLoc = $('#tableLogLocal tbody').empty();
                var tbSap = $('#tableLogSAP tbody').empty();

                if (!res.localLogs || !res.localLogs.length) {
                    tbLoc.append('<tr><td colspan="5" class="text-center text-muted">Sin eventos registrados.</td></tr>');
                } else {
                    res.localLogs.forEach(function (l) {
                        var diffHtml = '<span class="text-muted">-</span>';
                        if (l.changes && Object.keys(l.changes).length) {
                            diffHtml = '<ul class="mb-0 pl-3 small">';
                            Object.keys(l.changes).forEach(function (k) {
                                var v = l.changes[k];
                                if (v && typeof v === 'object' && ('antes' in v || 'despues' in v)) {
                                    diffHtml += `<li><strong>${escHtml(k)}:</strong> <span class="text-danger">${escHtml(v.antes || '∅')}</span> &rarr; <span class="text-success">${escHtml(v.despues || '∅')}</span></li>`;
                                } else {
                                    diffHtml += `<li><strong>${escHtml(k)}:</strong> ${escHtml(typeof v === 'object' ? JSON.stringify(v) : v)}</li>`;
                                }
                            });
                            diffHtml += '</ul>';
                        }
                        tbLoc.append(`
                            <tr>
                                <td class="text-nowrap small">${escHtml(l.created_at)}</td>
                                <td class="text-center"><span class="badge badge-info">${escHtml(l.action)}</span></td>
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
                                <td class="text-right">${fmtMoney(h.total)}</td>
                                <td>${escHtml(h.comentarios)}</td>
                            </tr>
                        `);
                    });
                }
            }, 'json');
        });

        // =====================================================================
        // 6. MAPA DE RELACIONES INTERACTIVO (TARJETAS ARRASTRABLES + FLECHAS SVG)
        // =====================================================================
        $(document).on('click', '.btnOpenRelMap', function () {
            var id = $(this).data('id');
            var folio = $(this).data('folio');
            $('#lblRelMapFolio').text(folio);
            $('#relMapNodes').html('<div class="p-4 text-center text-muted"><i class="fas fa-spinner fa-spin mr-1"></i> Construyendo mapa de relaciones...</div>');
            $('#relMapSvg').empty();
            $('#modalRelationshipMap').modal('show');

            $.post("<?= base_url('admin/salesOrdersSAP/getRelationshipMapAjax') ?>", csrfData({idOrder: id}), function (res) {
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

        function computeRelMapLevels(nodes, edges) {
            var levels = {};
            var inDegree = {};
            var adj = {};

            nodes.forEach(function (n) {
                levels[n.id] = 0;
                inDegree[n.id] = 0;
                adj[n.id] = [];
            });

            edges.forEach(function (e) {
                if (adj[e.from] && (e.to in inDegree)) {
                    adj[e.from].push(e.to);
                    inDegree[e.to]++;
                }
            });

            var queue = nodes.filter(n => inDegree[n.id] === 0).map(n => n.id);
            if (!queue.length && nodes.length) {
                queue.push(nodes[0].id);
            }

            var visited = 0;
            while (queue.length && visited < nodes.length * 4) {
                var curr = queue.shift();
                visited++;
                (adj[curr] || []).forEach(function (nextId) {
                    if (levels[nextId] < levels[curr] + 1) {
                        levels[nextId] = levels[curr] + 1;
                    }
                    queue.push(nextId);
                });
            }

            return levels;
        }

        function layoutAndRenderRelMap() {
            var $container = $('#relMapNodes').empty();
            relMapState.positions = {};

            if (!relMapState.nodes.length) {
                $container.html('<div class="p-4 text-center text-muted">No se encontraron documentos relacionados.</div>');
                $('#relMapSvg').empty();
                return;
            }

            var levels = computeRelMapLevels(relMapState.nodes, relMapState.edges);
            var columns = {};
            relMapState.nodes.forEach(function (n) {
                var col = levels[n.id] || 0;
                if (!columns[col]) columns[col] = [];
                columns[col].push(n);
            });

            var colKeys = Object.keys(columns).map(Number).sort((a, b) => a - b);
            var colGap = 270;
            var rowGap = 160;
            var maxX = 1100;
            var maxY = 490;

            colKeys.forEach(function (colKey, visualColIdx) {
                columns[colKey].forEach(function (node, rowIdx) {
                    var x = 25 + visualColIdx * colGap;
                    var y = 25 + rowIdx * rowGap;
                    relMapState.positions[node.id] = {x: x, y: y};
                    if (x + 265 > maxX) maxX = x + 265;
                    if (y + 175 > maxY) maxY = y + 175;

                    var folioInternoRow = node.folioInterno
                        ? `<div class="small text-primary font-weight-bold text-truncate" title="Folio Interno: ${escHtml(node.folioInterno)}"><i class="fas fa-tag mr-1"></i>Folio Int.: ${escHtml(node.folioInterno)}</div>`
                        : '';
                    var uuidRow = node.uuid
                        ? `<div class="text-truncate small text-success" title="${escHtml(node.uuid)}"><i class="fas fa-stamp mr-1"></i>${escHtml(node.uuid)}</div>`
                        : '';
                    var totalRow = parseFloat(node.total || 0) > 0
                        ? `<div class="font-weight-bold text-dark">${fmtMoney(node.total)}</div>`
                        : '';

                    var $el = $(`
                        <div class="rel-node ${node.current ? 'rel-current' : ''}" data-node-id="${escHtml(node.id)}"
                             style="left:${x}px; top:${y}px; border-top-color:${escHtml(node.color || '#6c757d')};">
                            <div class="rel-node-header" style="background:${escHtml(node.color || '#6c757d')};">
                                <span>${escHtml(node.group)}</span>
                                <span class="badge badge-light text-dark">${escHtml(node.status || '')}</span>
                            </div>
                            <div class="rel-node-body">
                                <div class="font-weight-bold">Folio: ${escHtml(node.docNum)}</div>
                                ${folioInternoRow}
                                <div class="text-muted small">DocEntry: ${escHtml(node.docEntry)} ${node.fecha ? ' | ' + escHtml(node.fecha) : ''}</div>
                                ${totalRow}
                                ${uuidRow}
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

            $(document).off('.rel_' + nodeId);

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
