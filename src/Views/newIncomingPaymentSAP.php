<?= $this->include('julio101290\boilerplate\Views\load\select2') ?>
<?= $this->extend('julio101290\boilerplate\Views\layout\index') ?>

<?php
$docType          = (string) ($payment['docType'] ?? 'rCustomer');
$isReadOnly       = !empty($isReadOnly);
$isSynced         = ((int) ($payment['sapSynced'] ?? 0) === 1);
$canCreateAccount = !empty($canCreateAccount);
$canSendSAP       = !empty($canSendSAP);
$canPrint         = !empty($canPrint);
$roAttr           = $isReadOnly ? 'readonly disabled' : '';
$roInput          = $isReadOnly ? 'readonly' : '';
$accentColor      = '#1e7e34';
$paymentMean      = strtoupper((string) ($payment['paymentMean'] ?? 'TRANSFER'));
?>

<?= $this->section('css') ?>
<style>
    .pay-form-card {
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
    #tblOpenDocs th,
    #tblGlAccounts th,
    #tblChecks th {
        background-color: <?= $accentColor ?>;
        color: #ffffff;
        font-size: 0.76rem;
        white-space: nowrap;
        padding: 5px 6px;
    }
    #tblOpenDocs td,
    #tblGlAccounts td,
    #tblChecks td {
        padding: 3px 5px;
        vertical-align: middle;
        font-size: 0.78rem;
    }
    #tblOpenDocs tr.row-selected {
        background-color: #eafaf1 !important;
    }
    #tblOpenDocs input.form-control-sm,
    #tblGlAccounts input.form-control-sm,
    #tblGlAccounts select.form-control-sm,
    #tblChecks input.form-control-sm,
    #tblChecks select.form-control-sm {
        font-size: 0.76rem;
        padding: 2px 5px;
        height: calc(1.5em + 0.35rem + 2px);
    }
    .totals-box th {
        background-color: #f4f6f9;
        font-size: 0.8rem;
        width: 50%;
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
    .nav-tabs .nav-link.active {
        font-weight: 700;
        border-top: 2px solid <?= $accentColor ?>;
        color: <?= $accentColor ?>;
    }
    .mean-card {
        border: 1px solid #dee2e6;
        border-left: 4px solid <?= $accentColor ?>;
        border-radius: 4px;
        padding: 10px 12px;
        background: #fcfdfd;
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

<div class="card pay-form-card shadow-sm">
    <!-- BARRA SUPERIOR -->
    <div class="card-header py-2 d-flex flex-wrap justify-content-between align-items-center">
        <div class="d-flex align-items-center flex-wrap">
            <h5 class="mb-0 font-weight-bold text-dark mr-2">
                <i class="fas fa-hand-holding-usd text-success mr-1"></i>
                <?= esc($title ?? 'Pago Recibido SAP') ?>
                <?php if (!empty($payment['codigo'])): ?>
                    (Web #<?= (int) $payment['codigo'] ?>)
                <?php endif; ?>
            </h5>
            <?php if ($isSynced): ?>
                <span class="badge badge-success mr-1">
                    <i class="fas fa-check-circle mr-1"></i>SAP #<?= esc(($payment['seriesName'] ? $payment['seriesName'] . '-' : '') . $payment['sapDocNum']) ?>
                </span>
                <?php if (!empty($payment['folioFiscal'])): ?>
                    <span class="badge badge-primary mr-1" title="UUID REP SAT">
                        <i class="fas fa-stamp mr-1"></i><?= esc(substr((string) $payment['folioFiscal'], 0, 18)) ?>...
                    </span>
                <?php elseif (!empty($payment['errorTimbrado'])): ?>
                    <span class="badge badge-danger mr-1">
                        <i class="fas fa-exclamation-triangle mr-1"></i>Error Timbrado REP
                    </span>
                <?php endif; ?>
            <?php else: ?>
                <span class="badge badge-warning text-dark">
                    <i class="fas fa-edit mr-1"></i>Borrador Local
                </span>
            <?php endif; ?>
        </div>

        <div class="mt-2 mt-md-0">
            <?php if ($isSynced): ?>
                <button type="button" id="btnRefreshTimbradoForm" class="btn btn-outline-success btn-sm">
                    <i class="fas fa-sync-alt mr-1"></i> Refrescar Timbrado REP
                </button>
                <?php if ($canPrint): ?>
                    <a href="<?= base_url('admin/incomingPaymentsSAP/printPayment/' . (int) $payment['id']) ?>" target="_blank" class="btn btn-danger btn-sm ml-1">
                        <i class="fas fa-file-pdf mr-1"></i> Imprimir Recibo / REP
                    </a>
                <?php endif; ?>
            <?php endif; ?>
            <a href="<?= base_url('admin/incomingPaymentsSAP') ?>" class="btn btn-secondary btn-sm ml-1">
                <i class="fas fa-arrow-left mr-1"></i> Volver al Listado
            </a>
        </div>
    </div>

    <div class="card-body py-2">
        <form id="frmIncomingPaymentSAP" autocomplete="off">
            <!-- CAMPOS OCULTOS DE CONTROL -->
            <input type="hidden" id="idPayment" name="id" value="<?= (int) ($payment['id'] ?? 0) ?>">
            <input type="hidden" id="uuidPayment" value="<?= esc($payment['UUID'] ?? '') ?>">
            <input type="hidden" id="bplIdSAP" name="bplIdSAP" value="<?= (int) ($payment['bplIdSAP'] ?? 0) ?>">
            <input type="hidden" id="seriesName" name="seriesName" value="<?= esc($payment['seriesName'] ?? '') ?>">
            <input type="hidden" id="cardName" name="cardName" value="<?= esc($payment['cardName'] ?? '') ?>">

            <!-- ALERTA ERROR DE TIMBRADO REP -->
            <?php if ($isSynced && !empty($payment['errorTimbrado']) && empty($payment['folioFiscal'])): ?>
                <div class="alert alert-danger py-2 px-3 mb-2 small">
                    <strong><i class="fas fa-exclamation-triangle mr-1"></i> Error reportado por el PAC / Timbrador REP:</strong>
                    <?= esc($payment['errorTimbrado']) ?>
                </div>
            <?php endif; ?>

            <!-- =============================================================== -->
            <!-- CABECERA: SOCIO / TIMBRADO IZQUIERDA | SERIE / FECHAS DERECHA   -->
            <!-- =============================================================== -->
            <div class="row">
                <!-- Columna Izquierda -->
                <div class="col-lg-7">
                    <div class="section-title"><i class="fas fa-user-tie mr-1"></i> Empresa, Sucursal y Socio de Negocios</div>

                    <div class="form-row">
                        <div class="form-group col-md-4 mb-2">
                            <label class="form-label-xs">Empresa <span class="text-danger">*</span></label>
                            <select id="idEmpresa" name="idEmpresa" class="form-control form-control-sm" style="width:100%;" <?= $roAttr ?>>
                                <option value="0">Seleccione Empresa</option>
                                <?php foreach (($empresas ?? []) as $emp): ?>
                                    <option value="<?= (int) $emp['id'] ?>" <?= ((int) ($payment['idEmpresa'] ?? 0) === (int) $emp['id']) ? 'selected' : '' ?>>
                                        <?= (int) $emp['id'] ?> - <?= esc($emp['nombre']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group col-md-4 mb-2">
                            <label class="form-label-xs">Sucursal (<code>BPLId</code>) <span class="text-danger">*</span></label>
                            <select id="idSucursal" name="idSucursal" class="form-control form-control-sm" style="width:100%;" <?= $roAttr ?>>
                                <?php if (!empty($payment['idSucursal'])): ?>
                                    <option value="<?= (int) $payment['idSucursal'] ?>" selected>
                                        <?= esc(!empty($nombreSucursal) ? $nombreSucursal : ('Sucursal #' . (int) $payment['idSucursal'])) ?>
                                    </option>
                                <?php else: ?>
                                    <option value="0">Seleccione Sucursal</option>
                                <?php endif; ?>
                            </select>
                        </div>
                        <div class="form-group col-md-4 mb-2">
                            <label class="form-label-xs d-block">Clase de Pago</label>
                            <div class="pt-1">
                                <div class="custom-control custom-radio custom-control-inline mr-2">
                                    <input type="radio" id="dtCustomer" name="docType" value="rCustomer" class="custom-control-input"
                                           <?= ($docType === 'rCustomer') ? 'checked' : '' ?> <?= $roAttr ?>>
                                    <label class="custom-control-label small" for="dtCustomer">Cliente</label>
                                </div>
                                <div class="custom-control custom-radio custom-control-inline mr-2">
                                    <input type="radio" id="dtSupplier" name="docType" value="rSupplier" class="custom-control-input"
                                           <?= ($docType === 'rSupplier') ? 'checked' : '' ?> <?= $roAttr ?>>
                                    <label class="custom-control-label small" for="dtSupplier">Proveedor</label>
                                </div>
                                <?php if ($canCreateAccount || $docType === 'rAccount'): ?>
                                    <div class="custom-control custom-radio custom-control-inline mr-0">
                                        <input type="radio" id="dtAccount" name="docType" value="rAccount" class="custom-control-input"
                                               <?= ($docType === 'rAccount') ? 'checked' : '' ?> <?= $roAttr ?>>
                                        <label class="custom-control-label small" for="dtAccount">Cuenta</label>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Bloque Socio de Negocios (se oculta en modo rAccount) -->
                    <div id="blockPartnerFields" class="<?= ($docType === 'rAccount') ? 'd-none' : '' ?>">
                        <div class="form-row">
                            <div class="form-group col-md-7 mb-2">
                                <label class="form-label-xs">Socio de Negocios (<code>OCRD</code> filtrado por <code>CRD8</code>) <span class="text-danger">*</span></label>
                                <select id="cardCode" name="cardCode" class="form-control form-control-sm" style="width:100%;" <?= $roAttr ?>>
                                    <?php if (!empty($payment['cardCode'])): ?>
                                        <option value="<?= esc($payment['cardCode']) ?>" selected>
                                            <?= esc($payment['cardCode'] . ' - ' . ($payment['cardName'] ?? '')) ?>
                                        </option>
                                    <?php endif; ?>
                                </select>
                            </div>
                            <div class="form-group col-md-2 mb-2">
                                <label class="form-label-xs">RFC</label>
                                <input type="text" id="rfc" name="rfc" class="form-control form-control-sm text-uppercase"
                                       value="<?= esc($payment['rfc'] ?? '') ?>" readonly>
                            </div>
                            <div class="form-group col-md-3 mb-2">
                                <label class="form-label-xs">Contacto (<code>OCPR</code>)</label>
                                <select id="cntctCode" name="cntctCode" class="form-control form-control-sm" style="width:100%;" <?= $roAttr ?>>
                                    <option value="">-- Sin contacto --</option>
                                </select>
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="form-group col-md-5 mb-2">
                                <label class="form-label-xs">Destinatario de Factura (<code>PayToCode</code>)</label>
                                <select id="payToCode" name="payToCode" class="form-control form-control-sm" style="width:100%;" <?= $roAttr ?>>
                                    <option value="">-- Dirección --</option>
                                    <?php if (!empty($payment['payToCode'])): ?>
                                        <option value="<?= esc($payment['payToCode']) ?>" selected><?= esc($payment['payToCode']) ?></option>
                                    <?php endif; ?>
                                </select>
                            </div>
                            <div class="form-group col-md-7 mb-2">
                                <label class="form-label-xs">Dirección (<code>Address</code>)</label>
                                <input type="text" id="address" name="address" class="form-control form-control-sm"
                                       value="<?= esc(str_replace(["\r", "\n"], ', ', (string) ($payment['address'] ?? ''))) ?>" <?= $roInput ?>>
                            </div>
                        </div>
                    </div>

                    <!-- Fila rápida de Timbrado REP -->
                    <div class="section-title mt-1"><i class="fas fa-stamp mr-1"></i> Parámetros Rápidos de Timbrado REP (<code>ORCT</code>)</div>
                    <div class="form-row">
                        <div class="form-group col-md-2 mb-2">
                            <label class="form-label-xs">Timbrar</label>
                            <select id="timbrar" name="timbrar" class="form-control form-control-sm" style="width:100%;" <?= $roAttr ?>>
                                <option value="N" <?= (($payment['timbrar'] ?? 'N') !== 'Y') ? 'selected' : '' ?>>No (N)</option>
                                <option value="Y" <?= (($payment['timbrar'] ?? 'N') === 'Y') ? 'selected' : '' ?>>Sí (Y)</option>
                            </select>
                        </div>
                        <div class="form-group col-md-3 mb-2">
                            <label class="form-label-xs">Fecha Pago (<code>U_FechaPago</code>)</label>
                            <input type="date" id="fechaPago" name="fechaPago" class="form-control form-control-sm"
                                   value="<?= esc(substr((string) ($payment['fechaPago'] ?? date('Y-m-d')), 0, 10)) ?>" <?= $roInput ?>>
                        </div>
                        <div class="form-group col-md-2 mb-2">
                            <label class="form-label-xs">Hora Pago</label>
                            <input type="text" id="horaPago" name="horaPago" class="form-control form-control-sm text-center"
                                   value="<?= esc($payment['horaPago'] ?? date('H:i:s')) ?>" placeholder="HH:MM:SS" <?= $roInput ?>>
                        </div>
                        <div class="form-group col-md-5 mb-2">
                            <label class="form-label-xs">Forma Pago SAT (<code>U_PeyMethod</code>)</label>
                            <select id="formaPagoSAT" name="formaPagoSAT" class="form-control form-control-sm" style="width:100%;" <?= $roAttr ?>>
                                <option value="03">03 - Transferencia electrónica de fondos</option>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- Columna Derecha -->
                <div class="col-lg-5">
                    <div class="section-title"><i class="fas fa-calendar-alt mr-1"></i> Serie, Fechas y Clasificación</div>
                    <div class="form-row">
                        <div class="form-group col-md-6 mb-2">
                            <label class="form-label-xs">Serie SAP (<code>NNM1</code> - ObjType 24)</label>
                            <select id="seriesSAP" name="seriesSAP" class="form-control form-control-sm" style="width:100%;" <?= $roAttr ?>>
                                <option value="0">-- Automática --</option>
                            </select>
                        </div>
                        <div class="form-group col-md-3 mb-2">
                            <label class="form-label-xs">Folio Web</label>
                            <input type="text" class="form-control form-control-sm text-center font-weight-bold"
                                   value="<?= !empty($payment['codigo']) ? (int) $payment['codigo'] : 'Nuevo' ?>" readonly>
                        </div>
                        <div class="form-group col-md-3 mb-2">
                            <label class="form-label-xs">DocNum SAP</label>
                            <input type="text" class="form-control form-control-sm text-center font-weight-bold"
                                   value="<?= !empty($payment['sapDocNum']) ? (int) $payment['sapDocNum'] : '-' ?>" readonly>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group col-md-4 mb-2">
                            <label class="form-label-xs">Contabilización</label>
                            <input type="date" id="fecha" name="fecha" class="form-control form-control-sm"
                                   value="<?= esc(substr((string) ($payment['fecha'] ?? date('Y-m-d')), 0, 10)) ?>" <?= $roInput ?>>
                        </div>
                        <div class="form-group col-md-4 mb-2">
                            <label class="form-label-xs">Vencimiento</label>
                            <input type="date" id="fechaVencimiento" name="fechaVencimiento" class="form-control form-control-sm"
                                   value="<?= esc(substr((string) ($payment['fechaVencimiento'] ?? date('Y-m-d')), 0, 10)) ?>" <?= $roInput ?>>
                        </div>
                        <div class="form-group col-md-4 mb-2">
                            <label class="form-label-xs">Fecha Documento</label>
                            <input type="date" id="fechaDocumento" name="fechaDocumento" class="form-control form-control-sm"
                                   value="<?= esc(substr((string) ($payment['fechaDocumento'] ?? date('Y-m-d')), 0, 10)) ?>" <?= $roInput ?>>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group col-md-4 mb-2">
                            <label class="form-label-xs">Referencia</label>
                            <input type="text" id="counterReference" name="counterReference" maxlength="8" class="form-control form-control-sm"
                                   value="<?= esc($payment['counterReference'] ?? '') ?>" placeholder="Máx. 8 car." <?= $roInput ?>>
                        </div>
                        <div class="form-group col-md-5 mb-2">
                            <label class="form-label-xs">Moneda / T.C.</label>
                            <div class="input-group input-group-sm">
                                <select id="docCurrency" name="docCurrency" class="form-control form-control-sm" style="max-width:72px;" <?= $roAttr ?>>
                                    <option value="MXP" <?= (($payment['docCurrency'] ?? 'MXP') === 'MXP') ? 'selected' : '' ?>>MXP</option>
                                    <option value="USD" <?= (($payment['docCurrency'] ?? 'MXP') === 'USD') ? 'selected' : '' ?>>USD</option>
                                </select>
                                <input type="number" step="0.000001" id="docRate" name="docRate" class="form-control form-control-sm text-right"
                                       value="<?= esc($payment['docRate'] ?? '1.000000') ?>" <?= $roInput ?>>
                            </div>
                        </div>
                        <div class="form-group col-md-3 mb-2">
                            <label class="form-label-xs">Pago Pesos</label>
                            <select id="pagoPesos" name="pagoPesos" class="form-control form-control-sm" style="width:100%;" <?= $roAttr ?>>
                                <option value="N" <?= (($payment['pagoPesos'] ?? 'N') !== 'Y') ? 'selected' : '' ?>>No</option>
                                <option value="Y" <?= (($payment['pagoPesos'] ?? 'N') === 'Y') ? 'selected' : '' ?>>Sí</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group col-md-4 mb-2">
                            <label class="form-label-xs">Tipo de Pago</label>
                            <select id="gloPaymentType" name="gloPaymentType" class="form-control form-control-sm" style="width:100%;" <?= $roAttr ?>>
                                <option value="">-- Ninguno --</option>
                            </select>
                        </div>
                        <div class="form-group col-md-4 mb-2">
                            <label class="form-label-xs">Código Movto</label>
                            <input type="text" id="gloCodeMov" name="gloCodeMov" class="form-control form-control-sm"
                                   value="<?= esc($payment['gloCodeMov'] ?? '') ?>" <?= $roInput ?>>
                        </div>
                        <div class="form-group col-md-4 mb-2">
                            <label class="form-label-xs">Auxiliar</label>
                            <input type="text" id="fzAuxiliar" name="fzAuxiliar" class="form-control form-control-sm"
                                   value="<?= esc($payment['fzAuxiliar'] ?? '') ?>" <?= $roInput ?>>
                        </div>
                    </div>
                </div>
            </div>

            <!-- =============================================================== -->
            <!-- PESTAÑAS: CONTENIDO | MEDIOS DE PAGO | DATOS REP / SPEI         -->
            <!-- =============================================================== -->
            <ul class="nav nav-tabs mt-2" id="paymentTabs" role="tablist">
                <li class="nav-item">
                    <a class="nav-link active py-1 px-3" id="tab-content-link" data-toggle="tab" href="#tabContent" role="tab">
                        <i class="fas fa-file-invoice-dollar mr-1"></i> Contenido (<span id="lblSelectedDocsCount">0</span>)
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link py-1 px-3" id="tab-means-link" data-toggle="tab" href="#tabPaymentMeans" role="tab">
                        <i class="fas fa-money-check-alt mr-1"></i> Medios de Pago
                        <span id="badgeMeanTab" class="badge badge-success ml-1"><?= esc($paymentMean) ?></span>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link py-1 px-3" id="tab-rep-link" data-toggle="tab" href="#tabRepData" role="tab">
                        <i class="fas fa-university mr-1"></i> Documentos Electrónicos / Banco Ordenante / SPEI
                    </a>
                </li>
            </ul>

            <div class="tab-content border border-top-0 p-2 mb-3 bg-white">
                <!-- TAB 1: CONTENIDO (DOCUMENTOS ABIERTOS O CUENTAS CONTABLES) -->
                <div class="tab-pane fade show active" id="tabContent" role="tabpanel">
                    <!-- Vista A: Documentos Abiertos del Cliente / Proveedor (OINV + ODPI) -->
                    <div id="panelOpenDocs" class="<?= ($docType === 'rAccount') ? 'd-none' : '' ?>">
                        <div class="d-flex flex-wrap justify-content-between align-items-center mb-2">
                            <div class="input-group input-group-sm" style="max-width:300px;">
                                <div class="input-group-prepend">
                                    <span class="input-group-text"><i class="fas fa-filter"></i></span>
                                </div>
                                <input type="text" id="txtFilterOpenDocs" class="form-control" placeholder="Filtrar folio, UUID o fecha...">
                            </div>
                            <?php if (!$isReadOnly): ?>
                                <div class="mt-1 mt-md-0">
                                    <button type="button" id="btnReloadOpenDocs" class="btn btn-outline-info btn-sm">
                                        <i class="fas fa-sync-alt mr-1"></i> Recargar Abiertos
                                    </button>
                                    <button type="button" id="btnSelectAllDocs" class="btn btn-outline-success btn-sm ml-1">
                                        <i class="fas fa-check-square mr-1"></i> Seleccionar todo
                                    </button>
                                    <button type="button" id="btnUnselectAllDocs" class="btn btn-outline-secondary btn-sm ml-1">
                                        <i class="far fa-square mr-1"></i> Desmarcar todo
                                    </button>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="table-responsive" style="max-height:360px; overflow-y:auto;">
                            <table id="tblOpenDocs" class="table table-bordered table-hover table-sm mb-0">
                                <thead>
                                    <tr>
                                        <th style="width:36px;" class="text-center">Sel</th>
                                        <th>Nº Documento</th>
                                        <th>Clase</th>
                                        <th>Fecha</th>
                                        <th>Vencimiento</th>
                                        <th>UUID Fiscal</th>
                                        <th class="text-right">Total</th>
                                        <th class="text-right">Saldo Vencido</th>
                                        <th style="width:130px;" class="text-right">Pago Total</th>
                                        <th style="min-width:110px;">Equipo AF</th>
                                        <th class="text-center">Días Atraso</th>
                                    </tr>
                                </thead>
                                <tbody id="tbodyOpenDocs">
                                    <tr>
                                        <td colspan="11" class="text-center text-muted py-3">
                                            Selecciona una Sucursal y un Socio de Negocios para cargar sus facturas abiertas.
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Vista B: Cuentas Contables (modo rAccount) -->
                    <div id="panelGlAccounts" class="<?= ($docType !== 'rAccount') ? 'd-none' : '' ?>">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <small class="text-muted">Captura las cuentas de mayor (<code>PaymentAccounts</code>) que integran este ingreso.</small>
                            <?php if (!$isReadOnly): ?>
                                <button type="button" id="btnAddGlAccountRow" class="btn btn-success btn-sm">
                                    <i class="fas fa-plus-circle mr-1"></i> Agregar Cuenta
                                </button>
                            <?php endif; ?>
                        </div>
                        <div class="table-responsive">
                            <table id="tblGlAccounts" class="table table-bordered table-sm mb-0">
                                <thead>
                                    <tr>
                                        <th style="width:32px;" class="text-center">#</th>
                                        <th style="min-width:240px;">Cuenta Contable (<code>OACT</code>)</th>
                                        <th style="min-width:200px;">Descripción</th>
                                        <th style="min-width:140px;">Equipo AF (Dim 1)</th>
                                        <th style="width:140px;" class="text-right">Importe</th>
                                    </tr>
                                </thead>
                                <tbody id="tbodyGlAccounts">
                                    <tr>
                                        <td colspan="5" class="text-center text-muted py-3">Sin cuentas agregadas.</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- TAB 2: MEDIOS DE PAGO (TRANSFERENCIA / EFECTIVO / CHEQUE) -->
                <div class="tab-pane fade" id="tabPaymentMeans" role="tabpanel">
                    <div class="form-row align-items-end mb-2">
                        <div class="form-group col-md-4 mb-2">
                            <label class="form-label-xs">Medio de Pago Principal <span class="text-danger">*</span></label>
                            <select id="paymentMean" name="paymentMean" class="form-control form-control-sm" style="width:100%;" <?= $roAttr ?>>
                                <option value="TRANSFER" <?= ($paymentMean === 'TRANSFER') ? 'selected' : '' ?>>Transferencia Bancaria</option>
                                <option value="CASH" <?= ($paymentMean === 'CASH') ? 'selected' : '' ?>>Efectivo / Caja</option>
                                <option value="CHECK" <?= ($paymentMean === 'CHECK') ? 'selected' : '' ?>>Cheque Nominativo</option>
                            </select>
                        </div>
                        <div class="form-group col-md-8 mb-2">
                            <div class="alert alert-light border py-1 px-2 mb-0 small text-muted">
                                <i class="fas fa-info-circle text-success mr-1"></i>
                                El importe del medio de pago se cuadra automáticamente con el <strong>Importe Total del Pago</strong> al guardar y enviar a SAP.
                            </div>
                        </div>
                    </div>

                    <!-- Subpanel A: Transferencia -->
                    <div id="meanPanelTransfer" class="mean-card <?= ($paymentMean !== 'TRANSFER') ? 'd-none' : '' ?>">
                        <div class="section-title"><i class="fas fa-university mr-1"></i> Datos de Transferencia Bancaria</div>
                        <div class="form-row">
                            <div class="form-group col-md-5 mb-2">
                                <label class="form-label-xs">Cuenta de Mayor / Banco (<code>TransferAccount</code>) <span class="text-danger">*</span></label>
                                <select id="transferAccount" name="transferAccount" class="form-control form-control-sm" style="width:100%;" <?= $roAttr ?>>
                                    <option value="">-- Seleccionar cuenta bancaria --</option>
                                </select>
                            </div>
                            <div class="form-group col-md-3 mb-2">
                                <label class="form-label-xs">Fecha Transferencia</label>
                                <input type="date" id="transferDate" name="transferDate" class="form-control form-control-sm"
                                       value="<?= esc(substr((string) ($payment['transferDate'] ?? date('Y-m-d')), 0, 10)) ?>" <?= $roInput ?>>
                            </div>
                            <div class="form-group col-md-4 mb-2">
                                <label class="form-label-xs">Referencia Bancaria (máx. 27 car.)</label>
                                <input type="text" id="transferReference" name="transferReference" maxlength="27" class="form-control form-control-sm"
                                       value="<?= esc($payment['transferReference'] ?? '') ?>" placeholder="Clave rastreo / referencia" <?= $roInput ?>>
                            </div>
                        </div>
                    </div>

                    <!-- Subpanel B: Efectivo -->
                    <div id="meanPanelCash" class="mean-card <?= ($paymentMean !== 'CASH') ? 'd-none' : '' ?>">
                        <div class="section-title"><i class="fas fa-money-bill-wave mr-1"></i> Datos de Efectivo / Caja</div>
                        <div class="form-row">
                            <div class="form-group col-md-6 mb-2">
                                <label class="form-label-xs">Cuenta de Efectivo / Caja (<code>CashAccount</code>) <span class="text-danger">*</span></label>
                                <select id="cashAccount" name="cashAccount" class="form-control form-control-sm" style="width:100%;" <?= $roAttr ?>>
                                    <option value="">-- Seleccionar cuenta de caja --</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <!-- Subpanel C: Cheques -->
                    <div id="meanPanelCheck" class="mean-card <?= ($paymentMean !== 'CHECK') ? 'd-none' : '' ?>">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <div class="section-title mb-0"><i class="fas fa-money-check mr-1"></i> Cheques (<code>PaymentChecks</code>)</div>
                            <?php if (!$isReadOnly): ?>
                                <button type="button" id="btnAddCheckRow" class="btn btn-success btn-xs">
                                    <i class="fas fa-plus mr-1"></i> Agregar Cheque
                                </button>
                            <?php endif; ?>
                        </div>
                        <div class="table-responsive">
                            <table id="tblChecks" class="table table-bordered table-sm mb-0">
                                <thead>
                                    <tr>
                                        <th style="width:32px;" class="text-center">#</th>
                                        <th style="width:130px;">Vencimiento</th>
                                        <th style="width:110px;">No. Cheque</th>
                                        <th style="min-width:160px;">Banco (<code>ODSC</code>)</th>
                                        <th style="min-width:130px;">Cuenta Bancaria</th>
                                        <th style="min-width:170px;">Cuenta Mayor Cheque</th>
                                        <th style="width:130px;" class="text-right">Importe</th>
                                    </tr>
                                </thead>
                                <tbody id="tbodyChecks">
                                    <tr>
                                        <td colspan="7" class="text-center text-muted py-2">Sin cheques capturados.</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <div class="text-right small mt-1">
                            <strong>Suma de Cheques:</strong> <span id="lblChecksSum" class="text-success font-weight-bold">$0.00</span>
                        </div>
                    </div>
                </div>

                <!-- TAB 3: DATOS ELECTRÓNICOS REP / BANCO ORDENANTE / SPEI / SUSTITUCIÓN -->
                <div class="tab-pane fade" id="tabRepData" role="tabpanel">
                    <div class="row">
                        <div class="col-lg-6">
                            <div class="section-title"><i class="fas fa-landmark mr-1"></i> Banco Ordenante (Opcional CFDI Pago 2.0)</div>
                            <div class="form-row">
                                <div class="form-group col-md-6 mb-2">
                                    <label class="form-label-xs">RFC Banco Emisor (<code>U_RfcEmisorCtaOrd</code>)</label>
                                    <input type="text" id="rfcEmisorCtaOrd" name="rfcEmisorCtaOrd" maxlength="20"
                                           class="form-control form-control-sm text-uppercase"
                                           value="<?= esc($payment['rfcEmisorCtaOrd'] ?? '') ?>" placeholder="Ej. BBA830831LJ2" <?= $roInput ?>>
                                </div>
                                <div class="form-group col-md-6 mb-2">
                                    <label class="form-label-xs">Cuenta Ordenante (<code>U_CtaOrdenante</code>)</label>
                                    <input type="text" id="ctaOrdenante" name="ctaOrdenante" maxlength="60"
                                           class="form-control form-control-sm"
                                           value="<?= esc($payment['ctaOrdenante'] ?? '') ?>" placeholder="CLABE / Cuenta" <?= $roInput ?>>
                                </div>
                            </div>
                            <div class="form-group mb-2">
                                <label class="form-label-xs">Nombre Banco Extranjero (<code>U_NomBancoOrdExt</code>)</label>
                                <input type="text" id="nomBancoOrdExt" name="nomBancoOrdExt" maxlength="150"
                                       class="form-control form-control-sm"
                                       value="<?= esc($payment['nomBancoOrdExt'] ?? '') ?>" <?= $roInput ?>>
                            </div>

                            <div class="section-title mt-2"><i class="fas fa-exchange-alt mr-1"></i> Sustitución de REP Anterior</div>
                            <div class="form-row">
                                <div class="form-group col-md-4 mb-2">
                                    <label class="form-label-xs">Tipo Relación (<code>U_TipoCanPago</code>)</label>
                                    <select id="tipoCanPago" name="tipoCanPago" class="form-control form-control-sm" style="width:100%;" <?= $roAttr ?>>
                                        <option value="">-- Sin relación --</option>
                                        <option value="04" <?= (($payment['tipoCanPago'] ?? '') === '04') ? 'selected' : '' ?>>04 - Sustitución de CFDI previos</option>
                                    </select>
                                </div>
                                <div class="form-group col-md-8 mb-2">
                                    <label class="form-label-xs">UUID REP Relacionado (<code>U_FolioFiscalCan</code>)</label>
                                    <input type="text" id="folioFiscalCan" name="folioFiscalCan" class="form-control form-control-sm text-monospace"
                                           value="<?= esc($payment['folioFiscalCan'] ?? '') ?>" placeholder="UUID del REP sustituido" <?= $roInput ?>>
                                </div>
                            </div>
                        </div>

                        <div class="col-lg-6 border-left">
                            <div class="section-title"><i class="fas fa-shield-alt mr-1"></i> Cadena de Pago (SPEI - Opcional)</div>
                            <div class="form-row">
                                <div class="form-group col-md-4 mb-2">
                                    <label class="form-label-xs">Tipo Cadena (<code>U_TipoCadPago</code>)</label>
                                    <select id="tipoCadPago" name="tipoCadPago" class="form-control form-control-sm" style="width:100%;" <?= $roAttr ?>>
                                        <option value="">-- No aplica --</option>
                                        <option value="01" <?= (($payment['tipoCadPago'] ?? '') === '01') ? 'selected' : '' ?>>01 - SPEI</option>
                                    </select>
                                </div>
                                <div class="form-group col-md-8 mb-2">
                                    <label class="form-label-xs">Certificado Pago (<code>U_CertPago</code>)</label>
                                    <input type="text" id="certPago" name="certPago" class="form-control form-control-sm"
                                           value="<?= esc($payment['certPago'] ?? '') ?>" <?= $roInput ?>>
                                </div>
                            </div>
                            <div class="form-group mb-2">
                                <label class="form-label-xs">Cadena Pago (<code>U_CadPago</code>)</label>
                                <textarea id="cadPago" name="cadPago" rows="2" class="form-control form-control-sm" <?= $roInput ?>><?= esc($payment['cadPago'] ?? '') ?></textarea>
                            </div>
                            <div class="form-group mb-2">
                                <label class="form-label-xs">Sello Pago (<code>U_SelloPago</code>)</label>
                                <textarea id="selloPago" name="selloPago" rows="2" class="form-control form-control-sm" <?= $roInput ?>><?= esc($payment['selloPago'] ?? '') ?></textarea>
                            </div>
                        </div>
                    </div>

                    <?php if ($isSynced): ?>
                        <hr class="my-2">
                        <div class="form-row">
                            <div class="form-group col-md-4 mb-1">
                                <label class="form-label-xs">Folio Fiscal REP (<code>U_FolioFiscal</code>)</label>
                                <input type="text" id="folioFiscalRead" class="form-control form-control-sm text-monospace"
                                       value="<?= esc($payment['folioFiscal'] ?? '') ?>" readonly>
                            </div>
                            <div class="form-group col-md-4 mb-1">
                                <label class="form-label-xs">Ruta XML (<code>U_ArchivoXML</code>)</label>
                                <input type="text" id="archivoXMLRead" class="form-control form-control-sm"
                                       value="<?= esc($payment['archivoXML'] ?? '') ?>" readonly>
                            </div>
                            <div class="form-group col-md-4 mb-1">
                                <label class="form-label-xs">Ruta PDF (<code>U_ArchivoPDF</code>)</label>
                                <input type="text" id="archivoPDFRead" class="form-control form-control-sm"
                                       value="<?= esc($payment['archivoPDF'] ?? '') ?>" readonly>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- =============================================================== -->
            <!-- PIE: COMENTARIOS + PAGO A CUENTA Y TOTALES                      -->
            <!-- =============================================================== -->
            <div class="row">
                <div class="col-lg-7">
                    <div class="form-group mb-2">
                        <label class="form-label-xs">Comentarios (<code>Remarks</code>)</label>
                        <input type="text" id="comentarios" name="comentarios" maxlength="254" class="form-control form-control-sm"
                               value="<?= esc($payment['comentarios'] ?? '') ?>" placeholder="Comentarios del pago recibido..." <?= $roInput ?>>
                    </div>
                    <div class="form-group mb-2">
                        <label class="form-label-xs">Comentarios de Diario (<code>JournalRemarks</code>, máx. 50 car.)</label>
                        <input type="text" id="comentariosDiario" name="comentariosDiario" maxlength="50" class="form-control form-control-sm"
                               value="<?= esc($payment['comentariosDiario'] ?? '') ?>" placeholder="Póliza / diario contable..." <?= $roInput ?>>
                    </div>
                    <div class="form-row" id="blockControlAccount">
                        <div class="form-group col-md-6 mb-1">
                            <label class="form-label-xs">Cuenta Asociada (<code>ControlAccount</code> - Opcional)</label>
                            <input type="text" id="controlAccount" name="controlAccount" class="form-control form-control-sm"
                                   value="<?= esc($payment['controlAccount'] ?? '') ?>" placeholder="Dejar vacío para usar la del cliente" <?= $roInput ?>>
                        </div>
                        <div class="form-group col-md-6 mb-1">
                            <label class="form-label-xs">Capturado por</label>
                            <input type="text" class="form-control form-control-sm"
                                   value="<?= esc($payment['nombreUsuario'] ?? '') ?>" readonly>
                        </div>
                    </div>
                </div>

                <div class="col-lg-5">
                    <table class="table table-bordered table-sm totals-box mb-0">
                        <tr id="rowPayOnAccount" class="<?= ($docType === 'rAccount') ? 'd-none' : '' ?>">
                            <th>
                                <div class="custom-control custom-checkbox mb-0">
                                    <input type="checkbox" class="custom-control-input" id="payOnAccount" name="payOnAccount" value="1"
                                           <?= ((int) ($payment['payOnAccount'] ?? 0) === 1) ? 'checked' : '' ?> <?= $roAttr ?>>
                                    <label class="custom-control-label" for="payOnAccount">Pago a cuenta $:</label>
                                </div>
                            </th>
                            <td>
                                <input type="number" step="0.01" min="0" id="onAccountSum" name="onAccountSum"
                                       class="form-control form-control-sm text-right"
                                       value="<?= esc(number_format((float) ($payment['onAccountSum'] ?? 0), 2, '.', '')) ?>"
                                       <?= ($isReadOnly || (int) ($payment['payOnAccount'] ?? 0) !== 1) ? 'readonly' : '' ?>>
                            </td>
                        </tr>
                        <tr id="rowInvoicesTotal" class="<?= ($docType === 'rAccount') ? 'd-none' : '' ?>">
                            <th>Importe Documentos $:</th>
                            <td class="text-right font-weight-bold" id="lblInvoicesTotal">0.00</td>
                        </tr>
                        <tr class="total-grand">
                            <th>Importe Total Pago $:</th>
                            <td class="text-right" id="lblTotalPago">0.00</td>
                        </tr>
                    </table>
                </div>
            </div>

            <!-- BOTONES DE ACCIÓN -->
            <hr class="my-2">
            <div class="d-flex flex-wrap justify-content-between align-items-center">
                <div class="small text-muted">
                    <i class="fas fa-info-circle mr-1"></i>
                    Verifica el <strong>Medio de Pago</strong> y los datos de <strong>Timbrado REP</strong> antes de enviar a SAP.
                </div>
                <div>
                    <?php if (!$isReadOnly): ?>
                        <button type="button" id="btnSaveDraft" class="btn btn-primary btn-sm">
                            <i class="fas fa-save mr-1"></i> Guardar Borrador
                        </button>
                        <?php if ($canSendSAP): ?>
                            <button type="button" id="btnSaveAndSendSAP" class="btn btn-success btn-sm ml-1">
                                <i class="fas fa-cloud-upload-alt mr-1"></i> Guardar y Enviar a SAP
                            </button>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
        </form>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('js') ?>
<script>
(function () {
    var isReadOnly = <?= $isReadOnly ? 'true' : 'false' ?>;
    var isSynced   = <?= $isSynced ? 'true' : 'false' ?>;

    var initialPayment = <?= json_encode($payment, JSON_UNESCAPED_UNICODE) ?>;

    var savedInvoices   = [];
    var glAccountsState = [];
    var checksState     = [];

    try {
        savedInvoices = JSON.parse(initialPayment.invoicesJson || '[]');
        if (!Array.isArray(savedInvoices)) savedInvoices = [];
    } catch (e) { savedInvoices = []; }

    try {
        glAccountsState = JSON.parse(initialPayment.accountsJson || '[]');
        if (!Array.isArray(glAccountsState)) glAccountsState = [];
    } catch (e) { glAccountsState = []; }

    try {
        checksState = JSON.parse(initialPayment.checksJson || '[]');
        if (!Array.isArray(checksState)) checksState = [];
    } catch (e) { checksState = []; }

    // Mapa de documentos guardados en borrador para pre-seleccionarlos al recargar abiertos
    var savedInvoicesMap = {};
    savedInvoices.forEach(function (inv) {
        var k = String(inv.objType || 13) + ':' + String(inv.docEntry || 0);
        savedInvoicesMap[k] = inv;
    });

    var openDocsState   = [];
    var clientBillAddrs = {};
    var isInitializing  = true;

    var catalogsState = {
        series: [],
        bankAccounts: [],
        glAccounts: [],
        banks: [],
        dim1: [],
        formasPagoSAT: [],
        gloPaymentTypes: []
    };

    var select2Selectors = [
        '#idEmpresa', '#cntctCode', '#payToCode', '#timbrar', '#formaPagoSAT',
        '#seriesSAP', '#docCurrency', '#pagoPesos', '#gloPaymentType',
        '#paymentMean', '#transferAccount', '#cashAccount',
        '#tipoCanPago', '#tipoCadPago'
    ];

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
            if (clean) return clean.substring(0, 400);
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

    function fmtNum(n, dec) {
        var d = (dec === undefined) ? 2 : dec;
        var v = parseFloat(n || 0);
        if (isNaN(v)) v = 0;
        return v.toLocaleString('es-MX', { minimumFractionDigits: d, maximumFractionDigits: d });
    }

    function round2(n) {
        return Math.round((parseFloat(n || 0) + Number.EPSILON) * 100) / 100;
    }

    function getDocType() {
        return $('input[name="docType"]:checked').val() || 'rCustomer';
    }

    function setSelectVal($el, val) {
        if (!$el || !$el.length) return;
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

    function buildMiniOptions(items, valKey, textKey, selectedVal, emptyLabel) {
        var html = emptyLabel !== null ? '<option value="">' + escHtml(emptyLabel) + '</option>' : '';
        (items || []).forEach(function (it) {
            var v   = String(it[valKey] !== undefined ? it[valKey] : '');
            var t   = String(it[textKey] !== undefined ? it[textKey] : v);
            var sel = (String(selectedVal || '') === v) ? ' selected' : '';
            html += '<option value="' + escHtml(v) + '"' + sel + '>' + escHtml(t) + '</option>';
        });
        return html;
    }

    function initStaticSelect2() {
        if (!$.fn.select2) return;
        $(select2Selectors.join(',')).each(function () {
            var $s = $(this);
            if (!$s.hasClass('select2-hidden-accessible')) {
                $s.select2({ width: '100%' });
            }
        });
    }

    // Select2 de Sucursales idéntico a newRefund.php
    function initSucursalSelect2() {
        if (!$.fn.select2) return;
        $('#idSucursal').select2({
            width: '100%',
            ajax: {
                url: "<?= site_url('admin/sucursales/getSucursalesAjax') ?>",
                type: "POST",
                dataType: 'json',
                delay: 250,
                data: function (params) {
                    return {
                        searchTerm: params.term,
                        idEmpresa: $('#idEmpresa').val(),
                        [$('.txt_csrfname').attr('name')]: $('.txt_csrfname').val()
                    };
                },
                processResults: function (response) {
                    if (response && response.token) $('.txt_csrfname').val(response.token);
                    return { results: (response && Array.isArray(response.data)) ? response.data : [] };
                },
                cache: false
            }
        });
    }

    // =========================================================================
    // 1. ALTERNANCIA DE MODO (CLIENTE / PROVEEDOR / CUENTA) Y MEDIOS DE PAGO
    // =========================================================================

    function syncDocTypeUI() {
        var dt    = getDocType();
        var isAcc = (dt === 'rAccount');

        $('#blockPartnerFields').toggleClass('d-none', isAcc);
        $('#panelOpenDocs').toggleClass('d-none', isAcc);
        $('#panelGlAccounts').toggleClass('d-none', !isAcc);
        $('#rowPayOnAccount').toggleClass('d-none', isAcc);
        $('#rowInvoicesTotal').toggleClass('d-none', isAcc);
        $('#blockControlAccount').toggleClass('d-none', isAcc);

        if (isAcc) {
            renderGlAccountsTable();
        } else {
            renderOpenDocsTable();
        }
        recalcTotals();
    }

    $('input[name="docType"]').on('change', function () {
        if (isInitializing || isReadOnly) return;
        resetClientAndOpenDocs();
        syncDocTypeUI();
    });

    function syncPaymentMeanUI(autoSyncSat) {
        var m = ($('#paymentMean').val() || 'TRANSFER').toUpperCase();
        $('#badgeMeanTab').text(m);
        $('#meanPanelTransfer').toggleClass('d-none', m !== 'TRANSFER');
        $('#meanPanelCash').toggleClass('d-none', m !== 'CASH');
        $('#meanPanelCheck').toggleClass('d-none', m !== 'CHECK');

        if (autoSyncSat && !isInitializing && !isReadOnly) {
            if (m === 'TRANSFER') setSelectVal($('#formaPagoSAT'), '03');
            else if (m === 'CASH') setSelectVal($('#formaPagoSAT'), '01');
            else if (m === 'CHECK') setSelectVal($('#formaPagoSAT'), '02');
        }

        if (m === 'CHECK') {
            renderChecksTable();
        }
    }

    $('#paymentMean').on('change', function () {
        syncPaymentMeanUI(true);
    });

    $('#payOnAccount').on('change', function () {
        if (isReadOnly) return;
        var checked = $(this).is(':checked');
        $('#onAccountSum').prop('readonly', !checked);
        if (!checked) {
            $('#onAccountSum').val('0.00');
        }
        recalcTotals();
    });

    $('#onAccountSum').on('input change', recalcTotals);

    $('#payToCode').on('change', function () {
        var key = $(this).val();
        if (key && clientBillAddrs[key]) {
            $('#address').val(String(clientBillAddrs[key]).replace(/\r?\n/g, ', '));
        }
    });

    // =========================================================================
    // 2. CONTEXTO DE USUARIO (BPLId) Y CATÁLOGOS SAP (ORCT)
    // =========================================================================

    function updateSeriesNameHidden() {
        var serId = parseInt($('#seriesSAP').val() || 0, 10);
        var found = (catalogsState.series || []).find(function (s) { return parseInt(s.series, 10) === serId; });
        $('#seriesName').val(found ? found.seriesName : '');
    }

    function populateCatalogDropdowns(preserveSaved) {
        var pay = preserveSaved ? initialPayment : {};

        // Series SAP (NNM1 ObjectCode = 24)
        var savedSer = preserveSaved ? (pay.seriesSAP || '') : '';
        fillSelect(
            $('#seriesSAP'),
            catalogsState.series,
            'series',
            function (s) { return s.seriesName + ' (Sig: ' + s.nextNumber + ')'; },
            '-- Automática --',
            savedSer
        );
        if (!$('#seriesSAP').val() && catalogsState.series.length > 0) {
            setSelectVal($('#seriesSAP'), catalogsState.series[0].series);
        }
        updateSeriesNameHidden();

        // Cuentas bancarias / de caja (OACT.Finanse = Y)
        fillSelect($('#transferAccount'), catalogsState.bankAccounts, 'code', 'label', '-- Seleccionar cuenta bancaria --', preserveSaved ? pay.transferAccount : '');
        fillSelect($('#cashAccount'), catalogsState.bankAccounts, 'code', 'label', '-- Seleccionar cuenta de caja --', preserveSaved ? pay.cashAccount : '');

        // Forma de Pago SAT (U_PeyMethod) y Tipo de Pago (U_GLO_PaymentType)
        fillSelect($('#formaPagoSAT'), catalogsState.formasPagoSAT, 'code', 'name', null, preserveSaved ? (pay.formaPagoSAT || '03') : '03');
        fillSelect($('#gloPaymentType'), catalogsState.gloPaymentTypes, 'code', 'name', '-- Ninguno --', preserveSaved ? pay.gloPaymentType : '');
    }

    function loadContextAndCatalogs(preserveSaved, companyChanged) {
        var idEmpresa  = $('#idEmpresa').val() || 0;
        var idSucursal = companyChanged ? 0 : ($('#idSucursal').val() || 0);

        if (String(idEmpresa) === '0' || !idEmpresa || String(idSucursal) === '0' || !idSucursal) {
            return $.Deferred().resolve().promise();
        }

        return $.ajax({
            url: "<?= base_url('admin/incomingPaymentsSAP/getUserContextAjax') ?>",
            type: 'POST',
            dataType: 'json',
            data: csrfData({
                idEmpresa:  idEmpresa,
                idSucursal: idSucursal
            })
        }).then(function (ctxRes) {
            updateCsrf(ctxRes);
            if (!ctxRes || ctxRes.error) {
                Swal.fire('Aviso de contexto', (ctxRes && ctxRes.message) ? ctxRes.message : 'No se pudo resolver BPLId.', 'warning');
                return $.Deferred().reject().promise();
            }
            $('#bplIdSAP').val(parseInt(ctxRes.bplIdSAP || 0, 10));

            return $.ajax({
                url: "<?= base_url('admin/incomingPaymentsSAP/getCatalogsSAPAjax') ?>",
                type: 'POST',
                dataType: 'json',
                data: csrfData({
                    idEmpresa:  $('#idEmpresa').val(),
                    idSucursal: $('#idSucursal').val() || 0,
                    bplIdSAP:   $('#bplIdSAP').val() || 0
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
            renderGlAccountsTable();
            renderChecksTable();
            if (openDocsState.length > 0) {
                renderOpenDocsTable();
            }
        }, function (xhr) {
            if (xhr && xhr.status) {
                Swal.fire('Error cargando catálogos SAP', extractAjaxError(xhr), 'error');
            }
        });
    }

    $('#seriesSAP').on('change', updateSeriesNameHidden);

    function resetClientAndOpenDocs() {
        $('#cardCode').empty().val(null).trigger('change.select2');
        $('#cardName, #rfc, #address').val('');
        fillSelect($('#cntctCode'), [], 'code', 'name', '-- Sin contacto --', '');
        fillSelect($('#payToCode'), [], 'address', 'address', '-- Dirección --', '');
        clientBillAddrs  = {};
        openDocsState    = [];
        savedInvoicesMap = {};
        renderOpenDocsTable();
        recalcTotals();
    }

    // Al cambiar Empresa: solo limpiar Sucursal y socio (NO disparar POST a SAP todavía)
    $('#idEmpresa').on('change', function () {
        if (isInitializing) return;
        $('#idSucursal').empty().append('<option value="0">Seleccione Sucursal</option>').val('0').trigger('change.select2');
        $('#bplIdSAP').val('0');
        resetClientAndOpenDocs();
    });

    // Al elegir una Sucursal válida (> 0): ahora sí resolver BPLId y cargar catálogos SAP
    $('#idSucursal').on('change', function () {
        if (isInitializing) return;
        resetClientAndOpenDocs();
        if ($(this).val() && $(this).val() !== '0') {
            loadContextAndCatalogs(false, false);
        }
    });

    // =========================================================================
    // 3. SELECT2 DE SOCIO DE NEGOCIOS (CRD8) Y DOCUMENTOS ABIERTOS (OINV/ODPI)
    // =========================================================================

    $('#cardCode').select2({
        width: '100%',
        placeholder: 'Buscar socio por código, nombre o RFC...',
        allowClear: !isReadOnly,
        minimumInputLength: 0,
        ajax: {
            url: "<?= base_url('admin/incomingPaymentsSAP/getClientsSAPAjax') ?>",
            type: 'POST',
            dataType: 'json',
            delay: 280,
            data: function (params) {
                return csrfData({
                    searchTerm: params.term || '',
                    idEmpresa:  $('#idEmpresa').val(),
                    idSucursal: $('#idSucursal').val() || 0,
                    bplIdSAP:   $('#bplIdSAP').val() || 0,
                    docType:    getDocType()
                });
            },
            processResults: function (data) {
                updateCsrf(data);
                return { results: (data && data.results) ? data.results : [] };
            }
        }
    });

    function loadClientDetails(cardCode, preserveSaved) {
        if (!cardCode || getDocType() === 'rAccount') {
            return $.Deferred().resolve().promise();
        }

        return $.ajax({
            url: "<?= base_url('admin/incomingPaymentsSAP/getClientDataSAPAjax') ?>",
            type: 'POST',
            dataType: 'json',
            data: csrfData({
                idEmpresa: $('#idEmpresa').val(),
                cardCode:  cardCode
            })
        }).done(function (res) {
            updateCsrf(res);
            if (!res || res.error || !res.data) return;
            var d = res.data;

            if (!preserveSaved || !$('#cardName').val()) $('#cardName').val(d.cardName || '');
            if (!preserveSaved || !$('#rfc').val()) $('#rfc').val(d.rfc || '');

            var selCnt = preserveSaved ? (initialPayment.cntctCode || '') : '';
            fillSelect($('#cntctCode'), d.contacts || [], 'code', 'name', '-- Sin contacto --', selCnt);

            clientBillAddrs = {};
            (d.billAddresses || []).forEach(function (a) {
                clientBillAddrs[a.address] = a.fullText || '';
            });

            var selPayTo = preserveSaved
                ? (initialPayment.payToCode || d.billToDef || '')
                : (d.billToDef || ((d.billAddresses && d.billAddresses[0]) ? d.billAddresses[0].address : ''));

            fillSelect($('#payToCode'), d.billAddresses || [], 'address', 'address', '-- Dirección --', selPayTo);

            if (!preserveSaved) {
                if (selPayTo && clientBillAddrs[selPayTo]) {
                    $('#address').val(String(clientBillAddrs[selPayTo]).replace(/\r?\n/g, ', '));
                } else {
                    $('#address').val('');
                }
                if (d.currency && $('#docCurrency option[value="' + d.currency + '"]').length > 0) {
                    setSelectVal($('#docCurrency'), d.currency);
                }
            }
        });
    }

    function loadOpenDocuments(cardCode) {
        if (!cardCode || getDocType() === 'rAccount') {
            openDocsState = [];
            renderOpenDocsTable();
            return $.Deferred().resolve().promise();
        }

        // Si ya fue enviado a SAP, mostramos el snapshot exacto pagado
        if (isSynced) {
            openDocsState = savedInvoices.map(function (inv) {
                return Object.assign({}, inv, { selected: true, daysOverdue: 0 });
            });
            renderOpenDocsTable();
            return $.Deferred().resolve().promise();
        }

        $('#tbodyOpenDocs').html('<tr><td colspan="11" class="text-center py-3 text-muted"><i class="fas fa-spinner fa-spin mr-1"></i> Consultando documentos abiertos en SAP...</td></tr>');

        return $.ajax({
            url: "<?= base_url('admin/incomingPaymentsSAP/getOpenDocumentsSAPAjax') ?>",
            type: 'POST',
            dataType: 'json',
            data: csrfData({
                idEmpresa:  $('#idEmpresa').val(),
                idSucursal: $('#idSucursal').val() || 0,
                bplIdSAP:   $('#bplIdSAP').val() || 0,
                docType:    getDocType(),
                cardCode:   cardCode
            })
        }).done(function (res) {
            updateCsrf(res);
            if (!res || res.error) {
                $('#tbodyOpenDocs').html('<tr><td colspan="11" class="text-center text-danger py-3">' + escHtml((res && res.message) || 'Error al consultar SAP') + '</td></tr>');
                openDocsState = [];
                recalcTotals();
                return;
            }

            var docs = res.docs || [];
            openDocsState = docs.map(function (d) {
                var k     = String(d.objType || 13) + ':' + String(d.docEntry || 0);
                var saved = savedInvoicesMap[k] || null;
                return Object.assign({}, d, {
                    selected:   Boolean(saved),
                    sumApplied: saved ? round2(saved.sumApplied) : round2(d.balanceDue),
                    ocrCode:    (saved && saved.ocrCode) ? saved.ocrCode : (d.ocrCode || '')
                });
            });

            renderOpenDocsTable();
        }).fail(function (xhr) {
            $('#tbodyOpenDocs').html('<tr><td colspan="11" class="text-center text-danger py-3">' + escHtml(extractAjaxError(xhr)) + '</td></tr>');
            openDocsState = [];
            recalcTotals();
        });
    }

    $('#cardCode').on('select2:select', function (e) {
        var d = e.params.data || {};
        if (d.cardName) $('#cardName').val(d.cardName);
        if (d.rfc !== undefined) $('#rfc').val(d.rfc);
        savedInvoicesMap = {};
        loadClientDetails(d.id, false);
        loadOpenDocuments(d.id);
    });

    $('#cardCode').on('select2:clear', function () {
        resetClientAndOpenDocs();
    });

    $('#btnReloadOpenDocs').on('click', function () {
        var cc = $('#cardCode').val();
        if (!cc) {
            Swal.fire('Falta socio', 'Selecciona primero un Socio de Negocios.', 'warning');
            return;
        }
        savedInvoicesMap = {};
        openDocsState.forEach(function (d) {
            if (d.selected) {
                savedInvoicesMap[String(d.objType) + ':' + String(d.docEntry)] = d;
            }
        });
        loadOpenDocuments(cc);
    });

    // =========================================================================
    // 4. RENDER DE TABLAS: DOCUMENTOS ABIERTOS, CUENTAS CONTABLES Y CHEQUES
    // =========================================================================

    function renderOpenDocsTable() {
        var $tb    = $('#tbodyOpenDocs');
        var filter = ($('#txtFilterOpenDocs').val() || '').trim().toLowerCase();

        if (!openDocsState.length) {
            $tb.html('<tr><td colspan="11" class="text-center text-muted py-3">Sin documentos abiertos con saldo pendiente para este socio/sucursal.</td></tr>');
            recalcTotals();
            return;
        }

        var dis  = isReadOnly ? 'disabled' : '';
        var ro   = isReadOnly ? 'readonly' : '';
        var html = '';

        openDocsState.forEach(function (doc, idx) {
            var folio    = (doc.seriesName ? (doc.seriesName + '-') : '') + doc.docNum;
            var haystack = (folio + ' ' + (doc.docClass || '') + ' ' + (doc.docDate || '') + ' ' + (doc.folioFiscal || '')).toLowerCase();
            if (filter !== '' && haystack.indexOf(filter) === -1) {
                return;
            }

            var days      = parseInt(doc.daysOverdue || 0, 10);
            var daysBadge = days > 0
                ? '<span class="badge badge-danger">' + days + ' d</span>'
                : '<span class="badge badge-light border text-muted">' + days + '</span>';

            var uuidShort = doc.folioFiscal
                ? (doc.folioFiscal.length > 14 ? doc.folioFiscal.substring(0, 14) + '...' : doc.folioFiscal)
                : '-';

            html += '<tr data-idx="' + idx + '" class="' + (doc.selected ? 'row-selected' : '') + '">'
                + '<td class="text-center">'
                + '<input type="checkbox" class="chkOpenDoc"' + (doc.selected ? ' checked' : '') + ' ' + dis + '>'
                + '</td>'
                + '<td class="text-nowrap"><strong>' + escHtml(folio) + '</strong></td>'
                + '<td class="text-center"><span class="badge badge-secondary" title="' + escHtml(doc.classLabel || '') + '">' + escHtml(doc.docClass || 'RF') + '</span></td>'
                + '<td class="text-nowrap">' + escHtml(doc.docDate || '-') + '</td>'
                + '<td class="text-nowrap">' + escHtml(doc.docDueDate || '-') + '</td>'
                + '<td class="small text-monospace" title="' + escHtml(doc.folioFiscal || '') + '">' + escHtml(uuidShort) + '</td>'
                + '<td class="text-right text-nowrap">$' + fmtNum(doc.docTotal, 2) + ' <small class="text-muted">' + escHtml(doc.currency || 'MXP') + '</small></td>'
                + '<td class="text-right text-nowrap font-weight-bold text-primary">$' + fmtNum(doc.balanceDue, 2) + '</td>'
                + '<td><input type="number" step="0.01" min="0.01" max="' + escHtml(doc.balanceDue) + '" class="form-control form-control-sm text-right inpDocSum" value="' + escHtml(round2(doc.sumApplied)) + '" ' + ((isReadOnly || !doc.selected) ? 'readonly' : ro) + '></td>'
                + '<td><select class="form-control form-control-sm selDocOcr" ' + dis + '>'
                    + buildMiniOptions(catalogsState.dim1, 'code', 'code', doc.ocrCode || '', '-') + '</select></td>'
                + '<td class="text-center">' + daysBadge + '</td>'
                + '</tr>';
        });

        if (html === '') {
            html = '<tr><td colspan="11" class="text-center text-muted py-3">Ningún documento coincide con el filtro.</td></tr>';
        }

        $tb.html(html);
        recalcTotals();
    }

    $('#txtFilterOpenDocs').on('input', renderOpenDocsTable);

    $(document).on('change', '.chkOpenDoc', function () {
        var $tr = $(this).closest('tr');
        var idx = parseInt($tr.data('idx'), 10);
        if (isNaN(idx) || !openDocsState[idx]) return;

        var checked = $(this).is(':checked');
        openDocsState[idx].selected = checked;
        if (checked && (!openDocsState[idx].sumApplied || openDocsState[idx].sumApplied <= 0)) {
            openDocsState[idx].sumApplied = round2(openDocsState[idx].balanceDue);
            $tr.find('.inpDocSum').val(openDocsState[idx].sumApplied);
        }
        $tr.toggleClass('row-selected', checked);
        $tr.find('.inpDocSum').prop('readonly', !checked || isReadOnly);
        recalcTotals();
    });

    $(document).on('input change', '.inpDocSum', function () {
        var $tr = $(this).closest('tr');
        var idx = parseInt($tr.data('idx'), 10);
        if (isNaN(idx) || !openDocsState[idx]) return;

        var val = round2(parseFloat($(this).val() || 0));
        var max = round2(openDocsState[idx].balanceDue || 0);
        if (!isSynced && max > 0 && val > max) {
            val = max;
            $(this).val(val);
        }
        openDocsState[idx].sumApplied = val;
        recalcTotals();
    });

    $(document).on('change', '.selDocOcr', function () {
        var $tr = $(this).closest('tr');
        var idx = parseInt($tr.data('idx'), 10);
        if (!isNaN(idx) && openDocsState[idx]) {
            openDocsState[idx].ocrCode = $(this).val();
        }
    });

    $('#btnSelectAllDocs').on('click', function () {
        if (isReadOnly) return;
        openDocsState.forEach(function (d) {
            d.selected = true;
            if (!d.sumApplied || d.sumApplied <= 0) d.sumApplied = round2(d.balanceDue);
        });
        renderOpenDocsTable();
    });

    $('#btnUnselectAllDocs').on('click', function () {
        if (isReadOnly) return;
        openDocsState.forEach(function (d) { d.selected = false; });
        renderOpenDocsTable();
    });

    // --- Cuentas contables (modo rAccount) ---
    function renderGlAccountsTable() {
        var $tb = $('#tbodyGlAccounts');
        if (!glAccountsState.length) {
            $tb.html('<tr><td colspan="5" class="text-center text-muted py-3">Sin cuentas contables agregadas.</td></tr>');
            recalcTotals();
            return;
        }

        var dis  = isReadOnly ? 'disabled' : '';
        var ro   = isReadOnly ? 'readonly' : '';
        var html = '';

        glAccountsState.forEach(function (ac, idx) {
            html += '<tr data-idx="' + idx + '">'
                + '<td class="text-center">'
                + (isReadOnly ? (idx + 1) : '<button type="button" class="btn btn-xs btn-danger btnDelGlAcc" data-idx="' + idx + '">&times;</button>')
                + '</td>'
                + '<td><select class="form-control form-control-sm gl-code" ' + dis + '>'
                    + buildMiniOptions(catalogsState.glAccounts, 'code', 'label', ac.accountCode, '-- Cuenta Contable --') + '</select></td>'
                + '<td><input type="text" class="form-control form-control-sm gl-desc" maxlength="50" value="' + escHtml(ac.description || '') + '" ' + ro + '></td>'
                + '<td><select class="form-control form-control-sm gl-ocr" ' + dis + '>'
                    + buildMiniOptions(catalogsState.dim1, 'code', 'code', ac.ocrCode || '', '-') + '</select></td>'
                + '<td><input type="number" step="0.01" min="0.01" class="form-control form-control-sm text-right gl-sum" value="' + escHtml(round2(ac.sumPaid || 0)) + '" ' + ro + '></td>'
                + '</tr>';
        });

        $tb.html(html);
        recalcTotals();
    }

    $('#btnAddGlAccountRow').on('click', function () {
        glAccountsState.push({ accountCode: '', accountName: '', description: '', ocrCode: '', sumPaid: 0 });
        renderGlAccountsTable();
    });

    $(document).on('click', '.btnDelGlAcc', function () {
        var idx = parseInt($(this).data('idx'), 10);
        if (!isNaN(idx)) {
            glAccountsState.splice(idx, 1);
            renderGlAccountsTable();
        }
    });

    $(document).on('input change', '#tbodyGlAccounts input, #tbodyGlAccounts select', function () {
        var $tr = $(this).closest('tr');
        var idx = parseInt($tr.data('idx'), 10);
        if (isNaN(idx) || !glAccountsState[idx]) return;

        var code  = $tr.find('.gl-code').val();
        var found = (catalogsState.glAccounts || []).find(function (a) { return a.code === code; });

        glAccountsState[idx].accountCode = code;
        glAccountsState[idx].accountName = found ? found.name : '';
        glAccountsState[idx].description = $tr.find('.gl-desc').val();
        glAccountsState[idx].ocrCode     = $tr.find('.gl-ocr').val();
        glAccountsState[idx].sumPaid     = round2(parseFloat($tr.find('.gl-sum').val() || 0));
        recalcTotals();
    });

    // --- Cheques (PaymentChecks) ---
    function renderChecksTable() {
        var $tb = $('#tbodyChecks');
        if (!checksState.length) {
            $tb.html('<tr><td colspan="7" class="text-center text-muted py-2">Sin cheques capturados.</td></tr>');
            $('#lblChecksSum').text('$0.00');
            return;
        }

        var dis  = isReadOnly ? 'disabled' : '';
        var ro   = isReadOnly ? 'readonly' : '';
        var html = '';
        var sum  = 0;

        checksState.forEach(function (ck, idx) {
            var amt = round2(ck.checkSum || 0);
            sum += amt;

            html += '<tr data-idx="' + idx + '">'
                + '<td class="text-center">'
                + (isReadOnly ? (idx + 1) : '<button type="button" class="btn btn-xs btn-danger btnDelCheck" data-idx="' + idx + '">&times;</button>')
                + '</td>'
                + '<td><input type="date" class="form-control form-control-sm ck-date" value="' + escHtml(ck.dueDate || $('#fecha').val()) + '" ' + ro + '></td>'
                + '<td><input type="number" class="form-control form-control-sm ck-num" value="' + escHtml(ck.checkNumber || '') + '" placeholder="Folio" ' + ro + '></td>'
                + '<td><select class="form-control form-control-sm ck-bank" ' + dis + '>'
                    + buildMiniOptions(catalogsState.banks, 'code', 'name', ck.bankCode || '', '-- Banco --') + '</select></td>'
                + '<td><input type="text" class="form-control form-control-sm ck-acctnum" value="' + escHtml(ck.accountNum || '') + '" placeholder="Cuenta cliente" ' + ro + '></td>'
                + '<td><select class="form-control form-control-sm ck-gl" ' + dis + '>'
                    + buildMiniOptions(catalogsState.bankAccounts, 'code', 'label', ck.checkAccount || '', '-- Por defecto SAP --') + '</select></td>'
                + '<td><input type="number" step="0.01" min="0.01" class="form-control form-control-sm text-right ck-sum" value="' + escHtml(amt) + '" ' + ro + '></td>'
                + '</tr>';
        });

        $tb.html(html);
        $('#lblChecksSum').text('$' + fmtNum(sum, 2));
    }

    function getCurrentTotalPago() {
        var dt = getDocType();
        if (dt === 'rAccount') {
            var s = 0;
            glAccountsState.forEach(function (a) { s += parseFloat(a.sumPaid || 0); });
            return round2(s);
        }
        var invSum = 0;
        openDocsState.forEach(function (d) {
            if (d.selected) invSum += parseFloat(d.sumApplied || 0);
        });
        var onAcc = $('#payOnAccount').is(':checked') ? parseFloat($('#onAccountSum').val() || 0) : 0;
        return round2(invSum + onAcc);
    }

    $('#btnAddCheckRow').on('click', function () {
        var currentCk = 0;
        checksState.forEach(function (c) { currentCk += parseFloat(c.checkSum || 0); });
        var suggested = Math.max(0, round2(getCurrentTotalPago() - currentCk));

        checksState.push({
            dueDate:      $('#fecha').val() || "<?= date('Y-m-d') ?>",
            checkNumber:  '',
            bankCode:     '',
            countryCode:  'MX',
            accountNum:   '',
            checkAccount: '',
            checkSum:     suggested
        });
        renderChecksTable();
    });

    $(document).on('click', '.btnDelCheck', function () {
        var idx = parseInt($(this).data('idx'), 10);
        if (!isNaN(idx)) {
            checksState.splice(idx, 1);
            renderChecksTable();
        }
    });

    $(document).on('input change', '#tbodyChecks input, #tbodyChecks select', function () {
        var $tr = $(this).closest('tr');
        var idx = parseInt($tr.data('idx'), 10);
        if (isNaN(idx) || !checksState[idx]) return;

        var bankCode = $tr.find('.ck-bank').val();
        var bankObj  = (catalogsState.banks || []).find(function (b) { return b.code === bankCode; });

        checksState[idx].dueDate      = $tr.find('.ck-date').val();
        checksState[idx].checkNumber  = parseInt($tr.find('.ck-num').val() || 0, 10) || '';
        checksState[idx].bankCode     = bankCode;
        checksState[idx].countryCode  = bankObj ? (bankObj.country || 'MX') : 'MX';
        checksState[idx].accountNum   = $tr.find('.ck-acctnum').val();
        checksState[idx].checkAccount = $tr.find('.ck-gl').val();
        checksState[idx].checkSum     = round2(parseFloat($tr.find('.ck-sum').val() || 0));

        var sum = 0;
        checksState.forEach(function (c) { sum += parseFloat(c.checkSum || 0); });
        $('#lblChecksSum').text('$' + fmtNum(sum, 2));
    });

    // =========================================================================
    // 5. RECÁLCULO DE TOTALES
    // =========================================================================

    function recalcTotals() {
        var dt = getDocType();
        if (dt === 'rAccount') {
            var accSum = 0;
            var cntAcc = 0;
            glAccountsState.forEach(function (a) {
                if (a.accountCode && parseFloat(a.sumPaid || 0) > 0) {
                    accSum += parseFloat(a.sumPaid || 0);
                    cntAcc++;
                }
            });
            accSum = round2(accSum);
            $('#lblSelectedDocsCount').text(cntAcc);
            $('#lblTotalPago').text(fmtNum(accSum, 2));
            return;
        }

        var invSum = 0;
        var cntSel = 0;
        openDocsState.forEach(function (d) {
            if (d.selected && parseFloat(d.sumApplied || 0) > 0) {
                invSum += parseFloat(d.sumApplied || 0);
                cntSel++;
            }
        });
        invSum = round2(invSum);

        var onAcc = $('#payOnAccount').is(':checked') ? round2(parseFloat($('#onAccountSum').val() || 0)) : 0;
        var total = round2(invSum + onAcc);

        $('#lblSelectedDocsCount').text(cntSel);
        $('#lblInvoicesTotal').text(fmtNum(invSum, 2));
        $('#lblTotalPago').text(fmtNum(total, 2));
    }

    // =========================================================================
    // 6. GUARDAR BORRADOR, ENVIAR A SAP Y REFRESCAR TIMBRADO REP
    // =========================================================================

    function getSelectedInvoicesPayload() {
        var out = [];
        openDocsState.forEach(function (d) {
            if (d.selected && parseFloat(d.sumApplied || 0) > 0) {
                out.push({
                    docEntry:    d.docEntry,
                    docNum:      d.docNum,
                    seriesName:  d.seriesName || '',
                    objType:     d.objType || 13,
                    invoiceType: d.invoiceType || 'it_Invoice',
                    docClass:    d.docClass || 'RF',
                    docDate:     d.docDate || '',
                    docDueDate:  d.docDueDate || '',
                    currency:    d.currency || 'MXP',
                    isForeign:   Boolean(d.isForeign),
                    docTotal:    round2(d.docTotal || 0),
                    balanceDue:  round2(d.balanceDue || 0),
                    sumApplied:  round2(d.sumApplied || 0),
                    ocrCode:     d.ocrCode || '',
                    folioFiscal: d.folioFiscal || ''
                });
            }
        });
        return out;
    }

    function collectFormPayload() {
        return csrfData({
            id:                $('#idPayment').val(),
            docType:           getDocType(),
            idEmpresa:         $('#idEmpresa').val(),
            idSucursal:        $('#idSucursal').val(),
            bplIdSAP:          $('#bplIdSAP').val(),
            seriesSAP:         $('#seriesSAP').val(),
            seriesName:        $('#seriesName').val(),
            cardCode:          $('#cardCode').val() || '',
            cardName:          $('#cardName').val() || '',
            rfc:               $('#rfc').val() || '',
            payToCode:         $('#payToCode').val() || '',
            address:           $('#address').val() || '',
            cntctCode:         $('#cntctCode').val() || '',
            fecha:             $('#fecha').val(),
            fechaVencimiento:  $('#fechaVencimiento').val(),
            fechaDocumento:    $('#fechaDocumento').val(),
            counterReference:  $('#counterReference').val(),
            docCurrency:       $('#docCurrency').val(),
            docRate:           $('#docRate').val(),
            payOnAccount:      $('#payOnAccount').is(':checked') ? 1 : 0,
            onAccountSum:      $('#onAccountSum').val() || 0,
            controlAccount:    $('#controlAccount').val() || '',
            paymentMean:       $('#paymentMean').val(),
            transferAccount:   $('#transferAccount').val() || '',
            transferDate:      $('#transferDate').val() || '',
            transferReference: $('#transferReference').val() || '',
            cashAccount:       $('#cashAccount').val() || '',
            checksJson:        JSON.stringify(checksState),
            invoicesJson:      JSON.stringify(getSelectedInvoicesPayload()),
            accountsJson:      JSON.stringify(glAccountsState),
            timbrar:           $('#timbrar').val(),
            fechaPago:         $('#fechaPago').val(),
            horaPago:          $('#horaPago').val(),
            formaPagoSAT:      $('#formaPagoSAT').val(),
            pagoPesos:         $('#pagoPesos').val(),
            gloPaymentType:    $('#gloPaymentType').val() || '',
            gloCodeMov:        $('#gloCodeMov').val() || '',
            fzAuxiliar:        $('#fzAuxiliar').val() || '',
            rfcEmisorCtaOrd:   $('#rfcEmisorCtaOrd').val() || '',
            ctaOrdenante:      $('#ctaOrdenante').val() || '',
            nomBancoOrdExt:    $('#nomBancoOrdExt').val() || '',
            tipoCadPago:       $('#tipoCadPago').val() || '',
            certPago:          $('#certPago').val() || '',
            cadPago:           $('#cadPago').val() || '',
            selloPago:         $('#selloPago').val() || '',
            tipoCanPago:       $('#tipoCanPago').val() || '',
            folioFiscalCan:    $('#folioFiscalCan').val() || '',
            comentarios:       $('#comentarios').val() || '',
            comentariosDiario: $('#comentariosDiario').val() || ''
        });
    }

    function validateBeforeSave() {
        var dt    = getDocType();
        var total = getCurrentTotalPago();
        var mean  = ($('#paymentMean').val() || 'TRANSFER').toUpperCase();

        if (!$('#idEmpresa').val() || $('#idEmpresa').val() === '0' || !$('#idSucursal').val() || $('#idSucursal').val() === '0') {
            Swal.fire('Empresa / Sucursal', 'Debes seleccionar una Empresa y una Sucursal autorizadas.', 'warning');
            return false;
        }
        if (dt !== 'rAccount' && !$('#cardCode').val()) {
            Swal.fire('Falta Socio de Negocios', 'Selecciona un Cliente o Proveedor SAP.', 'warning');
            return false;
        }
        if (total <= 0) {
            Swal.fire('Importe en cero', 'Selecciona al menos un documento por cobrar, captura Pago a Cuenta o agrega cuentas contables.', 'warning');
            return false;
        }
        if (mean === 'TRANSFER' && !$('#transferAccount').val()) {
            Swal.fire('Falta Cuenta Bancaria', 'Selecciona la cuenta bancaria en la pestaña Medios de Pago.', 'warning');
            $('#tab-means-link').tab('show');
            return false;
        }
        if (mean === 'CASH' && !$('#cashAccount').val()) {
            Swal.fire('Falta Cuenta de Caja', 'Selecciona la cuenta de efectivo en la pestaña Medios de Pago.', 'warning');
            $('#tab-means-link').tab('show');
            return false;
        }
        if (mean === 'CHECK') {
            var ckSum = 0;
            checksState.forEach(function (c) { ckSum += parseFloat(c.checkSum || 0); });
            if (!checksState.length || Math.abs(round2(ckSum) - total) > 0.02) {
                Swal.fire('Cheques descuadrados', 'La suma de cheques ($' + fmtNum(ckSum, 2) + ') debe igualar al total del pago ($' + fmtNum(total, 2) + ').', 'warning');
                $('#tab-means-link').tab('show');
                return false;
            }
        }
        return true;
    }

    function setSubmitButtonsDisabled(disabled) {
        $('#btnSaveDraft, #btnSaveAndSendSAP').prop('disabled', disabled);
    }

    function saveDraft(thenSendToSap) {
        if (!validateBeforeSave()) return;

        setSubmitButtonsDisabled(true);
        showSwalLoading(thenSendToSap ? 'Guardando y enviando a SAP (IncomingPayments)...' : 'Guardando borrador...');

        $.ajax({
            url: "<?= base_url('admin/incomingPaymentsSAP/save') ?>",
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

                $('#idPayment').val(res.id);
                $('#uuidPayment').val(res.UUID);

                if (!thenSendToSap) {
                    setSubmitButtonsDisabled(false);
                    Swal.fire('Guardado', res.message, 'success').then(function () {
                        window.location.href = "<?= base_url('admin/incomingPaymentsSAP/edit') ?>/" + encodeURIComponent(res.UUID);
                    });
                    return;
                }

                $.ajax({
                    url: "<?= base_url('admin/incomingPaymentsSAP/sendToSAP') ?>",
                    type: 'POST',
                    dataType: 'json',
                    data: csrfData({ idPayment: res.id }),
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
                            Swal.fire('Pago Recibido creado en SAP', sapRes.message, 'success').then(function () {
                                window.location.href = "<?= base_url('admin/incomingPaymentsSAP/edit') ?>/" + encodeURIComponent(res.UUID);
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
        if (!validateBeforeSave()) return;
        var totalStr = '$' + fmtNum(getCurrentTotalPago(), 2) + ' ' + ($('#docCurrency').val() || 'MXP');

        Swal.fire({
            title: '¿Guardar y enviar Pago Recibido a SAP?',
            text: 'Se registrará en SAP B1 (ORCT) un pago por ' + totalStr + ' (Timbrar REP: ' + $('#timbrar').val() + ').',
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
        var id = $('#idPayment').val();
        if (!id) return;
        var $btn = $(this).prop('disabled', true);

        $.ajax({
            url: "<?= base_url('admin/incomingPaymentsSAP/refreshTimbradoAjax') ?>",
            type: 'POST',
            dataType: 'json',
            data: csrfData({ idPayment: id }),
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
                    'Estatus REP actualizado desde SAP',
                    live.folioFiscal ? ('UUID REP: ' + live.folioFiscal) : (live.errorTimbrado || 'Aún sin timbrar en SAP.'),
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
    // 7. INICIALIZACIÓN AL ABRIR LA PANTALLA
    // =========================================================================

    $(function () {
        initStaticSelect2();
        initSucursalSelect2();
        syncPaymentMeanUI(false);
        syncDocTypeUI();

        var hasExisting = parseInt(initialPayment.id || 0, 10) > 0;
        var hasBranch   = $('#idSucursal').val() && $('#idSucursal').val() !== '0';

        if (hasExisting || hasBranch) {
            loadContextAndCatalogs(hasExisting, false).always(function () {
                if (hasExisting && initialPayment.cardCode && getDocType() !== 'rAccount') {
                    $.when(
                        loadClientDetails(initialPayment.cardCode, true),
                        loadOpenDocuments(initialPayment.cardCode)
                    ).always(function () {
                        recalcTotals();
                        isInitializing = false;
                    });
                } else {
                    renderGlAccountsTable();
                    renderChecksTable();
                    recalcTotals();
                    isInitializing = false;
                }
            });
        } else {
            renderGlAccountsTable();
            renderChecksTable();
            recalcTotals();
            isInitializing = false;
        }
    });
})();
</script>
<?= $this->endSection() ?>