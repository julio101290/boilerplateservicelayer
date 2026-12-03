<?= $this->include('julio101290\boilerplate\Views\load\select2') ?>
<?= $this->extend('julio101290\boilerplate\Views\layout\index') ?>

<?php
$cat = strtoupper((string) ($invoice['docCategory'] ?? 'INV'));
$isReadOnly = !empty($isReadOnly);
$isSynced = ((int) ($invoice['sapSynced'] ?? 0) === 1);
$roAttr = $isReadOnly ? 'readonly disabled' : '';
$roInput = $isReadOnly ? 'readonly' : '';
$hasBase = !empty($invoice['baseDocNum']);

$accentColor = '#a82020';
if ($cat === 'RES') {
    $accentColor = '#6f42c1';
} elseif ($cat === 'DPM') {
    $accentColor = '#17a2b8';
} elseif ($cat === 'CN') {
    $accentColor = '#d39e00';
}

// Tipos de documento permitidos en "Copiar de" según la categoría activa
$copyFromOptions = [
    'INV' => [
        ['type' => 17, 'label' => 'Orden de Venta (ORDR)'],
        ['type' => 15, 'label' => 'Entrega (ODLN)'],
        ['type' => 23, 'label' => 'Oferta de Venta (OQUT)'],
    ],
    'RES' => [
        ['type' => 17, 'label' => 'Orden de Venta (ORDR)'],
        ['type' => 23, 'label' => 'Oferta de Venta (OQUT)'],
    ],
    'DPM' => [
        ['type' => 17, 'label' => 'Orden de Venta (ORDR)'],
        ['type' => 23, 'label' => 'Oferta de Venta (OQUT)'],
    ],
    'CN' => [
        ['type' => 13, 'label' => 'Factura de Deudores / Reserva (OINV)'],
    ],
];
$allowedBaseSources = $copyFromOptions[$cat] ?? $copyFromOptions['INV'];
?>

