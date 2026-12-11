<?= $this->include('julio101290\boilerplate\Views\load\select2') ?>
<?= $this->extend('julio101290\boilerplate\Views\layout\index') ?>

<?= $this->section('css') ?>
<style>
    .dln-form-card {
        border-top: 3px solid #1f6f50;
    }
    .section-title {
        font-size: 0.85rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.03em;
        color: #1f6f50;
        border-bottom: 1px solid #dee2e6;
        padding-bottom: 4px;
        margin-bottom: 10px;
    }
    .form-label-xs {
        font-size: 0.78rem;
        font-weight: 600;
        margin-bottom: 2px;
        color: #495057;
    }
    #tblLines th {
        background-color: #1f6f50;
        color: #ffffff;
        font-size: 0.78rem;
        white-space: nowrap;
        vertical-align: middle;
    }
    #tblLines td {
        vertical-align: middle;
        font-size: 0.80rem;
        padding: 4px 5px;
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
    .box-of-linked {
        background: #f3f0ff;
        border: 1px solid #b197fc;
        border-radius: 5px;
        padding: 8px 10px;
    }
    .box-vales-linked {
        background: #fffbeb;
        border: 1px solid #f59e0b;
        border-radius: 5px;
        padding: 8px 10px;
    }
    .row-stock-low {
        background-color: #fff5f5 !important;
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
<?php
$d = $delivery ?? [];
$ro = !empty($isReadOnly);
$roAttr = $ro ? 'readonly disabled' : '';
$roInput = $ro ? 'readonly' : '';
$synced = ((int) ($d['sapSynced'] ?? 0) === 1);
$numImp = (int) ($d['numImpresion'] ?? 0);
$canPrintNow = $synced && ($numImp === 0 || !empty($canReprint));
?>

<div class="card dln-form-card shadow-sm">
    <div class="card-header py-2">
        <div class="d-flex flex-wrap justify-content-between align-items-center">
            <div>
                <h5 class="mb-0 font-weight-bold text-dark">
                    <i class="fas fa-truck text-success mr-1"></i>
                    <?= esc($title ?? 'Entrega de Mercancía SAP') ?>
                    <span id="hdrTypeBadge" class="ml-2"></span>
                    <?php if ($synced): ?>
                        <span class="badge badge-dark ml-1">SAP #<?= esc(($d['seriesName'] ? $d['seriesName'] . '-' : '') . $d['sapDocNum']) ?></span>
                    <?php else: ?>
                        <span class="badge badge-warning text-dark ml-1">Borrador Local</span>
                    <?php endif; ?>
                </h5>
                <small class="text-muted">
                    Folio Web: <strong id="hdrCodigoWeb">#<?= (int) ($d['codigo'] ?? 0) ?: 'Nuevo' ?></strong>
                    <?php if (!empty($d['baseDocNum'])): ?>
                        | Base: <strong id="hdrBaseLabel">#<?= esc($d['baseDocNum']) ?></strong>
                    <?php else: ?>
                        <span id="hdrBaseLabel"></span>
                    <?php endif; ?>
                </small>
            </div>

            <div class="btn-group flex-wrap mt-2 mt-md-0">
                <a href="<?= base_url('admin/deliveriesSAP') ?>" class="btn btn-outline-secondary btn-sm">
                    <i class="fas fa-arrow-left mr-1"></i> Listado
                </a>

                <?php if (!$ro): ?>
                    <div class="btn-group btn-group-sm ml-1">
                        <button type="button" class="btn btn-info dropdown-toggle" data-toggle="dropdown">
                            <i class="fas fa-copy mr-1"></i> Copiar De
                        </button>
                        <div class="dropdown-menu dropdown-menu-right">
                            <a class="dropdown-item btnOpenCopyFrom" href="#" data-basetype="17">
                                <i class="fas fa-shopping-cart text-primary mr-1"></i> Orden de Venta (ORDR)
                            </a>
                            <a class="dropdown-item btnOpenCopyFrom" href="#" data-basetype="13">
                                <i class="fas fa-boxes text-purple mr-1"></i> Factura de Reserva (OINV)
                            </a>
                            <a class="dropdown-item btnOpenCopyFrom" href="#" data-basetype="23">
                                <i class="fas fa-file-alt text-info mr-1"></i> Oferta de Venta (OQUT)
                            </a>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if ($synced && (($d['status'] ?? '') !== 'CAN')): ?>
                    <?php
                    $printTopUrl = ((int) ($d['id'] ?? 0) > 0) ? base_url('admin/deliveriesSAP/printDelivery/' . (int) $d['id']) : base_url('admin/deliveriesSAP/printSAP/' . (int) ($d['idEmpresa'] ?? 0) . '/' . (int) ($d['sapDocEntry'] ?? 0));
                    ?>
                    <?php if ($canPrintNow): ?>
                        <button type="button" id="btnPrintTop" class="btn btn-danger btn-sm ml-1"
                                data-url="<?= $printTopUrl ?>"
                                data-imp="<?= $numImp ?>">
                            <i class="fas fa-print mr-1"></i>
                            <?= $numImp > 0 ? "Reimprimir ({$numImp})" : 'Imprimir Remisión' ?>
                        </button>
                    <?php else: ?>
                        <button type="button" class="btn btn-secondary btn-sm ml-1" disabled
                                title="Ya impresa (<?= $numImp ?> vez). Requiere permiso deliveriesSAP-reprint.">
                            <i class="fas fa-lock mr-1"></i> Impresa (<?= $numImp ?>)
                        </button>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="card-body">
        <form id="frmDeliverySAP" autocomplete="off">
            <!-- CAMPOS OCULTOS DE CONTROL -->
            <input type="hidden" id="deliveryId" name="id" value="<?= (int) ($d['id'] ?? 0) ?>">
            <input type="hidden" id="deliveryUUID" value="<?= esc($d['UUID'] ?? '') ?>">
            <input type="hidden" id="bplIdSAP" name="bplIdSAP" value="<?= (int) ($d['bplIdSAP'] ?? 0) ?>">
            <input type="hidden" id="seriesName" name="seriesName" value="<?= esc($d['seriesName'] ?? '') ?>">
            <input type="hidden" id="namePriceList" name="namePriceList" value="<?= esc($d['namePriceList'] ?? '') ?>">
            <input type="hidden" id="cardName" name="cardName" value="<?= esc($d['cardName'] ?? '') ?>">
            <input type="hidden" id="rfc" name="rfc" value="<?= esc($d['rfc'] ?? '') ?>">
            <input type="hidden" id="baseType" name="baseType" value="<?= esc($d['baseType'] ?? '') ?>">
            <input type="hidden" id="baseEntry" name="baseEntry" value="<?= esc($d['baseEntry'] ?? '') ?>">
            <input type="hidden" id="baseDocNum" name="baseDocNum" value="<?= esc($d['baseDocNum'] ?? '') ?>">
            <input type="hidden" id="docEntryOV" name="docEntryOV" value="<?= esc($d['docEntryOV'] ?? '') ?>">
            <input type="hidden" id="docNumOV" value="">
            <input type="hidden" id="docNumOF" name="docNumOF" value="<?= esc($d['docNumOF'] ?? '') ?>">
            <input type="hidden" id="ofStatus" name="ofStatus" value="<?= esc($d['ofStatus'] ?? '') ?>">
            <input type="hidden" id="nombreChofer" name="nombreChofer" value="<?= esc($d['nombreChofer'] ?? '') ?>">
            <input type="hidden" id="empBombaName" name="empBombaName" value="<?= esc($d['empBombaName'] ?? '') ?>">
            <input type="hidden" id="nombreAutorizador" name="nombreAutorizador" value="<?= esc($d['nombreAutorizador'] ?? '') ?>">
            <input type="hidden" id="porcIva" name="porcIva" value="<?= esc($d['porcIva'] ?? '16') ?>">
            <input type="hidden" id="sapDocEntry" value="<?= (int) ($d['sapDocEntry'] ?? 0) ?>">

            <!-- =========================================================== -->
            <!-- SECCIÓN 1: CABECERA PRINCIPAL (SAP ODLN)                     -->
            <!-- =========================================================== -->
            <div class="section-title"><i class="fas fa-file-alt mr-1"></i> Datos Generales de la Entrega</div>

            <div class="row">
                <div class="col-md-3 col-sm-6 mb-2">
                    <label class="form-label-xs">Empresa *</label>
                    <select id="idEmpresa" name="idEmpresa" class="form-control form-control-sm" <?= $roAttr ?>>
                        <option value="0">-- Seleccione --</option>
                        <?php foreach (($empresas ?? []) as $emp): ?>
                            <option value="<?= (int) $emp['id'] ?>" <?= ((int) ($d['idEmpresa'] ?? 0) === (int) $emp['id']) ? 'selected' : '' ?>>
                                <?= (int) $emp['id'] ?> - <?= esc($emp['nombre']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-3 col-sm-6 mb-2">
                    <label class="form-label-xs">Sucursal *</label>
                    <select id="idSucursal" name="idSucursal" class="form-control form-control-sm" style="width:100%;" <?= $roAttr ?>>
                        <?php if (!empty($d['idSucursal'])): ?>
                            <option value="<?= (int) $d['idSucursal'] ?>" selected>
                                <?= esc($nombreSucursal ?: ('Sucursal #' . $d['idSucursal'])) ?>
                            </option>
                        <?php else: ?>
                            <option value="0">-- Seleccione Sucursal --</option>
                        <?php endif; ?>
                    </select>
                </div>

                <div class="col-md-2 col-sm-6 mb-2">
                    <label class="form-label-xs">Serie SAP (ODLN)</label>
                    <select id="seriesSAP" name="seriesSAP" class="form-control form-control-sm" <?= $roAttr ?>>
                        <option value="">-- Automática --</option>
                    </select>
                </div>

                <div class="col-md-2 col-sm-6 mb-2">
                    <label class="form-label-xs">Folio Interno</label>
                    <input type="text" id="folioInterno" name="folioInterno" class="form-control form-control-sm"
                           value="<?= esc($d['folioInterno'] ?? '0') ?>" maxlength="15" <?= $roInput ?>>
                </div>

                <div class="col-md-2 col-sm-6 mb-2">
                    <label class="form-label-xs">Tipo Venta</label>
                    <select id="tipoVenta" name="tipoVenta" class="form-control form-control-sm" <?= $roAttr ?>>
                        <option value="C" <?= (($d['tipoVenta'] ?? 'C') === 'C') ? 'selected' : '' ?>>Cliente</option>
                        <option value="I" <?= (($d['tipoVenta'] ?? '') === 'I') ? 'selected' : '' ?>>Interno</option>
                        <option value="E" <?= (($d['tipoVenta'] ?? '') === 'E') ? 'selected' : '' ?>>Externo</option>
                    </select>
                </div>
            </div>

            <div class="row">
                <div class="col-md-4 col-sm-12 mb-2">
                    <label class="form-label-xs">Cliente SAP (OCRD / CRD8) *</label>
                    <select id="cardCode" name="cardCode" class="form-control form-control-sm" style="width:100%;" <?= $roAttr ?>>
                        <?php if (!empty($d['cardCode'])): ?>
                            <option value="<?= esc($d['cardCode']) ?>" selected>
                                <?= esc($d['cardCode'] . ' - ' . ($d['cardName'] ?? '')) ?>
                            </option>
                        <?php endif; ?>
                    </select>
                </div>

                <div class="col-md-2 col-sm-6 mb-2">
                    <label class="form-label-xs">Almacén Cabecera</label>
                    <select id="whsCode" name="whsCode" class="form-control form-control-sm" style="width:100%;" <?= $roAttr ?>>
                        <option value="">-- Almacén --</option>
                    </select>
                </div>

                <div class="col-md-2 col-sm-6 mb-2">
                    <label class="form-label-xs">Proyecto</label>
                    <select id="proyecto" name="proyecto" class="form-control form-control-sm" style="width:100%;" <?= $roAttr ?>>
                        <option value="">-- Ninguno --</option>
                    </select>
                </div>

                <div class="col-md-2 col-sm-6 mb-2">
                    <label class="form-label-xs">Referencia Cliente</label>
                    <input type="text" id="numAtCard" name="numAtCard" class="form-control form-control-sm"
                           value="<?= esc($d['numAtCard'] ?? '') ?>" maxlength="100" <?= $roInput ?>>
                </div>

                <div class="col-md-2 col-sm-6 mb-2">
                    <label class="form-label-xs">Hora Salida (HHMM)</label>
                    <input type="text" id="horaSalida" name="horaSalida" class="form-control form-control-sm"
                           value="<?= esc($d['horaSalida'] ?? date('Hi')) ?>" placeholder="Ej. 0815" maxlength="6" <?= $roInput ?>>
                </div>
            </div>

            <div class="row">
                <div class="col-md-2 col-sm-4 mb-2">
                    <label class="form-label-xs">Fecha Contabilización</label>
                    <input type="date" id="fecha" name="fecha" class="form-control form-control-sm"
                           value="<?= esc(substr((string) ($d['fecha'] ?? date('Y-m-d')), 0, 10)) ?>" <?= $roInput ?>>
                </div>
                <div class="col-md-2 col-sm-4 mb-2">
                    <label class="form-label-xs">Fecha Entrega</label>
                    <input type="date" id="fechaEntrega" name="fechaEntrega" class="form-control form-control-sm"
                           value="<?= esc(substr((string) ($d['fechaEntrega'] ?? date('Y-m-d')), 0, 10)) ?>" <?= $roInput ?>>
                </div>
                <div class="col-md-2 col-sm-4 mb-2">
                    <label class="form-label-xs">Fecha Documento</label>
                    <input type="date" id="fechaDocumento" name="fechaDocumento" class="form-control form-control-sm"
                           value="<?= esc(substr((string) ($d['fechaDocumento'] ?? date('Y-m-d')), 0, 10)) ?>" <?= $roInput ?>>
                </div>
                <div class="col-md-2 col-sm-6 mb-2">
                    <label class="form-label-xs">Lista de Precios</label>
                    <select id="idPriceList" name="idPriceList" class="form-control form-control-sm" <?= $roAttr ?>>
                        <option value="0">-- Por Cliente --</option>
                    </select>
                </div>
                <div class="col-md-2 col-sm-3 mb-2">
                    <label class="form-label-xs">Moneda</label>
                    <select id="moneda" name="moneda" class="form-control form-control-sm" <?= $roAttr ?>>
                        <option value="MXP" <?= (($d['moneda'] ?? 'MXP') === 'MXP') ? 'selected' : '' ?>>MXP</option>
                        <option value="USD" <?= (($d['moneda'] ?? '') === 'USD') ? 'selected' : '' ?>>USD</option>
                    </select>
                </div>
                <div class="col-md-2 col-sm-3 mb-2">
                    <label class="form-label-xs">Tipo Cambio</label>
                    <input type="number" step="0.0001" id="tipoCambio" name="tipoCambio" class="form-control form-control-sm text-right"
                           value="<?= esc($d['tipoCambio'] ?? '1.0000') ?>" <?= $roInput ?>>
                </div>
            </div>

            <!-- =========================================================== -->
            <!-- SECCIÓN 2: OPERACIÓN, DESPACHO, CONCRETO Y VALES            -->
            <!-- =========================================================== -->
            <div class="section-title mt-3"><i class="fas fa-hard-hat mr-1"></i> Operación, Despacho y Vínculos (Concreto / Base Triturada)</div>

            <div class="row">
                <div class="col-md-2 col-sm-6 mb-2">
                    <label class="form-label-xs">Equipo Remi (U_ActivoF)</label>
                    <input type="text" id="activoF" name="activoF" class="form-control form-control-sm"
                           value="<?= esc($d['activoF'] ?? '') ?>" list="dlDim1" maxlength="50" <?= $roInput ?>>
                    <datalist id="dlDim1"></datalist>
                </div>
                <div class="col-md-2 col-sm-6 mb-2">
                    <label class="form-label-xs">Nombre Olla</label>
                    <input type="text" id="nombreOlla" name="nombreOlla" class="form-control form-control-sm"
                           value="<?= esc($d['nombreOlla'] ?? '') ?>" maxlength="40" <?= $roInput ?>>
                </div>
                <div class="col-md-3 col-sm-6 mb-2">
                    <label class="form-label-xs">Chofer / Operador (U_Chofer)</label>
                    <select id="chofer" name="chofer" class="form-control form-control-sm" style="width:100%;" <?= $roAttr ?>>
                        <option value="">-- Ninguno --</option>
                    </select>
                </div>
                <div class="col-md-2 col-sm-6 mb-2">
                    <label class="form-label-xs">Bomba (U_Bomba)</label>
                    <input type="text" id="bomba" name="bomba" class="form-control form-control-sm"
                           value="<?= esc($d['bomba'] ?? '') ?>" maxlength="50" <?= $roInput ?>>
                </div>
                <div class="col-md-3 col-sm-6 mb-2">
                    <label class="form-label-xs">Operador Bomba (U_EmpBomba)</label>
                    <select id="empBomba" name="empBomba" class="form-control form-control-sm" style="width:100%;" <?= $roAttr ?>>
                        <option value="">-- Ninguno --</option>
                    </select>
                </div>
            </div>

            <div class="row">
                <div class="col-md-2 col-sm-4 mb-2">
                    <label class="form-label-xs">Resistencia</label>
                    <input type="text" id="resistencia" name="resistencia" class="form-control form-control-sm"
                           value="<?= esc($d['resistencia'] ?? '') ?>" maxlength="40" <?= $roInput ?>>
                </div>
                <div class="col-md-2 col-sm-4 mb-2">
                    <label class="form-label-xs">Grava MM</label>
                    <input type="text" id="gravaMM" name="gravaMM" class="form-control form-control-sm"
                           value="<?= esc($d['gravaMM'] ?? '') ?>" maxlength="50" <?= $roInput ?>>
                </div>
                <div class="col-md-2 col-sm-4 mb-2">
                    <label class="form-label-xs">Revenimiento</label>
                    <input type="text" id="reveni" name="reveni" class="form-control form-control-sm"
                           value="<?= esc($d['reveni'] ?? '') ?>" maxlength="40" <?= $roInput ?>>
                </div>
                <div class="col-md-2 col-sm-4 mb-2">
                    <label class="form-label-xs">Acepta Desviación</label>
                    <select id="aceptaDesv" name="aceptaDesv" class="form-control form-control-sm" <?= $roAttr ?>>
                        <option value="N" <?= (($d['aceptaDesv'] ?? 'N') !== 'Y') ? 'selected' : '' ?>>NO</option>
                        <option value="Y" <?= (($d['aceptaDesv'] ?? '') === 'Y') ? 'selected' : '' ?>>SI</option>
                    </select>
                </div>
                <div class="col-md-2 col-sm-4 mb-2">
                    <label class="form-label-xs">Autorizar</label>
                    <select id="authorized" name="authorized" class="form-control form-control-sm" <?= $roAttr ?>>
                        <option value="U" <?= (($d['authorized'] ?? 'U') === 'U') ? 'selected' : '' ?>>Sin definir</option>
                        <option value="Y" <?= (($d['authorized'] ?? '') === 'Y') ? 'selected' : '' ?>>Sí</option>
                        <option value="N" <?= (($d['authorized'] ?? '') === 'N') ? 'selected' : '' ?>>No</option>
                    </select>
                </div>
                <div class="col-md-2 col-sm-4 mb-2">
                    <label class="form-label-xs">Cancelar (U_Cancelar)</label>
                    <select id="cancelarFlag" name="cancelarFlag" class="form-control form-control-sm" <?= $roAttr ?>>
                        <option value="N" <?= (($d['cancelarFlag'] ?? 'N') !== 'Y') ? 'selected' : '' ?>>No</option>
                        <option value="Y" <?= (($d['cancelarFlag'] ?? '') === 'Y') ? 'selected' : '' ?>>Sí</option>
                    </select>
                </div>
            </div>

            <!-- CAJAS DE VÍNCULO: CONCRETO (U_DocEntryOF) y BASE TRITURADA (U_JsonVales) -->
            <div class="row mt-1 mb-3">
                <div class="col-md-6 mb-2">
                    <div class="box-of-linked">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="small font-weight-bold text-dark">
                                <i class="fas fa-industry text-primary mr-1"></i> Concreto &mdash; FolioProd (<code>U_DocEntryOF</code>)
                            </span>
                            <span id="ofLinkedStatusBadge"></span>
                        </div>
                        <div class="input-group input-group-sm">
                            <input type="text" id="docEntryOF" name="docEntryOF" class="form-control font-weight-bold"
                                   value="<?= esc($d['docEntryOF'] ?? '') ?>" placeholder="Sin Orden de Fabricación enlazada" readonly>
                            <div class="input-group-append">
                                <button type="button" id="btnViewLinkedOF" class="btn btn-outline-primary" title="Ver detalle de la OF enlazada"
                                        <?= empty($d['docEntryOF']) ? 'disabled' : '' ?>>
                                    <i class="fas fa-eye"></i>
                                </button>
                                <?php if (!$ro): ?>
                                    <button type="button" id="btnSearchPendingOF" class="btn btn-primary" title="Buscar OF pendientes de enlazar">
                                        <i class="fas fa-search mr-1"></i> Buscar OF
                                    </button>
                                    <button type="button" id="btnClearOF" class="btn btn-outline-danger" title="Desvincular OF del borrador"
                                            <?= empty($d['docEntryOF']) ? 'disabled' : '' ?>>
                                        <i class="fas fa-times"></i>
                                    </button>
                                <?php endif; ?>
                            </div>
                        </div>
                        <small id="ofLinkedCaption" class="text-muted d-block mt-1">
                            <?= !empty($d['docNumOF']) ? ('OF SAP #' . esc($d['docNumOF'])) : 'Usa "Generar Producción" o busca una OF ya cerrada/liberada.' ?>
                        </small>
                    </div>
                </div>

                <div class="col-md-6 mb-2">
                    <div class="box-vales-linked">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="small font-weight-bold text-dark">
                                <i class="fas fa-ticket-alt text-warning mr-1"></i> Base Triturada &mdash; Vales (<code>U_JsonVales</code>)
                            </span>
                            <span id="valesCountBadge" class="badge badge-secondary">0 vale(s)</span>
                        </div>
                        <div class="input-group input-group-sm">
                            <input type="text" id="valesSummaryInput" class="form-control" readonly placeholder="Sin vales vinculados">
                            <div class="input-group-append">
                                <button type="button" id="btnOpenVouchersTop" class="btn btn-warning text-dark font-weight-bold">
                                    <i class="fas fa-ticket-alt mr-1"></i> <?= $ro ? 'Ver Vales Usados' : 'Seleccionar Vales' ?>
                                </button>
                            </div>
                        </div>
                        <small id="valesCaption" class="text-muted d-block mt-1">
                            Los vales disponibles se filtran por la Orden de Venta origen en <code>@VALESINFO</code>.
                        </small>
                    </div>
                </div>
            </div>

            <!-- =========================================================== -->
            <!-- SECCIÓN 3: PARTIDAS DE LA ENTREGA (DLN1)                     -->
            <!-- =========================================================== -->
            <div class="d-flex flex-wrap justify-content-between align-items-center mb-2">
                <div class="section-title mb-0 flex-grow-1 mr-2">
                    <i class="fas fa-list mr-1"></i> Contenido / Partidas
                </div>
                <?php if (!$ro): ?>
                    <button type="button" id="btnOpenAddProduct" class="btn btn-success btn-sm">
                        <i class="fas fa-plus mr-1"></i> Agregar Artículo
                    </button>
                <?php endif; ?>
            </div>

            <div class="table-responsive mb-3">
                <table id="tblLines" class="table table-bordered table-striped table-sm w-100">
                    <thead>
                        <tr>
                            <th style="width:30px;">#</th>
                            <th style="min-width:130px;">Artículo</th>
                            <th style="min-width:220px;">Descripción</th>
                            <th style="width:90px;">U.M.</th>
                            <th style="width:105px;">Almacén</th>
                            <th style="width:100px;" class="text-right">Cantidad</th>
                            <th style="width:110px;" class="text-right">Precio Unit.</th>
                            <th style="width:75px;" class="text-right">% Desc.</th>
                            <th style="width:105px;">Impuesto</th>
                            <th style="width:115px;" class="text-right">Total Línea</th>
                            <?php if (!$ro): ?>
                                <th style="width:42px;" class="text-center"></th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody id="tbodyLines">
                        <tr id="emptyLinesRow">
                            <td colspan="<?= $ro ? 10 : 11 ?>" class="text-center text-muted py-3">
                                Sin partidas. Usa <strong>Copiar De</strong> o <strong>Agregar Artículo</strong>.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- =========================================================== -->
            <!-- SECCIÓN 4: DATOS ADICIONALES (PESTAÑAS) + TOTALES            -->
            <!-- =========================================================== -->
            <div class="row">
                <div class="col-md-8 mb-3">
                    <ul class="nav nav-tabs nav-tabs-sm" role="tablist">
                        <li class="nav-item">
                            <a class="nav-link active py-1 px-3 small font-weight-bold" data-toggle="tab" href="#tabObs">
                                Comentarios y Responsables
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link py-1 px-3 small font-weight-bold" data-toggle="tab" href="#tabLogistica">
                                Transporte Externo / Logística
                            </a>
                        </li>
                    </ul>
                    <div class="tab-content border border-top-0 p-2 bg-light rounded-bottom">
                        <div class="tab-pane fade show active" id="tabObs">
                            <div class="row">
                                <div class="col-md-4 mb-2">
                                    <label class="form-label-xs">Empleado de Ventas (SlpCode)</label>
                                    <select id="slpCodeSAP" name="slpCodeSAP" class="form-control form-control-sm" style="width:100%;" <?= $roAttr ?>>
                                        <option value="">-- Enlazado --</option>
                                    </select>
                                </div>
                                <div class="col-md-4 mb-2">
                                    <label class="form-label-xs">Propietario (OwnerCode)</label>
                                    <select id="ownerCodeSAP" name="ownerCodeSAP" class="form-control form-control-sm" style="width:100%;" <?= $roAttr ?>>
                                        <option value="">-- Enlazado --</option>
                                    </select>
                                </div>
                                <div class="col-md-4 mb-2">
                                    <label class="form-label-xs">Autorizador (U_Autorizador)</label>
                                    <select id="autorizador" name="autorizador" class="form-control form-control-sm" style="width:100%;" <?= $roAttr ?>>
                                        <option value="">-- Ninguno --</option>
                                    </select>
                                </div>
                            </div>
                            <div class="form-group mb-0">
                                <label class="form-label-xs">Comentarios / Observaciones (se imprimen en Remisión)</label>
                                <textarea id="observaciones" name="observaciones" rows="2" class="form-control form-control-sm"
                                          maxlength="254" <?= $roInput ?>><?= esc($d['observaciones'] ?? '') ?></textarea>
                            </div>
                        </div>

                        <div class="tab-pane fade" id="tabLogistica">
                            <div class="row">
                                <div class="col-md-4 mb-2">
                                    <label class="form-label-xs">Persona de Contacto</label>
                                    <select id="cntctCode" name="cntctCode" class="form-control form-control-sm" <?= $roAttr ?>>
                                        <option value="">-- Ninguno --</option>
                                    </select>
                                </div>
                                <div class="col-md-4 mb-2">
                                    <label class="form-label-xs">Dir. Facturación (PayToCode)</label>
                                    <select id="payToCode" name="payToCode" class="form-control form-control-sm" <?= $roAttr ?>>
                                        <option value="">-- Default --</option>
                                    </select>
                                </div>
                                <div class="col-md-4 mb-2">
                                    <label class="form-label-xs">Dir. Entrega (ShipToCode)</label>
                                    <select id="shipToCode" name="shipToCode" class="form-control form-control-sm" <?= $roAttr ?>>
                                        <option value="">-- Default --</option>
                                    </select>
                                </div>
                                <div class="col-md-3 mb-1">
                                    <label class="form-label-xs">Placa (U_Placa)</label>
                                    <input type="text" id="placa" name="placa" class="form-control form-control-sm"
                                           value="<?= esc($d['placa'] ?? '') ?>" maxlength="10" <?= $roInput ?>>
                                </div>
                                <div class="col-md-4 mb-1">
                                    <label class="form-label-xs">Equipo Cliente (U_Vehiculo)</label>
                                    <input type="text" id="vehiculo" name="vehiculo" class="form-control form-control-sm"
                                           value="<?= esc($d['vehiculo'] ?? '') ?>" maxlength="100" <?= $roInput ?>>
                                </div>
                                <div class="col-md-5 mb-1">
                                    <label class="form-label-xs">Conductor Externo (U_Conductor)</label>
                                    <input type="text" id="conductor" name="conductor" class="form-control form-control-sm"
                                           value="<?= esc($d['conductor'] ?? '') ?>" maxlength="60" <?= $roInput ?>>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- PANEL DE TOTALES -->
                <div class="col-md-4 mb-3">
                    <table class="table table-sm table-bordered mb-0">
                        <tr>
                            <th width="48%">Subtotal</th>
                            <td class="text-right font-weight-bold" id="lblSubtotal">$0.00</td>
                        </tr>
                        <tr>
                            <th>
                                % Descuento
                                <input type="number" step="0.01" min="0" max="100" id="descuentoPrcnt" name="descuentoPrcnt"
                                       class="form-control form-control-sm d-inline-block text-right ml-1" style="width:70px;"
                                       value="<?= esc($d['descuentoPrcnt'] ?? '0') ?>" <?= $roInput ?>>
                            </th>
                            <td class="text-right text-danger" id="lblDescuento">-$0.00</td>
                        </tr>
                        <tr>
                            <th>Impuesto (IVA)</th>
                            <td class="text-right" id="lblImpuesto">$0.00</td>
                        </tr>
                        <tr class="table-success">
                            <th class="h6 mb-0 font-weight-bold">Total Documento</th>
                            <td class="text-right h6 mb-0 font-weight-bold" id="lblTotal">$0.00</td>
                        </tr>
                    </table>
                </div>
            </div>

            <!-- =========================================================== -->
            <!-- BARRA INFERIOR DE ACCIONES (ESTILO BOTONES ADDON SAP)        -->
            <!-- =========================================================== -->
            <div class="d-flex flex-wrap justify-content-between align-items-center border-top pt-3">
                <div class="mb-2 mb-md-0">
                    <?php if (!$ro && !empty($canProduction)): ?>
                        <button type="button" id="btnGenerarProduccion" class="btn btn-dark btn-sm mr-1">
                            <i class="fas fa-industry mr-1"></i> Generar Producción (Concreto)
                        </button>
                    <?php endif; ?>

                    <?php if (!empty($canVouchers) || $ro): ?>
                        <button type="button" id="btnSeleccionarVales" class="btn btn-warning btn-sm text-dark mr-1">
                            <i class="fas fa-ticket-alt mr-1"></i> <?= $ro ? 'Ver Vales Usados' : 'Seleccionar Vales (Base)' ?>
                        </button>
                    <?php endif; ?>
                </div>

                <div>
                    <?php if (!$ro): ?>
                        <button type="button" id="btnSaveDraft" class="btn btn-primary btn-sm mr-1">
                            <i class="fas fa-save mr-1"></i> Guardar Borrador
                        </button>
                        <?php if (!empty($canSendSap)): ?>
                            <button type="button" id="btnSaveAndSendSap" class="btn btn-success btn-sm">
                                <i class="fas fa-cloud-upload-alt mr-1"></i> Guardar y Enviar a SAP
                            </button>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- ========================================================================= -->
<!-- MODAL 1: COPIAR DE (ORDR=17, OINV RESERVA=13, OQUT=23)                     -->
<!-- ========================================================================= -->
<div class="modal fade" id="modalCopyFrom" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-xl" role="document">
        <div class="modal-content">
            <div class="modal-header bg-info text-white py-2">
                <h6 class="modal-title mb-0" id="copyFromTitle">
                    <i class="fas fa-copy mr-1"></i> Copiar desde Documento Base SAP
                </h6>
                <button type="button" class="close text-white" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="cfBaseType" value="17">
                <div class="row mb-2">
                    <div class="col-md-8">
                        <div class="input-group input-group-sm">
                            <input type="text" id="cfSearchTerm" class="form-control" placeholder="Buscar por Folio SAP, CardCode, Cliente o Referencia...">
                            <div class="input-group-append">
                                <button type="button" id="btnSearchBaseDocs" class="btn btn-info">
                                    <i class="fas fa-search mr-1"></i> Buscar
                                </button>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4 text-right small text-muted pt-1">
                        Filtra automáticamente por sucursal (BPLId) y cliente si ya fue elegido.
                    </div>
                </div>
                <div class="table-responsive" style="max-height:420px; overflow-y:auto;">
                    <table class="table table-sm table-bordered table-hover">
                        <thead class="thead-light">
                            <tr>
                                <th>Folio SAP</th>
                                <th>Fecha</th>
                                <th>Cliente</th>
                                <th>Almacén</th>
                                <th>Referencia / Comentarios</th>
                                <th class="text-right">Total</th>
                                <th class="text-center">Acción</th>
                            </tr>
                        </thead>
                        <tbody id="tbodyBaseDocs"></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ========================================================================= -->
<!-- MODAL 2: BUSCAR Y AGREGAR ARTÍCULO (OITM)                                  -->
<!-- ========================================================================= -->
<div class="modal fade" id="modalSearchProduct" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-xl" role="document">
        <div class="modal-content">
            <div class="modal-header bg-success text-white py-2">
                <h6 class="modal-title mb-0"><i class="fas fa-cubes mr-1"></i> Buscar Artículos SAP</h6>
                <button type="button" class="close text-white" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <div class="modal-body">
                <div class="input-group input-group-sm mb-2">
                    <input type="text" id="prodSearchTerm" class="form-control" placeholder="Código o descripción del artículo...">
                    <div class="input-group-append">
                        <button type="button" id="btnSearchProducts" class="btn btn-success">
                            <i class="fas fa-search mr-1"></i> Buscar
                        </button>
                    </div>
                </div>
                <div class="table-responsive" style="max-height:400px; overflow-y:auto;">
                    <table class="table table-sm table-bordered table-hover">
                        <thead class="thead-light">
                            <tr>
                                <th>Código</th>
                                <th>Descripción</th>
                                <th>Tipo</th>
                                <th>U.M.</th>
                                <th class="text-right">Stock</th>
                                <th class="text-right">Precio</th>
                                <th class="text-center">Agregar</th>
                            </tr>
                        </thead>
                        <tbody id="tbodyProductsSearch"></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ========================================================================= -->
<!-- MODAL 3: GENERAR PRODUCCIÓN DE CONCRETO (CICLO COMPLETO OWOR -> CERRADA)   -->
<!-- ========================================================================= -->
<div class="modal fade" id="modalProduction" tabindex="-1" role="dialog" aria-hidden="true" data-backdrop="static">
    <div class="modal-dialog modal-xl" role="document">
        <div class="modal-content">
            <div class="modal-header bg-dark text-white py-2">
                <h6 class="modal-title mb-0">
                    <i class="fas fa-industry mr-1"></i> Orden de Fabricación de Concreto (Crear &rarr; Liberar &rarr; Reportar &rarr; Cerrar)
                </h6>
                <button type="button" class="close text-white" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="col-md-3 mb-2">
                        <label class="form-label-xs">Artículo Concreto *</label>
                        <input type="text" id="ofItemCode" class="form-control form-control-sm font-weight-bold" readonly>
                    </div>
                    <div class="col-md-5 mb-2">
                        <label class="form-label-xs">Descripción Producto</label>
                        <input type="text" id="ofItemName" class="form-control form-control-sm" readonly>
                    </div>
                    <div class="col-md-2 mb-2">
                        <label class="form-label-xs">Cantidad Planif. *</label>
                        <input type="number" step="0.0001" min="0.0001" id="ofPlannedQty" class="form-control form-control-sm text-right font-weight-bold">
                    </div>
                    <div class="col-md-2 mb-2">
                        <label class="form-label-xs">Almacén Entrada *</label>
                        <select id="ofWarehouse" class="form-control form-control-sm"></select>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-2 mb-2">
                        <label class="form-label-xs">Serie OF (202)</label>
                        <select id="ofSeries" class="form-control form-control-sm">
                            <option value="">-- Automática --</option>
                        </select>
                    </div>
                    <div class="col-md-2 mb-2">
                        <label class="form-label-xs">Fecha Orden</label>
                        <input type="date" id="ofPostDate" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>">
                    </div>
                    <div class="col-md-2 mb-2">
                        <label class="form-label-xs">Fecha Inicio</label>
                        <input type="date" id="ofStartDate" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>">
                    </div>
                    <div class="col-md-2 mb-2">
                        <label class="form-label-xs">Fecha Fin</label>
                        <input type="date" id="ofDueDate" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>">
                    </div>
                    <div class="col-md-4 mb-2">
                        <label class="form-label-xs">Comentarios OF</label>
                        <input type="text" id="ofComments" class="form-control form-control-sm" maxlength="254" placeholder="Observaciones de fabricación...">
                    </div>
                </div>

                <div class="d-flex justify-content-between align-items-center mt-2 mb-1">
                    <span class="small font-weight-bold text-dark">
                        Componentes de la Receta (<code>ITT1</code>) &mdash; puedes ajustar cantidades o almacén antes de fabricar:
                    </span>
                    <button type="button" id="btnResetBom" class="btn btn-outline-secondary btn-xs">
                        <i class="fas fa-undo mr-1"></i> Restablecer Receta
                    </button>
                </div>

                <div class="table-responsive" style="max-height:330px; overflow-y:auto;">
                    <table class="table table-sm table-bordered table-hover mb-0">
                        <thead class="thead-dark">
                            <tr>
                                <th>#</th>
                                <th>Componente</th>
                                <th>Descripción</th>
                                <th class="text-right" style="width:105px;">Ratio Base</th>
                                <th class="text-right" style="width:115px;">Ctd. Req.</th>
                                <th class="text-right">Disponible</th>
                                <th>U.M.</th>
                                <th style="width:105px;">Almacén</th>
                                <th style="width:115px;">Emisión</th>
                                <th class="text-center">Desv.</th>
                            </tr>
                        </thead>
                        <tbody id="tbodyBomComponents"></tbody>
                    </table>
                </div>

                <div class="alert alert-info py-1 px-2 mt-2 mb-0 small">
                    <i class="fas fa-info-circle mr-1"></i>
                    Al dar clic en <strong>Guardar y Cerrar Producción</strong>, el sistema ejecutará automáticamente en SAP Service Layer:
                    <strong>Crear OF &rarr; Liberar &rarr; Emitir manuales (si aplica) &rarr; Recibo de Producción &rarr; Cerrar OF</strong> y asignará el <code>DocEntry</code> resultante en <code>FolioProd (U_DocEntryOF)</code>.
                </div>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Cancelar</button>
                <button type="button" id="btnExecuteProduction" class="btn btn-success btn-sm font-weight-bold">
                    <i class="fas fa-cogs mr-1"></i> Guardar y Cerrar Producción
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ========================================================================= -->
<!-- MODAL 4: BUSCADOR DE ÓRDENES DE FABRICACIÓN PENDIENTES DE ENLAZAR          -->
<!-- ========================================================================= -->
<div class="modal fade" id="modalSearchOF" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-xl" role="document">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white py-2">
                <h6 class="modal-title mb-0">
                    <i class="fas fa-search mr-1"></i> Buscar Órdenes de Fabricación Pendientes de Enlazar
                </h6>
                <button type="button" class="close text-white" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <div class="modal-body">
                <div class="row mb-2">
                    <div class="col-md-3 mb-1">
                        <select id="sofStatus" class="form-control form-control-sm">
                            <option value="L">Solo Cerradas (L)</option>
                            <option value="ALL">Cerradas y Liberadas (L / R)</option>
                        </select>
                    </div>
                    <div class="col-md-3 mb-1">
                        <input type="text" id="sofWhs" class="form-control form-control-sm" placeholder="Filtrar Almacén (opcional)">
                    </div>
                    <div class="col-md-6 mb-1">
                        <div class="input-group input-group-sm">
                            <input type="text" id="sofSearch" class="form-control" placeholder="Buscar por FolioProd (DocEntry), DocNum, Artículo o Comentario...">
                            <div class="input-group-append">
                                <button type="button" id="btnDoSearchOF" class="btn btn-primary">
                                    <i class="fas fa-search mr-1"></i> Buscar
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="table-responsive" style="max-height:400px; overflow-y:auto;">
                    <table class="table table-sm table-bordered table-hover">
                        <thead class="thead-light">
                            <tr>
                                <th>FolioProd (DocEntry)</th>
                                <th>Folio OF</th>
                                <th>Fecha</th>
                                <th>Artículo Concreto</th>
                                <th class="text-right">Compl. / Planif.</th>
                                <th>Almacén</th>
                                <th>Estado</th>
                                <th class="text-center">Enlazar</th>
                            </tr>
                        </thead>
                        <tbody id="tbodyPendingOF"></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ========================================================================= -->
<!-- MODAL 5: VER ORDEN DE FABRICACIÓN ENLAZADA                                 -->
<!-- ========================================================================= -->
<div class="modal fade" id="modalViewOF" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-xl" role="document">
        <div class="modal-content">
            <div class="modal-header text-white py-2" style="background-color:#5a32a3;">
                <h6 class="modal-title mb-0" id="viewOfTitle">
                    <i class="fas fa-industry mr-1"></i> Detalle Orden de Fabricación
                </h6>
                <button type="button" class="close text-white" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <div class="modal-body" id="viewOfBody"></div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<!-- ========================================================================= -->
<!-- MODAL 6: SELECCIÓN / CONSULTA DE VALES (@VALESINFO - BASE TRITURADA)       -->
<!-- ========================================================================= -->
<div class="modal fade" id="modalVouchers" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header bg-warning text-dark py-2">
                <h6 class="modal-title mb-0" id="vouchersModalTitle">
                    <i class="fas fa-ticket-alt mr-1"></i> Selección de Vales (Base Triturada)
                </h6>
                <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <div class="modal-body">
                <?php if (!$ro): ?>
                    <div class="row mb-2">
                        <div class="col-md-7 mb-1">
                            <label class="form-label-xs">Artículo de la Entrega</label>
                            <select id="cmbValArt" class="form-control form-control-sm"></select>
                        </div>
                        <div class="col-md-5 mb-1">
                            <label class="form-label-xs">Buscar # Vale</label>
                            <div class="input-group input-group-sm">
                                <input type="text" id="txtValSearch" class="form-control" placeholder="Folio de vale...">
                                <div class="input-group-append">
                                    <button type="button" id="btnValSearch" class="btn btn-outline-dark">
                                        <i class="fas fa-search"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex justify-content-between align-items-center bg-light border rounded px-2 py-1 mb-2 small">
                        <span>OV Origen: <strong id="lblValOvNum">-</strong> | Límite línea: <strong id="lblValMaxQty">0.00</strong></span>
                        <span>Seleccionado (artículo actual): <strong id="lblValArtSum" class="text-primary">0.00</strong></span>
                    </div>
                <?php endif; ?>

                <div class="table-responsive" style="max-height:340px; overflow-y:auto;">
                    <table class="table table-sm table-bordered table-hover mb-0">
                        <thead class="thead-light">
                            <tr>
                                <?php if (!$ro): ?><th class="text-center" style="width:36px;">Sel</th><?php endif; ?>
                                <th>Code</th>
                                <th>Vale</th>
                                <th>Artículo</th>
                                <th>Descripción</th>
                                <th class="text-right">Cantidad</th>
                            </tr>
                        </thead>
                        <tbody id="tbodyVouchers"></tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer py-2 d-flex justify-content-between">
                <div>
                    <?php if (!$ro): ?>
                        <button type="button" id="btnClearVales" class="btn btn-outline-danger btn-sm">
                            <i class="fas fa-eraser mr-1"></i> Limpiar Selección
                        </button>
                    <?php endif; ?>
                </div>
                <div>
                    <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Cerrar</button>
                    <?php if (!$ro): ?>
                        <button type="button" id="btnApplyVales" class="btn btn-warning text-dark font-weight-bold btn-sm">
                            <i class="fas fa-check mr-1"></i> Vincular Vales (<span id="lblTotalValesCount">0</span>)
                        </button>
                    <?php endif; ?>
                </div>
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
        var isReadOnly = <?= $ro ? 'true' : 'false' ?>;

        var initialDelivery = <?= json_encode($d, JSON_UNESCAPED_UNICODE) ?>;
        var lines = [];
        var catalogs = {
            series: [], seriesOF: [], warehouses: [], priceLists: [],
            taxCodes: [], projects: [], salesPersons: [], employees: [],
            dim1: [], dim2: [], dim3: []
        };

        // Estado de receta en el modal de Producción
        var bomOriginal = [];
        var bomComponents = [];

        // Estado de Vales seleccionados: array de Codes string (formato compatible con U_JsonVales: ["26","29"])
        var selectedValesCodes = [];
        var vouchersCacheByCode = {};

        try {
            var parsedProds = JSON.parse(initialDelivery.productos || '[]');
            if (Array.isArray(parsedProds))
                lines = parsedProds;
        } catch (e) {
            lines = [];
        }

        try {
            var parsedVales = JSON.parse(initialDelivery.jsonVales || '[]');
            if (Array.isArray(parsedVales))
                selectedValesCodes = parsedVales.map(String);
        } catch (e) {
            selectedValesCodes = [];
        }

        function csrfData(obj) {
            var out = obj ? Object.assign({}, obj) : {};
            out[csrfName] = csrfHash;
            return out;
        }

        function updateCsrf(res) {
            if (res && res.token)
                csrfHash = res.token;
        }

        function isSwalConfirmed(r) {
            return Boolean(r && (r.isConfirmed === true || r.value === true));
        }

        function showSwalLoading(titleText, textBody) {
            Swal.fire({
                title: titleText || 'Procesando...',
                text: textBody || '',
                allowOutsideClick: false,
                allowEscapeKey: false,
                showConfirmButton: false
            });
            if (typeof Swal.showLoading === 'function')
                Swal.showLoading();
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

        function fmtMoney(n) {
            return '$' + parseFloat(n || 0).toLocaleString('es-MX', {minimumFractionDigits: 2, maximumFractionDigits: 2});
        }

        function fmtQty(n) {
            return parseFloat(n || 0).toLocaleString('es-MX', {minimumFractionDigits: 2, maximumFractionDigits: 4});
        }

        // =========================================================================
        // 1. INDICADORES DINÁMICOS (CONCRETO / BASE / OF / VALES)
        // =========================================================================

        function detectTypeFromLines() {
            var hasConc = lines.some(function (l) {
                return Boolean(l.isConcreto) || parseInt(l.itmsGrpCod || 0, 10) === 107;
            });
            var hasVales = lines.some(function (l) {
                return Boolean(l.usesVales);
            });
            if (hasConc || parseInt($('#docEntryOF').val() || 0, 10) > 0)
                return 'CONCRETO';
            if (hasVales || selectedValesCodes.length > 0)
                return 'BASE';
            return 'GENERAL';
        }

        function refreshTypeAndActionUI() {
            var tp = detectTypeFromLines();
            var badge = tp === 'CONCRETO'
                    ? '<span class="badge badge-concreto"><i class="fas fa-industry mr-1"></i>Concreto</span>'
                    : (tp === 'BASE'
                            ? '<span class="badge badge-base"><i class="fas fa-ticket-alt mr-1"></i>Base / Vales</span>'
                            : '<span class="badge badge-general">General</span>');
            $('#hdrTypeBadge').html(badge);

            // Estado visual de OF enlazada
            var ofEntry = parseInt($('#docEntryOF').val() || 0, 10);
            var ofNum = $('#docNumOF').val();
            var ofSt = $('#ofStatus').val();
            $('#btnViewLinkedOF').prop('disabled', ofEntry <= 0);
            $('#btnClearOF').prop('disabled', ofEntry <= 0);

            if (ofEntry > 0) {
                var stBadge = ofSt === 'L' ? '<span class="badge badge-success">Cerrada</span>'
                        : (ofSt === 'R' ? '<span class="badge badge-info">Liberada</span>' : '<span class="badge badge-primary">Enlazada</span>');
                $('#ofLinkedStatusBadge').html(stBadge);
                $('#ofLinkedCaption').html('FolioProd: <strong>' + escHtml(ofEntry) + '</strong>' + (ofNum ? (' | OF SAP <strong>#' + escHtml(ofNum) + '</strong>') : ''));
            } else {
                $('#ofLinkedStatusBadge').html('');
                $('#ofLinkedCaption').text('Usa "Generar Producción" o busca una OF ya cerrada/liberada.');
            }

            // Estado visual de Vales
            var vc = selectedValesCodes.length;
            $('#valesCountBadge')
                    .text(vc + ' vale(s)')
                    .toggleClass('badge-warning text-dark', vc > 0)
                    .toggleClass('badge-secondary', vc === 0);
            $('#valesSummaryInput').val(vc > 0 ? ('Codes: ' + selectedValesCodes.join(', ')) : '');
            $('#lblTotalValesCount').text(vc);
        }

        // =========================================================================
        // 2. RENDERIZADO DE TABLA DE PARTIDAS Y CÁLCULO DE TOTALES
        // =========================================================================

        function recalcTotals() {
            var discHdr = Math.max(0, Math.min(100, parseFloat($('#descuentoPrcnt').val() || 0)));
            var sumBefore = 0;
            var sumTax = 0;

            lines.forEach(function (ln) {
                var qty = parseFloat(ln.cantidad || 0);
                var price = parseFloat(ln.precio || 0);
                var disc = Math.max(0, Math.min(100, parseFloat(ln.descuento || 0)));
                var rate = parseFloat(ln.taxRate !== undefined ? ln.taxRate : 16);
                ln.total = Math.round((qty * price * (1 - disc / 100)) * 100) / 100;
                sumBefore += ln.total;
                sumTax += (ln.total * (1 - discHdr / 100)) * (rate / 100);
            });

            var discSum = Math.round((sumBefore * (discHdr / 100)) * 100) / 100;
            var neto = Math.round((sumBefore - discSum) * 100) / 100;
            var imp = Math.round(sumTax * 100) / 100;
            var total = Math.round((neto + imp) * 100) / 100;

            $('#lblSubtotal').text(fmtMoney(neto));
            $('#lblDescuento').text('-' + fmtMoney(discSum));
            $('#lblImpuesto').text(fmtMoney(imp));
            $('#lblTotal').text(fmtMoney(total));
        }

        function buildWhsOptionsHtml(selected) {
            var html = '<option value="">--</option>';
            var found = false;
            (catalogs.warehouses || []).forEach(function (w) {
                var sel = (w.code === selected) ? 'selected' : '';
                if (sel)
                    found = true;
                html += '<option value="' + escHtml(w.code) + '" ' + sel + '>' + escHtml(w.code) + '</option>';
            });
            if (selected && !found) {
                html += '<option value="' + escHtml(selected) + '" selected>' + escHtml(selected) + '</option>';
            }
            return html;
        }

        function buildTaxOptionsHtml(selected) {
            var html = '<option value="">--</option>';
            var found = false;
            (catalogs.taxCodes || []).forEach(function (t) {
                var sel = (t.code === selected) ? 'selected' : '';
                if (sel)
                    found = true;
                html += '<option value="' + escHtml(t.code) + '" data-rate="' + t.rate + '" ' + sel + '>' + escHtml(t.code) + ' (' + t.rate + '%)</option>';
            });
            if (selected && !found) {
                html += '<option value="' + escHtml(selected) + '" data-rate="16" selected>' + escHtml(selected) + '</option>';
            }
            return html;
        }

        function renderLinesTable() {
            var $tb = $('#tbodyLines');
            $tb.empty();

            if (!lines.length) {
                $tb.html('<tr id="emptyLinesRow"><td colspan="' + (isReadOnly ? 10 : 11) + '" class="text-center text-muted py-3">Sin partidas. Usa <strong>Copiar De</strong> o <strong>Agregar Artículo</strong>.</td></tr>');
                recalcTotals();
                refreshTypeAndActionUI();
                return;
            }

            lines.forEach(function (ln, idx) {
                var tags = '';
                if (ln.isConcreto || parseInt(ln.itmsGrpCod || 0, 10) === 107) {
                    tags += ' <span class="badge badge-concreto">Concreto</span>';
                }
                if (ln.usesVales) {
                    tags += ' <span class="badge badge-base">Vales</span>';
                }
                if (ln.baseEntry) {
                    tags += ' <span class="badge badge-light border text-info">Base L' + escHtml(ln.baseLine) + '</span>';
                }

                var maxTitle = ln.maxQty ? ('Máx abierto: ' + ln.maxQty) : '';
                var rowHtml = '<tr data-idx="' + idx + '">'
                        + '<td class="text-center">' + (idx + 1) + '</td>'
                        + '<td><strong>' + escHtml(ln.clave) + '</strong><br>' + tags + '</td>'
                        + '<td>' + (isReadOnly
                                ? escHtml(ln.descripcion)
                                : '<input type="text" class="form-control form-control-sm ln-desc" value="' + escHtml(ln.descripcion) + '">') + '</td>'
                        + '<td class="text-center">' + escHtml(ln.uom || 'PZA') + '</td>'
                        + '<td>' + (isReadOnly
                                ? escHtml(ln.whsCode || '-')
                                : '<select class="form-control form-control-sm ln-whs">' + buildWhsOptionsHtml(ln.whsCode || $('#whsCode').val()) + '</select>') + '</td>'
                        + '<td>' + (isReadOnly
                                ? '<div class="text-right font-weight-bold">' + fmtQty(ln.cantidad) + '</div>'
                                : '<input type="number" step="0.0001" min="0.0001" ' + (ln.maxQty ? ('max="' + ln.maxQty + '"') : '') + ' title="' + escHtml(maxTitle) + '" class="form-control form-control-sm text-right ln-qty" value="' + escHtml(ln.cantidad) + '">') + '</td>'
                        + '<td>' + (isReadOnly
                                ? '<div class="text-right">' + fmtMoney(ln.precio) + '</div>'
                                : '<input type="number" step="0.0001" min="0" class="form-control form-control-sm text-right ln-price" value="' + escHtml(ln.precio) + '">') + '</td>'
                        + '<td>' + (isReadOnly
                                ? '<div class="text-right">' + escHtml(ln.descuento || 0) + '%</div>'
                                : '<input type="number" step="0.01" min="0" max="100" class="form-control form-control-sm text-right ln-disc" value="' + escHtml(ln.descuento || 0) + '">') + '</td>'
                        + '<td>' + (isReadOnly
                                ? escHtml(ln.taxCode || '-')
                                : '<select class="form-control form-control-sm ln-tax">' + buildTaxOptionsHtml(ln.taxCode || 'V16') + '</select>') + '</td>'
                        + '<td class="text-right font-weight-bold ln-total-cell">' + fmtMoney(ln.total) + '</td>';

                if (!isReadOnly) {
                    rowHtml += '<td class="text-center"><button type="button" class="btn btn-outline-danger btn-xs btnRemoveLine" title="Quitar partida"><i class="fas fa-trash"></i></button></td>';
                }
                rowHtml += '</tr>';
                $tb.append(rowHtml);
            });

            recalcTotals();
            refreshTypeAndActionUI();
        }

        $(document).on('input change', '.ln-desc, .ln-whs, .ln-qty, .ln-price, .ln-disc, .ln-tax', function () {
            var $tr = $(this).closest('tr');
            var idx = parseInt($tr.data('idx'), 10);
            var ln = lines[idx];
            if (!ln)
                return;

            ln.descripcion = $tr.find('.ln-desc').val();
            ln.whsCode = $tr.find('.ln-whs').val();

            var qty = parseFloat($tr.find('.ln-qty').val() || 0);
            if (ln.maxQty && qty > parseFloat(ln.maxQty)) {
                qty = parseFloat(ln.maxQty);
                $tr.find('.ln-qty').val(qty);
                Swal.fire({toast: true, position: 'top-end', icon: 'warning', title: 'Cantidad ajustada al saldo abierto (' + qty + ')', showConfirmButton: false, timer: 2000});
            }
            ln.cantidad = qty;
            ln.precio = parseFloat($tr.find('.ln-price').val() || 0);
            ln.descuento = parseFloat($tr.find('.ln-disc').val() || 0);

            var $taxOpt = $tr.find('.ln-tax option:selected');
            ln.taxCode = $tr.find('.ln-tax').val();
            ln.taxRate = parseFloat($taxOpt.data('rate') !== undefined ? $taxOpt.data('rate') : 16);

            recalcTotals();
            $tr.find('.ln-total-cell').text(fmtMoney(ln.total));
        });

        $(document).on('click', '.btnRemoveLine', function () {
            var idx = parseInt($(this).closest('tr').data('idx'), 10);
            lines.splice(idx, 1);
            renderLinesTable();
        });

        $('#descuentoPrcnt').on('input change', recalcTotals);

        // =========================================================================
        // 3. SELECT2 Y CARGA DE CATÁLOGOS SAP
        // =========================================================================

        function populateSelect($el, items, valueKey, labelFn, selectedVal, emptyLabel) {
            var current = (selectedVal !== undefined && selectedVal !== null && String(selectedVal) !== '')
                    ? String(selectedVal)
                    : String($el.val() || '');
            $el.empty();
            if (emptyLabel !== null) {
                $el.append('<option value="">' + escHtml(emptyLabel) + '</option>');
            }
            var found = false;
            (items || []).forEach(function (it) {
                var val = String(it[valueKey]);
                var sel = (val === current);
                if (sel)
                    found = true;
                $el.append($('<option>').val(val).text(labelFn(it)).prop('selected', sel));
            });
            if (current !== '' && current !== '0' && !found) {
                $el.append($('<option>').val(current).text(current).prop('selected', true));
            }
            if ($el.hasClass('select2-hidden-accessible')) {
                $el.trigger('change.select2');
            }
        }

        function loadCatalogsAndContext(onDone) {
            var idEmpresa = parseInt($('#idEmpresa').val() || 0, 10);
            var idSucursal = parseInt($('#idSucursal').val() || 0, 10);
            if (idEmpresa <= 0)
                return;

            $.ajax({
                url: "<?= base_url('admin/deliveriesSAP/getUserContextAjax') ?>",
                type: 'POST',
                dataType: 'json',
                data: csrfData({idEmpresa: idEmpresa, idSucursal: idSucursal}),
                success: function (ctx) {
                    updateCsrf(ctx);
                    if (ctx && !ctx.error) {
                        if (ctx.bplIdSAP)
                            $('#bplIdSAP').val(ctx.bplIdSAP);
                        if (!$('#slpCodeSAP').val() && !initialDelivery.slpCodeSAP && ctx.slpCode) {
                            initialDelivery.slpCodeSAP = ctx.slpCode;
                        }
                        if (!$('#ownerCodeSAP').val() && !initialDelivery.ownerCodeSAP && ctx.ownerCode) {
                            initialDelivery.ownerCodeSAP = ctx.ownerCode;
                        }
                    }

                    $.ajax({
                        url: "<?= base_url('admin/deliveriesSAP/getCatalogsSAPAjax') ?>",
                        type: 'POST',
                        dataType: 'json',
                        data: csrfData({
                            idEmpresa: idEmpresa,
                            idSucursal: idSucursal,
                            bplIdSAP: $('#bplIdSAP').val()
                        }),
                        success: function (res) {
                            updateCsrf(res);
                            if (!res || res.error)
                                return;
                            catalogs = res.catalogs || catalogs;

                            populateSelect($('#seriesSAP'), catalogs.series, 'series', function (s) {
                                return s.seriesName + ' (Sig: ' + s.nextNumber + ')';
                            }, initialDelivery.seriesSAP || '', '-- Automática --');

                            populateSelect($('#ofSeries'), catalogs.seriesOF, 'series', function (s) {
                                return s.seriesName + ' (Sig: ' + s.nextNumber + ')';
                            }, '', '-- Automática --');

                            populateSelect($('#whsCode'), catalogs.warehouses, 'code', function (w) {
                                return w.code + ' - ' + w.name;
                            }, initialDelivery.whsCode || '', '-- Almacén --');

                            populateSelect($('#ofWarehouse'), catalogs.warehouses, 'code', function (w) {
                                return w.code + ' - ' + w.name;
                            }, $('#whsCode').val() || '', null);

                            populateSelect($('#idPriceList'), catalogs.priceLists, 'listNum', function (p) {
                                return p.listNum + ' - ' + p.listName;
                            }, initialDelivery.idPriceList || '', '-- Por Cliente --');

                            populateSelect($('#proyecto'), catalogs.projects, 'code', function (p) {
                                return p.code + ' - ' + p.name;
                            }, initialDelivery.proyecto || '', '-- Ninguno --');

                            populateSelect($('#slpCodeSAP'), catalogs.salesPersons, 'code', function (s) {
                                return s.name;
                            }, initialDelivery.slpCodeSAP || '', '-- Enlazado --');

                            populateSelect($('#ownerCodeSAP'), catalogs.employees, 'code', function (e) {
                                return e.name;
                            }, initialDelivery.ownerCodeSAP || '', '-- Enlazado --');

                            populateSelect($('#chofer'), catalogs.employees, 'code', function (e) {
                                return e.name;
                            }, initialDelivery.chofer || '', '-- Ninguno --');

                            populateSelect($('#empBomba'), catalogs.employees, 'code', function (e) {
                                return e.name;
                            }, initialDelivery.empBomba || '', '-- Ninguno --');

                            populateSelect($('#autorizador'), catalogs.employees, 'code', function (e) {
                                return e.name;
                            }, initialDelivery.autorizador || '', '-- Ninguno --');

                            // Datalist Equipos AF (Dim1)
                            var $dl = $('#dlDim1').empty();
                            (catalogs.dim1 || []).forEach(function (d1) {
                                $dl.append($('<option>').val(d1.code).text(d1.code + ' - ' + d1.name));
                            });

                            renderLinesTable();
                            if (typeof onDone === 'function')
                                onDone();
                        }
                    });
                }
            });
        }

        function loadClientDetails(cardCode) {
            var idEmpresa = parseInt($('#idEmpresa').val() || 0, 10);
            if (!cardCode || idEmpresa <= 0)
                return;

            $.ajax({
                url: "<?= base_url('admin/deliveriesSAP/getClientDataSAPAjax') ?>",
                type: 'POST',
                dataType: 'json',
                data: csrfData({idEmpresa: idEmpresa, cardCode: cardCode}),
                success: function (res) {
                    updateCsrf(res);
                    if (!res || res.error || !res.data)
                        return;
                    var c = res.data;

                    $('#cardName').val(c.cardName || '');
                    $('#rfc').val(c.rfc || '');
                    if (c.listNum > 0 && !$('#idPriceList').val()) {
                        $('#idPriceList').val(String(c.listNum));
                        $('#namePriceList').val(c.listName || '');
                    }
                    if (c.currency && !lines.length) {
                        $('#moneda').val(c.currency);
                    }

                    // Contactos y direcciones
                    populateSelect($('#cntctCode'), c.contacts || [], 'code', function (x) {
                        return x.name;
                    }, initialDelivery.cntctCode || '', '-- Ninguno --');

                    var billItems = (c.billAddresses || []).map(function (a) {
                        return {id: a, text: a};
                    });
                    var shipItems = (c.shipAddresses || []).map(function (a) {
                        return {id: a, text: a};
                    });
                    populateSelect($('#payToCode'), billItems, 'id', function (x) {
                        return x.text;
                    }, initialDelivery.payToCode || c.billToDef || '', '-- Default --');
                    populateSelect($('#shipToCode'), shipItems, 'id', function (x) {
                        return x.text;
                    }, initialDelivery.shipToCode || c.shipToDef || '', '-- Default --');
                }
            });
        }

        if ($.fn.select2) {
            $('#idSucursal').select2({
                width: '100%',
                ajax: {
                    url: "<?= base_url('admin/deliveriesSAP/getBranchesAjax') ?>",
                    type: 'POST',
                    dataType: 'json',
                    delay: 250,
                    data: function (params) {
                        return csrfData({
                            searchTerm: params.term || '',
                            idEmpresa: $('#idEmpresa').val(),
                            allowAll: 0
                        });
                    },
                    processResults: function (res) {
                        updateCsrf(res);
                        return {results: (res && res.results) ? res.results : []};
                    }
                }
            });

            $('#cardCode').select2({
                width: '100%',
                placeholder: 'Buscar cliente por código, nombre o RFC...',
                ajax: {
                    url: "<?= base_url('admin/deliveriesSAP/getClientsSAPAjax') ?>",
                    type: 'POST',
                    dataType: 'json',
                    delay: 250,
                    data: function (params) {
                        return csrfData({
                            searchTerm: params.term || '',
                            idEmpresa: $('#idEmpresa').val(),
                            idSucursal: $('#idSucursal').val(),
                            bplIdSAP: $('#bplIdSAP').val()
                        });
                    },
                    processResults: function (res) {
                        updateCsrf(res);
                        return {results: (res && res.results) ? res.results : []};
                    }
                }
            });

            $('#whsCode, #proyecto, #chofer, #empBomba, #slpCodeSAP, #ownerCodeSAP, #autorizador').select2({width: '100%'});
        }

        $('#idEmpresa').on('change', function () {
            $('#idSucursal').html('<option value="0">-- Seleccione Sucursal --</option>').val('0').trigger('change.select2');
            $('#bplIdSAP').val('0');
            loadCatalogsAndContext();
        });

        $('#idSucursal').on('change', function () {
            loadCatalogsAndContext();
        });

        $('#cardCode').on('change', function () {
            loadClientDetails($(this).val());
        });

        $('#seriesSAP').on('change', function () {
            var txt = $(this).find('option:selected').text();
            $('#seriesName').val(txt ? txt.split(' (')[0].trim() : '');
        });

        $('#idPriceList').on('change', function () {
            var txt = $(this).find('option:selected').text();
            var parts = txt.split(' - ');
            $('#namePriceList').val(parts.length > 1 ? parts.slice(1).join(' - ').trim() : '');
        });

        $('#chofer').on('change', function () {
            $('#nombreChofer').val($(this).val() ? $(this).find('option:selected').text() : '');
        });
        $('#empBomba').on('change', function () {
            $('#empBombaName').val($(this).val() ? $(this).find('option:selected').text() : '');
        });
        $('#autorizador').on('change', function () {
            $('#nombreAutorizador').val($(this).val() ? $(this).find('option:selected').text() : '');
        });

        // =========================================================================
        // 4. COPIAR DE (ORDR=17, OINV RESERVA=13, OQUT=23)
        // =========================================================================

        function searchOpenBaseDocs() {
            var idEmpresa = parseInt($('#idEmpresa').val() || 0, 10);
            var idSucursal = parseInt($('#idSucursal').val() || 0, 10);
            if (idEmpresa <= 0 || idSucursal <= 0) {
                Swal.fire('Atención', 'Selecciona Empresa y Sucursal antes de copiar un documento base.', 'warning');
                return;
            }

            $('#tbodyBaseDocs').html('<tr><td colspan="7" class="text-center py-3"><i class="fas fa-spinner fa-spin"></i> Consultando SAP...</td></tr>');

            $.ajax({
                url: "<?= base_url('admin/deliveriesSAP/getOpenBaseDocsSAPAjax') ?>",
                type: 'POST',
                dataType: 'json',
                data: csrfData({
                    idEmpresa: idEmpresa,
                    idSucursal: idSucursal,
                    bplIdSAP: $('#bplIdSAP').val(),
                    cardCode: $('#cardCode').val() || '',
                    baseType: $('#cfBaseType').val(),
                    searchTerm: $('#cfSearchTerm').val()
                }),
                success: function (res) {
                    updateCsrf(res);
                    if (!res || res.error) {
                        $('#tbodyBaseDocs').html('<tr><td colspan="7" class="text-danger text-center">' + escHtml((res && res.message) || 'Error') + '</td></tr>');
                        return;
                    }
                    var docs = res.docs || [];
                    if (!docs.length) {
                        $('#tbodyBaseDocs').html('<tr><td colspan="7" class="text-muted text-center py-3">Sin documentos abiertos disponibles.</td></tr>');
                        return;
                    }
                    var html = '';
                    docs.forEach(function (doc) {
                        var folio = (doc.seriesName ? (doc.seriesName + '-') : '') + doc.docNum;
                        html += '<tr>'
                                + '<td><span class="badge badge-dark">' + escHtml(folio) + '</span></td>'
                                + '<td class="text-nowrap">' + escHtml(doc.docDate) + '</td>'
                                + '<td><strong>' + escHtml(doc.cardCode) + '</strong> - ' + escHtml(doc.cardName) + '</td>'
                                + '<td>' + escHtml(doc.whsCode || '-') + '</td>'
                                + '<td class="small">' + escHtml(doc.numAtCard || doc.comments || '-') + '</td>'
                                + '<td class="text-right font-weight-bold">' + fmtMoney(doc.docTotal) + '</td>'
                                + '<td class="text-center"><button type="button" class="btn btn-info btn-xs btnSelectBaseDoc" data-entry="' + doc.docEntry + '"><i class="fas fa-check mr-1"></i>Copiar</button></td>'
                                + '</tr>';
                    });
                    $('#tbodyBaseDocs').html(html);
                },
                error: function (xhr) {
                    $('#tbodyBaseDocs').html('<tr><td colspan="7" class="text-danger text-center">' + escHtml(extractAjaxError(xhr)) + '</td></tr>');
                }
            });
        }

        $('.btnOpenCopyFrom').on('click', function (e) {
            e.preventDefault();
            var bt = $(this).data('basetype');
            var titles = {'17': 'Orden de Venta (ORDR)', '13': 'Factura de Reserva (OINV)', '23': 'Oferta de Venta (OQUT)'};
            $('#cfBaseType').val(bt);
            $('#cfSearchTerm').val('');
            $('#copyFromTitle').html('<i class="fas fa-copy mr-1"></i> Copiar desde ' + (titles[String(bt)] || 'Documento Base'));
            $('#modalCopyFrom').modal('show');
            searchOpenBaseDocs();
        });

        $('#btnSearchBaseDocs').on('click', searchOpenBaseDocs);
        $('#cfSearchTerm').on('keypress', function (e) {
            if (e.which === 13) {
                e.preventDefault();
                searchOpenBaseDocs();
            }
        });

        $(document).on('click', '.btnSelectBaseDoc', function () {
            var docEntry = $(this).data('entry');
            var baseType = $('#cfBaseType').val();
            showSwalLoading('Cargando partidas del documento base...');

            $.ajax({
                url: "<?= base_url('admin/deliveriesSAP/getBaseDocLinesSAPAjax') ?>",
                type: 'POST',
                dataType: 'json',
                data: csrfData({
                    idEmpresa: $('#idEmpresa').val(),
                    baseType: baseType,
                    docEntry: docEntry
                }),
                success: function (res) {
                    updateCsrf(res);
                    Swal.close();
                    if (!res || res.error) {
                        Swal.fire('Error', (res && res.message) ? res.message : 'No se pudo copiar el documento.', 'error');
                        return;
                    }
                    var h = res.header || {};
                    lines = res.lines || [];

                    // Poblar cliente en Select2
                    if (h.cardCode) {
                        var opt = new Option(h.cardCode + ' - ' + (h.cardName || ''), h.cardCode, true, true);
                        $('#cardCode').empty().append(opt).trigger('change.select2');
                        $('#cardName').val(h.cardName || '');
                        $('#rfc').val(h.rfc || '');
                        loadClientDetails(h.cardCode);
                    }

                    $('#baseType').val(h.baseType || '');
                    $('#baseEntry').val(h.baseEntry || '');
                    $('#baseDocNum').val(h.baseDocNum || '');
                    $('#docEntryOV').val(h.docEntryOV || '');
                    $('#docNumOV').val(h.docNumOV || '');
                    $('#hdrBaseLabel').html(' | Base: <strong>#' + escHtml(h.baseDocNum) + '</strong>');

                    if (h.whsCode)
                        $('#whsCode').val(h.whsCode).trigger('change.select2');
                    if (h.proyecto)
                        $('#proyecto').val(h.proyecto).trigger('change.select2');
                    if (h.numAtCard)
                        $('#numAtCard').val(h.numAtCard);
                    if (h.moneda)
                        $('#moneda').val(h.moneda);
                    if (h.tipoCambio)
                        $('#tipoCambio').val(h.tipoCambio);
                    if (h.tipoVenta)
                        $('#tipoVenta').val(h.tipoVenta);
                    if (h.descuentoPrcnt !== undefined)
                        $('#descuentoPrcnt').val(h.descuentoPrcnt);
                    if (h.reveni)
                        $('#reveni').val(h.reveni);
                    if (h.gravaMM)
                        $('#gravaMM').val(h.gravaMM);
                    if (h.resistencia)
                        $('#resistencia').val(h.resistencia);
                    if (h.observaciones)
                        $('#observaciones').val(h.observaciones);
                    if (h.slpCode)
                        $('#slpCodeSAP').val(String(h.slpCode)).trigger('change.select2');
                    if (h.ownerCode)
                        $('#ownerCodeSAP').val(String(h.ownerCode)).trigger('change.select2');

                    // Reiniciar selección de vales al cambiar documento base
                    selectedValesCodes = [];
                    renderLinesTable();
                    $('#modalCopyFrom').modal('hide');
                },
                error: function (xhr) {
                    Swal.fire('Error', extractAjaxError(xhr), 'error');
                }
            });
        });

        // =========================================================================
        // 5. BUSCAR Y AGREGAR ARTÍCULOS MANUALMENTE
        // =========================================================================

        function searchProducts() {
            $('#tbodyProductsSearch').html('<tr><td colspan="7" class="text-center py-3"><i class="fas fa-spinner fa-spin"></i> Buscando...</td></tr>');
            $.ajax({
                url: "<?= base_url('admin/deliveriesSAP/getProductsSAPAjax') ?>",
                type: 'POST',
                dataType: 'json',
                data: csrfData({
                    idEmpresa: $('#idEmpresa').val(),
                    listNum: $('#idPriceList').val() || 1,
                    whsCode: $('#whsCode').val() || '',
                    searchTerm: $('#prodSearchTerm').val()
                }),
                success: function (res) {
                    updateCsrf(res);
                    var items = (res && res.results) ? res.results : [];
                    if (!items.length) {
                        $('#tbodyProductsSearch').html('<tr><td colspan="7" class="text-muted text-center py-3">Sin artículos encontrados.</td></tr>');
                        return;
                    }
                    var html = '';
                    items.forEach(function (it, i) {
                        var tp = it.isConcreto ? '<span class="badge badge-concreto">Concreto</span>'
                                : (it.usesVales ? '<span class="badge badge-base">Vales</span>' : '<span class="badge badge-light border">Normal</span>');
                        html += '<tr>'
                                + '<td><strong>' + escHtml(it.itemCode) + '</strong></td>'
                                + '<td>' + escHtml(it.itemName) + '</td>'
                                + '<td>' + tp + '</td>'
                                + '<td>' + escHtml(it.uom) + '</td>'
                                + '<td class="text-right">' + fmtQty(it.onHand) + '</td>'
                                + '<td class="text-right">' + fmtMoney(it.price) + '</td>'
                                + '<td class="text-center"><button type="button" class="btn btn-success btn-xs btnPickProd" data-json="' + escHtml(JSON.stringify(it)) + '"><i class="fas fa-plus"></i></button></td>'
                                + '</tr>';
                    });
                    $('#tbodyProductsSearch').html(html);
                },
                error: function (xhr) {
                    $('#tbodyProductsSearch').html('<tr><td colspan="7" class="text-danger text-center">' + escHtml(extractAjaxError(xhr)) + '</td></tr>');
                }
            });
        }

        $('#btnOpenAddProduct').on('click', function () {
            $('#prodSearchTerm').val('');
            $('#modalSearchProduct').modal('show');
            searchProducts();
        });
        $('#btnSearchProducts').on('click', searchProducts);
        $('#prodSearchTerm').on('keypress', function (e) {
            if (e.which === 13) {
                e.preventDefault();
                searchProducts();
            }
        });

        $(document).on('click', '.btnPickProd', function () {
            var it = $(this).data('json');
            if (typeof it === 'string')
                it = JSON.parse(it);

            lines.push({
                clave: it.itemCode,
                descripcion: it.itemName,
                uom: it.uom || 'PZA',
                whsCode: $('#whsCode').val() || '',
                cantidad: 1,
                precio: parseFloat(it.price || 0),
                descuento: 0,
                taxCode: it.taxCodeAR || 'V16',
                taxRate: 16,
                itmsGrpCod: it.itmsGrpCod || 0,
                isConcreto: Boolean(it.isConcreto),
                usesVales: Boolean(it.usesVales),
                total: parseFloat(it.price || 0),
                baseType: null,
                baseEntry: null,
                baseLine: null
            });

            if (it.isConcreto) {
                if (!$('#reveni').val() && it.reveni)
                    $('#reveni').val(it.reveni);
                if (!$('#gravaMM').val() && it.gravaMM)
                    $('#gravaMM').val(it.gravaMM);
                if (!$('#resistencia').val() && it.resistencia)
                    $('#resistencia').val(it.resistencia);
            }

            renderLinesTable();
            $('#modalSearchProduct').modal('hide');
        });

        // =========================================================================
        // 6. FLUJO CONCRETO: MODAL DE FABRICACIÓN (CANTIDADES EDITABLES) + BUSCADOR OF
        // =========================================================================

        function renderBomTable() {
            var $tb = $('#tbodyBomComponents').empty();
            var planQty = parseFloat($('#ofPlannedQty').val() || 1);

            bomComponents.forEach(function (c, idx) {
                var lowStock = parseFloat(c.plannedQty || 0) > parseFloat(c.available || 0);
                var isDesv = (c.autDesvia === 'Y');
                var desvHtml = isDesv
                        ? '<span class="badge badge-warning text-dark">SI</span>'
                        : '<span class="badge badge-light border text-muted">NO</span>';

                $tb.append(
                        '<tr data-bidx="' + idx + '" class="' + (lowStock ? 'row-stock-low' : '') + '">'
                        + '<td class="text-center">' + (idx + 1) + '</td>'
                        + '<td><strong>' + escHtml(c.itemCode) + '</strong></td>'
                        + '<td>' + escHtml(c.itemName) + '</td>'
                        + '<td><input type="number" step="0.000001" min="0.000001" class="form-control form-control-sm text-right bom-base" value="' + escHtml(c.baseQty) + '"></td>'
                        + '<td><input type="number" step="0.0001" min="0.0001" class="form-control form-control-sm text-right font-weight-bold bom-req" value="' + escHtml(c.plannedQty) + '"></td>'
                        + '<td class="text-right ' + (lowStock ? 'text-danger font-weight-bold' : 'text-success') + '">' + fmtQty(c.available) + '</td>'
                        + '<td class="text-center">' + escHtml(c.uom) + '</td>'
                        + '<td><select class="form-control form-control-sm bom-whs">' + buildWhsOptionsHtml(c.warehouse) + '</select></td>'
                        + '<td><select class="form-control form-control-sm bom-iss">'
                        + '<option value="B" ' + (c.issueType !== 'M' ? 'selected' : '') + '>Notificación</option>'
                        + '<option value="M" ' + (c.issueType === 'M' ? 'selected' : '') + '>Manual</option>'
                        + '</select></td>'
                        + '<td class="text-center bom-desv-cell">' + desvHtml + '</td>'
                        + '</tr>'
                        );
            });
        }

        // Recalcular componentes cuando cambia la Cantidad Planificada de la cabecera OF
        $('#ofPlannedQty').on('input change', function () {
            var newPlan = parseFloat($(this).val() || 0);
            if (newPlan <= 0)
                return;
            bomComponents.forEach(function (c) {
                c.plannedQty = Math.round((parseFloat(c.baseQty || 0) * newPlan) * 10000) / 10000;
            });
            renderBomTable();
        });

        // Edición directa de Ratio Base en fila de receta
        $(document).on('input change', '.bom-base', function () {
            var $tr = $(this).closest('tr');
            var idx = parseInt($tr.data('bidx'), 10);
            var c = bomComponents[idx];
            var planQty = parseFloat($('#ofPlannedQty').val() || 1);
            if (!c || planQty <= 0)
                return;

            c.baseQty = parseFloat($(this).val() || 0);
            c.plannedQty = Math.round((c.baseQty * planQty) * 10000) / 10000;
            c.autDesvia = (Math.abs(c.baseQty - parseFloat(c.origBaseQty || 0)) > 0.0001) ? 'Y' : 'N';

            $tr.find('.bom-req').val(c.plannedQty);
            $tr.find('.bom-desv-cell').html(c.autDesvia === 'Y' ? '<span class="badge badge-warning text-dark">SI</span>' : '<span class="badge badge-light border text-muted">NO</span>');
            $tr.toggleClass('row-stock-low', c.plannedQty > parseFloat(c.available || 0));
        });

        // Edición directa de Cantidad Requerida en fila de receta
        $(document).on('input change', '.bom-req', function () {
            var $tr = $(this).closest('tr');
            var idx = parseInt($tr.data('bidx'), 10);
            var c = bomComponents[idx];
            var planQty = parseFloat($('#ofPlannedQty').val() || 1);
            if (!c || planQty <= 0)
                return;

            c.plannedQty = parseFloat($(this).val() || 0);
            c.baseQty = Math.round((c.plannedQty / planQty) * 1000000) / 1000000;
            c.autDesvia = (Math.abs(c.baseQty - parseFloat(c.origBaseQty || 0)) > 0.0001) ? 'Y' : 'N';

            $tr.find('.bom-base').val(c.baseQty);
            $tr.find('.bom-desv-cell').html(c.autDesvia === 'Y' ? '<span class="badge badge-warning text-dark">SI</span>' : '<span class="badge badge-light border text-muted">NO</span>');
            $tr.toggleClass('row-stock-low', c.plannedQty > parseFloat(c.available || 0));
        });

        $(document).on('change', '.bom-whs', function () {
            var idx = parseInt($(this).closest('tr').data('bidx'), 10);
            if (bomComponents[idx])
                bomComponents[idx].warehouse = $(this).val();
        });

        $(document).on('change', '.bom-iss', function () {
            var idx = parseInt($(this).closest('tr').data('bidx'), 10);
            if (bomComponents[idx])
                bomComponents[idx].issueType = $(this).val();
        });

        $('#btnResetBom').on('click', function () {
            var planQty = parseFloat($('#ofPlannedQty').val() || 1);
            bomComponents = bomOriginal.map(function (c) {
                var copy = Object.assign({}, c);
                copy.baseQty = copy.origBaseQty;
                copy.plannedQty = Math.round((copy.origBaseQty * planQty) * 10000) / 10000;
                copy.autDesvia = 'N';
                return copy;
            });
            renderBomTable();
        });

        // Abrir Modal de Fabricación
        $('#btnGenerarProduccion').on('click', function () {
            var concreteLine = lines.find(function (l) {
                return Boolean(l.isConcreto) || parseInt(l.itmsGrpCod || 0, 10) === 107;
            });

            if (!concreteLine) {
                Swal.fire('Sin artículo de concreto', 'Debe existir al menos un artículo del grupo CONCRETO en las partidas para generar producción.', 'warning');
                return;
            }

            var existingOF = parseInt($('#docEntryOF').val() || 0, 10);
            if (existingOF > 0) {
                Swal.fire({
                    title: 'Ya existe una OF enlazada (' + existingOF + ')',
                    text: '¿Deseas generar una nueva Orden de Fabricación y reemplazar el vínculo en este borrador?',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonText: 'Sí, abrir fabricación',
                    cancelButtonText: 'Cancelar'
                }).then(function (r) {
                    if (isSwalConfirmed(r))
                        openBomModal(concreteLine);
                });
                return;
            }

            openBomModal(concreteLine);
        });

        function openBomModal(concreteLine) {
            var targetWhs = concreteLine.whsCode || $('#whsCode').val() || '';
            showSwalLoading('Cargando receta de concreto (OITT / ITT1)...');

            $.ajax({
                url: "<?= base_url('admin/deliveriesSAP/getBomForProductionAjax') ?>",
                type: 'POST',
                dataType: 'json',
                data: csrfData({
                    idEmpresa: $('#idEmpresa').val(),
                    itemCode: concreteLine.clave,
                    whsCode: targetWhs,
                    plannedQty: concreteLine.cantidad
                }),
                success: function (res) {
                    updateCsrf(res);
                    Swal.close();
                    if (!res || res.error) {
                        Swal.fire('Error cargando receta', (res && res.message) ? res.message : 'Error desconocido', 'error');
                        return;
                    }
                    var h = res.header || {};
                    bomOriginal = (res.components || []).map(function (x) {
                        return Object.assign({}, x);
                    });
                    bomComponents = (res.components || []).map(function (x) {
                        return Object.assign({}, x);
                    });

                    $('#ofItemCode').val(h.itemCode || concreteLine.clave);
                    $('#ofItemName').val(h.itemName || concreteLine.descripcion);
                    $('#ofPlannedQty').val(h.plannedQty || concreteLine.cantidad);
                    populateSelect($('#ofWarehouse'), catalogs.warehouses, 'code', function (w) {
                        return w.code + ' - ' + w.name;
                    }, h.warehouse || targetWhs, null);

                    var docDate = $('#fecha').val() || "<?= date('Y-m-d') ?>";
                    $('#ofPostDate, #ofStartDate, #ofDueDate').val(docDate);
                    $('#ofComments').val('Entrega Web #' + ($('#deliveryId').val() || 'Nueva') + ' - ' + ($('#cardName').val() || ''));

                    renderBomTable();
                    $('#modalProduction').modal('show');
                },
                error: function (xhr) {
                    Swal.fire('Error', extractAjaxError(xhr), 'error');
                }
            });
        }

        // Ejecutar Ciclo Completo de Fabricación (Crear -> Liberar -> Emitir -> Recibo -> Cerrar)
        $('#btnExecuteProduction').on('click', function () {
            var planQty = parseFloat($('#ofPlannedQty').val() || 0);
            if (planQty <= 0) {
                Swal.fire('Atención', 'La cantidad planificada debe ser mayor a cero.', 'warning');
                return;
            }

            var hasDesv = bomComponents.some(function (c) {
                return c.autDesvia === 'Y';
            });
            var confirmText = 'Se ejecutará el ciclo completo en SAP Service Layer (Crear OF, Liberar, Reportar Recibo y Cerrar OF) y se asignará el DocEntry a FolioProd.';
            if (hasDesv) {
                confirmText += ' Hay componentes con cantidades modificadas respecto a la receta (se marcará U_AutDesvia = Y).';
            }

            Swal.fire({
                title: '¿Generar y Cerrar Producción?',
                text: confirmText,
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#28a745',
                confirmButtonText: 'Sí, fabricar y cerrar',
                cancelButtonText: 'Cancelar'
            }).then(function (r) {
                if (!isSwalConfirmed(r))
                    return;

                showSwalLoading('Ejecutando ciclo de fabricación en SAP...', 'Creando OF, liberando, reportando recibo y cerrando...');

                $.ajax({
                    url: "<?= base_url('admin/deliveriesSAP/createProductionOrderAjax') ?>",
                    type: 'POST',
                    dataType: 'json',
                    data: csrfData({
                        idEmpresa: $('#idEmpresa').val(),
                        idSucursal: $('#idSucursal').val(),
                        bplIdSAP: $('#bplIdSAP').val(),
                        idDelivery: $('#deliveryId').val(),
                        itemCode: $('#ofItemCode').val(),
                        plannedQty: planQty,
                        whsCode: $('#ofWarehouse').val(),
                        seriesOF: $('#ofSeries').val(),
                        postDate: $('#ofPostDate').val(),
                        startDate: $('#ofStartDate').val(),
                        dueDate: $('#ofDueDate').val(),
                        project: $('#proyecto').val(),
                        cardCode: $('#cardCode').val(),
                        originNum: $('#baseDocNum').val(),
                        comments: $('#ofComments').val(),
                        components: JSON.stringify(bomComponents)
                    }),
                    success: function (res) {
                        updateCsrf(res);
                        if (!res || res.error) {
                            if (res && res.docEntryOF > 0) {
                                $('#docEntryOF').val(res.docEntryOF);
                                $('#docNumOF').val(res.docNumOF || '');
                                refreshTypeAndActionUI();
                            }
                            Swal.fire('Error en Fabricación', (res && res.message) ? res.message : 'Error en Service Layer', 'error');
                            return;
                        }

                        $('#docEntryOF').val(res.docEntryOF);
                        $('#docNumOF').val(res.docNumOF || '');
                        $('#ofStatus').val(res.ofStatus || 'L');
                        if (hasDesv)
                            $('#aceptaDesv').val('Y');

                        refreshTypeAndActionUI();
                        $('#modalProduction').modal('hide');
                        Swal.fire('Fabricación Completada', res.message, 'success');
                    },
                    error: function (xhr) {
                        Swal.fire('Error', extractAjaxError(xhr), 'error');
                    }
                });
            });
        });

        // Buscador de OF Pendientes de Enlazar
        function searchPendingOF() {
            $('#tbodyPendingOF').html('<tr><td colspan="8" class="text-center py-3"><i class="fas fa-spinner fa-spin"></i> Consultando OWOR...</td></tr>');
            var concreteLine = lines.find(function (l) {
                return Boolean(l.isConcreto) || parseInt(l.itmsGrpCod || 0, 10) === 107;
            });

            $.ajax({
                url: "<?= base_url('admin/deliveriesSAP/searchPendingProductionOrdersAjax') ?>",
                type: 'POST',
                dataType: 'json',
                data: csrfData({
                    idEmpresa: $('#idEmpresa').val(),
                    whsCode: $('#sofWhs').val(),
                    itemCode: '',
                    searchTerm: $('#sofSearch').val() || (concreteLine ? concreteLine.clave : ''),
                    statusFilter: $('#sofStatus').val()
                }),
                success: function (res) {
                    updateCsrf(res);
                    if (!res || res.error) {
                        $('#tbodyPendingOF').html('<tr><td colspan="8" class="text-danger text-center">' + escHtml((res && res.message) || 'Error') + '</td></tr>');
                        return;
                    }
                    var orders = res.orders || [];
                    if (!orders.length) {
                        $('#tbodyPendingOF').html('<tr><td colspan="8" class="text-muted text-center py-3">No se encontraron Órdenes de Fabricación pendientes de enlazar.</td></tr>');
                        return;
                    }
                    var html = '';
                    orders.forEach(function (o) {
                        var folio = (o.seriesName ? (o.seriesName + '-') : '') + o.docNum;
                        var warn = o.inLocalDraftNum > 0 ? '<br><span class="badge badge-warning text-dark">En borrador #' + o.inLocalDraftNum + '</span>' : '';
                        var stCls = o.status === 'L' ? 'badge-success' : 'badge-info';
                        html += '<tr>'
                                + '<td class="font-weight-bold text-primary">' + escHtml(o.docEntry) + warn + '</td>'
                                + '<td><span class="badge badge-dark">' + escHtml(folio) + '</span></td>'
                                + '<td class="text-nowrap">' + escHtml(o.postDate) + '</td>'
                                + '<td><strong>' + escHtml(o.itemCode) + '</strong><br><small>' + escHtml(o.prodName) + '</small></td>'
                                + '<td class="text-right">' + fmtQty(o.cmpltQty) + ' / ' + fmtQty(o.plannedQty) + ' ' + escHtml(o.uom) + '</td>'
                                + '<td>' + escHtml(o.warehouse) + '</td>'
                                + '<td><span class="badge ' + stCls + '">' + escHtml(o.statusLabel) + '</span></td>'
                                + '<td class="text-center"><button type="button" class="btn btn-primary btn-xs btnPickOF" '
                                + 'data-entry="' + o.docEntry + '" data-num="' + o.docNum + '" data-status="' + escHtml(o.status) + '">'
                                + '<i class="fas fa-link mr-1"></i>Enlazar</button></td>'
                                + '</tr>';
                    });
                    $('#tbodyPendingOF').html(html);
                },
                error: function (xhr) {
                    $('#tbodyPendingOF').html('<tr><td colspan="8" class="text-danger text-center">' + escHtml(extractAjaxError(xhr)) + '</td></tr>');
                }
            });
        }

        $('#btnSearchPendingOF').on('click', function () {
            $('#sofWhs').val($('#whsCode').val() || '');
            $('#sofSearch').val('');
            $('#modalSearchOF').modal('show');
            searchPendingOF();
        });
        $('#btnDoSearchOF').on('click', searchPendingOF);
        $('#sofSearch').on('keypress', function (e) {
            if (e.which === 13) {
                e.preventDefault();
                searchPendingOF();
            }
        });

        $(document).on('click', '.btnPickOF', function () {
            $('#docEntryOF').val($(this).data('entry'));
            $('#docNumOF').val($(this).data('num'));
            $('#ofStatus').val($(this).data('status'));
            refreshTypeAndActionUI();
            $('#modalSearchOF').modal('hide');
            Swal.fire({toast: true, position: 'top-end', icon: 'success', title: 'OF #' + $(this).data('num') + ' enlazada (FolioProd: ' + $(this).data('entry') + ')', showConfirmButton: false, timer: 2200});
        });

        $('#btnClearOF').on('click', function () {
            $('#docEntryOF, #docNumOF, #ofStatus').val('');
            refreshTypeAndActionUI();
        });

        // Ver OF enlazada desde el formulario
        $('#btnViewLinkedOF').on('click', function () {
            var ofEntry = parseInt($('#docEntryOF').val() || 0, 10);
            if (ofEntry <= 0)
                return;

            $('#viewOfTitle').html('<i class="fas fa-industry mr-1"></i> Orden de Fabricación (FolioProd: ' + ofEntry + ')');
            $('#viewOfBody').html('<div class="text-center py-4"><i class="fas fa-spinner fa-spin fa-2x text-muted"></i></div>');
            $('#modalViewOF').modal('show');

            $.ajax({
                url: "<?= base_url('admin/deliveriesSAP/getLinkedProductionOrderAjax') ?>",
                type: 'POST',
                dataType: 'json',
                data: csrfData({
                    idDelivery: $('#deliveryId').val(),
                    docEntryOF: ofEntry,
                    idEmpresa: $('#idEmpresa').val()
                }),
                success: function (res) {
                    updateCsrf(res);
                    if (!res || res.error) {
                        $('#viewOfBody').html('<div class="alert alert-danger">' + escHtml((res && res.message) || 'Error') + '</div>');
                        return;
                    }
                    var h = res.header || {};
                    var comps = res.components || [];
                    var html = '<p class="mb-2"><strong>OF #' + escHtml((h.seriesName ? h.seriesName + '-' : '') + h.docNum) + '</strong>'
                            + ' | Producto: <strong>' + escHtml(h.itemCode) + '</strong> - ' + escHtml(h.prodName)
                            + ' | Compl: <strong class="text-success">' + fmtQty(h.cmpltQty) + '</strong> / ' + fmtQty(h.plannedQty)
                            + ' | Almacén: <strong>' + escHtml(h.warehouse) + '</strong> | Estado: <span class="badge badge-success">' + escHtml(h.statusLabel) + '</span></p>';

                    html += '<table class="table table-sm table-bordered"><thead><tr class="bg-light">'
                            + '<th>Componente</th><th>Descripción</th><th class="text-right">Req.</th><th class="text-right">Consumido</th><th>Almacén</th><th>Emisión</th><th class="text-center">Desv.</th></tr></thead><tbody>';
                    comps.forEach(function (c) {
                        html += '<tr><td><strong>' + escHtml(c.itemCode) + '</strong></td><td>' + escHtml(c.itemName) + '</td>'
                                + '<td class="text-right">' + fmtQty(c.plannedQty) + '</td><td class="text-right text-success font-weight-bold">' + fmtQty(c.issuedQty) + '</td>'
                                + '<td>' + escHtml(c.warehouse) + '</td><td>' + escHtml(c.issueType) + '</td><td class="text-center">' + escHtml(c.autDesvia) + '</td></tr>';
                    });
                    html += '</tbody></table>';
                    $('#viewOfBody').html(html);
                },
                error: function (xhr) {
                    $('#viewOfBody').html('<div class="alert alert-danger">' + escHtml(extractAjaxError(xhr)) + '</div>');
                }
            });
        });

        // =========================================================================
        // 7. FLUJO BASE TRITURADA: MODAL SELECCIÓN / CONSULTA DE VALES (@VALESINFO)
        // =========================================================================

        function getMaxQtyForItem(itemCode) {
            var total = 0;
            lines.forEach(function (ln) {
                if (ln.clave === itemCode)
                    total += parseFloat(ln.cantidad || 0);
            });
            return total;
        }

        function updateVoucherModalTotals() {
            var art = $('#cmbValArt').val();
            var sum = 0;
            $('#tbodyVouchers .chk-vale:checked').each(function () {
                sum += parseFloat($(this).data('cant') || 0);
            });
            $('#lblValArtSum').text(fmtQty(sum));
            $('#lblValMaxQty').text(fmtQty(getMaxQtyForItem(art)));
            $('#lblTotalValesCount').text(selectedValesCodes.length);
        }

        function loadAvailableVouchers() {
            var itemCode = $('#cmbValArt').val();
            if (!itemCode)
                return;

            $('#tbodyVouchers').html('<tr><td colspan="6" class="text-center py-3"><i class="fas fa-spinner fa-spin"></i> Consultando @VALESINFO...</td></tr>');

            $.ajax({
                url: "<?= base_url('admin/deliveriesSAP/getAvailableVouchersAjax') ?>",
                type: 'POST',
                dataType: 'json',
                data: csrfData({
                    idEmpresa: $('#idEmpresa').val(),
                    idDelivery: $('#deliveryId').val(),
                    itemCode: itemCode,
                    baseType: $('#baseType').val(),
                    baseEntry: $('#baseEntry').val(),
                    docEntryOV: $('#docEntryOV').val(),
                    docNumOV: $('#docNumOV').val(),
                    searchTerm: $('#txtValSearch').val(),
                    selectedCodes: JSON.stringify(selectedValesCodes)
                }),
                success: function (res) {
                    updateCsrf(res);
                    if (!res || res.error) {
                        $('#tbodyVouchers').html('<tr><td colspan="6" class="text-danger text-center">' + escHtml((res && res.message) || 'Error') + '</td></tr>');
                        return;
                    }
                    if (res.docEntryOV)
                        $('#docEntryOV').val(res.docEntryOV);
                    if (res.docNumOV)
                        $('#docNumOV').val(res.docNumOV);
                    $('#lblValOvNum').text(res.docNumOV || '-');

                    var rows = res.vouchers || [];
                    if (!rows.length) {
                        $('#tbodyVouchers').html('<tr><td colspan="6" class="text-muted text-center py-3">Sin vales disponibles para este artículo / OV.</td></tr>');
                        updateVoucherModalTotals();
                        return;
                    }

                    var html = '';
                    rows.forEach(function (v) {
                        vouchersCacheByCode[v.code] = v;
                        var checked = selectedValesCodes.indexOf(String(v.code)) !== -1 ? 'checked' : '';
                        var warn = v.inOtherDraftNum > 0 ? ' <span class="badge badge-warning text-dark">En borrador #' + v.inOtherDraftNum + '</span>' : '';
                        html += '<tr>'
                                + '<td class="text-center"><input type="checkbox" class="chk-vale" value="' + escHtml(v.code) + '" data-cant="' + v.cantidad + '" ' + checked + '></td>'
                                + '<td><code>' + escHtml(v.code) + '</code></td>'
                                + '<td class="font-weight-bold">' + escHtml(v.vale) + warn + '</td>'
                                + '<td>' + escHtml(v.itemCode) + '</td>'
                                + '<td>' + escHtml(v.itemName) + '</td>'
                                + '<td class="text-right font-weight-bold">' + fmtQty(v.cantidad) + '</td>'
                                + '</tr>';
                    });
                    $('#tbodyVouchers').html(html);
                    updateVoucherModalTotals();
                },
                error: function (xhr) {
                    $('#tbodyVouchers').html('<tr><td colspan="6" class="text-danger text-center">' + escHtml(extractAjaxError(xhr)) + '</td></tr>');
                }
            });
        }

        function openVouchersModal() {
            if (isReadOnly) {
                $('#vouchersModalTitle').html('<i class="fas fa-ticket-alt mr-1"></i> Vales Usados en la Entrega');
                $('#tbodyVouchers').html('<tr><td colspan="5" class="text-center py-3"><i class="fas fa-spinner fa-spin"></i> Consultando...</td></tr>');
                $('#modalVouchers').modal('show');

                $.ajax({
                    url: "<?= base_url('admin/deliveriesSAP/getUsedVouchersAjax') ?>",
                    type: 'POST',
                    dataType: 'json',
                    data: csrfData({
                        idDelivery: $('#deliveryId').val(),
                        idEmpresa: $('#idEmpresa').val(),
                        sapDocEntry: $('#sapDocEntry').val()
                    }),
                    success: function (res) {
                        updateCsrf(res);
                        if (!res || res.error) {
                            $('#tbodyVouchers').html('<tr><td colspan="5" class="text-danger text-center py-3">' + escHtml((res && res.message) || 'Error al consultar vales.') + '</td></tr>');
                            return;
                        }
                        var rows = res.vouchers || [];
                        if (!rows.length) {
                            $('#tbodyVouchers').html('<tr><td colspan="5" class="text-muted text-center py-3">Sin vales vinculados.</td></tr>');
                            return;
                        }
                        var html = '';
                        rows.forEach(function (v) {
                            html += '<tr><td><code>' + escHtml(v.code) + '</code></td><td class="font-weight-bold">' + escHtml(v.vale) + '</td>'
                                    + '<td>' + escHtml(v.itemCode) + '</td><td>' + escHtml(v.itemName) + '</td><td class="text-right font-weight-bold">' + fmtQty(v.cantidad) + '</td></tr>';
                        });
                        $('#tbodyVouchers').html(html);
                    },
                    error: function (xhr) {
                        $('#tbodyVouchers').html('<tr><td colspan="5" class="text-danger text-center py-3">' + escHtml(extractAjaxError(xhr)) + '</td></tr>');
                    }
                });
                return;
            }

            if (!lines.length) {
                Swal.fire('Atención', 'Primero carga partidas desde una Orden de Venta o Factura de Reserva.', 'warning');
                return;
            }

            // Llenar combo con artículos únicos de la entrega
            var seen = {};
            var $cmb = $('#cmbValArt').empty();
            lines.forEach(function (ln) {
                if (!seen[ln.clave]) {
                    seen[ln.clave] = true;
                    var qtySum = getMaxQtyForItem(ln.clave);
                    $cmb.append($('<option>').val(ln.clave).text(ln.clave + ' - ' + ln.descripcion + ' (Cant: ' + fmtQty(qtySum) + ')'));
                }
            });

            $('#txtValSearch').val('');
            $('#modalVouchers').modal('show');
            loadAvailableVouchers();
        }

        $('#btnSeleccionarVales, #btnOpenVouchersTop').on('click', openVouchersModal);
        $('#cmbValArt').on('change', loadAvailableVouchers);
        $('#btnValSearch').on('click', loadAvailableVouchers);
        $('#txtValSearch').on('keypress', function (e) {
            if (e.which === 13) {
                e.preventDefault();
                loadAvailableVouchers();
            }
        });

        $(document).on('change', '.chk-vale', function () {
            var code = String($(this).val());
            var art = $('#cmbValArt').val();
            var maxQty = getMaxQtyForItem(art);

            if ($(this).is(':checked')) {
                var sum = 0;
                $('#tbodyVouchers .chk-vale:checked').each(function () {
                    sum += parseFloat($(this).data('cant') || 0);
                });
                if (sum > maxQty + 0.0001) {
                    $(this).prop('checked', false);
                    Swal.fire('Saldo excedido', 'La cantidad seleccionada (' + fmtQty(sum) + ') supera la cantidad de la entrega (' + fmtQty(maxQty) + ').', 'warning');
                    return;
                }
                if (selectedValesCodes.indexOf(code) === -1)
                    selectedValesCodes.push(code);
            } else {
                selectedValesCodes = selectedValesCodes.filter(function (c) {
                    return c !== code;
                });
            }

            updateVoucherModalTotals();
        });

        $('#btnClearVales').on('click', function () {
            selectedValesCodes = [];
            $('#tbodyVouchers .chk-vale').prop('checked', false);
            updateVoucherModalTotals();
        });

        $('#btnApplyVales').on('click', function () {
            refreshTypeAndActionUI();
            $('#modalVouchers').modal('hide');
            Swal.fire({toast: true, position: 'top-end', icon: 'success', title: selectedValesCodes.length + ' vale(s) vinculado(s) al borrador', showConfirmButton: false, timer: 1800});
        });

        // =========================================================================
        // 8. GUARDAR BORRADOR / GUARDAR Y ENVIAR A SAP / IMPRIMIR
        // =========================================================================

        function collectFormPayload() {
            var data = {};
            $('#frmDeliverySAP').serializeArray().forEach(function (f) {
                data[f.name] = f.value;
            });
            data.productos = JSON.stringify(lines);
            data.jsonVales = JSON.stringify(selectedValesCodes);
            return csrfData(data);
        }

        function saveDraft(onSuccess) {
            if (!lines.length) {
                Swal.fire('Sin partidas', 'Debes agregar al menos una partida a la entrega.', 'warning');
                return;
            }
            if (!$('#cardCode').val()) {
                Swal.fire('Cliente requerido', 'Debes seleccionar un Cliente SAP.', 'warning');
                return;
            }

            showSwalLoading('Guardando borrador de Entrega...');

            $.ajax({
                url: "<?= base_url('admin/deliveriesSAP/save') ?>",
                type: 'POST',
                dataType: 'json',
                data: collectFormPayload(),
                success: function (res) {
                    updateCsrf(res);
                    if (!res || res.error) {
                        Swal.fire('Error al guardar', (res && res.message) ? res.message : 'Error desconocido', 'error');
                        return;
                    }
                    $('#deliveryId').val(res.id);
                    $('#deliveryUUID').val(res.UUID);
                    $('#hdrCodigoWeb').text('#' + res.codigo);

                    if (typeof onSuccess === 'function') {
                        onSuccess(res);
                    } else {
                        Swal.fire('Guardado', res.message, 'success');
                    }
                },
                error: function (xhr) {
                    Swal.fire('Error al guardar', extractAjaxError(xhr), 'error');
                }
            });
        }

        $('#btnSaveDraft').on('click', function () {
            saveDraft();
        });

        $('#btnSaveAndSendSap').on('click', function () {
            Swal.fire({
                title: '¿Guardar y Enviar Entrega a SAP?',
                text: 'Se guardará el borrador y se creará la Entrega oficial (ODLN) en SAP Service Layer.',
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#28a745',
                confirmButtonText: 'Sí, enviar a SAP',
                cancelButtonText: 'Cancelar'
            }).then(function (r) {
                if (!isSwalConfirmed(r))
                    return;

                saveDraft(function (saved) {
                    showSwalLoading('Enviando Entrega a SAP Service Layer...');
                    $.ajax({
                        url: "<?= base_url('admin/deliveriesSAP/sendToSAP') ?>",
                        type: 'POST',
                        dataType: 'json',
                        data: csrfData({idDelivery: saved.id}),
                        success: function (res) {
                            updateCsrf(res);
                            if (!res || res.error) {
                                Swal.fire('SAP rechazó la Entrega', (res && res.message) ? res.message : 'Error desconocido', 'error');
                                return;
                            }
                            Swal.fire('Entrega Creada en SAP', res.message, 'success').then(function () {
                                window.location.href = "<?= base_url('admin/deliveriesSAP/edit') ?>/" + encodeURIComponent(saved.UUID);
                            });
                        },
                        error: function (xhr) {
                            Swal.fire('Error al enviar a SAP', extractAjaxError(xhr), 'error');
                        }
                    });
                });
            });
        });

        $('#btnPrintTop').on('click', function () {
            var url = $(this).data('url');
            var imp = parseInt($(this).data('imp') || 0, 10);
            Swal.fire({
                title: imp > 0 ? '¿Reimprimir Remisión?' : '¿Imprimir Remisión Media Carta?',
                text: imp > 0
                        ? 'Esta remisión ya fue impresa ' + imp + ' vez/veces. Se registrará una reimpresión en SAP.'
                        : 'Se registrará la 1ra impresión en SAP. Después solo usuarios con permiso podrán reimprimir.',
                icon: imp > 0 ? 'warning' : 'question',
                showCancelButton: true,
                confirmButtonColor: '#1f6f50',
                confirmButtonText: 'Sí, abrir PDF',
                cancelButtonText: 'Cancelar'
            }).then(function (r) {
                if (!isSwalConfirmed(r))
                    return;
                window.open(url, '_blank');
                setTimeout(function () {
                    window.location.reload();
                }, 2200);
            });
        });

        // =========================================================================
        // INICIALIZACIÓN
        // =========================================================================
        renderLinesTable();
        refreshTypeAndActionUI();
        loadCatalogsAndContext(function () {
            if (initialDelivery.cardCode) {
                loadClientDetails(initialDelivery.cardCode);
            }
        });
    })();
</script>
<?= $this->endSection() ?>