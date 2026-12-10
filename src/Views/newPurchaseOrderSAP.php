<?= $this->include('julio101290\boilerplate\Views\load\select2') ?>
<?= $this->include('julio101290\boilerplate\Views\load\datatables') ?>
<?= $this->extend('julio101290\boilerplate\Views\layout\index') ?>

<?= $this->section('content') ?>

<?php $isReadOnly = ((int) ($sapSynced ?? 0) === 1); ?>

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
    .table-po-lines td, .table-po-lines th {
        vertical-align: middle !important;
        padding: 4px 5px !important;
        font-size: 12px;
    }
    .table-po-lines input.form-control-sm,
    .table-po-lines select.form-control-sm {
        height: 28px;
        padding: 2px 5px;
        font-size: 12px;
    }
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
    }
</style>

<input type="hidden" class="txt_csrfname" name="<?= csrf_token() ?>" value="<?= csrf_hash() ?>">

<form id="formPurchaseOrderSAP" autocomplete="off">
    <input type="hidden" id="idOrder" name="idOrder" value="<?= (int) ($idOrder ?? 0) ?>">
    <input type="hidden" id="UUID" name="UUID" value="<?= esc($uuid ?? '') ?>">
    <input type="hidden" id="bplIdSAP" name="bplIdSAP" value="<?= (int) ($bplIdSAP ?? 0) ?>">
    <input type="hidden" id="seriesName" name="seriesName" value="<?= esc($seriesName ?? '') ?>">
    <input type="hidden" id="groupNumName" name="groupNumName" value="<?= esc($groupNumName ?? '') ?>">
    <input type="hidden" id="nombreAutorizador" name="nombreAutorizador" value="<?= esc($nombreAutorizador ?? '') ?>">
    <input type="hidden" id="porcIva" name="porcIva" value="<?= esc($porcIva ?? 16) ?>">
    <input type="hidden" id="baseType" name="baseType" value="<?= esc($baseType ?? '') ?>">
    <input type="hidden" id="baseEntry" name="baseEntry" value="<?= esc($baseEntry ?? '') ?>">
    <input type="hidden" id="baseDocNum" name="baseDocNum" value="<?= esc($baseDocNum ?? '') ?>">

    <div class="row">
        <div class="col-12">
            <div class="card card-corp-red card-outline">
                <!-- ===========================================================
                     ENCABEZADO Y BARRA DE ACCIONES
                     =========================================================== -->
                <div class="card-header d-flex flex-wrap justify-content-between align-items-center">
                    <div>
                        <h3 class="card-title font-weight-bold mb-0" style="color: var(--corp-red);">
                            <i class="fas fa-file-signature mr-1"></i>
                            <?= esc($title ?? 'Orden de Compra SAP') ?>
                        </h3>
                        <div class="small text-muted mt-1">
                            Folio Web: <strong id="lblFolioWeb">#<?= (int) ($codigo ?? 1) ?></strong>
                            <?php if (!empty($sapDocNum)): ?>
                                | SAP DocNum: <span class="badge badge-dark"><?= esc(($seriesName ? $seriesName . '-' : '') . $sapDocNum) ?></span>
                            <?php endif; ?>
                            <?php if (!empty($baseDocNum)): ?>
                                | Base: <span class="badge badge-info"><?= ((int) ($baseType ?? 0) === 540000006 ? 'OPQT' : 'OPRQ') . ' #' . esc($baseDocNum) ?></span>
                            <?php endif; ?>
                            <?php if ($isReadOnly): ?>
                                <span class="badge badge-success ml-1"><i class="fas fa-lock mr-1"></i>Sincronizada en SAP (Solo lectura)</span>
                            <?php else: ?>
                                <span class="badge badge-warning ml-1"><i class="fas fa-edit mr-1"></i>Borrador Local</span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="mt-2 mt-md-0">
                        <a href="<?= base_url('admin/purchaseOrdersSAP') ?>" class="btn btn-secondary btn-sm mr-1">
                            <i class="fas fa-arrow-left mr-1"></i> Volver
                        </a>

                        <?php if (!$isReadOnly): ?>
                            <div class="btn-group mr-1">
                                <button type="button" class="btn btn-info btn-sm dropdown-toggle" data-toggle="dropdown">
                                    <i class="fas fa-download mr-1"></i> Copiar de SAP
                                </button>
                                <div class="dropdown-menu dropdown-menu-right">
                                    <a class="dropdown-item btnOpenCopyFrom" href="#" data-basetype="1470000113">
                                        <i class="fas fa-clipboard-list text-purple mr-1"></i> Requisición de Compra (OPRQ)
                                    </a>
                                    <a class="dropdown-item btnOpenCopyFrom" href="#" data-basetype="540000006">
                                        <i class="fas fa-file-contract text-info mr-1"></i> Oferta de Compra (OPQT)
                                    </a>
                                </div>
                            </div>

                            <button type="button" id="btnSaveDraftPO" class="btn btn-primary btn-sm mr-1">
                                <i class="fas fa-save mr-1"></i> Guardar Borrador
                            </button>

                            <?php if (!empty($canSendToSAP)): ?>
                                <button type="button" id="btnSaveAndSendSAP" class="btn btn-success btn-sm">
                                    <i class="fas fa-cloud-upload-alt mr-1"></i> Enviar a SAP (OPOR)
                                </button>
                            <?php endif; ?>
                        <?php else: ?>
                            <a href="<?= base_url('admin/purchaseOrdersSAP/printOrder/' . (int) $idOrder) ?>" target="_blank" class="btn btn-danger btn-sm mr-1">
                                <i class="fas fa-file-pdf mr-1"></i> Imprimir PDF
                            </a>
                            <button type="button" id="btnOpenEmailSyncedPO" class="btn btn-primary btn-sm">
                                <i class="fas fa-envelope mr-1"></i> Enviar por Correo
                            </button>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="card-body">
                    <!-- =======================================================
                         SECCIÓN 1: EMPRESA, SUCURSAL, SERIE, ALMACÉN Y FECHAS
                         ======================================================= -->
                    <div class="row">
                        <div class="col-md-3 col-sm-6 form-group mb-2">
                            <label class="mb-1 small font-weight-bold">Empresa *</label>
                            <select id="idEmpresa" name="idEmpresa" class="form-control form-control-sm" <?= $isReadOnly ? 'disabled' : '' ?>>
                                <?php foreach ($empresas as $emp): ?>
                                    <option value="<?= (int) $emp['id'] ?>" <?= ((int) $emp['id'] === (int) ($idEmpresa ?? 1)) ? 'selected' : '' ?>>
                                        <?= esc($emp['nombre'] ?? $emp['razonSocial'] ?? ('Empresa #' . $emp['id'])) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-3 col-sm-6 form-group mb-2">
                            <label class="mb-1 small font-weight-bold">Sucursal (OBPL) *</label>
                            <select id="idSucursal" name="idSucursal" class="form-control form-control-sm" <?= $isReadOnly ? 'disabled' : '' ?>></select>
                        </div>

                        <div class="col-md-2 col-sm-6 form-group mb-2">
                            <label class="mb-1 small font-weight-bold">Serie SAP (NNM1)</label>
                            <select id="seriesSAP" name="seriesSAP" class="form-control form-control-sm" <?= $isReadOnly ? 'disabled' : '' ?>></select>
                        </div>

                        <div class="col-md-2 col-sm-6 form-group mb-2">
                            <label class="mb-1 small font-weight-bold">Almacén Cabecera</label>
                            <select id="whsCode" name="whsCode" class="form-control form-control-sm" <?= $isReadOnly ? 'disabled' : '' ?>></select>
                        </div>

                        <div class="col-md-2 col-sm-6 form-group mb-2">
                            <label class="mb-1 small font-weight-bold">Prioridad</label>
                            <select id="prioridad" name="prioridad" class="form-control form-control-sm" <?= $isReadOnly ? 'disabled' : '' ?>>
                                <?php foreach ($prioridades ?? [] as $pr): ?>
                                    <option value="<?= esc($pr['id']) ?>" <?= (($prioridad ?? 'Normal') === $pr['id']) ? 'selected' : '' ?>>
                                        <?= esc($pr['texto']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <!-- =======================================================
                         SECCIÓN 2: PROVEEDOR, CONTACTO, RFC, CORREO Y REFERENCIA
                         ======================================================= -->
                    <div class="row mt-1">
                        <div class="col-md-4 col-sm-12 form-group mb-2">
                            <label class="mb-1 small font-weight-bold">Proveedor SAP (OCRD) *</label>
                            <select id="cardCode" name="cardCode" class="form-control form-control-sm" style="width: 100%;" <?= $isReadOnly ? 'disabled' : '' ?>>
                                <?php if (!empty($cardCode)): ?>
                                    <option value="<?= esc($cardCode) ?>" selected><?= esc($cardCode . ' - ' . ($cardName ?? '')) ?></option>
                                <?php endif; ?>
                            </select>
                        </div>

                        <div class="col-md-4 col-sm-12 form-group mb-2">
                            <label class="mb-1 small font-weight-bold">Nombre del Proveedor (CardName) *</label>
                            <input type="text" id="cardName" name="cardName" class="form-control form-control-sm" maxlength="100" value="<?= esc($cardName ?? '') ?>" <?= $isReadOnly ? 'readonly' : '' ?>>
                        </div>

                        <div class="col-md-2 col-sm-6 form-group mb-2">
                            <label class="mb-1 small font-weight-bold">RFC</label>
                            <input type="text" id="rfc" name="rfc" class="form-control form-control-sm" value="<?= esc($rfc ?? '') ?>" readonly>
                        </div>

                        <div class="col-md-2 col-sm-6 form-group mb-2">
                            <label class="mb-1 small font-weight-bold">Persona de Contacto</label>
                            <select id="cntctCode" name="cntctCode" class="form-control form-control-sm" <?= $isReadOnly ? 'disabled' : '' ?>>
                                <option value="">-- Sin contacto --</option>
                            </select>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-3 col-sm-6 form-group mb-2">
                            <label class="mb-1 small font-weight-bold">No. Ref. del Acreedor</label>
                            <input type="text" id="numAtCard" name="numAtCard" class="form-control form-control-sm" maxlength="100" value="<?= esc($numAtCard ?? '') ?>" <?= $isReadOnly ? 'readonly' : '' ?>>
                        </div>

                        <div class="col-md-3 col-sm-6 form-group mb-2">
                            <label class="mb-1 small font-weight-bold">Correo(s) Proveedor (U_Email)</label>
                            <input type="text" id="emailProveedor" name="emailProveedor" class="form-control form-control-sm" maxlength="100" value="<?= esc($emailProveedor ?? '') ?>" placeholder="correo@proveedor.com" <?= $isReadOnly ? 'readonly' : '' ?>>
                        </div>

                        <div class="col-md-2 col-sm-4 form-group mb-2">
                            <label class="mb-1 small font-weight-bold">Fecha Contab. *</label>
                            <input type="date" id="fecha" name="fecha" class="form-control form-control-sm" value="<?= esc($fecha ?? date('Y-m-d')) ?>" <?= $isReadOnly ? 'readonly' : '' ?>>
                        </div>

                        <div class="col-md-2 col-sm-4 form-group mb-2">
                            <label class="mb-1 small font-weight-bold">Fecha Entrega *</label>
                            <input type="date" id="fechaEntrega" name="fechaEntrega" class="form-control form-control-sm" value="<?= esc($fechaEntrega ?? date('Y-m-d')) ?>" <?= $isReadOnly ? 'readonly' : '' ?>>
                        </div>

                        <div class="col-md-2 col-sm-4 form-group mb-2">
                            <label class="mb-1 small font-weight-bold">Fecha Documento</label>
                            <input type="date" id="fechaDocumento" name="fechaDocumento" class="form-control form-control-sm" value="<?= esc($fechaDocumento ?? date('Y-m-d')) ?>" <?= $isReadOnly ? 'readonly' : '' ?>>
                        </div>
                    </div>

                    <!-- =======================================================
                         SECCIÓN 3: MONEDA, CONDICIÓN PAGO, CFDI, PROPIETARIO Y AUTORIZADOR
                         ======================================================= -->
                    <div class="row border-top pt-2 mt-1">
                        <div class="col-md-2 col-sm-6 form-group mb-2">
                            <label class="mb-1 small font-weight-bold">Moneda</label>
                            <select id="moneda" name="moneda" class="form-control form-control-sm" <?= $isReadOnly ? 'disabled' : '' ?>>
                                <option value="MXP" <?= (($moneda ?? 'MXP') === 'MXP') ? 'selected' : '' ?>>MXP - Pesos</option>
                                <option value="USD" <?= (($moneda ?? '') === 'USD') ? 'selected' : '' ?>>USD - Dólares</option>
                                <option value="EUR" <?= (($moneda ?? '') === 'EUR') ? 'selected' : '' ?>>EUR - Euros</option>
                            </select>
                        </div>

                        <div class="col-md-1 col-sm-6 form-group mb-2">
                            <label class="mb-1 small font-weight-bold">T.C.</label>
                            <input type="number" step="0.0001" min="0.0001" id="tipoCambio" name="tipoCambio" class="form-control form-control-sm text-right" value="<?= esc($tipoCambio ?? 1) ?>" <?= $isReadOnly ? 'readonly' : '' ?>>
                        </div>

                        <div class="col-md-2 col-sm-6 form-group mb-2">
                            <label class="mb-1 small font-weight-bold">Condición Pago (OCTG)</label>
                            <select id="groupNum" name="groupNum" class="form-control form-control-sm" <?= $isReadOnly ? 'disabled' : '' ?>></select>
                        </div>

                        <div class="col-md-2 col-sm-6 form-group mb-2">
                            <label class="mb-1 small font-weight-bold">Forma Pago (OPYM)</label>
                            <select id="paymentMethod" name="paymentMethod" class="form-control form-control-sm" <?= $isReadOnly ? 'disabled' : '' ?>></select>
                        </div>

                        <div class="col-md-2 col-sm-6 form-group mb-2">
                            <label class="mb-1 small font-weight-bold">Uso CFDI (U_UsoCFDI)</label>
                            <select id="usoCFDI" name="usoCFDI" class="form-control form-control-sm" <?= $isReadOnly ? 'disabled' : '' ?>>
                                <?php foreach ($usosCFDI ?? [] as $uc): ?>
                                    <option value="<?= esc($uc['id']) ?>" <?= (($usoCFDI ?? 'G03') === $uc['id']) ? 'selected' : '' ?>>
                                        <?= esc($uc['texto']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-3 col-sm-6 form-group mb-2">
                            <label class="mb-1 small font-weight-bold">Proyecto Cabecera (OPRJ)</label>
                            <select id="proyecto" name="proyecto" class="form-control form-control-sm" <?= $isReadOnly ? 'disabled' : '' ?>></select>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-4 col-sm-6 form-group mb-2">
                            <label class="mb-1 small font-weight-bold">Propietario / Comprador (OHEM)</label>
                            <select id="ownerCodeSAP" name="ownerCodeSAP" class="form-control form-control-sm" <?= $isReadOnly ? 'disabled' : '' ?>></select>
                        </div>

                        <div class="col-md-4 col-sm-6 form-group mb-2">
                            <label class="mb-1 small font-weight-bold">Autorizador OC (U_Autorizador)</label>
                            <select id="autorizadorUserId" name="autorizadorUserId" class="form-control form-control-sm" <?= $isReadOnly ? 'disabled' : '' ?>></select>
                        </div>

                        <div class="col-md-2 col-sm-6 form-group mb-2">
                            <label class="mb-1 small font-weight-bold">Tipo Compra</label>
                            <input type="text" id="tipoCompra" name="tipoCompra" class="form-control form-control-sm" maxlength="10" value="<?= esc($tipoCompra ?? '') ?>" placeholder="Opcional" <?= $isReadOnly ? 'readonly' : '' ?>>
                        </div>

                        <div class="col-md-2 col-sm-6 form-group mb-2">
                            <label class="mb-1 small font-weight-bold">Base Ligada</label>
                            <div class="input-group input-group-sm">
                                <input type="text" id="lblBaseDocDisplay" class="form-control form-control-sm bg-light" readonly
                                       value="<?= !empty($baseDocNum) ? (((int) ($baseType ?? 0) === 540000006 ? 'OPQT' : 'OPRQ') . ' #' . esc($baseDocNum)) : 'Directa' ?>">
                                <?php if (!$isReadOnly): ?>
                                    <div class="input-group-append">
                                        <button type="button" id="btnClearBaseDoc" class="btn btn-outline-secondary" title="Desligar documento base">
                                            <i class="fas fa-times"></i>
                                        </button>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <!-- =======================================================
                         SECCIÓN 4: PARTIDAS DE LA ORDEN DE COMPRA (POR1)
                         ======================================================= -->
                    <div class="d-flex flex-wrap justify-content-between align-items-center border-top pt-3 mt-2 mb-2">
                        <h5 class="font-weight-bold mb-1 mb-md-0 text-navy">
                            <i class="fas fa-list-ol mr-1"></i> Partidas de la Orden de Compra
                        </h5>
                        <?php if (!$isReadOnly): ?>
                            <div>
                                <button type="button" id="btnOpenSearchProduct" class="btn btn-corp-red btn-sm">
                                    <i class="fas fa-plus-circle mr-1"></i> Agregar Artículo SAP
                                </button>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="table-responsive">
                        <table id="tablePOLines" class="table table-bordered table-striped table-sm table-po-lines w-100">
                            <thead class="bg-navy text-white text-center">
                                <tr>
                                    <th style="width: 30px;">#</th>
                                    <th style="min-width: 110px;">Artículo</th>
                                    <th style="min-width: 210px;">Descripción / Texto libre</th>
                                    <th style="min-width: 95px;">Almacén</th>
                                    <th style="width: 75px;">UoM</th>
                                    <th style="width: 85px;">Cant.</th>
                                    <th style="width: 105px;">Precio</th>
                                    <th style="width: 70px;">% Desc</th>
                                    <th style="min-width: 105px;">Impuesto</th>
                                    <th style="min-width: 120px;">Equipo AF (D1)</th>
                                    <th style="min-width: 120px;">Depto (D2)</th>
                                    <th style="min-width: 110px;">Proyecto</th>
                                    <th style="width: 110px;" class="text-right">Importe</th>
                                    <?php if (!$isReadOnly): ?>
                                        <th style="width: 38px;"></th>
                                    <?php endif; ?>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>

                    <!-- =======================================================
                         SECCIÓN 5: COMENTARIOS Y TOTALES
                         ======================================================= -->
                    <div class="row mt-3">
                        <div class="col-md-7 mb-3 mb-md-0">
                            <label class="mb-1 small font-weight-bold">Comentarios / Observaciones (OPOR.Comments)</label>
                            <textarea id="observaciones" name="observaciones" rows="4" maxlength="254" class="form-control form-control-sm" placeholder="Especificaciones, equipo destino, instrucciones de entrega..." <?= $isReadOnly ? 'readonly' : '' ?>><?= esc($observaciones ?? '') ?></textarea>
                        </div>

                        <div class="col-md-5">
                            <div class="bg-light border rounded p-3">
                                <div class="form-group row mb-1">
                                    <label class="col-6 col-form-label col-form-label-sm text-right font-weight-bold">Subtotal Bruto:</label>
                                    <div class="col-6">
                                        <input type="text" id="txtSubtotalBruto" class="form-control form-control-sm text-right bg-white" value="0.00" readonly>
                                    </div>
                                </div>
                                <div class="form-group row mb-1">
                                    <label class="col-6 col-form-label col-form-label-sm text-right font-weight-bold">% Desc. Cabecera:</label>
                                    <div class="col-6">
                                        <div class="input-group input-group-sm">
                                            <input type="number" step="0.01" min="0" max="100" id="descuentoPrcnt" name="descuentoPrcnt" class="form-control form-control-sm text-right" value="<?= esc($descuentoPrcnt ?? 0) ?>" <?= $isReadOnly ? 'readonly' : '' ?>>
                                            <div class="input-group-append"><span class="input-group-text">%</span></div>
                                        </div>
                                    </div>
                                </div>
                                <div class="form-group row mb-1">
                                    <label class="col-6 col-form-label col-form-label-sm text-right font-weight-bold">Descuento:</label>
                                    <div class="col-6">
                                        <input type="text" id="descuentoSum" name="descuentoSum" class="form-control form-control-sm text-right bg-white" value="<?= esc($descuentoSum ?? '0.00') ?>" readonly>
                                    </div>
                                </div>
                                <div class="form-group row mb-1">
                                    <label class="col-6 col-form-label col-form-label-sm text-right font-weight-bold">Subtotal Neto:</label>
                                    <div class="col-6">
                                        <input type="text" id="neto" name="neto" class="form-control form-control-sm text-right bg-white font-weight-bold" value="<?= esc($neto ?? '0.00') ?>" readonly>
                                    </div>
                                </div>
                                <div class="form-group row mb-1">
                                    <label class="col-6 col-form-label col-form-label-sm text-right font-weight-bold">IVA / Impuesto:</label>
                                    <div class="col-6">
                                        <input type="text" id="impuesto" name="impuesto" class="form-control form-control-sm text-right bg-white" value="<?= esc($impuesto ?? '0.00') ?>" readonly>
                                    </div>
                                </div>
                                <div class="form-group row mb-0 pt-1 border-top">
                                    <label class="col-6 col-form-label text-right font-weight-bold text-danger">TOTAL (<span id="lblTotalCurrency"><?= esc($moneda ?? 'MXP') ?></span>):</label>
                                    <div class="col-6">
                                        <input type="text" id="total" name="total" class="form-control form-control-sm text-right font-weight-bold text-danger bg-white" style="font-size: 15px;" value="<?= esc($total ?? '0.00') ?>" readonly>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</form>

<!-- =========================================================================
     MODAL 1: BUSCADOR DE ARTÍCULOS DE COMPRA SAP (OITM)
     ========================================================================= -->
<div class="modal fade" id="modalSearchProducts" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-xl" role="document">
        <div class="modal-content">
            <div class="modal-header bg-navy text-white py-2">
                <h5 class="modal-title"><i class="fas fa-boxes mr-1"></i> Catálogo de Artículos de Compra SAP (OITM)</h5>
                <button type="button" class="close text-white" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <div class="modal-body">
                <div class="table-responsive">
                    <table id="tableModalProductsSAP" class="table table-bordered table-striped table-hover table-sm w-100">
                        <thead class="bg-light text-center">
                            <tr>
                                <th>Clave</th>
                                <th>Descripción</th>
                                <th>Unidad</th>
                                <th>Imp. AP</th>
                                <th class="text-right">Último Costo</th>
                                <th class="text-right">Existencia</th>
                                <th style="width: 90px;">Agregar</th>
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
     MODAL 2: COPIAR DE REQUISICIÓN (OPRQ) U OFERTA DE COMPRA (OPQT)
     ========================================================================= -->
<div class="modal fade" id="modalCopyFromBaseDoc" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-xl" role="document">
        <div class="modal-content">
            <div class="modal-header bg-info text-white py-2">
                <h5 class="modal-title">
                    <i class="fas fa-download mr-1"></i> Copiar de: <span id="lblCopyFromTitle" class="font-weight-bold"></span>
                </h5>
                <button type="button" class="close text-white" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="copyFromBaseType" value="1470000113">
                <div class="table-responsive" style="max-height: 430px; overflow-y: auto;">
                    <table id="tableCopyFromDocs" class="table table-sm table-bordered table-hover w-100">
                        <thead class="bg-light text-center">
                            <tr>
                                <th>Folio SAP</th>
                                <th>Fecha</th>
                                <th>Fecha Req/Vence</th>
                                <th>Solicitante / Proveedor</th>
                                <th>Comentarios</th>
                                <th class="text-center">Partidas Abiertas</th>
                                <th class="text-right">Total</th>
                                <th>Acción</th>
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
     MODAL 3: ENVÍO CORREO (PARA ÓRDENES YA SINCRONIZADAS EN SAP)
     ========================================================================= -->
<div class="modal fade" id="modalSendOrderEmail" tabindex="-1" role="dialog" aria-hidden="true" data-backdrop="static">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header py-3">
                <h4 class="modal-title font-weight-normal">Envío Correo</h4>
                <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <div class="modal-body">
                <div class="mb-3 text-muted small">
                    <i class="fas fa-user-tie text-primary mr-1"></i>
                    <strong class="text-dark">Orden de Compra</strong> —
                    <span id="emailHeaderProveedor">Cargando proveedor...</span>
                </div>
                <div id="emailAlertNotAuth" class="alert alert-warning py-2 px-3 small mb-3" style="display: none;">
                    <i class="fas fa-exclamation-triangle mr-1"></i>
                    Esta Orden de Compra aparece como <strong>NO AUTORIZADA</strong> en SAP. El PDF adjunto incluirá la marca de agua <strong>NO AUTORIZADO</strong>.
                </div>
                <div class="form-group row align-items-start">
                    <label class="col-sm-3 col-form-label font-weight-bold">Correos</label>
                    <div class="col-sm-9">
                        <div class="input-group flex-nowrap">
                            <div class="input-group-prepend">
                                <span class="input-group-text"><i class="fas fa-pen"></i></span>
                            </div>
                            <select id="emailSelectDestinatarios" class="form-control" multiple="multiple" style="width: 100%;"></select>
                        </div>
                        <small class="form-text text-muted mt-1">
                            Se precargan los correos del proveedor en SAP. Escribe direcciones adicionales y presiona <strong>Enter</strong> o <strong>coma</strong>.
                        </small>
                    </div>
                </div>
                <div class="form-group row align-items-center mb-0">
                    <label class="col-sm-3 col-form-label font-weight-bold">Folio OC</label>
                    <div class="col-sm-9">
                        <input type="text" id="emailFolioDisplay" class="form-control bg-light" readonly>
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

<?= $this->endSection() ?>

<?= $this->section('js') ?>
<script>
    var isReadOnly = <?= $isReadOnly ? 'true' : 'false' ?>;
    var initialState = {
        idOrder: <?= (int) ($idOrder ?? 0) ?>,
        idEmpresa: <?= (int) ($idEmpresa ?? 1) ?>,
        idSucursal: <?= (int) ($idSucursal ?? 0) ?>,
        bplIdSAP: <?= (int) ($bplIdSAP ?? 0) ?>,
        seriesSAP: "<?= esc($seriesSAP ?? '') ?>",
        whsCode: "<?= esc($whsCode ?? '') ?>",
        cntctCode: "<?= esc($cntctCode ?? '') ?>",
        groupNum: "<?= esc($groupNum ?? '') ?>",
        paymentMethod: "<?= esc($paymentMethod ?? '') ?>",
        proyecto: "<?= esc($proyecto ?? '') ?>",
        ownerCodeSAP: "<?= esc($ownerCodeSAP ?? '') ?>",
        autorizadorUserId: "<?= esc($autorizadorUserId ?? '') ?>",
        moneda: "<?= esc($moneda ?? 'MXP') ?>",
        sapDocEntry: <?= (int) ($sapDocEntry ?? 0) ?>
    };

    var poLines = <?= json_encode($productos ?? [], JSON_UNESCAPED_UNICODE) ?> || [];
    var sapCatalogs = {
        almacenes: [],
        condiciones: [],
        formasPago: [],
        proyectos: [],
        dimEquipoAF: [],
        dimDepto: [],
        dimSubSuc: [],
        impuestos: [],
        propietarios: [],
        autorizadores: [],
        monedas: []
    };
    var tableModalProducts = null;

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

    function getTaxRateByCode(code) {
        var found = (sapCatalogs.impuestos || []).find(t => String(t.id).toUpperCase() === String(code || '').toUpperCase());
        if (found) return parseFloat(found.rate || 0);
        if (String(code || '').toUpperCase().includes('8')) return 8;
        if (String(code || '').toUpperCase().includes('0')) return 0;
        return parseFloat($('#porcIva').val()) || 16;
    }

    function buildSelectOptions(list, selectedVal, emptyLabel) {
        var html = emptyLabel !== undefined ? `<option value="">${escHtml(emptyLabel)}</option>` : '';
        (list || []).forEach(function (item) {
            var sel = String(item.id) === String(selectedVal ?? '') ? 'selected' : '';
            html += `<option value="${escHtml(item.id)}" ${sel}>${escHtml(item.text)}</option>`;
        });
        return html;
    }

    // =========================================================================
    // 1. CARGA DE CONTEXTO (SUCURSALES, SERIES, ALMACENES) Y CATÁLOGOS SAP
    // =========================================================================
    function loadUserContext(idEmpresa, idSucursal) {
        $.post("<?= base_url('admin/purchaseOrdersSAP/getUserContextAjax') ?>", csrfData({
            idEmpresa: idEmpresa,
            idSucursal: idSucursal || 0
        }), function (res) {
            updateCsrf(res);
            if (res.error) {
                Swal.fire('Error contexto SAP', res.message, 'error');
                return;
            }

            var $suc = $('#idSucursal').empty();
            (res.sucursales || []).forEach(function (s) {
                var opt = $('<option>').val(s.idSucursal).text(s.text).attr('data-bpl', s.bplIdSAP).attr('data-iva', s.porcIva);
                if (parseInt(s.idSucursal, 10) === parseInt(idSucursal || initialState.idSucursal, 10)) {
                    opt.prop('selected', true);
                }
                $suc.append(opt);
            });

            var selOpt = $suc.find('option:selected');
            var bplId = parseInt(selOpt.attr('data-bpl') || res.bplIdSAP || 0, 10);
            var ivaSuc = parseFloat(selOpt.attr('data-iva') || 16);
            $('#bplIdSAP').val(bplId);
            $('#porcIva').val(ivaSuc);

            // Series OPOR (22)
            var $ser = $('#seriesSAP').empty();
            (res.series || []).forEach(function (sr) {
                var opt = $('<option>').val(sr.id).text(sr.text).attr('data-sname', sr.seriesName);
                if (String(sr.id) === String(initialState.seriesSAP)) {
                    opt.prop('selected', true);
                }
                $ser.append(opt);
            });
            $('#seriesName').val($ser.find('option:selected').attr('data-sname') || '');

            // Almacenes
            sapCatalogs.almacenes = res.almacenes || [];
            var $whs = $('#whsCode').empty().append('<option value="">-- Almacén --</option>');
            sapCatalogs.almacenes.forEach(function (w) {
                var opt = new Option(w.text, w.id, false, String(w.id) === String(initialState.whsCode));
                $whs.append(opt);
            });

            // Propietario por defecto si es borrador nuevo
            if (!initialState.idOrder && !initialState.ownerCodeSAP && res.employeeInfo && res.employeeInfo.ownerCode) {
                initialState.ownerCodeSAP = String(res.employeeInfo.ownerCode);
                if ($('#ownerCodeSAP option[value="' + initialState.ownerCodeSAP + '"]').length) {
                    $('#ownerCodeSAP').val(initialState.ownerCodeSAP).trigger('change');
                }
            }

            if (!initialState.idOrder && res.nextFolio) {
                $('#lblFolioWeb').text('#' + res.nextFolio);
            }

            renderLinesTable();
        }, 'json');
    }

    function loadCatalogsSAP(idEmpresa) {
        $.post("<?= base_url('admin/purchaseOrdersSAP/getCatalogsSAPAjax') ?>", csrfData({idEmpresa: idEmpresa}), function (res) {
            updateCsrf(res);
            if (res.error) return;

            sapCatalogs.condiciones = res.condiciones || [];
            sapCatalogs.formasPago = res.formasPago || [];
            sapCatalogs.proyectos = res.proyectos || [];
            sapCatalogs.dimEquipoAF = res.dimEquipoAF || [];
            sapCatalogs.dimDepto = res.dimDepto || [];
            sapCatalogs.dimSubSuc = res.dimSubSuc || [];
            sapCatalogs.impuestos = res.impuestos || [];
            sapCatalogs.propietarios = res.propietarios || [];
            sapCatalogs.autorizadores = res.autorizadores || [];
            sapCatalogs.monedas = res.monedas || [];

            $('#groupNum').html(buildSelectOptions(sapCatalogs.condiciones, initialState.groupNum, '-- Condición --'));
            $('#groupNumName').val($('#groupNum option:selected').text());

            $('#paymentMethod').html(buildSelectOptions(sapCatalogs.formasPago, initialState.paymentMethod, '-- Forma pago --'));
            $('#proyecto').html(buildSelectOptions(sapCatalogs.proyectos, initialState.proyecto, '-- Sin proyecto --'));
            $('#ownerCodeSAP').html(buildSelectOptions(sapCatalogs.propietarios, initialState.ownerCodeSAP, '-- Comprador / Propietario --'));

            var $aut = $('#autorizadorUserId').empty().append('<option value="">-- Autorizador OC --</option>');
            sapCatalogs.autorizadores.forEach(function (a) {
                var opt = $('<option>').val(a.id).text(a.text).attr('data-name', a.name);
                if (String(a.id) === String(initialState.autorizadorUserId)) {
                    opt.prop('selected', true);
                }
                $aut.append(opt);
            });
            if ($aut.val()) {
                $('#nombreAutorizador').val($aut.find('option:selected').attr('data-name') || '');
            }

            if (sapCatalogs.monedas.length) {
                $('#moneda').html(buildSelectOptions(sapCatalogs.monedas, initialState.moneda || 'MXP'));
            }
            toggleTipoCambioByMoneda();

            renderLinesTable();
        }, 'json');
    }

    function toggleTipoCambioByMoneda() {
        var cur = String($('#moneda').val() || 'MXP').toUpperCase();
        $('#lblTotalCurrency').text(cur);
        if (cur === 'MXP') {
            $('#tipoCambio').val(1).prop('readonly', true);
        } else if (!isReadOnly) {
            $('#tipoCambio').prop('readonly', false);
        }
    }

    // =========================================================================
    // 2. RENDER Y CÁLCULO DE PARTIDAS Y TOTALES
    // =========================================================================
    function renderLinesTable() {
        var tbody = $('#tablePOLines tbody').empty();
        var colCount = isReadOnly ? 13 : 14;

        if (!poLines.length) {
            tbody.append(`<tr><td colspan="${colCount}" class="text-center text-muted py-3">Sin partidas agregadas. Usa "Agregar Artículo SAP" o "Copiar de SAP".</td></tr>`);
            recalculateTotals();
            return;
        }

        var disabledAttr = isReadOnly ? 'disabled' : '';
        var readonlyAttr = isReadOnly ? 'readonly' : '';

        poLines.forEach(function (ln, idx) {
            var baseBadge = (ln.baseEntry && parseInt(ln.baseEntry, 10) > 0)
                ? `<br><span class="badge badge-light border text-info">${parseInt(ln.baseType, 10) === 540000006 ? 'OPQT' : 'OPRQ'} L${ln.baseLine}</span>`
                : '';

            var whsHtml = `<select class="form-control form-control-sm ln-whs" data-idx="${idx}" ${disabledAttr}>${buildSelectOptions(sapCatalogs.almacenes, ln.whsCode || $('#whsCode').val(), '--')}</select>`;
            var taxHtml = `<select class="form-control form-control-sm ln-tax" data-idx="${idx}" ${disabledAttr}>${buildSelectOptions(sapCatalogs.impuestos, ln.taxCode || 'C16')}</select>`;
            var d1Html = `<select class="form-control form-control-sm ln-d1" data-idx="${idx}" ${disabledAttr}>${buildSelectOptions(sapCatalogs.dimEquipoAF, ln.ocrCode || '', '--')}</select>`;
            var d2Html = `<select class="form-control form-control-sm ln-d2" data-idx="${idx}" ${disabledAttr}>${buildSelectOptions(sapCatalogs.dimDepto, ln.ocrCode2 || '', '--')}</select>`;
            var prjHtml = `<select class="form-control form-control-sm ln-prj" data-idx="${idx}" ${disabledAttr}>${buildSelectOptions(sapCatalogs.proyectos, ln.proyecto || $('#proyecto').val(), '--')}</select>`;

            var delCol = isReadOnly ? '' : `
                <td class="text-center">
                    <button type="button" class="btn btn-danger btn-xs btnRemoveLine" data-idx="${idx}" title="Quitar renglón">
                        <i class="fas fa-trash"></i>
                    </button>
                </td>
            `;

            tbody.append(`
                <tr data-idx="${idx}">
                    <td class="text-center font-weight-bold">${idx + 1}</td>
                    <td class="text-center"><strong>${escHtml(ln.clave)}</strong>${baseBadge}</td>
                    <td>
                        <div class="font-weight-bold">${escHtml(ln.descripcion)}</div>
                        <input type="text" class="form-control form-control-sm mt-1 ln-textolibre" data-idx="${idx}"
                               value="${escHtml(ln.textoLibre || '')}" placeholder="Texto libre (opcional en PDF)" ${readonlyAttr}>
                    </td>
                    <td>${whsHtml}</td>
                    <td class="text-center">${escHtml(ln.unidad || 'PIEZA')}</td>
                    <td><input type="number" step="any" min="0.0001" class="form-control form-control-sm text-right ln-qty" data-idx="${idx}" value="${ln.cantidad}" ${readonlyAttr}></td>
                    <td><input type="number" step="any" min="0" class="form-control form-control-sm text-right ln-price" data-idx="${idx}" value="${ln.precio}" ${readonlyAttr}></td>
                    <td><input type="number" step="any" min="0" max="100" class="form-control form-control-sm text-right ln-disc" data-idx="${idx}" value="${ln.descuento || 0}" ${readonlyAttr}></td>
                    <td>${taxHtml}</td>
                    <td>${d1Html}</td>
                    <td>${d2Html}</td>
                    <td>${prjHtml}</td>
                    <td class="text-right font-weight-bold ln-total-cell">$${parseFloat(ln.total || 0).toFixed(2)}</td>
                    ${delCol}
                </tr>
            `);
        });

        recalculateTotals();
    }

    function recalculateTotals() {
        var headerDisc = Math.max(0, Math.min(100, parseFloat($('#descuentoPrcnt').val()) || 0));
        var subtotalBruto = 0;
        var ivaTotal = 0;

        poLines.forEach(function (ln, idx) {
            var qty = parseFloat(ln.cantidad) || 0;
            var price = parseFloat(ln.precio) || 0;
            var disc = Math.max(0, Math.min(100, parseFloat(ln.descuento) || 0));
            var lineTotal = qty * price * (1 - (disc / 100));
            var vatRate = getTaxRateByCode(ln.taxCode);

            ln.total = parseFloat(lineTotal.toFixed(4));
            ln.vatPrcnt = vatRate;

            subtotalBruto += lineTotal;
            ivaTotal += (lineTotal * (1 - (headerDisc / 100))) * (vatRate / 100);

            $(`#tablePOLines tbody tr[data-idx="${idx}"] .ln-total-cell`).text('$' + lineTotal.toFixed(2));
        });

        var descSum = subtotalBruto * (headerDisc / 100);
        var neto = subtotalBruto - descSum;
        var total = neto + ivaTotal;

        $('#txtSubtotalBruto').val(subtotalBruto.toFixed(2));
        $('#descuentoSum').val(descSum.toFixed(2));
        $('#neto').val(neto.toFixed(2));
        $('#impuesto').val(ivaTotal.toFixed(2));
        $('#total').val(total.toFixed(2));
    }

    function collectAndSaveDraft(callbackSuccess) {
        var cardCode = $('#cardCode').val();
        var cardName = $('#cardName').val().trim();

        if (!cardCode) {
            Swal.fire('Atención', 'Selecciona un Proveedor SAP.', 'warning');
            return;
        }
        if (!cardName) {
            Swal.fire('Atención', 'Captura el Nombre del Proveedor.', 'warning');
            return;
        }
        if (!poLines.length) {
            Swal.fire('Atención', 'Agrega al menos una partida a la Orden de Compra.', 'warning');
            return;
        }

        recalculateTotals();

        var formObj = {
            idOrder: $('#idOrder').val(),
            UUID: $('#UUID').val(),
            idEmpresa: $('#idEmpresa').val(),
            idSucursal: $('#idSucursal').val(),
            bplIdSAP: $('#bplIdSAP').val(),
            seriesSAP: $('#seriesSAP').val(),
            seriesName: $('#seriesSAP option:selected').attr('data-sname') || $('#seriesName').val(),
            tipoCompra: $('#tipoCompra').val(),
            whsCode: $('#whsCode').val(),
            prioridad: $('#prioridad').val(),
            ownerCodeSAP: $('#ownerCodeSAP').val(),
            autorizadorUserId: $('#autorizadorUserId').val(),
            nombreAutorizador: $('#nombreAutorizador').val(),
            cardCode: cardCode,
            cardName: cardName,
            rfc: $('#rfc').val(),
            cntctCode: $('#cntctCode').val(),
            numAtCard: $('#numAtCard').val(),
            emailProveedor: $('#emailProveedor').val(),
            moneda: $('#moneda').val(),
            tipoCambio: $('#tipoCambio').val(),
            fecha: $('#fecha').val(),
            fechaEntrega: $('#fechaEntrega').val(),
            fechaDocumento: $('#fechaDocumento').val(),
            groupNum: $('#groupNum').val(),
            groupNumName: $('#groupNum option:selected').text(),
            paymentMethod: $('#paymentMethod').val(),
            proyecto: $('#proyecto').val(),
            usoCFDI: $('#usoCFDI').val(),
            baseType: $('#baseType').val(),
            baseEntry: $('#baseEntry').val(),
            baseDocNum: $('#baseDocNum').val(),
            porcIva: $('#porcIva').val(),
            descuentoPrcnt: $('#descuentoPrcnt').val(),
            descuentoSum: $('#descuentoSum').val(),
            neto: $('#neto').val(),
            impuesto: $('#impuesto').val(),
            total: $('#total').val(),
            observaciones: $('#observaciones').val(),
            listaProductos: JSON.stringify(poLines)
        };

        Swal.fire({title: 'Guardando Orden de Compra...', allowOutsideClick: false, didOpen: () => Swal.showLoading()});

        $.post("<?= base_url('admin/purchaseOrdersSAP/save') ?>", csrfData(formObj), function (res) {
            updateCsrf(res);
            if (!res.error) {
                $('#idOrder').val(res.idOrder);
                initialState.idOrder = res.idOrder;
                if (typeof callbackSuccess === 'function') {
                    callbackSuccess(res);
                } else {
                    Swal.fire('Guardada', res.message, 'success');
                }
            } else {
                Swal.fire('Error', res.message, 'error');
            }
        }, 'json').fail(function (xhr) {
            Swal.fire('Error', xhr.responseText || 'Error de comunicación al guardar.', 'error');
        });
    }

    $(document).ready(function () {
        loadUserContext(initialState.idEmpresa, initialState.idSucursal);
        loadCatalogsSAP(initialState.idEmpresa);

        // Select2 AJAX Proveedores (OCRD CardType='S')
        $('#cardCode').select2({
            placeholder: 'Buscar proveedor por código, nombre o RFC...',
            allowClear: !isReadOnly,
            minimumInputLength: 1,
            ajax: {
                url: "<?= base_url('admin/purchaseOrdersSAP/getSuppliersSAPAjax') ?>",
                type: 'POST',
                dataType: 'json',
                delay: 300,
                data: function (params) {
                    return csrfData({
                        idEmpresa: $('#idEmpresa').val(),
                        bplIdSAP: $('#bplIdSAP').val(),
                        searchTerm: params.term || ''
                    });
                },
                processResults: function (res) {
                    updateCsrf(res);
                    return {results: res.results || []};
                }
            }
        });

        // Al seleccionar proveedor cargar datos fiscales, condición de pago, correo y contactos
        $('#cardCode').on('select2:select', function (e) {
            var code = e.params.data.id;
            $.post("<?= base_url('admin/purchaseOrdersSAP/getSupplierDataSAPAjax') ?>", csrfData({
                idEmpresa: $('#idEmpresa').val(),
                cardCode: code
            }), function (res) {
                updateCsrf(res);
                if (res.error) return;

                if (res.cardName) $('#cardName').val(res.cardName);
                $('#rfc').val(res.rfc || '');
                if (res.email) $('#emailProveedor').val(res.email);
                if (res.groupNum) $('#groupNum').val(res.groupNum).trigger('change');
                if (res.paymentMethod) $('#paymentMethod').val(res.paymentMethod);
                if (res.moneda) {
                    $('#moneda').val(res.moneda);
                    toggleTipoCambioByMoneda();
                }

                var $cnt = $('#cntctCode').empty().append('<option value="">-- Sin contacto --</option>');
                (res.contacts || []).forEach(function (c) {
                    $cnt.append($('<option>').val(c.id).text(c.text).attr('data-email', c.email || ''));
                });
            }, 'json');
        });

        // Precargar contactos si se está editando/consultando un borrador existente
        if ($('#cardCode').val()) {
            $.post("<?= base_url('admin/purchaseOrdersSAP/getSupplierDataSAPAjax') ?>", csrfData({
                idEmpresa: initialState.idEmpresa,
                cardCode: $('#cardCode').val()
            }), function (res) {
                updateCsrf(res);
                var $cnt = $('#cntctCode').empty().append('<option value="">-- Sin contacto --</option>');
                (res.contacts || []).forEach(function (c) {
                    var opt = $('<option>').val(c.id).text(c.text).attr('data-email', c.email || '');
                    if (String(c.id) === String(initialState.cntctCode)) opt.prop('selected', true);
                    $cnt.append(opt);
                });
            }, 'json');
        }

        // Cambios en Empresa / Sucursal / Serie / Moneda / Autorizador
        $('#idEmpresa').on('change', function () {
            var idEmp = $(this).val();
            initialState.idSucursal = 0;
            loadUserContext(idEmp, 0);
            loadCatalogsSAP(idEmp);
        });

        $('#idSucursal').on('change', function () {
            loadUserContext($('#idEmpresa').val(), $(this).val());
        });

        $('#seriesSAP').on('change', function () {
            $('#seriesName').val($(this).find('option:selected').attr('data-sname') || '');
        });

        $('#autorizadorUserId').on('change', function () {
            $('#nombreAutorizador').val($(this).find('option:selected').attr('data-name') || '');
        });

        $('#moneda').on('change', toggleTipoCambioByMoneda);
        $('#descuentoPrcnt').on('input change', recalculateTotals);

        $('#btnClearBaseDoc').on('click', function () {
            $('#baseType, #baseEntry, #baseDocNum').val('');
            $('#lblBaseDocDisplay').val('Directa');
            poLines.forEach(l => {
                delete l.baseType;
                delete l.baseEntry;
                delete l.baseLine;
            });
            renderLinesTable();
        });

        // Eventos en tabla de partidas
        $(document).on('input change', '.ln-qty, .ln-price, .ln-disc, .ln-tax, .ln-whs, .ln-d1, .ln-d2, .ln-prj, .ln-textolibre', function () {
            var idx = parseInt($(this).data('idx'), 10);
            if (!poLines[idx]) return;
            var $row = $(this).closest('tr');
            poLines[idx].cantidad = parseFloat($row.find('.ln-qty').val()) || 0;
            poLines[idx].precio = parseFloat($row.find('.ln-price').val()) || 0;
            poLines[idx].descuento = parseFloat($row.find('.ln-disc').val()) || 0;
            poLines[idx].taxCode = $row.find('.ln-tax').val() || 'C16';
            poLines[idx].whsCode = $row.find('.ln-whs').val() || '';
            poLines[idx].ocrCode = $row.find('.ln-d1').val() || '';
            poLines[idx].ocrCode2 = $row.find('.ln-d2').val() || '';
            poLines[idx].proyecto = $row.find('.ln-prj').val() || '';
            poLines[idx].textoLibre = $row.find('.ln-textolibre').val() || '';
            recalculateTotals();
        });

        $(document).on('click', '.btnRemoveLine', function () {
            var idx = parseInt($(this).data('idx'), 10);
            poLines.splice(idx, 1);
            renderLinesTable();
        });

        // =====================================================================
        // 3. MODAL BUSCADOR DE ARTÍCULOS DE COMPRA (OITM)
        // =====================================================================
        $('#btnOpenSearchProduct').on('click', function () {
            $('#modalSearchProducts').modal('show');
            if (!tableModalProducts) {
                tableModalProducts = $('#tableModalProductsSAP').DataTable({
                    processing: true,
                    serverSide: true,
                    pageLength: 10,
                    ajax: {
                        url: "<?= base_url('admin/purchaseOrdersSAP/getProductsSAPAjax') ?>",
                        type: 'POST',
                        data: function (d) {
                            d[$('.txt_csrfname').attr('name')] = $('.txt_csrfname').val();
                            d.idEmpresa = $('#idEmpresa').val();
                            d.whsCode = $('#whsCode').val();
                        },
                        dataSrc: function (json) {
                            updateCsrf(json);
                            return json.data || [];
                        }
                    },
                    columns: [
                        {data: 'ItemCode', className: 'text-center font-weight-bold'},
                        {data: 'ItemName'},
                        {data: 'Unidad', className: 'text-center'},
                        {data: 'TaxCodeAP', className: 'text-center'},
                        {data: 'Price', className: 'text-right', render: d => '$' + parseFloat(d || 0).toFixed(2)},
                        {data: 'Stock', className: 'text-right', render: d => parseFloat(d || 0).toFixed(2)},
                        {
                            data: null,
                            orderable: false,
                            className: 'text-center',
                            render: function (d, t, row) {
                                return `<button type="button" class="btn btn-success btn-xs btnPickProduct"
                                            data-code="${escHtml(row.ItemCode)}"
                                            data-name="${escHtml(row.ItemName)}"
                                            data-uom="${escHtml(row.Unidad)}"
                                            data-price="${row.Price}"
                                            data-tax="${escHtml(row.TaxCodeAP || 'C16')}">
                                            <i class="fas fa-plus"></i> Agregar
                                        </button>`;
                            }
                        }
                    ]
                });
            } else {
                tableModalProducts.ajax.reload();
            }
        });

        $(document).on('click', '.btnPickProduct', function () {
            var taxCode = $(this).data('tax') || 'C16';
            poLines.push({
                clave: String($(this).data('code')),
                descripcion: String($(this).data('name')),
                textoLibre: '',
                whsCode: $('#whsCode').val() || '',
                unidad: String($(this).data('uom') || 'PIEZA'),
                cantidad: 1,
                precio: parseFloat($(this).data('price') || 0),
                descuento: 0,
                taxCode: taxCode,
                vatPrcnt: getTaxRateByCode(taxCode),
                total: parseFloat($(this).data('price') || 0),
                proyecto: $('#proyecto').val() || '',
                ocrCode: '',
                ocrCode2: '',
                ocrCode3: ''
            });
            renderLinesTable();
            Toast.fire({icon: 'success', title: 'Artículo agregado.'});
        });

        // =====================================================================
        // 4. COPIAR DE REQUISICIÓN (OPRQ) U OFERTA DE COMPRA (OPQT)
        // =====================================================================
        $(document).on('click', '.btnOpenCopyFrom', function (e) {
            e.preventDefault();
            var baseType = parseInt($(this).data('basetype'), 10);
            $('#copyFromBaseType').val(baseType);
            $('#lblCopyFromTitle').text(baseType === 540000006 ? 'Ofertas de Compra Abiertas (OPQT)' : 'Requisiciones de Compra Abiertas (OPRQ)');
            $('#tableCopyFromDocs tbody').html('<tr><td colspan="8" class="text-center">Consultando documentos abiertos en SAP...</td></tr>');
            $('#modalCopyFromBaseDoc').modal('show');

            $.post("<?= base_url('admin/purchaseOrdersSAP/getOpenBaseDocsSAPAjax') ?>", csrfData({
                idEmpresa: $('#idEmpresa').val(),
                bplIdSAP: $('#bplIdSAP').val(),
                cardCode: $('#cardCode').val() || '',
                baseType: baseType
            }), function (res) {
                updateCsrf(res);
                var tbody = $('#tableCopyFromDocs tbody').empty();
                if (res.error) {
                    tbody.append(`<tr><td colspan="8" class="text-center text-danger">${escHtml(res.message)}</td></tr>`);
                    return;
                }
                if (!res.data || !res.data.length) {
                    tbody.append('<tr><td colspan="8" class="text-center text-muted">No se encontraron documentos abiertos en esta sucursal.</td></tr>');
                    return;
                }
                res.data.forEach(function (doc) {
                    tbody.append(`
                        <tr>
                            <td class="text-center font-weight-bold">#${doc.DocNum}</td>
                            <td class="text-center">${escHtml(doc.DocDate)}</td>
                            <td class="text-center">${escHtml(doc.ReqDate)}</td>
                            <td>${escHtml(doc.Solicitante)}</td>
                            <td class="small">${escHtml(doc.Comments)}</td>
                            <td class="text-center"><span class="badge badge-info">${doc.OpenLines}</span></td>
                            <td class="text-right">$${parseFloat(doc.DocTotal || 0).toFixed(2)}</td>
                            <td class="text-center">
                                <button type="button" class="btn btn-primary btn-xs btnPickBaseDoc" data-entry="${doc.DocEntry}" data-type="${baseType}">
                                    <i class="fas fa-check mr-1"></i> Seleccionar
                                </button>
                            </td>
                        </tr>
                    `);
                });
            }, 'json');
        });

        $(document).on('click', '.btnPickBaseDoc', function () {
            var docEntry = $(this).data('entry');
            var baseType = parseInt($(this).data('type'), 10);

            Swal.fire({title: 'Importando partidas de SAP...', allowOutsideClick: false, didOpen: () => Swal.showLoading()});
            $.post("<?= base_url('admin/purchaseOrdersSAP/getBaseDocLinesSAPAjax') ?>", csrfData({
                idEmpresa: $('#idEmpresa').val(),
                baseType: baseType,
                docEntry: docEntry
            }), function (res) {
                updateCsrf(res);
                Swal.close();
                if (res.error) {
                    Swal.fire('Error', res.message, 'error');
                    return;
                }

                var hdr = res.header || {};
                $('#baseType').val(hdr.baseType || baseType);
                $('#baseEntry').val(hdr.baseEntry || docEntry);
                $('#baseDocNum').val(hdr.baseDocNum || '');
                $('#lblBaseDocDisplay').val((baseType === 540000006 ? 'OPQT' : 'OPRQ') + ' #' + (hdr.baseDocNum || docEntry));

                if (hdr.cardCode) {
                    var newOpt = new Option(`${hdr.cardCode} - ${hdr.cardName || ''}`, hdr.cardCode, true, true);
                    $('#cardCode').append(newOpt).trigger('change');
                    $('#cardName').val(hdr.cardName || '');
                }
                if (hdr.groupNum) $('#groupNum').val(hdr.groupNum);
                if (hdr.paymentMethod) $('#paymentMethod').val(hdr.paymentMethod);
                if (hdr.proyecto) $('#proyecto').val(hdr.proyecto);
                if (hdr.comments && !$('#observaciones').val().trim()) {
                    $('#observaciones').val(hdr.comments);
                }

                poLines = res.lines || [];
                renderLinesTable();
                $('#modalCopyFromBaseDoc').modal('hide');
                Toast.fire({icon: 'success', title: `Se cargaron ${poLines.length} partida(s) desde SAP.`});
            }, 'json');
        });

        // =====================================================================
        // 5. GUARDAR BORRADOR Y ENVIAR A SAP SERVICE LAYER
        // =====================================================================
        $('#btnSaveDraftPO').on('click', function () {
            collectAndSaveDraft();
        });

        $('#btnSaveAndSendSAP').on('click', function () {
            Swal.fire({
                title: '¿Guardar y enviar esta Orden de Compra a SAP?',
                text: 'Se creará el Pedido de Compra (OPOR) en SAP Business One vía Service Layer.',
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: 'Sí, enviar a SAP',
                cancelButtonText: 'Cancelar'
            }).then(function (r) {
                if (!r.isConfirmed && !r.value) return;

                collectAndSaveDraft(function (savedRes) {
                    Swal.fire({title: 'Creando Orden de Compra en SAP...', allowOutsideClick: false, didOpen: () => Swal.showLoading()});
                    $.post("<?= base_url('admin/purchaseOrdersSAP/sendToSAP') ?>", csrfData({
                        idOrder: savedRes.idOrder
                    }), function (sapRes) {
                        updateCsrf(sapRes);
                        if (!sapRes.error) {
                            Swal.fire('¡Enviada a SAP!', sapRes.message, 'success').then(function () {
                                window.location.href = "<?= base_url('admin/purchaseOrdersSAP/edit') ?>/" + savedRes.uuid;
                            });
                        } else {
                            Swal.fire('Guardada como borrador / Error SAP', sapRes.message, 'error');
                        }
                    }, 'json').fail(function (xhr) {
                        Swal.fire('Error', xhr.responseText || 'Error enviando a SAP.', 'error');
                    });
                });
            });
        });

        // =====================================================================
        // 6. ENVÍO POR CORREO DESDE CONSULTA DE ORDEN SINCRONIZADA
        // =====================================================================
        $('#emailSelectDestinatarios').select2({
            dropdownParent: $('#modalSendOrderEmail'),
            tags: true,
            tokenSeparators: [',', ';', ' '],
            placeholder: 'Escribe correos y presiona Enter o coma...',
            width: '100%'
        });

        $('#btnOpenEmailSyncedPO').on('click', function () {
            $('#emailSelectDestinatarios').empty().trigger('change');
            $('#emailAlertNotAuth').hide();
            $('#modalSendOrderEmail').modal('show');

            $.post("<?= base_url('admin/purchaseOrdersSAP/getOrderEmailsAjax') ?>", csrfData({
                idOrder: initialState.idOrder,
                idEmpresa: initialState.idEmpresa,
                sapDocEntry: initialState.sapDocEntry
            }), function (res) {
                updateCsrf(res);
                if (res.error) {
                    $('#modalSendOrderEmail').modal('hide');
                    Swal.fire('Error', res.message, 'error');
                    return;
                }
                var info = res.info || {};
                $('#emailHeaderProveedor').text(`${info.cardCode || ''} ${info.cardName || ''}`);
                $('#emailFolioDisplay').val(`${info.serieFolio || ''}`);
                $('#emailAlertNotAuth').toggle(String(info.uAuthorized || 'U').toUpperCase() !== 'Y');

                var $sel = $('#emailSelectDestinatarios').empty();
                (res.emails || []).forEach(mail => $sel.append(new Option(mail, mail, true, true)));
                $sel.trigger('change');
            }, 'json');
        });

        $('#btnConfirmSendOrderEmail').on('click', function () {
            var emails = $('#emailSelectDestinatarios').val() || [];
            if (!emails.length) {
                Swal.fire('Atención', 'Agrega al menos un correo electrónico válido.', 'warning');
                return;
            }
            Swal.fire({title: 'Generando PDF y enviando correo...', allowOutsideClick: false, didOpen: () => Swal.showLoading()});
            $.post("<?= base_url('admin/purchaseOrdersSAP/sendOrderEmailAjax') ?>", csrfData({
                idOrder: initialState.idOrder,
                idEmpresa: initialState.idEmpresa,
                sapDocEntry: initialState.sapDocEntry,
                emails: emails
            }), function (res) {
                updateCsrf(res);
                if (!res.error) {
                    $('#modalSendOrderEmail').modal('hide');
                    Swal.fire('¡Enviado!', res.message, 'success');
                } else {
                    Swal.fire('Error', res.message, 'error');
                }
            }, 'json');
        });
    });
</script>
<?= $this->endSection() ?>