<?= $this->section('css') ?>
<style>
    .inv-form-card {
        border-top: 3px solid <?= $accentColor ?>;
    }
    .section-title {
        font-size: 0.78rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.4px;
        color: <?= $accentColor ?>;
        border-bottom: 1px solid #e9ecef;
        padding-bottom: 3px;
        margin-bottom: 8px;
    }
    .form-label-xs {
        font-size: 0.75rem;
        font-weight: 600;
        margin-bottom: 2px;
        color: #343a40;
    }
    #tblLines th {
        background-color: <?= $accentColor ?>;
        color: #ffffff;
        font-size: 0.76rem;
        white-space: nowrap;
        padding: 5px 6px;
    }
    #tblLines td {
        padding: 3px 4px;
        vertical-align: middle;
        font-size: 0.78rem;
    }
    #tblLines input.form-control-sm,
    #tblLines select.form-control-sm {
        font-size: 0.76rem;
        padding: 2px 5px;
        height: calc(1.5em + 0.35rem + 2px);
    }
    .totals-box th {
        background-color: #f4f6f9;
        font-size: 0.8rem;
        width: 48%;
        vertical-align: middle;
    }
    .totals-box td {
        font-size: 0.84rem;
        vertical-align: middle;
    }
    .totals-box .total-grand th {
        background-color: <?= $accentColor ?>;
        color: #ffffff;
        font-size: 0.9rem;
    }
    .totals-box .total-grand td {
        font-size: 0.96rem;
        font-weight: 700;
        color: <?= $accentColor ?>;
    }
    .cp-highlight {
        border: 2px solid #dc3545 !important;
        background-color: #fff8f8 !important;
        font-weight: 700;
        letter-spacing: 1px;
    }
    .nav-tabs .nav-link.active {
        font-weight: 700;
        border-top: 2px solid <?= $accentColor ?>;
        color: <?= $accentColor ?>;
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

<div class="card inv-form-card shadow-sm">
    <!-- BARRA SUPERIOR -->
    <div class="card-header py-2 d-flex flex-wrap justify-content-between align-items-center">
        <div class="d-flex align-items-center flex-wrap">
            <h5 class="mb-0 font-weight-bold text-dark mr-2">
                <i class="fas fa-file-invoice-dollar mr-1" style="color: <?= $accentColor ?>;"></i>
                <?= esc($docMeta['label'] ?? 'Factura SAP') ?>
                <?php if (!empty($invoice['codigo'])): ?>
                    #<?= (int) $invoice['codigo'] ?>
                <?php endif; ?>
            </h5>
            <?php if ($isSynced): ?>
                <span class="badge badge-success mr-1">
                    <i class="fas fa-check-circle mr-1"></i>SAP #<?= esc(($invoice['seriesName'] ? $invoice['seriesName'] . '-' : '') . $invoice['sapDocNum']) ?>
                </span>
                <?php if (!empty($invoice['folioFiscal'])): ?>
                    <span class="badge badge-primary mr-1" title="UUID SAT">
                        <i class="fas fa-stamp mr-1"></i><?= esc(substr((string) $invoice['folioFiscal'], 0, 18)) ?>...
                    </span>
                <?php elseif (!empty($invoice['errorTimbrado'])): ?>
                    <span class="badge badge-danger mr-1">
                        <i class="fas fa-exclamation-triangle mr-1"></i>Error Timbrado
                    </span>
                <?php endif; ?>
            <?php else: ?>
                <span class="badge badge-warning text-dark">
                    <i class="fas fa-edit mr-1"></i>Borrador Local
                </span>
            <?php endif; ?>
        </div>

        <div class="mt-2 mt-md-0">
            <?php if (!$isReadOnly): ?>
                <button type="button" id="btnOpenCopyFromTop" class="btn btn-info btn-sm">
                    <i class="fas fa-copy mr-1"></i> Copiar de...
                </button>
            <?php elseif ($isSynced): ?>
                <button type="button" id="btnRefreshTimbradoForm" class="btn btn-outline-success btn-sm">
                    <i class="fas fa-sync-alt mr-1"></i> Refrescar Timbrado SAT
                </button>
                <a href="<?= base_url('admin/invoicesSAP/printInvoice/' . (int) $invoice['id']) ?>" target="_blank" class="btn btn-danger btn-sm ml-1">
                    <i class="fas fa-file-pdf mr-1"></i> Imprimir PDF
                </a>
            <?php endif; ?>
            <a href="<?= base_url('admin/invoicesSAP') ?>" class="btn btn-secondary btn-sm ml-1">
                <i class="fas fa-arrow-left mr-1"></i> Volver al Listado
            </a>
        </div>
    </div>

    <div class="card-body py-2">
        <form id="frmInvoiceSAP" autocomplete="off">
            <!-- CAMPOS OCULTOS DE CONTROL -->
            <input type="hidden" id="idInvoice" name="id" value="<?= (int) ($invoice['id'] ?? 0) ?>">
            <input type="hidden" id="uuidInvoice" value="<?= esc($invoice['UUID'] ?? '') ?>">
            <input type="hidden" id="docCategory" name="docCategory" value="<?= esc($cat) ?>">
            <input type="hidden" id="bplIdSAP" name="bplIdSAP" value="<?= (int) ($invoice['bplIdSAP'] ?? 0) ?>">
            <input type="hidden" id="seriesName" name="seriesName" value="<?= esc($invoice['seriesName'] ?? '') ?>">
            <input type="hidden" id="cardName" name="cardName" value="<?= esc($invoice['cardName'] ?? '') ?>">
            <input type="hidden" id="groupNumName" name="groupNumName" value="<?= esc($invoice['groupNumName'] ?? '') ?>">
            <input type="hidden" id="namePriceList" name="namePriceList" value="<?= esc($invoice['namePriceList'] ?? '') ?>">
            <input type="hidden" id="baseType" name="baseType" value="<?= esc($invoice['baseType'] ?? '') ?>">
            <input type="hidden" id="baseEntry" name="baseEntry" value="<?= esc($invoice['baseEntry'] ?? '') ?>">
            <input type="hidden" id="baseDocNum" name="baseDocNum" value="<?= esc($invoice['baseDocNum'] ?? '') ?>">

            <!-- BANNER DOCUMENTO BASE -->
            <div id="bannerBaseDoc" class="alert alert-info py-1 px-2 mb-2 justify-content-between align-items-center <?= $hasBase ? 'd-flex' : 'd-none' ?>">
                <div class="small">
                    <i class="fas fa-link mr-1"></i>
                    <strong>Documento Base:</strong>
                    <span id="bannerBaseText">
                        ObjType <?= esc($invoice['baseType'] ?? '') ?> #<?= esc($invoice['baseDocNum'] ?? '') ?> (DocEntry: <?= esc($invoice['baseEntry'] ?? '') ?>)
                    </span>
                </div>
                <?php if (!$isReadOnly): ?>
                    <button type="button" id="btnUnlinkBase" class="btn btn-outline-dark btn-xs">
                        <i class="fas fa-unlink mr-1"></i> Desvincular Base
                    </button>
                <?php endif; ?>
            </div>

            <!-- ALERTA DE ERROR DE TIMBRADO -->
            <?php if ($isSynced && !empty($invoice['errorTimbrado']) && empty($invoice['folioFiscal'])): ?>
                <div class="alert alert-danger py-2 px-3 mb-2 small">
                    <strong><i class="fas fa-exclamation-triangle mr-1"></i> Error reportado por el PAC / Timbrador:</strong>
                    <?= esc($invoice['errorTimbrado']) ?>
                </div>
            <?php endif; ?>

            <!-- =============================================================== -->
            <!-- CABECERA: DATOS GENERALES Y SERIE / FECHAS / FISCAL             -->
            <!-- =============================================================== -->
            <div class="row">
                <!-- Columna Izquierda -->
                <div class="col-lg-7">
                    <div class="section-title"><i class="fas fa-building mr-1"></i> Datos Generales y Cliente</div>
                    <div class="form-row">
                        <div class="form-group col-md-4 mb-2">
                            <label class="form-label-xs">Empresa <span class="text-danger">*</span></label>
                            <select id="idEmpresa" name="idEmpresa" class="form-control form-control-sm" style="width:100%;" <?= $roAttr ?>>
                                <option value="0">Seleccione Empresa</option>
                                <?php foreach (($empresas ?? []) as $emp): ?>
                                    <option value="<?= (int) $emp['id'] ?>" <?= ((int) ($invoice['idEmpresa'] ?? 0) === (int) $emp['id']) ? 'selected' : '' ?>>
                                        <?= (int) $emp['id'] ?> - <?= esc($emp['nombre']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group col-md-5 mb-2">
                            <label class="form-label-xs">Sucursal (<code>BPLId</code>) <span class="text-danger">*</span></label>
                            <select id="idSucursal" name="idSucursal" class="form-control form-control-sm" style="width:100%;" <?= $roAttr ?>>
                                <?php if (!empty($invoice['idSucursal'])): ?>
                                    <option value="<?= (int) $invoice['idSucursal'] ?>" selected>
                                        <?= esc(!empty($nombreSucursal) ? $nombreSucursal : ('Sucursal #' . (int) $invoice['idSucursal'])) ?>
                                    </option>
                                <?php else: ?>
                                    <option value="0">Seleccione Sucursal</option>
                                <?php endif; ?>
                            </select>
                        </div>
                        <div class="form-group col-md-3 mb-2">
                            <label class="form-label-xs">Tipo Venta</label>
                            <select id="tipoVenta" name="tipoVenta" class="form-control form-control-sm" style="width:100%;" <?= $roAttr ?>>
                                <option value="C" <?= (($invoice['tipoVenta'] ?? 'C') === 'C') ? 'selected' : '' ?>>Cliente (C)</option>
                                <option value="I" <?= (($invoice['tipoVenta'] ?? 'C') === 'I') ? 'selected' : '' ?>>Intercompañía (I)</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group col-md-8 mb-2">
                            <label class="form-label-xs">Cliente SAP (<code>OCRD</code> filtrado por sucursal <code>CRD8</code>) <span class="text-danger">*</span></label>
                            <select id="cardCode" name="cardCode" class="form-control form-control-sm" style="width:100%;" <?= $roAttr ?>>
                                <?php if (!empty($invoice['cardCode'])): ?>
                                    <option value="<?= esc($invoice['cardCode']) ?>" selected>
                                        <?= esc($invoice['cardCode'] . ' - ' . ($invoice['cardName'] ?? '')) ?>
                                    </option>
                                <?php endif; ?>
                            </select>
                        </div>
                        <div class="form-group col-md-4 mb-2">
                            <label class="form-label-xs">Persona de Contacto (<code>OCPR</code>)</label>
                            <select id="cntctCode" name="cntctCode" class="form-control form-control-sm" style="width:100%;" <?= $roAttr ?>>
                                <option value="">-- Sin contacto --</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group col-md-4 mb-2">
                            <label class="form-label-xs">No. Referencia Cliente</label>
                            <input type="text" id="numAtCard" name="numAtCard" class="form-control form-control-sm"
                                   value="<?= esc($invoice['numAtCard'] ?? '') ?>" placeholder="OC / Referencia" <?= $roInput ?>>
                        </div>
                        <div class="form-group col-md-4 mb-2">
                            <label class="form-label-xs">Condiciones de Pago (<code>OCTG</code>)</label>
                            <select id="groupNum" name="groupNum" class="form-control form-control-sm" style="width:100%;" <?= $roAttr ?>>
                                <option value="">-- Seleccionar --</option>
                            </select>
                        </div>
                        <div class="form-group col-md-4 mb-2">
                            <label class="form-label-xs">Forma de Pago (<code>OPYM</code>)</label>
                            <select id="paymentMethod" name="paymentMethod" class="form-control form-control-sm" style="width:100%;" <?= $roAttr ?>>
                                <option value="">-- Seleccionar --</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group col-md-4 mb-2">
                            <label class="form-label-xs">Almacén Cabecera (<code>U_WhsCode</code>)</label>
                            <select id="whsCode" name="whsCode" class="form-control form-control-sm" style="width:100%;" <?= $roAttr ?>>
                                <option value="">-- Seleccionar --</option>
                            </select>
                        </div>
                        <div class="form-group col-md-4 mb-2">
                            <label class="form-label-xs">Lista de Precios</label>
                            <select id="idPriceList" name="idPriceList" class="form-control form-control-sm" style="width:100%;" <?= $roAttr ?>>
                                <option value="0">-- Lista por defecto --</option>
                            </select>
                        </div>
                        <div class="form-group col-md-4 mb-2">
                            <label class="form-label-xs">Proyecto Cabecera (<code>OPRJ</code>)</label>
                            <select id="proyecto" name="proyecto" class="form-control form-control-sm" style="width:100%;" <?= $roAttr ?>>
                                <option value="">-- Sin proyecto --</option>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- Columna Derecha -->
                <div class="col-lg-5">
                    <div class="section-title"><i class="fas fa-calendar-alt mr-1"></i> Serie, Fechas y Datos Fiscales</div>
                    <div class="form-row">
                        <div class="form-group col-md-6 mb-2">
                            <label class="form-label-xs">Serie SAP (<code>NNM1</code> - ObjType <?= (int) ($docMeta['sapObjType'] ?? 13) ?>)</label>
                            <select id="seriesSAP" name="seriesSAP" class="form-control form-control-sm" style="width:100%;" <?= $roAttr ?>>
                                <option value="0">-- Automática --</option>
                            </select>
                        </div>
                        <div class="form-group col-md-3 mb-2">
                            <label class="form-label-xs">Folio Web</label>
                            <input type="text" class="form-control form-control-sm text-center font-weight-bold"
                                   value="<?= !empty($invoice['codigo']) ? (int) $invoice['codigo'] : 'Nuevo' ?>" readonly>
                        </div>
                        <div class="form-group col-md-3 mb-2">
                            <label class="form-label-xs">DocNum SAP</label>
                            <input type="text" id="sapDocNumDisplay" class="form-control form-control-sm text-center font-weight-bold"
                                   value="<?= !empty($invoice['sapDocNum']) ? (int) $invoice['sapDocNum'] : '-' ?>" readonly>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group col-md-4 mb-2">
                            <label class="form-label-xs">Contabilización</label>
                            <input type="date" id="fecha" name="fecha" class="form-control form-control-sm"
                                   value="<?= esc(substr((string) ($invoice['fecha'] ?? date('Y-m-d')), 0, 10)) ?>" <?= $roInput ?>>
                        </div>
                        <div class="form-group col-md-4 mb-2">
                            <label class="form-label-xs">Vencimiento</label>
                            <input type="date" id="fechaVencimiento" name="fechaVencimiento" class="form-control form-control-sm"
                                   value="<?= esc(substr((string) ($invoice['fechaVencimiento'] ?? date('Y-m-d')), 0, 10)) ?>" <?= $roInput ?>>
                        </div>
                        <div class="form-group col-md-4 mb-2">
                            <label class="form-label-xs">Fecha Documento</label>
                            <input type="date" id="fechaDocumento" name="fechaDocumento" class="form-control form-control-sm"
                                   value="<?= esc(substr((string) ($invoice['fechaDocumento'] ?? date('Y-m-d')), 0, 10)) ?>" <?= $roInput ?>>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group col-md-7 mb-2">
                            <label class="form-label-xs">Régimen Fiscal (<code>U_RegimenFiscal</code>)</label>
                            <select id="regimenFiscal" name="regimenFiscal" class="form-control form-control-sm" style="width:100%;" <?= $roAttr ?>>
                                <option value="">-- Seleccionar --</option>
                            </select>
                        </div>
                        <div class="form-group col-md-5 mb-2">
                            <label class="form-label-xs">RFC Cliente</label>
                            <input type="text" id="rfc" name="rfc" class="form-control form-control-sm text-uppercase"
                                   value="<?= esc($invoice['rfc'] ?? '') ?>" readonly>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group col-md-4 mb-2">
                            <label class="form-label-xs">Moneda / T.C.</label>
                            <div class="input-group input-group-sm">
                                <input type="text" id="moneda" name="moneda" class="form-control form-control-sm" style="max-width:56px;"
                                       value="<?= esc($invoice['moneda'] ?? 'MXP') ?>" readonly>
                                <input type="number" step="0.000001" id="tipoCambio" name="tipoCambio" class="form-control form-control-sm text-right"
                                       value="<?= esc($invoice['tipoCambio'] ?? '1.000000') ?>" <?= $roInput ?>>
                            </div>
                        </div>
                        <div class="form-group col-md-4 mb-2">
                            <label class="form-label-xs text-danger">C.P. Fiscal Timbrado</label>
                            <div class="input-group input-group-sm">
                                <input type="text" id="cpQuickPreview" class="form-control form-control-sm text-center cp-highlight"
                                       maxlength="5" value="<?= esc($invoice['billZipCode'] ?? '') ?>" placeholder="5 dígitos" <?= $roInput ?>>
                                <div class="input-group-append">
                                    <button type="button" id="btnJumpLogistica" class="btn btn-outline-danger" title="Editar dirección completa en Logística">
                                        <i class="fas fa-map-marker-alt"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                        <div class="form-group col-md-4 mb-2">
                            <label class="form-label-xs">Vendedor Web</label>
                            <input type="text" class="form-control form-control-sm"
                                   value="<?= esc($invoice['nombreVendedor'] ?? '') ?>" readonly>
                        </div>
                    </div>
                </div>
            </div>

            <!-- =============================================================== -->
            <!-- PESTAÑAS: CONTENIDO | LOGÍSTICA (C.P. Y GLOBAL) | TIMBRADO CFDI -->
            <!-- =============================================================== -->
            <ul class="nav nav-tabs mt-2" id="invoiceTabs" role="tablist">
                <li class="nav-item">
                    <a class="nav-link active py-1 px-3" id="tab-content-link" data-toggle="tab" href="#tabContent" role="tab">
                        <i class="fas fa-list mr-1"></i> Contenido / Partidas (<span id="lblLineCount">0</span>)
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link py-1 px-3" id="tab-logistics-link" data-toggle="tab" href="#tabLogistics" role="tab">
                        <i class="fas fa-truck mr-1"></i> Logística (Dirección / C.P. y Factura Global)
                        <span id="badgeCpTab" class="badge badge-danger ml-1"><?= esc($invoice['billZipCode'] ?: 'S/CP') ?></span>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link py-1 px-3" id="tab-cfdi-link" data-toggle="tab" href="#tabCfdi" role="tab">
                        <i class="fas fa-file-code mr-1"></i> Datos de Timbrado / CFDI 4.0
                    </a>
                </li>
            </ul>

            <div class="tab-content border border-top-0 p-2 mb-3 bg-white">
                <!-- TAB 1: CONTENIDO / PARTIDAS -->
                <div class="tab-pane fade show active" id="tabContent" role="tabpanel">
                    <div class="d-flex flex-wrap justify-content-between align-items-center mb-2">
                        <small class="text-muted">
                            Dimensiones activas: <strong>Dim 1 = Equipo AF</strong> | <strong>Dim 2 = Departamento</strong> | <strong>Dim 3 = SubSucursal</strong>
                        </small>
                        <?php if (!$isReadOnly): ?>
                            <div>
                                <button type="button" id="btnApplyWhsLines" class="btn btn-outline-secondary btn-sm">
                                    <i class="fas fa-warehouse mr-1"></i> Aplicar Almacén a Líneas
                                </button>
                                <button type="button" id="btnAddProductModal" class="btn btn-danger btn-sm ml-1">
                                    <i class="fas fa-plus-circle mr-1"></i> Agregar Artículos SAP
                                </button>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="table-responsive">
                        <table id="tblLines" class="table table-bordered table-sm mb-0">
                            <thead>
                                <tr>
                                    <th style="width:28px;" class="text-center">#</th>
                                    <th style="min-width:95px;">Artículo</th>
                                    <th style="min-width:170px;">Descripción</th>
                                    <th style="min-width:120px;">Almacén</th>
                                    <th style="width:52px;" class="text-center">UoM</th>
                                    <th style="width:82px;" class="text-right">Cantidad</th>
                                    <th style="width:95px;" class="text-right">Precio Unit.</th>
                                    <th style="width:68px;" class="text-right">% Desc</th>
                                    <th style="min-width:92px;">Impuesto</th>
                                    <th style="min-width:105px;">Proyecto</th>
                                    <th style="min-width:105px;">Equipo AF</th>
                                    <th style="min-width:105px;">Departamento</th>
                                    <th style="min-width:105px;">SubSucursal</th>
                                    <th style="width:98px;" class="text-right">Importe Total</th>
                                </tr>
                            </thead>
                            <tbody id="tbodyLines">
                                <tr id="emptyLinesRow">
                                    <td colspan="14" class="text-center text-muted py-3">
                                        Sin partidas. Agrega artículos SAP o utiliza <strong>Copiar de...</strong>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- TAB 2: LOGÍSTICA (EDITAR CÓDIGO POSTAL PARA TIMBRADO + FACTURA GLOBAL) -->
                <div class="tab-pane fade" id="tabLogistics" role="tabpanel">
                    <div class="row">
                        <!-- Componente de Dirección Fiscal (INV12 / AddressExtension) -->
                        <div class="col-lg-8">
                            <div class="section-title">
                                <i class="fas fa-map-marked-alt mr-1"></i> Destinatario de Factura y Componente de Dirección (<code>AddressExtension</code> / <code>INV12</code>)
                            </div>
                            <div class="alert alert-light border py-1 px-2 mb-2 small text-muted">
                                <i class="fas fa-info-circle text-info mr-1"></i>
                                Los cambios aquí (especialmente el <strong>Código Postal</strong>) se aplican <strong>únicamente a esta factura en SAP</strong> para cumplir con el timbrado CFDI 4.0, sin sobrescribir el catálogo maestro del cliente (<code>OCRD</code>).
                            </div>

                            <div class="form-row">
                                <div class="form-group col-md-6 mb-2">
                                    <label class="form-label-xs">Destinatario de Factura (<code>PayToCode</code>)</label>
                                    <select id="payToCode" name="payToCode" class="form-control form-control-sm" style="width:100%;" <?= $roAttr ?>>
                                        <option value="">-- Seleccionar dirección de facturación --</option>
                                        <?php if (!empty($invoice['payToCode'])): ?>
                                            <option value="<?= esc($invoice['payToCode']) ?>" selected><?= esc($invoice['payToCode']) ?></option>
                                        <?php endif; ?>
                                    </select>
                                </div>
                                <div class="form-group col-md-6 mb-2">
                                    <label class="form-label-xs">Destino / Envío (<code>ShipToCode</code>)</label>
                                    <select id="shipToCode" name="shipToCode" class="form-control form-control-sm" style="width:100%;" <?= $roAttr ?>>
                                        <option value="">-- Sin destino --</option>
                                        <?php if (!empty($invoice['shipToCode'])): ?>
                                            <option value="<?= esc($invoice['shipToCode']) ?>" selected><?= esc($invoice['shipToCode']) ?></option>
                                        <?php endif; ?>
                                    </select>
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="form-group col-md-3 mb-2">
                                    <label class="form-label-xs text-danger">Código Postal (<code>ZipCodeB</code>) *</label>
                                    <input type="text" id="billZipCode" name="billZipCode" maxlength="5"
                                           class="form-control form-control-sm text-center cp-highlight"
                                           value="<?= esc($invoice['billZipCode'] ?? '') ?>" placeholder="Ej. 81229" <?= $roInput ?>>
                                </div>
                                <div class="form-group col-md-6 mb-2">
                                    <label class="form-label-xs">Calle / Apartado de correos (<code>StreetB</code>)</label>
                                    <input type="text" id="billStreet" name="billStreet" class="form-control form-control-sm"
                                           value="<?= esc($invoice['billStreet'] ?? '') ?>" <?= $roInput ?>>
                                </div>
                                <div class="form-group col-md-3 mb-2">
                                    <label class="form-label-xs">Número (<code>StreetNoB</code>)</label>
                                    <input type="text" id="billStreetNo" name="billStreetNo" class="form-control form-control-sm"
                                           value="<?= esc($invoice['billStreetNo'] ?? '') ?>" <?= $roInput ?>>
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="form-group col-md-4 mb-2">
                                    <label class="form-label-xs">Colonia (<code>BlockB</code>)</label>
                                    <input type="text" id="billBlock" name="billBlock" class="form-control form-control-sm"
                                           value="<?= esc($invoice['billBlock'] ?? '') ?>" <?= $roInput ?>>
                                </div>
                                <div class="form-group col-md-4 mb-2">
                                    <label class="form-label-xs">Ciudad (<code>CityB</code>)</label>
                                    <input type="text" id="billCity" name="billCity" class="form-control form-control-sm"
                                           value="<?= esc($invoice['billCity'] ?? '') ?>" <?= $roInput ?>>
                                </div>
                                <div class="form-group col-md-4 mb-2">
                                    <label class="form-label-xs">Municipio / Condado (<code>CountyB</code>)</label>
                                    <input type="text" id="billCounty" name="billCounty" class="form-control form-control-sm"
                                           value="<?= esc($invoice['billCounty'] ?? '') ?>" <?= $roInput ?>>
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="form-group col-md-4 mb-2">
                                    <label class="form-label-xs">Estado (<code>StateB</code> - <code>OCST</code>)</label>
                                    <select id="billState" name="billState" class="form-control form-control-sm" style="width:100%;" <?= $roAttr ?>>
                                        <option value="">-- Seleccionar estado --</option>
                                    </select>
                                </div>
                                <div class="form-group col-md-3 mb-2">
                                    <label class="form-label-xs">País (<code>CountryB</code>)</label>
                                    <input type="text" id="billCountry" name="billCountry" maxlength="5" class="form-control form-control-sm text-uppercase"
                                           value="<?= esc($invoice['billCountry'] ?? 'MX') ?>" <?= $roInput ?>>
                                </div>
                                <div class="form-group col-md-5 mb-2">
                                    <label class="form-label-xs">Edificio / Planta / Sala (<code>BuildingB</code>)</label>
                                    <input type="text" id="billBuilding" name="billBuilding" class="form-control form-control-sm"
                                           value="<?= esc($invoice['billBuilding'] ?? '') ?>" <?= $roInput ?>>
                                </div>
                            </div>
                        </div>

                        <!-- Factura Global SAT (Periodicidad / Meses / Ejercicio) -->
                        <div class="col-lg-4 border-left">
                            <div class="section-title">
                                <i class="fas fa-globe-americas mr-1"></i> Información Global CFDI 4.0 (Público en General)
                            </div>
                            <p class="small text-muted mb-2">
                                Llenar solo cuando emitas factura global (ej. RFC <code>XAXX010101000</code>).
                            </p>
                            <div class="form-group mb-2">
                                <label class="form-label-xs">Periodicidad (<code>U_B1SYS_CFDiPeriod</code>)</label>
                                <select id="cfdiPeriod" name="cfdiPeriod" class="form-control form-control-sm" style="width:100%;" <?= $roAttr ?>>
                                    <option value="">-- No aplica --</option>
                                </select>
                            </div>
                            <div class="form-group mb-2">
                                <label class="form-label-xs">Meses (<code>U_B1SYS_CFDiMonths</code>)</label>
                                <select id="cfdiMonths" name="cfdiMonths" class="form-control form-control-sm" style="width:100%;" <?= $roAttr ?>>
                                    <option value="">-- No aplica --</option>
                                </select>
                            </div>
                            <div class="form-group mb-2">
                                <label class="form-label-xs">Ejercicio / Año (<code>U_B1SYS_CFDiYear</code>)</label>
                                <input type="text" id="cfdiYear" name="cfdiYear" maxlength="4" class="form-control form-control-sm"
                                       value="<?= esc($invoice['cfdiYear'] ?? date('Y')) ?>" placeholder="Ej. 2026" <?= $roInput ?>>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- TAB 3: TIMBRADO CFDI 4.0 -->
                <div class="tab-pane fade" id="tabCfdi" role="tabpanel">
                    <div class="form-row">
                        <div class="form-group col-md-2 mb-2">
                            <label class="form-label-xs">Timbrar (<code>U_Timbrar</code>)</label>
                            <select id="timbrar" name="timbrar" class="form-control form-control-sm" style="width:100%;" <?= $roAttr ?>>
                                <option value="Y" <?= (($invoice['timbrar'] ?? 'Y') !== 'N') ? 'selected' : '' ?>>SI (Y)</option>
                                <option value="N" <?= (($invoice['timbrar'] ?? 'Y') === 'N') ? 'selected' : '' ?>>NO (N)</option>
                            </select>
                        </div>
                        <div class="form-group col-md-4 mb-2">
                            <label class="form-label-xs">Uso CFDI (<code>U_UsoCFDI</code> / <code>U_B1SYS_MainUsage</code>)</label>
                            <select id="usoCFDI" name="usoCFDI" class="form-control form-control-sm" style="width:100%;" <?= $roAttr ?>>
                                <option value="G01">G01 - Adquisición de mercancías</option>
                            </select>
                        </div>
                        <div class="form-group col-md-2 mb-2">
                            <label class="form-label-xs">Método Pago (<code>U_MetodoPago</code>)</label>
                            <select id="metodoPago" name="metodoPago" class="form-control form-control-sm" style="width:100%;" <?= $roAttr ?>>
                                <option value="PUE" <?= (($invoice['metodoPago'] ?? 'PUE') === 'PUE') ? 'selected' : '' ?>>PUE</option>
                                <option value="PPD" <?= (($invoice['metodoPago'] ?? 'PUE') === 'PPD') ? 'selected' : '' ?>>PPD</option>
                                <option value="NA" <?= (($invoice['metodoPago'] ?? 'PUE') === 'NA') ? 'selected' : '' ?>>NA - No Asignada</option>
                            </select>
                        </div>
                        <div class="form-group col-md-2 mb-2">
                            <label class="form-label-xs">Versión CFDI</label>
                            <input type="text" id="cfdiVersion" name="cfdiVersion" class="form-control form-control-sm"
                                   value="<?= esc($invoice['cfdiVersion'] ?? '4.0') ?>" <?= $roInput ?>>
                        </div>
                        <div class="form-group col-md-2 mb-2">
                            <label class="form-label-xs">Reembolso (<code>U_Refund</code>)</label>
                            <select id="reembolso" name="reembolso" class="form-control form-control-sm" style="width:100%;" <?= $roAttr ?>>
                                <option value="N" <?= (($invoice['reembolso'] ?? 'N') !== 'Y') ? 'selected' : '' ?>>NO (N)</option>
                                <option value="Y" <?= (($invoice['reembolso'] ?? 'N') === 'Y') ? 'selected' : '' ?>>SI (Y)</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group col-md-4 mb-2">
                            <label class="form-label-xs">Tipo Relación CFDI (<code>U_CFDI_TipoRel</code>)</label>
                            <select id="cfdiTipoRel" name="cfdiTipoRel" class="form-control form-control-sm" style="width:100%;" <?= $roAttr ?>>
                                <option value="">-- Sin relación --</option>
                                <option value="01" <?= (($invoice['cfdiTipoRel'] ?? '') === '01') ? 'selected' : '' ?>>01 - Nota de crédito de los documentos relacionados</option>
                                <option value="02" <?= (($invoice['cfdiTipoRel'] ?? '') === '02') ? 'selected' : '' ?>>02 - Nota de débito de los documentos relacionados</option>
                                <option value="03" <?= (($invoice['cfdiTipoRel'] ?? '') === '03') ? 'selected' : '' ?>>03 - Devolución de mercancía</option>
                                <option value="04" <?= (($invoice['cfdiTipoRel'] ?? '') === '04') ? 'selected' : '' ?>>04 - Sustitución de los CFDI previos</option>
                                <option value="07" <?= (($invoice['cfdiTipoRel'] ?? '') === '07') ? 'selected' : '' ?>>07 - CFDI por aplicación de anticipo</option>
                            </select>
                        </div>
                        <div class="form-group col-md-8 mb-2">
                            <label class="form-label-xs">UUID(s) Relacionados (<code>U_CFDI_RelUUID</code>)</label>
                            <input type="text" id="cfdiRelUUID" name="cfdiRelUUID" class="form-control form-control-sm text-monospace"
                                   value="<?= esc($invoice['cfdiRelUUID'] ?? '') ?>" placeholder="Ej. bab0ce51-9e09-4ebe-9b45-54a3f0428482" <?= $roInput ?>>
                        </div>
                    </div>

                    <?php if ($isSynced): ?>
                        <hr class="my-2">
                        <div class="form-row">
                            <div class="form-group col-md-4 mb-1">
                                <label class="form-label-xs">Folio Fiscal (<code>U_FolioFiscal</code>)</label>
                                <input type="text" id="folioFiscalRead" class="form-control form-control-sm text-monospace"
                                       value="<?= esc($invoice['folioFiscal'] ?? '') ?>" readonly>
                            </div>
                            <div class="form-group col-md-4 mb-1">
                                <label class="form-label-xs">Ruta XML (<code>U_ArchivoXML</code>)</label>
                                <input type="text" id="archivoXMLRead" class="form-control form-control-sm"
                                       value="<?= esc($invoice['archivoXML'] ?? '') ?>" readonly>
                            </div>
                            <div class="form-group col-md-4 mb-1">
                                <label class="form-label-xs">Ruta PDF (<code>U_ArchivoPDF</code>)</label>
                                <input type="text" id="archivoPDFRead" class="form-control form-control-sm"
                                       value="<?= esc($invoice['archivoPDF'] ?? '') ?>" readonly>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- =============================================================== -->
            <!-- PIE: EMPLEADO / COMENTARIOS + TOTALES / ANTICIPOS               -->
            <!-- =============================================================== -->
            <div class="row">
                <div class="col-lg-7">
                    <div class="form-row">
                        <div class="form-group col-md-6 mb-2">
                            <label class="form-label-xs">Empleado de Ventas (<code>OSLP</code>)</label>
                            <select id="slpCodeSAP" name="slpCodeSAP" class="form-control form-control-sm" style="width:100%;" <?= $roAttr ?>>
                                <option value="">-- Seleccionar --</option>
                            </select>
                        </div>
                        <div class="form-group col-md-6 mb-2">
                            <label class="form-label-xs">Propietario (<code>OHEM</code>)</label>
                            <select id="ownerCodeSAP" name="ownerCodeSAP" class="form-control form-control-sm" style="width:100%;" <?= $roAttr ?>>
                                <option value="">-- Propietario --</option>
                            </select>
                        </div>
                    </div>
                    <div class="form-group mb-2">
                        <label class="form-label-xs">Comentarios (<code>Comments</code>)</label>
                        <textarea id="observaciones" name="observaciones" rows="3" class="form-control form-control-sm"
                                  placeholder="Comentarios del documento..." <?= $roInput ?>><?= esc($invoice['observaciones'] ?? '') ?></textarea>
                    </div>
                </div>

                <div class="col-lg-5">
                    <table class="table table-bordered table-sm totals-box mb-0">
                        <tr>
                            <th>Total antes desc. $:</th>
                            <td class="text-right font-weight-bold" id="lblTotalBeforeDisc">0.00</td>
                        </tr>
                        <tr>
                            <th>Descuento % / $:</th>
                            <td>
                                <div class="d-flex justify-content-between align-items-center">
                                    <input type="number" step="0.01" min="0" max="100" id="descuentoPrcnt" name="descuentoPrcnt"
                                           class="form-control form-control-sm text-right" style="width:90px;"
                                           value="<?= esc($invoice['descuentoPrcnt'] ?? '0.0000') ?>" <?= $roInput ?>>
                                    <span id="lblDescuentoSum">0.00</span>
                                </div>
                            </td>
                        </tr>
                        <?php if ($cat === 'DPM'): ?>
                            <tr class="table-info">
                                <th>DPM (% Anticipo):</th>
                                <td>
                                    <div class="d-flex justify-content-between align-items-center">
                                        <input type="number" step="0.01" min="0.01" max="100" id="dpmPrcnt" name="dpmPrcnt"
                                               class="form-control form-control-sm text-right font-weight-bold" style="width:90px;"
                                               value="<?= esc($invoice['dpmPrcnt'] ?? '100.00') ?>" <?= $roInput ?>>
                                        <span class="small font-weight-bold">% del documento</span>
                                    </div>
                                </td>
                            </tr>
                        <?php endif; ?>
                        <tr>
                            <th>Subtotal Neto $:</th>
                            <td class="text-right font-weight-bold" id="lblNeto">0.00</td>
                        </tr>
                        <tr>
                            <th>IVA Base % / $:</th>
                            <td>
                                <div class="d-flex justify-content-between align-items-center">
                                    <input type="number" step="0.01" min="0" max="100" id="porcIva" name="porcIva"
                                           class="form-control form-control-sm text-right" style="width:90px;"
                                           value="<?= esc($invoice['porcIva'] ?? '16.00') ?>" <?= $roInput ?>>
                                    <span id="lblImpuesto">0.00</span>
                                </div>
                            </td>
                        </tr>
                        <?php if (in_array($cat, ['INV', 'RES'], true)): ?>
                            <tr>
                                <th>
                                    <div class="d-flex justify-content-between align-items-center">
                                        <span>Anticipo Total $:</span>
                                        <?php if (!$isReadOnly): ?>
                                            <button type="button" id="btnOpenDownPayments" class="btn btn-dark btn-xs px-2" title="Seleccionar anticipos pagados (ODPI)">
                                                ...
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                </th>
                                <td class="text-right">
                                    <span id="lblAnticipoTotal" class="font-weight-bold text-danger">0.00</span>
                                    <small id="lblAnticipoCount" class="text-muted d-block"></small>
                                </td>
                            </tr>
                        <?php endif; ?>
                        <tr class="total-grand">
                            <th>Total Documento $:</th>
                            <td class="text-right" id="lblTotalDoc">0.00</td>
                        </tr>
                        <?php if (in_array($cat, ['INV', 'RES'], true)): ?>
                            <tr id="rowSaldoNeto" class="d-none">
                                <th>Saldo tras Anticipos $:</th>
                                <td class="text-right font-weight-bold text-success" id="lblSaldoTrasAnticipo">0.00</td>
                            </tr>
                        <?php endif; ?>
                    </table>
                </div>
            </div>

            <!-- BOTONES DE ACCIÓN -->
            <hr class="my-2">
            <div class="d-flex flex-wrap justify-content-between align-items-center">
                <div>
                    <?php if (!$isReadOnly): ?>
                        <button type="button" id="btnOpenCopyFromBottom" class="btn btn-info btn-sm">
                            <i class="fas fa-copy mr-1"></i> Copiar de...
                        </button>
                    <?php endif; ?>
                </div>
                <div>
                    <?php if (!$isReadOnly): ?>
                        <button type="button" id="btnSaveDraft" class="btn btn-danger btn-sm">
                            <i class="fas fa-save mr-1"></i> Guardar Borrador
                        </button>
                        <button type="button" id="btnSaveAndSendSAP" class="btn btn-success btn-sm ml-1">
                            <i class="fas fa-cloud-upload-alt mr-1"></i> Guardar y Enviar a SAP
                        </button>
                    <?php endif; ?>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- ======================================================================= -->
<!-- MODAL 1: AGREGAR ARTÍCULOS SAP                                          -->
<!-- ======================================================================= -->
<div class="modal fade" id="modalAddProducts" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header bg-danger text-white py-2">
                <h6 class="modal-title mb-0"><i class="fas fa-boxes mr-1"></i> Catálogo de Artículos SAP (OITM)</h6>
                <button type="button" class="close text-white" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <div class="modal-body">
                <div class="input-group input-group-sm mb-2">
                    <input type="text" id="txtSearchProdSAP" class="form-control" placeholder="Buscar por clave o nombre de artículo...">
                    <div class="input-group-append">
                        <button type="button" id="btnSearchProdSAP" class="btn btn-danger">
                            <i class="fas fa-search mr-1"></i> Buscar
                        </button>
                    </div>
                </div>
                <div class="table-responsive" style="max-height:360px; overflow-y:auto;">
                    <table class="table table-bordered table-hover table-sm mb-0">
                        <thead class="thead-light">
                            <tr>
                                <th>Clave</th>
                                <th>Descripción</th>
                                <th class="text-center">UoM</th>
                                <th class="text-right">Stock</th>
                                <th class="text-right">Precio</th>
                                <th class="text-center" style="width:80px;">Acción</th>
                            </tr>
                        </thead>
                        <tbody id="tbodySearchProds">
                            <tr><td colspan="6" class="text-center text-muted py-3">Escribe para buscar artículos en SAP...</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<!-- ======================================================================= -->
<!-- MODAL 2: COPIAR DE DOCUMENTO BASE (OQUT / ORDR / ODLN / OINV)           -->
<!-- ======================================================================= -->
<div class="modal fade" id="modalCopyFrom" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-xl" role="document">
        <div class="modal-content">
            <div class="modal-header bg-info text-white py-2">
                <h6 class="modal-title mb-0"><i class="fas fa-copy mr-1"></i> Copiar desde Documento Base en SAP</h6>
                <button type="button" class="close text-white" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <div class="modal-body">
                <div class="form-row mb-2">
                    <div class="col-md-4 mb-1">
                        <select id="copyFromBaseType" class="form-control form-control-sm">
                            <?php foreach ($allowedBaseSources as $opt): ?>
                                <option value="<?= (int) $opt['type'] ?>"><?= esc($opt['label']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6 mb-1">
                        <input type="text" id="txtSearchCopyFrom" class="form-control form-control-sm" placeholder="Buscar por folio SAP, cliente o referencia...">
                    </div>
                    <div class="col-md-2 mb-1">
                        <button type="button" id="btnSearchCopyFrom" class="btn btn-info btn-sm btn-block">
                            <i class="fas fa-search mr-1"></i> Buscar
                        </button>
                    </div>
                </div>

                <div class="table-responsive" style="max-height:380px; overflow-y:auto;">
                    <table class="table table-bordered table-hover table-sm mb-0">
                        <thead class="thead-light">
                            <tr>
                                <th>Folio SAP</th>
                                <th>Fecha</th>
                                <th>Cliente</th>
                                <th>Referencia / Comentarios</th>
                                <th class="text-right">Total</th>
                                <th class="text-center">Estatus</th>
                                <th class="text-center" style="width:95px;">Acción</th>
                            </tr>
                        </thead>
                        <tbody id="tbodyCopyFromDocs">
                            <tr><td colspan="7" class="text-center text-muted py-3">Presiona Buscar para consultar documentos en SAP...</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<!-- ======================================================================= -->
<!-- MODAL 3: ANTICIPOS PAGADOS A APLICAR (DownPaymentsToDraw / ODPI)        -->
<!-- ======================================================================= -->
<div class="modal fade" id="modalDownPayments" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header bg-dark text-white py-2">
                <h6 class="modal-title mb-0"><i class="fas fa-hand-holding-usd mr-1"></i> Anticipos Pagados Disponibles del Cliente (ODPI)</h6>
                <button type="button" class="close text-white" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <div class="modal-body">
                <div class="table-responsive" style="max-height:360px; overflow-y:auto;">
                    <table class="table table-bordered table-hover table-sm mb-0">
                        <thead class="thead-light">
                            <tr>
                                <th class="text-center" style="width:32px;">Sel</th>
                                <th>Folio ODPI</th>
                                <th>Fecha</th>
                                <th>UUID SAT</th>
                                <th class="text-right">Pagado</th>
                                <th class="text-right">Disponible</th>
                                <th class="text-right" style="width:130px;">Monto a Aplicar</th>
                            </tr>
                        </thead>
                        <tbody id="tbodyDownPayments">
                            <tr><td colspan="7" class="text-center text-muted py-3">Cargando anticipos pagados...</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer py-2 d-flex justify-content-between">
                <div class="small font-weight-bold">
                    Total anticipos a aplicar: <span id="lblModalDpmTotal" class="text-danger">$0.00</span>
                </div>
                <div>
                    <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Cancelar</button>
                    <button type="button" id="btnApplyDownPayments" class="btn btn-success btn-sm">
                        <i class="fas fa-check mr-1"></i> Aplicar a Factura
                    </button>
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
        var isReadOnly = <?= $isReadOnly ? 'true' : 'false' ?>;
        var docCategory = "<?= esc($cat) ?>";

        var initialInvoice = <?= json_encode($invoice, JSON_UNESCAPED_UNICODE) ?>;
        var linesState = [];
        var dpmState = [];

        try {
            linesState = JSON.parse(initialInvoice.productos || '[]');
            if (!Array.isArray(linesState))
                linesState = [];
        } catch (e) {
            linesState = [];
        }

        try {
            dpmState = JSON.parse(initialInvoice.downPaymentsJson || '[]');
            if (!Array.isArray(dpmState))
                dpmState = [];
        } catch (e) {
            dpmState = [];
        }

        var catalogsState = {
            series: [],
            warehouses: [],
            priceLists: [],
            paymentTerms: [],
            paymentMethods: [],
            taxCodes: [],
            projects: [],
            salesPersons: [],
            owners: [],
            dim1: [],
            dim2: [],
            dim3: [],
            states: [],
            regimenes: [],
            usosCFDI: [],
            cfdiPeriods: [],
            cfdiMonths: []
        };

        var userContext = {bplIdSAP: 0, allowedLists: [], slpCode: null, ownerCode: null};
        var clientBillAddrs = {};
        var isInitializing = true;

        // Selects estándar con Select2 (sin #idSucursal ni #cardCode, que llevan Select2 AJAX propio)
        var select2Selectors = [
            '#idEmpresa', '#tipoVenta', '#cntctCode',
            '#groupNum', '#paymentMethod', '#whsCode', '#idPriceList',
            '#proyecto', '#seriesSAP', '#regimenFiscal', '#payToCode',
            '#shipToCode', '#billState', '#cfdiPeriod', '#cfdiMonths',
            '#timbrar', '#usoCFDI', '#metodoPago', '#reembolso',
            '#cfdiTipoRel', '#slpCodeSAP', '#ownerCodeSAP'
        ];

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
                    return clean.substring(0, 400);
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

        function fmtNum(n, dec) {
            var d = (dec === undefined) ? 2 : dec;
            var v = parseFloat(n || 0);
            if (isNaN(v))
                v = 0;
            return v.toLocaleString('es-MX', {minimumFractionDigits: d, maximumFractionDigits: d});
        }

        function round2(n) {
            return Math.round((parseFloat(n || 0) + Number.EPSILON) * 100) / 100;
        }

        // Asigna valor a un select y refresca Select2 sin disparar eventos de usuario
        function setSelectVal($el, val) {
            if (!$el || !$el.length)
                return;
            var v = (val === undefined || val === null) ? '' : String(val);
            $el.val(v);
            if ($el.hasClass('select2-hidden-accessible')) {
                $el.trigger('change.select2');
            }
        }

        function fillSelect($el, items, valKey, textFn, placeholder, selectedVal) {
            var html = placeholder !== null ? '<option value="">' + escHtml(placeholder) + '</option>' : '';
            (items || []).forEach(function (it) {
                var v = String(it[valKey] !== undefined ? it[valKey] : '');
                var t = typeof textFn === 'function' ? textFn(it) : String(it[textFn] || v);
                html += '<option value="' + escHtml(v) + '">' + escHtml(t) + '</option>';
            });
            $el.html(html);

            if (selectedVal !== undefined && selectedVal !== null && String(selectedVal) !== '') {
                var sv = String(selectedVal);
                if ($el.find('option[value="' + sv.replace(/"/g, '\\"') + '"]').length === 0) {
                    $el.append('<option value="' + escHtml(sv) + '">' + escHtml(sv) + '</option>');
                }
                setSelectVal($el, sv);
            } else {
                setSelectVal($el, $el.find('option:first').val() || '');
            }
        }

        function initStaticSelect2() {
            if (!$.fn.select2)
                return;
            $(select2Selectors.join(',')).each(function () {
                var $s = $(this);
                if (!$s.hasClass('select2-hidden-accessible')) {
                    $s.select2({width: '100%'});
                }
            });
        }

        // Select2 AJAX de Sucursales (misma ruta de Reembolsos: admin/sucursales/getSucursalesAjax)
        function initSucursalSelect2() {
            if (!$.fn.select2)
                return;
            $('#idSucursal').select2({
                width: '100%',
                placeholder: 'Seleccione Sucursal',
                minimumInputLength: 0,
                ajax: {
                    url: "<?= base_url('admin/invoicesSAP/getBranchesAjax') ?>",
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
                    processResults: function (response) {
                        updateCsrf(response);
                        return {results: (response && Array.isArray(response.results)) ? response.results : []};
                    },
                    cache: false
                }
            });
        }

        // =========================================================================
        // 1. SINCRONIZAC  function initSucursalSelect2() {
            if (!$.fn.select2)
                return;
            $('#idSucursal').select2({
                width: '100%',
                ajax: {
                    url: "<?= site_url('admin/sucursales/getSucursalesAjax') ?>",
                    type: 'POST',
                    dataType: 'json',
                    delay: 250,
                    data: function (params) {
                        return csrfData({
                            searchTerm: params.term || '',
                            idEmpresa: $('#idEmpresa').val()
                        });
                    },
                    processResults: function (response) {
                        updateCsrf(response);
                        return {results: (response && Array.isArray(response.data)) ? response.data : []};
                    },
                    cache: false
                }
            });
        }IÓN DE CÓDIGO POSTAL (CABECERA <-> PESTAÑA LOGÍSTICA)
        // =========================================================================

        function syncCpUI(cp) {
            var val = String(cp || '').replace(/\D/g, '').substring(0, 5);
            if ($('#billZipCode').val() !== val)
                $('#billZipCode').val(val);
            if ($('#cpQuickPreview').val() !== val)
                $('#cpQuickPreview').val(val);
            $('#badgeCpTab').text(val !== '' ? val : 'S/CP');
        }

        $('#cpQuickPreview').on('input', function () {
            syncCpUI($(this).val());
        });

        $('#billZipCode').on('input', function () {
            syncCpUI($(this).val());
        });

        $('#btnJumpLogistica').on('click', function () {
            $('#tab-logistics-link').tab('show');
            setTimeout(function () {
                $('#billZipCode').focus().select();
            }, 180);
        });

        function fillBillAddressFields(addr) {
            if (!addr)
                return;
            $('#billStreet').val(addr.street || '');
            $('#billStreetNo').val(addr.streetNo || '');
            $('#billBlock').val(addr.block || '');
            $('#billCity').val(addr.city || '');
            $('#billCounty').val(addr.county || '');
            $('#billCountry').val(addr.country || 'MX');
            $('#billBuilding').val(addr.building || '');
            if (addr.state) {
                setSelectVal($('#billState'), addr.state);
            }
            syncCpUI(addr.zipCode || '');
        }

        $('#payToCode').on('change', function () {
            var key = $(this).val();
            if (key && clientBillAddrs[key]) {
                fillBillAddressFields(clientBillAddrs[key]);
            }
        });

        // =========================================================================
        // 2. CONTEXTO DE USUARIO (BPLId) Y CATÁLOGOS SAP
        // =========================================================================

        function loadContextAndCatalogs(preserveSaved, companyChanged) {
            var idEmpresa = $('#idEmpresa').val() || 0;
            var idSucursal = companyChanged ? 0 : ($('#idSucursal').val() || 0);

            if (String(idEmpresa) === '0' || !idEmpresa) {
                return $.Deferred().resolve().promise();
            }

            return $.ajax({
                url: "<?= base_url('admin/invoicesSAP/getUserContextAjax') ?>",
                type: 'POST',
                dataType: 'json',
                data: csrfData({
                    idEmpresa: idEmpresa,
                    idSucursal: idSucursal
                })
            }).then(function (ctxRes) {
                updateCsrf(ctxRes);
                if (!ctxRes || ctxRes.error) {
                    Swal.fire('Aviso de contexto', (ctxRes && ctxRes.message) ? ctxRes.message : 'No se pudo cargar contexto del usuario.', 'warning');
                    return $.Deferred().reject().promise();
                }

                userContext.bplIdSAP = parseInt(ctxRes.bplIdSAP || 0, 10);
                userContext.allowedLists = ctxRes.allowedLists || [];
                userContext.slpCode = ctxRes.slpCode || null;
                userContext.ownerCode = ctxRes.ownerCode || null;

                $('#bplIdSAP').val(userContext.bplIdSAP);

                return $.ajax({
                    url: "<?= base_url('admin/invoicesSAP/getCatalogsSAPAjax') ?>",
                    type: 'POST',
                    dataType: 'json',
                    data: csrfData({
                        idEmpresa: $('#idEmpresa').val(),
                        idSucursal: $('#idSucursal').val() || 0,
                        bplIdSAP: $('#bplIdSAP').val(),
                        docCategory: docCategory
                    })
                });
            }).then(function (catRes) {
                updateCsrf(catRes);
                if (!catRes || catRes.error) {
                    Swal.fire('Aviso catálogos SAP', (catRes && catRes.message) ? catRes.message : 'No se pudieron cargar catálogos.', 'warning');
                    return;
                }
                catalogsState = catRes.catalogs || catalogsState;
                populateCatalogDropdowns(preserveSaved);
                renderLinesTable();
            }, function (xhr) {
                if (xhr && xhr.status) {
                    Swal.fire('Error cargando catálogos SAP', extractAjaxError(xhr), 'error');
                }
            });
        }

        function populateCatalogDropdowns(preserveSaved) {
            var inv = preserveSaved ? initialInvoice : {};

            // Series SAP (NNM1)
            var savedSeries = preserveSaved ? (inv.seriesSAP || '') : '';
            fillSelect(
                    $('#seriesSAP'),
                    catalogsState.series,
                    'series',
                    function (s) {
                        return s.seriesName + ' (Sig: ' + s.nextNumber + ')';
                    },
                    '-- Automática --',
                    savedSeries
                    );
            if (!$('#seriesSAP').val() && catalogsState.series.length > 0) {
                setSelectVal($('#seriesSAP'), catalogsState.series[0].series);
            }
            updateSeriesNameHidden();

            // Almacenes
            var savedWhs = preserveSaved ? (inv.whsCode || '') : '';
            fillSelect(
                    $('#whsCode'),
                    catalogsState.warehouses,
                    'code',
                    function (w) {
                        return w.code + ' - ' + w.name;
                    },
                    '-- Seleccionar --',
                    savedWhs
                    );
            if (!$('#whsCode').val() && catalogsState.warehouses.length > 0) {
                setSelectVal($('#whsCode'), catalogsState.warehouses[0].code);
            }

            // Listas de precios filtradas por las autorizadas al usuario
            var lists = catalogsState.priceLists || [];
            if (userContext.allowedLists && userContext.allowedLists.length > 0) {
                var filtered = lists.filter(function (l) {
                    return userContext.allowedLists.indexOf(parseInt(l.listNum, 10)) !== -1;
                });
                if (filtered.length > 0)
                    lists = filtered;
            }
            var savedPl = preserveSaved ? (inv.idPriceList || '') : '';
            fillSelect(
                    $('#idPriceList'),
                    lists,
                    'listNum',
                    function (p) {
                        return p.listNum + ' - ' + p.listName;
                    },
                    '-- Lista por defecto --',
                    savedPl
                    );
            if (!$('#idPriceList').val() && lists.length > 0) {
                setSelectVal($('#idPriceList'), lists[0].listNum);
            }
            updatePriceListHidden();

            // Condiciones, Formas de pago y Proyectos
            fillSelect($('#groupNum'), catalogsState.paymentTerms, 'code', 'name', '-- Seleccionar --', preserveSaved ? inv.groupNum : '');
            fillSelect($('#paymentMethod'), catalogsState.paymentMethods, 'code', function (m) {
                return m.code + ' - ' + m.name;
            }, '-- Seleccionar --', preserveSaved ? inv.paymentMethod : '');
            fillSelect($('#proyecto'), catalogsState.projects, 'code', function (p) {
                return p.code + ' - ' + p.name;
            }, '-- Sin proyecto --', preserveSaved ? inv.proyecto : '');

            // Empleados y Propietarios
            var defSlp = (preserveSaved && inv.slpCodeSAP) ? inv.slpCodeSAP : (userContext.slpCode || '');
            var defOwner = (preserveSaved && inv.ownerCodeSAP) ? inv.ownerCodeSAP : (userContext.ownerCode || '');
            fillSelect($('#slpCodeSAP'), catalogsState.salesPersons, 'code', 'name', '-- Seleccionar --', defSlp);
            fillSelect($('#ownerCodeSAP'), catalogsState.owners, 'code', 'name', '-- Propietario --', defOwner);

            // Estados (OCST), Regímenes, Uso CFDI y Factura Global
            fillSelect($('#billState'), catalogsState.states, 'code', function (s) {
                return s.code + ' - ' + s.name;
            }, '-- Seleccionar estado --', preserveSaved ? inv.billState : '');
            fillSelect($('#regimenFiscal'), catalogsState.regimenes, 'code', 'name', '-- Seleccionar --', preserveSaved ? (inv.regimenFiscal || '601') : '601');
            var defUso = docCategory === 'CN' ? 'G02' : 'G01';
            fillSelect($('#usoCFDI'), catalogsState.usosCFDI, 'code', 'name', null, preserveSaved ? (inv.usoCFDI || defUso) : defUso);
            fillSelect($('#cfdiPeriod'), catalogsState.cfdiPeriods, 'code', 'name', '-- No aplica --', preserveSaved ? inv.cfdiPeriod : '');
            fillSelect($('#cfdiMonths'), catalogsState.cfdiMonths, 'code', 'name', '-- No aplica --', preserveSaved ? inv.cfdiMonths : '');
        }

        function updateSeriesNameHidden() {
            var serId = parseInt($('#seriesSAP').val() || 0, 10);
            var found = (catalogsState.series || []).find(function (s) {
                return parseInt(s.series, 10) === serId;
            });
            $('#seriesName').val(found ? found.seriesName : '');
        }

        function updatePriceListHidden() {
            var plId = parseInt($('#idPriceList').val() || 0, 10);
            var found = (catalogsState.priceLists || []).find(function (p) {
                return parseInt(p.listNum, 10) === plId;
            });
            $('#namePriceList').val(found ? found.listName : '');
        }

        function recalcDueDate() {
            if (isReadOnly)
                return;
            var baseDate = $('#fecha').val();
            var gNum = parseInt($('#groupNum').val() || '', 10);
            var found = (catalogsState.paymentTerms || []).find(function (t) {
                return parseInt(t.code, 10) === gNum;
            });
            $('#groupNumName').val(found ? found.name : '');

            if (baseDate && found) {
                var dt = new Date(baseDate + 'T00:00:00');
                if (!isNaN(dt.getTime())) {
                    dt.setDate(dt.getDate() + parseInt(found.extraDays || 0, 10));
                    var y = dt.getFullYear();
                    var m = String(dt.getMonth() + 1).padStart(2, '0');
                    var d = String(dt.getDate()).padStart(2, '0');
                    $('#fechaVencimiento').val(y + '-' + m + '-' + d);
                }
            }
        }

        function resetClientAndAddress() {
            $('#cardCode').empty().val(null).trigger('change.select2');
            $('#cardName, #rfc').val('');
            fillSelect($('#cntctCode'), [], 'code', 'name', '-- Sin contacto --', '');
            fillSelect($('#payToCode'), [], 'address', 'address', '-- Seleccionar dirección de facturación --', '');
            fillSelect($('#shipToCode'), [], 'address', 'address', '-- Sin destino --', '');
            $('#billStreet, #billStreetNo, #billBlock, #billCity, #billCounty, #billBuilding').val('');
            setSelectVal($('#billState'), '');
            $('#billCountry').val('MX');
            clientBillAddrs = {};
            syncCpUI('');
            dpmState = [];
            recalcTotals();
        }

        $('#seriesSAP').on('change', updateSeriesNameHidden);
        $('#idPriceList').on('change', updatePriceListHidden);
        $('#groupNum, #fecha').on('change', recalcDueDate);

        // Al cambiar Empresa: reiniciar Sucursal Select2 AJAX y recargar catálogos
        $('#idEmpresa').on('change', function () {
            if (isInitializing)
                return;
            $('#idSucursal').html('<option value="0">Seleccione Sucursal</option>').val('0').trigger('change.select2');
            $('#bplIdSAP').val('0');
            resetClientAndAddress();
            loadContextAndCatalogs(false, true);
        });

        // Al seleccionar Sucursal: resolver BPLId, series/almacenes de la sucursal y filtrar clientes CRD8
        $('#idSucursal').on('change', function () {
            if (isInitializing)
                return;
            resetClientAndAddress();
            loadContextAndCatalogs(false, false);
        });

        // =========================================================================
        // 3. SELECT2 DE CLIENTE (CRD8) + CARGA DE DATOS FISCALES Y DIRECCIONES CRD1
        // =========================================================================

        $('#cardCode').select2({
            width: '100%',
            placeholder: 'Buscar cliente por código, nombre o RFC...',
            allowClear: !isReadOnly,
            minimumInputLength: 0,
            ajax: {
                url: "<?= base_url('admin/invoicesSAP/getClientsSAPAjax') ?>",
                type: 'POST',
                dataType: 'json',
                delay: 280,
                data: function (params) {
                    return csrfData({
                        searchTerm: params.term || '',
                        idEmpresa: $('#idEmpresa').val(),
                        idSucursal: $('#idSucursal').val() || 0,
                        bplIdSAP: $('#bplIdSAP').val() || 0
                    });
                },
                processResults: function (data) {
                    updateCsrf(data);
                    return {results: (data && data.results) ? data.results : []};
                }
            }
        });

        function loadClientDetails(cardCode, preserveExistingFields) {
            if (!cardCode)
                return $.Deferred().resolve().promise();

            return $.ajax({
                url: "<?= base_url('admin/invoicesSAP/getClientDataSAPAjax') ?>",
                type: 'POST',
                dataType: 'json',
                data: csrfData({
                    idEmpresa: $('#idEmpresa').val(),
                    cardCode: cardCode
                })
            }).done(function (res) {
                updateCsrf(res);
                if (!res || res.error || !res.data)
                    return;
                var d = res.data;

                if (!preserveExistingFields || !$('#cardName').val()) {
                    $('#cardName').val(d.cardName || '');
                }
                if (!preserveExistingFields || !$('#rfc').val()) {
                    $('#rfc').val(d.rfc || '');
                }

                // Contactos (OCPR)
                var selCnt = preserveExistingFields ? (initialInvoice.cntctCode || '') : '';
                fillSelect($('#cntctCode'), d.contacts || [], 'code', 'name', '-- Sin contacto --', selCnt);

                // Direcciones de Facturación (CRD1 AdresType = B)
                clientBillAddrs = {};
                (d.billAddresses || []).forEach(function (a) {
                    clientBillAddrs[a.address] = a;
                });

                var selPayTo = preserveExistingFields
                        ? (initialInvoice.payToCode || d.billToDef || '')
                        : (d.billToDef || ((d.billAddresses && d.billAddresses[0]) ? d.billAddresses[0].address : ''));

                fillSelect(
                        $('#payToCode'),
                        d.billAddresses || [],
                        'address',
                        function (a) {
                            return a.address + (a.zipCode ? ' (CP ' + a.zipCode + ')' : '');
                        },
                        '-- Seleccionar dirección de facturación --',
                        selPayTo
                        );

                // Direcciones de Destino (CRD1 AdresType = S)
                var selShipTo = preserveExistingFields
                        ? (initialInvoice.shipToCode || d.shipToDef || '')
                        : (d.shipToDef || ((d.shipAddresses && d.shipAddresses[0]) ? d.shipAddresses[0].address : ''));
                fillSelect($('#shipToCode'), d.shipAddresses || [], 'address', 'address', '-- Sin destino --', selShipTo);

                // Si es selección nueva de cliente, poblar valores fiscales y dirección/C.P.
                if (!preserveExistingFields) {
                    if (d.groupNum !== '') {
                        setSelectVal($('#groupNum'), d.groupNum);
                        recalcDueDate();
                    }
                    if (d.paymentMethod)
                        setSelectVal($('#paymentMethod'), d.paymentMethod);
                    if (d.currency)
                        $('#moneda').val(d.currency);
                    if (d.regimenFiscal)
                        setSelectVal($('#regimenFiscal'), d.regimenFiscal);
                    if (d.usoCFDI && docCategory !== 'CN')
                        setSelectVal($('#usoCFDI'), d.usoCFDI);
                    if (d.slpCode && !$('#slpCodeSAP').val())
                        setSelectVal($('#slpCodeSAP'), d.slpCode);

                    if (d.listNum && $('#idPriceList option[value="' + d.listNum + '"]').length > 0) {
                        setSelectVal($('#idPriceList'), d.listNum);
                        updatePriceListHidden();
                    }

                    var chosenAddr = clientBillAddrs[selPayTo] || (d.billAddresses && d.billAddresses[0]) || null;
                    if (chosenAddr) {
                        fillBillAddressFields(chosenAddr);
                    } else {
                        syncCpUI('');
                    }

                    dpmState = [];
                    recalcTotals();
                }
            });
        }

        $('#cardCode').on('select2:select', function (e) {
            var d = e.params.data || {};
            if (d.cardName)
                $('#cardName').val(d.cardName);
            if (d.rfc !== undefined)
                $('#rfc').val(d.rfc);
            loadClientDetails(d.id, false);
        });

        $('#cardCode').on('select2:clear', function () {
            resetClientAndAddress();
        });

        // =========================================================================
        // 4. TABLA DE PARTIDAS Y CÁLCULO DE TOTALES
        // =========================================================================

        function buildMiniOptions(items, valKey, textKey, selectedVal, emptyLabel) {
            var html = emptyLabel !== null ? '<option value="">' + escHtml(emptyLabel) + '</option>' : '';
            (items || []).forEach(function (it) {
                var v = String(it[valKey] !== undefined ? it[valKey] : '');
                var t = String(it[textKey] !== undefined ? it[textKey] : v);
                var sel = (String(selectedVal || '') === v) ? ' selected' : '';
                html += '<option value="' + escHtml(v) + '"' + sel + '>' + escHtml(t) + '</option>';
            });
            return html;
        }

        function getTaxRateByCode(code) {
            var found = (catalogsState.taxCodes || []).find(function (t) {
                return t.code === code;
            });
            return found ? parseFloat(found.rate || 0) : parseFloat($('#porcIva').val() || 16);
        }

        function renderLinesTable() {
            var $tb = $('#tbodyLines');
            $('#lblLineCount').text(linesState.length);

            if (!linesState.length) {
                $tb.html('<tr id="emptyLinesRow"><td colspan="14" class="text-center text-muted py-3">Sin partidas. Agrega artículos SAP o utiliza <strong>Copiar de...</strong></td></tr>');
                recalcTotals();
                return;
            }

            var taxOptsList = (catalogsState.taxCodes || []).map(function (t) {
                return {code: t.code, label: t.code + ' (' + t.rate + '%)'};
            });
            var whsOptsList = (catalogsState.warehouses || []).map(function (w) {
                return {code: w.code, label: w.code + ' - ' + w.name};
            });

            var dis = isReadOnly ? 'disabled' : '';
            var ro = isReadOnly ? 'readonly' : '';
            var html = '';

            linesState.forEach(function (ln, idx) {
                var lineTotal = round2(parseFloat(ln.cantidad || 0) * parseFloat(ln.precio || 0) * (1 - (parseFloat(ln.descuento || 0) / 100)));
                ln.total = lineTotal;

                var baseBadge = (ln.baseType && ln.baseEntry)
                        ? '<span class="badge badge-info d-block mt-1" title="Ligado a BaseType ' + ln.baseType + ' / BaseEntry ' + ln.baseEntry + ' / Line ' + ln.baseLine + '">Base #' + escHtml(ln.baseEntry) + '</span>'
                        : '';

                html += '<tr data-idx="' + idx + '">'
                        + '<td class="text-center">'
                        + (isReadOnly ? (idx + 1) : '<button type="button" class="btn btn-xs btn-danger btnDelLine" data-idx="' + idx + '" title="Quitar">&times;</button>')
                        + '</td>'
                        + '<td><strong class="text-danger">' + escHtml(ln.clave) + '</strong>' + baseBadge + '</td>'
                        + '<td><input type="text" class="form-control form-control-sm ln-desc" value="' + escHtml(ln.descripcion) + '" ' + ro + '></td>'
                        + '<td><select class="form-control form-control-sm ln-whs" ' + dis + '>'
                        + buildMiniOptions(whsOptsList, 'code', 'label', ln.whsCode || $('#whsCode').val(), '-') + '</select></td>'
                        + '<td class="text-center">' + escHtml(ln.uom || 'PZA') + '</td>'
                        + '<td><input type="number" step="0.0001" min="0.0001" class="form-control form-control-sm text-right ln-qty" value="' + escHtml(ln.cantidad) + '" ' + ro + '></td>'
                        + '<td><input type="number" step="0.0001" min="0" class="form-control form-control-sm text-right ln-price" value="' + escHtml(ln.precio) + '" ' + ro + '></td>'
                        + '<td><input type="number" step="0.01" min="0" max="100" class="form-control form-control-sm text-right ln-disc" value="' + escHtml(ln.descuento || 0) + '" ' + ro + '></td>'
                        + '<td><select class="form-control form-control-sm ln-tax" ' + dis + '>'
                        + buildMiniOptions(taxOptsList, 'code', 'label', ln.taxCode, '-') + '</select></td>'
                        + '<td><select class="form-control form-control-sm ln-proj" ' + dis + '>'
                        + buildMiniOptions(catalogsState.projects, 'code', 'code', ln.proyecto, '-') + '</select></td>'
                        + '<td><select class="form-control form-control-sm ln-d1" ' + dis + '>'
                        + buildMiniOptions(catalogsState.dim1, 'code', 'code', ln.ocrCode, '-') + '</select></td>'
                        + '<td><select class="form-control form-control-sm ln-d2" ' + dis + '>'
                        + buildMiniOptions(catalogsState.dim2, 'code', 'code', ln.ocrCode2, '-') + '</select></td>'
                        + '<td><select class="form-control form-control-sm ln-d3" ' + dis + '>'
                        + buildMiniOptions(catalogsState.dim3, 'code', 'code', ln.ocrCode3, '-') + '</select></td>'
                        + '<td class="text-right font-weight-bold ln-total">' + fmtNum(lineTotal, 2) + '</td>'
                        + '</tr>';
            });

            $tb.html(html);
            recalcTotals();
        }

        function recalcTotals() {
            var discHdr = Math.max(0, Math.min(100, parseFloat($('#descuentoPrcnt').val() || 0)));
            var ivaBase = parseFloat($('#porcIva').val() || 16);
            var dpmPrcnt = (docCategory === 'DPM')
                    ? Math.max(0.01, Math.min(100, parseFloat($('#dpmPrcnt').val() || 100)))
                    : 100;

            var sumBefore = 0;
            var sumTax = 0;

            linesState.forEach(function (ln) {
                var lineNet = round2(parseFloat(ln.cantidad || 0) * parseFloat(ln.precio || 0) * (1 - (parseFloat(ln.descuento || 0) / 100)));
                ln.total = lineNet;
                sumBefore += lineNet;

                var rate = (ln.taxRate !== undefined && ln.taxRate !== null && ln.taxRate !== '')
                        ? parseFloat(ln.taxRate)
                        : ivaBase;

                var afterHdr = lineNet * (1 - (discHdr / 100));
                if (docCategory === 'DPM') {
                    afterHdr = afterHdr * (dpmPrcnt / 100);
                }
                sumTax += afterHdr * (rate / 100);
            });

            var discSum = round2(sumBefore * (discHdr / 100));
            var neto = round2(sumBefore - discSum);
            if (docCategory === 'DPM') {
                neto = round2(neto * (dpmPrcnt / 100));
            }
            var imp = round2(sumTax);
            var total = round2(neto + imp);

            var antTotal = 0;
            if (docCategory === 'INV' || docCategory === 'RES') {
                dpmState.forEach(function (dp) {
                    antTotal += parseFloat(dp.amountGross || 0);
                });
                antTotal = round2(antTotal);
            }

            $('#lblTotalBeforeDisc').text(fmtNum(sumBefore, 2));
            $('#lblDescuentoSum').text(fmtNum(discSum, 2));
            $('#lblNeto').text(fmtNum(neto, 2));
            $('#lblImpuesto').text(fmtNum(imp, 2));
            $('#lblTotalDoc').text(fmtNum(total, 2));

            if ($('#lblAnticipoTotal').length) {
                $('#lblAnticipoTotal').text(fmtNum(antTotal, 2));
                $('#lblAnticipoCount').text(dpmState.length > 0 ? (dpmState.length + ' anticipo(s) ligado(s)') : '');
                if (antTotal > 0) {
                    $('#rowSaldoNeto').removeClass('d-none');
                    $('#lblSaldoTrasAnticipo').text(fmtNum(Math.max(0, total - antTotal), 2));
                } else {
                    $('#rowSaldoNeto').addClass('d-none');
                }
            }
        }

        $(document).on('input change', '#tbodyLines input, #tbodyLines select', function () {
            var $tr = $(this).closest('tr');
            var idx = parseInt($tr.data('idx'), 10);
            if (isNaN(idx) || !linesState[idx])
                return;

            var ln = linesState[idx];
            ln.descripcion = $tr.find('.ln-desc').val();
            ln.whsCode = $tr.find('.ln-whs').val();
            ln.cantidad = parseFloat($tr.find('.ln-qty').val() || 0);
            ln.precio = parseFloat($tr.find('.ln-price').val() || 0);
            ln.descuento = parseFloat($tr.find('.ln-disc').val() || 0);
            ln.taxCode = $tr.find('.ln-tax').val();
            ln.taxRate = ln.taxCode ? getTaxRateByCode(ln.taxCode) : parseFloat($('#porcIva').val() || 16);
            ln.proyecto = $tr.find('.ln-proj').val();
            ln.ocrCode = $tr.find('.ln-d1').val();
            ln.ocrCode2 = $tr.find('.ln-d2').val();
            ln.ocrCode3 = $tr.find('.ln-d3').val();

            var lineTotal = round2(ln.cantidad * ln.precio * (1 - (ln.descuento / 100)));
            ln.total = lineTotal;
            $tr.find('.ln-total').text(fmtNum(lineTotal, 2));

            recalcTotals();
        });

        $(document).on('click', '.btnDelLine', function () {
            var idx = parseInt($(this).data('idx'), 10);
            if (!isNaN(idx)) {
                linesState.splice(idx, 1);
                renderLinesTable();
            }
        });

        $('#descuentoPrcnt, #porcIva, #dpmPrcnt').on('input change', recalcTotals);

        $('#btnApplyWhsLines').on('click', function () {
            var w = $('#whsCode').val();
            if (!w)
                return;
            linesState.forEach(function (ln) {
                ln.whsCode = w;
            });
            renderLinesTable();
        });

        // =========================================================================
        // 5. MODAL AGREGAR ARTÍCULOS SAP (OITM)
        // =========================================================================

        function searchProductsSAP() {
            $('#tbodySearchProds').html('<tr><td colspan="6" class="text-center py-3 text-muted"><i class="fas fa-spinner fa-spin mr-1"></i> Consultando SAP...</td></tr>');
            $.ajax({
                url: "<?= base_url('admin/invoicesSAP/getProductsSAPAjax') ?>",
                type: 'POST',
                dataType: 'json',
                data: csrfData({
                    idEmpresa: $('#idEmpresa').val(),
                    listNum: $('#idPriceList').val() || 1,
                    whsCode: $('#whsCode').val() || '',
                    searchTerm: $('#txtSearchProdSAP').val() || ''
                }),
                success: function (res) {
                    updateCsrf(res);
                    var rows = (res && res.results) ? res.results : [];
                    if (!rows.length) {
                        $('#tbodySearchProds').html('<tr><td colspan="6" class="text-center py-3 text-muted">No se encontraron artículos.</td></tr>');
                        return;
                    }
                    var html = '';
                    rows.forEach(function (p) {
                        html += '<tr>'
                                + '<td><strong>' + escHtml(p.itemCode) + '</strong></td>'
                                + '<td>' + escHtml(p.itemName) + '</td>'
                                + '<td class="text-center">' + escHtml(p.uom) + '</td>'
                                + '<td class="text-right">' + fmtNum(p.onHand, 2) + '</td>'
                                + '<td class="text-right font-weight-bold">$' + fmtNum(p.price, 2) + '</td>'
                                + '<td class="text-center"><button type="button" class="btn btn-xs btn-success btnPickProd"'
                                + ' data-prod="' + escHtml(JSON.stringify(p)) + '"><i class="fas fa-plus"></i> Agregar</button></td>'
                                + '</tr>';
                    });
                    $('#tbodySearchProds').html(html);
                },
                error: function (xhr) {
                    $('#tbodySearchProds').html('<tr><td colspan="6" class="text-center text-danger py-3">' + escHtml(extractAjaxError(xhr)) + '</td></tr>');
                }
            });
        }

        $('#btnAddProductModal').on('click', function () {
            $('#modalAddProducts').modal('show');
            searchProductsSAP();
        });
        $('#btnSearchProdSAP').on('click', searchProductsSAP);
        $('#txtSearchProdSAP').on('keypress', function (e) {
            if (e.which === 13) {
                e.preventDefault();
                searchProductsSAP();
            }
        });

        $(document).on('click', '.btnPickProd', function () {
            var p = JSON.parse($(this).attr('data-prod'));
            var defTax = p.taxCodeAR || ((catalogsState.taxCodes || []).find(function (t) {
                return parseFloat(t.rate) === parseFloat($('#porcIva').val() || 16);
            }) || {}).code || '';

            linesState.push({
                clave: p.itemCode,
                descripcion: p.itemName,
                uom: p.uom || 'PZA',
                whsCode: $('#whsCode').val() || '',
                cantidad: 1,
                precio: parseFloat(p.price || 0),
                descuento: 0,
                taxCode: defTax,
                taxRate: defTax ? getTaxRateByCode(defTax) : parseFloat($('#porcIva').val() || 16),
                proyecto: $('#proyecto').val() || '',
                ocrCode: '',
                ocrCode2: '',
                ocrCode3: '',
                total: parseFloat(p.price || 0),
                baseType: null,
                baseEntry: null,
                baseLine: null
            });
            renderLinesTable();
            Swal.fire({toast: true, position: 'top-end', icon: 'success', title: 'Agregado: ' + p.itemCode, showConfirmButton: false, timer: 1100});
        });

        // =========================================================================
        // 6. COPIAR DE DOCUMENTO BASE (OQUT / ORDR / ODLN / OINV)
        // =========================================================================

        function searchBaseDocs() {
            $('#tbodyCopyFromDocs').html('<tr><td colspan="7" class="text-center py-3 text-muted"><i class="fas fa-spinner fa-spin mr-1"></i> Buscando en SAP...</td></tr>');
            $.ajax({
                url: "<?= base_url('admin/invoicesSAP/getOpenBaseDocsSAPAjax') ?>",
                type: 'POST',
                dataType: 'json',
                data: csrfData({
                    idEmpresa: $('#idEmpresa').val(),
                    idSucursal: $('#idSucursal').val() || 0,
                    bplIdSAP: $('#bplIdSAP').val() || 0,
                    cardCode: $('#cardCode').val() || '',
                    baseType: $('#copyFromBaseType').val(),
                    searchTerm: $('#txtSearchCopyFrom').val() || '',
                    docCategory: docCategory
                }),
                success: function (res) {
                    updateCsrf(res);
                    var docs = (res && res.docs) ? res.docs : [];
                    if (!docs.length) {
                        $('#tbodyCopyFromDocs').html('<tr><td colspan="7" class="text-center py-3 text-muted">No se encontraron documentos disponibles para copiar.</td></tr>');
                        return;
                    }
                    var html = '';
                    docs.forEach(function (d) {
                        var folio = (d.seriesName ? (d.seriesName + '-') : '') + d.docNum;
                        var st = d.docStatus === 'O' ? '<span class="badge badge-success">Abierto</span>' : '<span class="badge badge-secondary">Cerrado</span>';
                        var extra = (d.isIns === 'Y' ? '<span class="badge badge-purple ml-1">Reserva</span>' : '')
                                + (d.folioFiscal ? '<br><small class="text-monospace text-muted">' + escHtml(d.folioFiscal.substring(0, 14)) + '...</small>' : '');

                        html += '<tr>'
                                + '<td><strong>' + escHtml(folio) + '</strong>' + extra + '</td>'
                                + '<td class="text-nowrap">' + escHtml(d.docDate) + '</td>'
                                + '<td><strong>' + escHtml(d.cardCode) + '</strong> - ' + escHtml(d.cardName) + '</td>'
                                + '<td class="small">' + escHtml(d.numAtCard || d.comments || '-') + '</td>'
                                + '<td class="text-right text-nowrap font-weight-bold">$' + fmtNum(d.docTotal, 2) + ' ' + escHtml(d.currency) + '</td>'
                                + '<td class="text-center">' + st + '</td>'
                                + '<td class="text-center"><button type="button" class="btn btn-xs btn-info btnSelectBaseDoc" data-entry="' + d.docEntry + '">'
                                + '<i class="fas fa-download mr-1"></i>Copiar</button></td>'
                                + '</tr>';
                    });
                    $('#tbodyCopyFromDocs').html(html);
                },
                error: function (xhr) {
                    $('#tbodyCopyFromDocs').html('<tr><td colspan="7" class="text-center text-danger py-3">' + escHtml(extractAjaxError(xhr)) + '</td></tr>');
                }
            });
        }

        $('#btnOpenCopyFromTop, #btnOpenCopyFromBottom').on('click', function () {
            if (!$('#idSucursal').val() || $('#idSucursal').val() === '0') {
                Swal.fire('Selecciona Sucursal', 'Primero selecciona la Sucursal para filtrar los documentos base en SAP.', 'warning');
                return;
            }
            $('#modalCopyFrom').modal('show');
            searchBaseDocs();
        });
        $('#btnSearchCopyFrom').on('click', searchBaseDocs);
        $('#copyFromBaseType').on('change', searchBaseDocs);
        $('#txtSearchCopyFrom').on('keypress', function (e) {
            if (e.which === 13) {
                e.preventDefault();
                searchBaseDocs();
            }
        });

        $(document).on('click', '.btnSelectBaseDoc', function () {
            var docEntry = $(this).data('entry');
            var baseType = $('#copyFromBaseType').val();
            var baseText = $('#copyFromBaseType option:selected').text();

            showSwalLoading('Cargando documento base...');

            $.ajax({
                url: "<?= base_url('admin/invoicesSAP/getBaseDocLinesSAPAjax') ?>",
                type: 'POST',
                dataType: 'json',
                data: csrfData({
                    idEmpresa: $('#idEmpresa').val(),
                    baseType: baseType,
                    docEntry: docEntry,
                    docCategory: docCategory
                }),
                success: function (res) {
                    updateCsrf(res);
                    Swal.close();
                    if (!res || res.error) {
                        Swal.fire('No se pudo copiar', (res && res.message) ? res.message : 'Error al leer documento base.', 'error');
                        return;
                    }

                    var h = res.header || {};
                    var opt = new Option(h.cardCode + ' - ' + h.cardName, h.cardCode, true, true);
                    $('#cardCode').empty().append(opt).trigger('change.select2');
                    $('#cardName').val(h.cardName || '');
                    $('#rfc').val(h.rfc || '');
                    $('#numAtCard').val(h.numAtCard || '');
                    $('#moneda').val(h.moneda || 'MXP');
                    $('#tipoCambio').val(h.tipoCambio || 1);

                    if (h.groupNum !== '') {
                        setSelectVal($('#groupNum'), h.groupNum);
                        recalcDueDate();
                    }
                    if (h.paymentMethod)
                        setSelectVal($('#paymentMethod'), h.paymentMethod);
                    if (h.slpCode)
                        setSelectVal($('#slpCodeSAP'), h.slpCode);
                    if (h.ownerCode)
                        setSelectVal($('#ownerCodeSAP'), h.ownerCode);
                    if (h.proyecto)
                        setSelectVal($('#proyecto'), h.proyecto);
                    if (h.whsCode)
                        setSelectVal($('#whsCode'), h.whsCode);
                    if (h.tipoVenta)
                        setSelectVal($('#tipoVenta'), h.tipoVenta);
                    if (h.regimenFiscal)
                        setSelectVal($('#regimenFiscal'), h.regimenFiscal);
                    if (h.usoCFDI)
                        setSelectVal($('#usoCFDI'), h.usoCFDI);
                    if (h.metodoPago)
                        setSelectVal($('#metodoPago'), h.metodoPago);
                    if (h.descuentoPrcnt)
                        $('#descuentoPrcnt').val(h.descuentoPrcnt);
                    if (h.observaciones)
                        $('#observaciones').val(h.observaciones);
                    if (h.cfdiTipoRel)
                        setSelectVal($('#cfdiTipoRel'), h.cfdiTipoRel);
                    if (h.cfdiRelUUID)
                        $('#cfdiRelUUID').val(h.cfdiRelUUID);

                    initialInvoice.cntctCode = h.cntctCode || '';
                    initialInvoice.payToCode = h.payToCode || '';
                    initialInvoice.shipToCode = h.shipToCode || '';
                    loadClientDetails(h.cardCode, true).always(function () {
                        if (h.billAddress) {
                            fillBillAddressFields(h.billAddress);
                        }
                    });

                    $('#baseType').val(h.baseType || '');
                    $('#baseEntry').val(h.baseEntry || '');
                    $('#baseDocNum').val(h.baseDocNum || '');
                    $('#bannerBaseText').text(
                            baseText + ' #' + h.baseDocNum
                            + (h.canLinkBaseLines ? (' (DocEntry: ' + h.baseEntry + ' — ligado en SAP)') : ' (Copia libre — factura origen cerrada, UUID relacionado cargado)')
                            );
                    $('#bannerBaseDoc').removeClass('d-none').addClass('d-flex');

                    linesState = res.lines || [];
                    renderLinesTable();
                    $('#modalCopyFrom').modal('hide');
                },
                error: function (xhr) {
                    Swal.fire('Error', extractAjaxError(xhr, 'No se pudo cargar el documento base.'), 'error');
                }
            });
        });

        $('#btnUnlinkBase').on('click', function () {
            $('#baseType, #baseEntry, #baseDocNum').val('');
            $('#bannerBaseDoc').removeClass('d-flex').addClass('d-none');
            linesState.forEach(function (ln) {
                ln.baseType = null;
                ln.baseEntry = null;
                ln.baseLine = null;
            });
            renderLinesTable();
        });

        // =========================================================================
        // 7. MODAL ANTICIPOS PAGADOS A APLICAR (ODPI -> DownPaymentsToDraw)
        // =========================================================================

        function updateModalDpmTotal() {
            var sum = 0;
            $('#tbodyDownPayments .chkDpm:checked').each(function () {
                var $tr = $(this).closest('tr');
                var amt = parseFloat($tr.find('.inpDpmAmt').val() || 0);
                if (!isNaN(amt) && amt > 0)
                    sum += amt;
            });
            $('#lblModalDpmTotal').text('$' + fmtNum(sum, 2));
        }

        $('#btnOpenDownPayments').on('click', function () {
            var cardCode = $('#cardCode').val();
            if (!cardCode) {
                Swal.fire('Selecciona un cliente', 'Primero selecciona un Cliente SAP para consultar sus anticipos pagados.', 'warning');
                return;
            }

            $('#tbodyDownPayments').html('<tr><td colspan="7" class="text-center py-3 text-muted"><i class="fas fa-spinner fa-spin mr-1"></i> Consultando anticipos pagados (ODPI)...</td></tr>');
            $('#modalDownPayments').modal('show');

            $.ajax({
                url: "<?= base_url('admin/invoicesSAP/getAvailableDownPaymentsAjax') ?>",
                type: 'POST',
                dataType: 'json',
                data: csrfData({
                    idEmpresa: $('#idEmpresa').val(),
                    idSucursal: $('#idSucursal').val() || 0,
                    bplIdSAP: $('#bplIdSAP').val() || 0,
                    cardCode: cardCode
                }),
                success: function (res) {
                    updateCsrf(res);
                    var list = (res && res.downPayments) ? res.downPayments : [];
                    if (!list.length) {
                        $('#tbodyDownPayments').html('<tr><td colspan="7" class="text-center py-3 text-muted">Este cliente no tiene Facturas de Anticipo pagadas con saldo disponible en esta sucursal.</td></tr>');
                        updateModalDpmTotal();
                        return;
                    }

                    var currentMap = {};
                    dpmState.forEach(function (dp) {
                        currentMap[String(dp.docEntry)] = dp;
                    });

                    var html = '';
                    list.forEach(function (dp) {
                        var prev = currentMap[String(dp.docEntry)] || null;
                        var checked = prev ? ' checked' : '';
                        var valAmt = prev ? prev.amountGross : dp.availableGross;

                        html += '<tr data-entry="' + dp.docEntry + '" data-docnum="' + dp.docNum + '" data-avail="' + dp.availableGross + '" data-uuid="' + escHtml(dp.folioFiscal) + '">'
                                + '<td class="text-center"><input type="checkbox" class="chkDpm"' + checked + '></td>'
                                + '<td><strong>#' + escHtml(dp.docNum) + '</strong></td>'
                                + '<td class="text-nowrap">' + escHtml(dp.docDate) + '</td>'
                                + '<td class="small text-monospace">' + escHtml(dp.folioFiscal ? (dp.folioFiscal.substring(0, 16) + '...') : '-') + '</td>'
                                + '<td class="text-right">$' + fmtNum(dp.paidToDate, 2) + '</td>'
                                + '<td class="text-right font-weight-bold text-success">$' + fmtNum(dp.availableGross, 2) + '</td>'
                                + '<td><input type="number" step="0.01" min="0.01" max="' + dp.availableGross + '" class="form-control form-control-sm text-right inpDpmAmt" value="' + valAmt + '"></td>'
                                + '</tr>';
                    });
                    $('#tbodyDownPayments').html(html);
                    updateModalDpmTotal();
                },
                error: function (xhr) {
                    $('#tbodyDownPayments').html('<tr><td colspan="7" class="text-center text-danger py-3">' + escHtml(extractAjaxError(xhr)) + '</td></tr>');
                }
            });
        });

        $(document).on('change input', '#tbodyDownPayments .chkDpm, #tbodyDownPayments .inpDpmAmt', updateModalDpmTotal);

        $('#btnApplyDownPayments').on('click', function () {
            var selected = [];
            var uuids = [];
            var errMsg = '';

            $('#tbodyDownPayments .chkDpm:checked').each(function () {
                var $tr = $(this).closest('tr');
                var avail = parseFloat($tr.data('avail') || 0);
                var amt = round2(parseFloat($tr.find('.inpDpmAmt').val() || 0));
                if (amt <= 0 || amt > (avail + 0.01)) {
                    errMsg = 'El monto aplicado del anticipo #' + $tr.data('docnum') + ' debe ser mayor a 0 y no exceder $' + fmtNum(avail, 2);
                    return false;
                }
                var u = String($tr.data('uuid') || '');
                if (u)
                    uuids.push(u);
                selected.push({
                    docEntry: parseInt($tr.data('entry'), 10),
                    docNum: parseInt($tr.data('docnum'), 10),
                    amountGross: amt,
                    folioFiscal: u
                });
            });

            if (errMsg) {
                Swal.fire('Monto inválido', errMsg, 'warning');
                return;
            }

            dpmState = selected;
            if (uuids.length > 0 && !$('#cfdiTipoRel').val() && !$('#cfdiRelUUID').val()) {
                setSelectVal($('#cfdiTipoRel'), '07');
                $('#cfdiRelUUID').val(uuids.join(','));
            }

            recalcTotals();
            $('#modalDownPayments').modal('hide');
        });

        // =========================================================================
        // 8. GUARDAR BORRADOR, ENVIAR A SAP Y REFRESCAR TIMBRADO
        // =========================================================================

        function collectFormPayload() {
            return csrfData({
                id: $('#idInvoice').val(),
                docCategory: docCategory,
                idEmpresa: $('#idEmpresa').val(),
                idSucursal: $('#idSucursal').val(),
                bplIdSAP: $('#bplIdSAP').val(),
                seriesSAP: $('#seriesSAP').val(),
                seriesName: $('#seriesName').val(),
                tipoVenta: $('#tipoVenta').val(),
                whsCode: $('#whsCode').val(),
                idPriceList: $('#idPriceList').val(),
                namePriceList: $('#namePriceList').val(),
                slpCodeSAP: $('#slpCodeSAP').val(),
                ownerCodeSAP: $('#ownerCodeSAP').val(),
                cardCode: $('#cardCode').val(),
                cardName: $('#cardName').val(),
                rfc: $('#rfc').val(),
                cntctCode: $('#cntctCode').val(),
                numAtCard: $('#numAtCard').val(),
                moneda: $('#moneda').val(),
                tipoCambio: $('#tipoCambio').val(),
                fecha: $('#fecha').val(),
                fechaVencimiento: $('#fechaVencimiento').val(),
                fechaDocumento: $('#fechaDocumento').val(),
                groupNum: $('#groupNum').val(),
                groupNumName: $('#groupNumName').val(),
                paymentMethod: $('#paymentMethod').val(),
                proyecto: $('#proyecto').val(),
                // Logística / Dirección Fiscal (C.P. editable para timbrado)
                payToCode: $('#payToCode').val(),
                shipToCode: $('#shipToCode').val(),
                billStreet: $('#billStreet').val(),
                billStreetNo: $('#billStreetNo').val(),
                billBlock: $('#billBlock').val(),
                billCity: $('#billCity').val(),
                billZipCode: $('#billZipCode').val(),
                billCounty: $('#billCounty').val(),
                billState: $('#billState').val(),
                billCountry: $('#billCountry').val(),
                billBuilding: $('#billBuilding').val(),
                // Timbrado CFDI 4.0 + Factura Global
                regimenFiscal: $('#regimenFiscal').val(),
                timbrar: $('#timbrar').val(),
                usoCFDI: $('#usoCFDI').val(),
                metodoPago: $('#metodoPago').val(),
                cfdiVersion: $('#cfdiVersion').val(),
                cfdiTipoRel: $('#cfdiTipoRel').val(),
                cfdiRelUUID: $('#cfdiRelUUID').val(),
                cfdiPeriod: $('#cfdiPeriod').val(),
                cfdiMonths: $('#cfdiMonths').val(),
                cfdiYear: $('#cfdiYear').val(),
                reembolso: $('#reembolso').val(),
                // Anticipo / Base / Totales / Partidas
                dpmPrcnt: $('#dpmPrcnt').length ? $('#dpmPrcnt').val() : 100,
                downPaymentsJson: JSON.stringify(dpmState),
                baseType: $('#baseType').val(),
                baseEntry: $('#baseEntry').val(),
                baseDocNum: $('#baseDocNum').val(),
                porcIva: $('#porcIva').val(),
                descuentoPrcnt: $('#descuentoPrcnt').val(),
                observaciones: $('#observaciones').val(),
                productos: JSON.stringify(linesState)
            });
        }

        function validateBeforeSave(willSendSap) {
            if (!$('#idEmpresa').val() || $('#idEmpresa').val() === '0' || !$('#idSucursal').val() || $('#idSucursal').val() === '0') {
                Swal.fire('Empresa / Sucursal', 'Debes seleccionar una Empresa y una Sucursal autorizadas.', 'warning');
                return false;
            }
            if (!$('#cardCode').val()) {
                Swal.fire('Falta cliente', 'Selecciona un Cliente SAP.', 'warning');
                return false;
            }
            if (!linesState.length) {
                Swal.fire('Sin partidas', 'Agrega al menos un artículo o copia desde un documento base.', 'warning');
                return false;
            }
            var cp = ($('#billZipCode').val() || '').trim();
            if ($('#timbrar').val() === 'Y' && cp !== '' && !/^\d{5}$/.test(cp)) {
                Swal.fire('Código Postal inválido', 'El C.P. fiscal en Logística debe tener exactamente 5 dígitos para timbrar CFDI 4.0.', 'warning');
                $('#tab-logistics-link').tab('show');
                return false;
            }
            if (willSendSap && $('#timbrar').val() === 'Y' && cp === '') {
                Swal.fire('Falta Código Postal', 'Captura el Código Postal fiscal de 5 dígitos en la pestaña Logística (o en el campo rápido C.P.) antes de enviar a SAP.', 'warning');
                $('#tab-logistics-link').tab('show');
                return false;
            }
            return true;
        }

        function setSubmitButtonsDisabled(disabled) {
            $('#btnSaveDraft, #btnSaveAndSendSAP').prop('disabled', disabled);
        }

        function saveDraft(thenSendToSap) {
            if (!validateBeforeSave(thenSendToSap))
                return;

            setSubmitButtonsDisabled(true);
            showSwalLoading(thenSendToSap ? 'Guardando y enviando a SAP...' : 'Guardando borrador...');

            $.ajax({
                url: "<?= base_url('admin/invoicesSAP/save') ?>",
                type: 'POST',
                dataType: 'json',
                data: collectFormPayload(),
                success: function (res) {
                    updateCsrf(res);
                    if (!res || res.error) {
                        setSubmitButtonsDisabled(false);
                        Swal.fire('Error al guardar', (res && res.message) ? res.message : 'No se pudo guardar el borrador.', 'error');
                        return;
                    }

                    $('#idInvoice').val(res.id);
                    $('#uuidInvoice').val(res.UUID);

                    if (!thenSendToSap) {
                        setSubmitButtonsDisabled(false);
                        Swal.fire('Guardado', res.message, 'success').then(function () {
                            window.location.href = "<?= base_url('admin/invoicesSAP/edit') ?>/" + encodeURIComponent(res.UUID);
                        });
                        return;
                    }

                    // Paso 2: enviar inmediatamente a SAP Service Layer con el nuevo token CSRF
                    $.ajax({
                        url: "<?= base_url('admin/invoicesSAP/sendToSAP') ?>",
                        type: 'POST',
                        dataType: 'json',
                        data: csrfData({idInvoice: res.id}),
                        success: function (sapRes) {
                            updateCsrf(sapRes);
                            setSubmitButtonsDisabled(false);
                            if (!sapRes || sapRes.error) {
                                Swal.fire(
                                        'Borrador guardado, pero SAP rechazó el envío',
                                        (sapRes && sapRes.message) ? sapRes.message : 'Error en Service Layer.',
                                        'warning'
                                        );
                            } else {
                                Swal.fire('Documento creado en SAP', sapRes.message, 'success').then(function () {
                                    window.location.href = "<?= base_url('admin/invoicesSAP/edit') ?>/" + encodeURIComponent(res.UUID);
                                });
                            }
                        },
                        error: function (xhr) {
                            setSubmitButtonsDisabled(false);
                            Swal.fire('Error al enviar a SAP', extractAjaxError(xhr, 'Fallo de red o servidor.'), 'error');
                        }
                    });
                },
                error: function (xhr) {
                    setSubmitButtonsDisabled(false);
                    Swal.fire('Error al guardar', extractAjaxError(xhr, 'Fallo de red o servidor.'), 'error');
                }
            });
        }

        $('#btnSaveDraft').on('click', function () {
            saveDraft(false);
        });

        $('#btnSaveAndSendSAP').on('click', function () {
            if (!validateBeforeSave(true))
                return;

            Swal.fire({
                title: '¿Guardar y enviar a SAP?',
                text: 'Se creará el documento oficial en SAP B1 con el C.P. fiscal (' + ($('#billZipCode').val() || 'N/D') + ') y los datos de timbrado configurados.',
                icon: 'question',
                type: 'question',
                showCancelButton: true,
                confirmButtonColor: '#28a745',
                confirmButtonText: 'Sí, enviar a SAP',
                cancelButtonText: 'Cancelar'
            }).then(function (r) {
                if (isSwalConfirmed(r)) {
                    saveDraft(true);
                }
            });
        });

        $('#btnRefreshTimbradoForm').on('click', function () {
            var id = $('#idInvoice').val();
            if (!id)
                return;
            var $btn = $(this).prop('disabled', true);
            $.ajax({
                url: "<?= base_url('admin/invoicesSAP/refreshTimbradoAjax') ?>",
                type: 'POST',
                dataType: 'json',
                data: csrfData({idInvoice: id}),
                success: function (res) {
                    updateCsrf(res);
                    $btn.prop('disabled', false);
                    if (!res || res.error) {
                        Swal.fire('Error', (res && res.message) ? res.message : 'No se pudo consultar SAP.', 'error');
                        return;
                    }
                    var live = res.live || {};
                    $('#folioFiscalRead').val(live.folioFiscal || '');
                    $('#archivoXMLRead').val(live.archivoXML || '');
                    $('#archivoPDFRead').val(live.archivoPDF || '');
                    Swal.fire(
                            'Estatus actualizado desde SAP',
                            live.folioFiscal ? ('UUID: ' + live.folioFiscal) : (live.errorTimbrado || 'Aún sin timbrar en SAP.'),
                            live.folioFiscal ? 'success' : (live.errorTimbrado ? 'error' : 'info')
                            ).then(function () {
                        window.location.reload();
                    });
                },
                error: function (xhr) {
                    $btn.prop('disabled', false);
                    Swal.fire('Error', extractAjaxError(xhr), 'error');
                }
            });
        });

        // =========================================================================
        // 9. INICIALIZACIÓN AL ABRIR LA PANTALLA
        // =========================================================================

        $(function () {
            initStaticSelect2();
            initSucursalSelect2();
            syncCpUI(initialInvoice.billZipCode || '');
            var hasExisting = parseInt(initialInvoice.id || 0, 10) > 0;

            loadContextAndCatalogs(hasExisting, false).always(function () {
                if (hasExisting && initialInvoice.cardCode) {
                    loadClientDetails(initialInvoice.cardCode, true).always(function () {
                        recalcTotals();
                        isInitializing = false;
                    });
                } else {
                    recalcTotals();
                    isInitializing = false;
                }
            });
        });
    })();
</script>
<?= $this->endSection() ?>