<?= $this->include('julio101290\boilerplate\Views\load\select2') ?>
<?= $this->include('julio101290\boilerplate\Views\load\datatables') ?>
<?= $this->extend('julio101290\boilerplate\Views\layout\index') ?>

<?= $this->section('content') ?>

<?php
$isSynced = ((int) ($sapSynced ?? 0) === 1);
$readonlyAttr = $isSynced ? 'readonly' : '';
$disabledAttr = $isSynced ? 'disabled' : '';
?>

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
    .sap-section-title {
        font-size: 0.85rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.4px;
        color: #495057;
        border-bottom: 1px solid #dee2e6;
        padding-bottom: 4px;
        margin-bottom: 10px;
    }
    #tableLinesReq td {
        vertical-align: middle !important;
        padding: 4px 5px !important;
    }
    #tableLinesReq .form-control-sm {
        height: calc(1.7rem + 2px);
        padding: 0.15rem 0.35rem;
        font-size: 0.82rem;
    }
    .select2-container {
        width: 100% !important;
    }
    .select2-container--default .select2-selection--single {
        height: calc(1.8125rem + 2px) !important;
        padding: 2px 6px;
        font-size: 0.85rem;
        border: 1px solid #ced4da;
    }
    .select2-container--default .select2-selection--single .select2-selection__rendered {
        line-height: 24px !important;
        padding-left: 2px;
    }
    .select2-container--default .select2-selection--single .select2-selection__arrow {
        height: 28px !important;
    }
    .select2-container--default .select2-selection--single .select2-selection__clear {
        margin-right: 4px;
    }
    .select2-container--default.select2-container--disabled .select2-selection--single {
        background-color: #e9ecef !important;
        cursor: not-allowed;
    }
    /* Select2 dentro de input-group (Clase Artículo/Servicio) */
    .input-group-select2 {
        flex-wrap: nowrap;
    }
    .input-group-select2 > .select2-container {
        flex: 1 1 auto !important;
        width: 1% !important;
    }
    .input-group-select2 > .select2-container .select2-selection--single {
        border-top-left-radius: 0 !important;
        border-bottom-left-radius: 0 !important;
    }
    /* Select2 compacto dentro de la tabla de partidas */
    #tableLinesReq .select2-container--default .select2-selection--single {
        height: calc(1.7rem + 2px) !important;
        font-size: 0.82rem;
    }
    #tableLinesReq .select2-container--default .select2-selection--single .select2-selection__rendered {
        line-height: 22px !important;
    }
    #tableLinesReq .select2-container--default .select2-selection--single .select2-selection__arrow {
        height: 26px !important;
    }
    .dim-tags {
        font-size: 11px;
        line-height: 1.25;
    }
</style>

<input type="hidden" class="txt_csrfname" name="<?= csrf_token() ?>" value="<?= csrf_hash() ?>">
<input type="hidden" id="idRequest" value="<?= (int) ($idRequest ?? 0) ?>">
<input type="hidden" id="UUID" value="<?= esc($uuid ?? '') ?>">
<input type="hidden" id="bplIdSAP" value="<?= (int) ($bplIdSAP ?? 0) ?>">
<input type="hidden" id="porcIva" value="<?= esc($porcIva ?? 16) ?>">
<input type="hidden" id="sapSynced" value="<?= $isSynced ? 1 : 0 ?>">
<input type="hidden" id="sapDocEntry" value="<?= (int) ($sapDocEntry ?? 0) ?>">

<div class="row">
    <div class="col-12">
        <div class="card card-corp-red card-outline">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-center py-2">
                <div>
                    <h3 class="card-title font-weight-bold mb-0" style="color: var(--corp-red);">
                        <i class="fas fa-clipboard-list mr-1"></i>
                        <?= esc($title ?? 'Solicitud / Requisición de Compra SAP') ?>
                    </h3>
                    <div class="small text-muted mt-1"><?= esc($subtitle ?? '') ?></div>
                </div>
                <div class="card-tools ml-auto d-flex flex-wrap align-items-center" style="gap: 6px;">
                    <?php if ($isSynced): ?>
                        <span class="badge badge-success p-2">
                            <i class="fas fa-check-circle mr-1"></i> SAP DocNum: <?= esc($sapDocNum) ?> (Entry: <?= esc($sapDocEntry) ?>)
                        </span>
                        <a href="<?= base_url('admin/purchaseRequestsSAP/printRequest/' . (int) $idRequest) ?>" target="_blank" class="btn btn-danger btn-sm">
                            <i class="fas fa-file-pdf mr-1"></i> Imprimir PDF
                        </a>
                        <?php if (!empty($canAuthorize) && strtoupper((string) ($status ?? '')) !== 'CAN'): ?>
                            <button type="button" id="btnAuthorizeSynced" class="btn btn-success btn-sm">
                                <i class="fas fa-user-check mr-1"></i> Autorizar en SAP
                            </button>
                        <?php endif; ?>
                    <?php else: ?>
                        <span class="badge badge-warning p-2">
                            <i class="fas fa-edit mr-1"></i> Borrador Web #<span id="lblCodigoWeb"><?= (int) ($codigo ?? 1) ?></span>
                        </span>
                    <?php endif; ?>
                    <a href="<?= base_url('admin/purchaseRequestsSAP') ?>" class="btn btn-secondary btn-sm">
                        <i class="fas fa-arrow-left mr-1"></i> Volver al Listado
                    </a>
                </div>
            </div>

            <div class="card-body">
                <?php if ($isSynced): ?>
                    <div class="alert alert-info py-2 px-3 small mb-3">
                        <i class="fas fa-lock mr-1"></i>
                        Esta Requisición ya fue sincronizada en <strong>SAP Business One (OPRQ)</strong> y se muestra en modo solo lectura.
                        Estatus de autorización actual:
                        <strong><?= ($authorizedStatus ?? 'U') === 'Y' ? 'AUTORIZADA (Y)' : (($authorizedStatus ?? 'U') === 'N' ? 'NO AUTORIZADA (N)' : 'SIN DEFINIR (U)') ?></strong>
                        <?= !empty($authorizedComment) ? ' — ' . esc($authorizedComment) : '' ?>
                    </div>
                <?php endif; ?>

                <!-- Alerta de bloqueo cuando el usuario no tiene Empleado SAP enlazado en employee_sap_link -->
                <div id="alertNoEmployeeLink" class="alert alert-danger py-2 px-3 small mb-3" style="display: none;">
                    <i class="fas fa-ban mr-1"></i>
                    <strong>No es posible crear esta requisición:</strong>
                    <span id="txtNoEmployeeLink">Tu usuario no tiene un Empleado SAP enlazado (employee_sap_link) para esta empresa.</span>
                </div>

                <!-- =============================================================
                     CABECERA DEL DOCUMENTO (SOLICITUD DE COMPRA SAP)
                     ============================================================= -->
                <div class="row">
                    <!-- BLOQUE IZQUIERDO: EMPRESA, SUCURSAL, ALMACÉN Y SOLICITANTE -->
                    <div class="col-lg-7">
                        <div class="sap-section-title">
                            <i class="fas fa-user-tag mr-1 text-danger"></i> Datos del Solicitante y Almacén
                        </div>

                        <div class="row">
                            <div class="col-md-4 mb-2">
                                <label class="mb-1 small font-weight-bold">Empresa <span class="text-danger">*</span></label>
                                <select id="idEmpresa" class="form-control form-control-sm select2-main" style="width:100%;" <?= $disabledAttr ?>>
                                    <?php foreach ($empresas as $emp): ?>
                                        <option value="<?= (int) $emp['id'] ?>" <?= ((int) $emp['id'] === (int) ($idEmpresa ?? 1)) ? 'selected' : '' ?>>
                                            <?= esc($emp['nombre'] ?? $emp['razonSocial'] ?? ('Empresa #' . $emp['id'])) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-4 mb-2">
                                <label class="mb-1 small font-weight-bold">Sucursal <span class="text-danger">*</span></label>
                                <select id="idSucursal" class="form-control form-control-sm select2-main" style="width:100%;" <?= $disabledAttr ?>>
                                    <option value="">Cargando sucursales...</option>
                                </select>
                            </div>
                            <div class="col-md-4 mb-2">
                                <label class="mb-1 small font-weight-bold">Almacén (U_WhsCode) <span class="text-danger">*</span></label>
                                <select id="whsCode" class="form-control form-control-sm select2-main" style="width:100%;" <?= $disabledAttr ?>>
                                    <option value="">Seleccione almacén...</option>
                                </select>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-3 mb-2">
                                <label class="mb-1 small font-weight-bold">Tipo Solicitante <i class="fas fa-lock text-muted ml-1" title="Fijo: Empleado OHEM"></i></label>
                                <select id="reqType" class="form-control form-control-sm select2-nosearch" style="width:100%;" disabled>
                                    <option value="171" selected>Empleado (OHEM)</option>
                                </select>
                            </div>
                            <div class="col-md-4 mb-2">
                                <label class="mb-1 small font-weight-bold">
                                    Solicitante SAP <span class="text-danger">*</span>
                                    <i class="fas fa-lock text-muted ml-1" title="Asignado automáticamente desde employee_sap_link"></i>
                                </label>
                                <select id="requesterCode" class="form-control form-control-sm select2-main" style="width:100%;" disabled>
                                    <?php if (!empty($requesterCode)): ?>
                                        <option value="<?= esc($requesterCode) ?>" selected>
                                            <?= esc($requesterCode . ($requesterName ? ' - ' . $requesterName : '')) ?>
                                        </option>
                                    <?php else: ?>
                                        <option value="">Cargando enlace de empleado...</option>
                                    <?php endif; ?>
                                </select>
                                <small id="hintEmployeeLink" class="form-text text-muted"></small>
                            </div>
                            <div class="col-md-5 mb-2">
                                <label class="mb-1 small font-weight-bold">Nombre de solicitante</label>
                                <input type="text" id="requesterName" class="form-control form-control-sm bg-light" maxlength="150"
                                       value="<?= esc($requesterName ?? '') ?>" readonly>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-4 mb-2">
                                <label class="mb-1 small font-weight-bold">Departamento (OUDP)</label>
                                <select id="departmentCode" class="form-control form-control-sm select2-main" style="width:100%;" <?= $disabledAttr ?>>
                                    <option value="">Sin departamento</option>
                                </select>
                            </div>
                            <div class="col-md-5 mb-2">
                                <label class="mb-1 small font-weight-bold">Dirección de correo electrónico</label>
                                <input type="email" id="requesterEmail" class="form-control form-control-sm" maxlength="150"
                                       value="<?= esc($requesterEmail ?? '') ?>" placeholder="correo@empresa.com" <?= $readonlyAttr ?>>
                            </div>
                            <div class="col-md-3 mb-2 d-flex align-items-end">
                                <div class="custom-control custom-checkbox pb-1">
                                    <input type="checkbox" class="custom-control-input" id="notifyEmail" value="1"
                                           <?= !empty($notifyEmail) ? 'checked' : '' ?> <?= $disabledAttr ?>>
                                    <label class="custom-control-label small" for="notifyEmail" title="Enviar correo electrónico si se agregó pedido o pedido de entrada">
                                        Notificar correo
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- BLOQUE DERECHO: SERIE, FECHAS, PRIORIDAD Y TALLER -->
                    <div class="col-lg-5 border-left-lg">
                        <div class="sap-section-title">
                            <i class="fas fa-calendar-alt mr-1 text-danger"></i> Serie, Fechas y Control
                        </div>

                        <div class="row">
                            <div class="col-md-6 mb-2">
                                <label class="mb-1 small font-weight-bold">Serie SAP (OPRQ)</label>
                                <select id="seriesSAP" class="form-control form-control-sm select2-main" style="width:100%;" <?= $disabledAttr ?>>
                                    <option value="">Automática por sucursal</option>
                                </select>
                            </div>
                            <div class="col-md-3 mb-2">
                                <label class="mb-1 small font-weight-bold">Prioridad</label>
                                <select id="prioridad" class="form-control form-control-sm select2-nosearch" style="width:100%;" <?= $disabledAttr ?>>
                                    <?php foreach ($prioridades ?? [] as $pr): ?>
                                        <option value="<?= esc($pr['id']) ?>" <?= (($prioridad ?? 'Normal') === $pr['id']) ? 'selected' : '' ?>>
                                            <?= esc($pr['texto']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-3 mb-2">
                                <label class="mb-1 small font-weight-bold" title="U_DocEntryLLS">Folio Ent.Taller</label>
                                <input type="number" id="docEntryLLS" class="form-control form-control-sm" min="0" step="1"
                                       value="<?= esc($docEntryLLS ?? '') ?>" placeholder="Opcional" <?= $readonlyAttr ?>>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6 mb-2">
                                <label class="mb-1 small font-weight-bold">Fecha Contabilización <span class="text-danger">*</span></label>
                                <input type="date" id="fecha" class="form-control form-control-sm"
                                       value="<?= esc($fecha ?? date('Y-m-d')) ?>" <?= $readonlyAttr ?>>
                            </div>
                            <div class="col-md-6 mb-2">
                                <label class="mb-1 small font-weight-bold">Válido hasta</label>
                                <input type="date" id="fechaValidoHasta" class="form-control form-control-sm"
                                       value="<?= esc($fechaValidoHasta ?? date('Y-m-d', strtotime('+1 month'))) ?>" <?= $readonlyAttr ?>>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6 mb-2">
                                <label class="mb-1 small font-weight-bold">Fecha de documento</label>
                                <input type="date" id="fechaDocumento" class="form-control form-control-sm"
                                       value="<?= esc($fechaDocumento ?? date('Y-m-d')) ?>" <?= $readonlyAttr ?>>
                            </div>
                            <div class="col-md-6 mb-2">
                                <label class="mb-1 small font-weight-bold">Fecha necesaria <span class="text-danger">*</span></label>
                                <input type="date" id="fechaNecesaria" class="form-control form-control-sm"
                                       value="<?= esc($fechaNecesaria ?? date('Y-m-d')) ?>" <?= $readonlyAttr ?>>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-4 mb-2">
                                <label class="mb-1 small font-weight-bold">Moneda</label>
                                <select id="moneda" class="form-control form-control-sm select2-main" style="width:100%;" <?= $disabledAttr ?>>
                                    <option value="<?= esc($moneda ?? 'MXP') ?>" selected><?= esc($moneda ?? 'MXP') ?></option>
                                </select>
                            </div>
                            <div class="col-md-3 mb-2">
                                <label class="mb-1 small font-weight-bold">T.C.</label>
                                <input type="number" id="tipoCambio" class="form-control form-control-sm text-right"
                                       step="0.0001" min="0.0001" value="<?= esc($tipoCambio ?? 1) ?>" <?= $readonlyAttr ?>>
                            </div>
                            <div class="col-md-5 mb-2">
                                <label class="mb-1 small font-weight-bold">Proyecto General</label>
                                <select id="proyecto" class="form-control form-control-sm select2-main" style="width:100%;" <?= $disabledAttr ?>>
                                    <option value="">Sin proyecto</option>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>

                <hr class="my-3">

                <!-- =============================================================
                     CONTENIDO / PARTIDAS (ARTÍCULO O SERVICIO)
                     ============================================================= -->
                <div class="d-flex flex-wrap justify-content-between align-items-center mb-2">
                    <div class="d-flex flex-wrap align-items-center" style="gap: 10px;">
                        <span class="font-weight-bold text-dark">
                            <i class="fas fa-list-ol mr-1 text-danger"></i> Contenido (Partidas)
                        </span>
                        <div class="input-group input-group-sm input-group-select2" style="width: 240px;">
                            <div class="input-group-prepend">
                                <span class="input-group-text font-weight-bold">Clase</span>
                            </div>
                            <select id="docType" class="form-control form-control-sm select2-nosearch" <?= $disabledAttr ?>>
                                <option value="I" <?= (($docType ?? 'I') === 'I') ? 'selected' : '' ?>>Artículo</option>
                                <option value="S" <?= (($docType ?? 'I') === 'S') ? 'selected' : '' ?>>Servicio</option>
                            </select>
                        </div>
                    </div>

                    <?php if (!$isSynced): ?>
                        <div class="d-flex flex-wrap mt-2 mt-md-0" style="gap: 6px;">
                            <button type="button" id="btnAddItemModal" class="btn btn-corp-red btn-sm">
                                <i class="fas fa-search-plus mr-1"></i> Agregar Artículo SAP
                            </button>
                            <button type="button" id="btnAddServiceLine" class="btn btn-primary btn-sm" style="display: none;">
                                <i class="fas fa-plus-circle mr-1"></i> Agregar Partida de Servicio
                            </button>
                            <button type="button" id="btnApplyHeaderProj" class="btn btn-outline-secondary btn-sm" title="Aplicar Proyecto General y Fecha Necesaria a todas las líneas">
                                <i class="fas fa-sync mr-1"></i> Aplicar Proy/Fecha a líneas
                            </button>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="table-responsive">
                    <table id="tableLinesReq" class="table table-bordered table-sm table-hover w-100 mb-2">
                        <thead class="bg-navy text-white text-center small">
                            <tr>
                                <th style="width: 34px;">#</th>
                                <th id="thColClave" style="width: 195px;">Núm. Artículo</th>
                                <th style="min-width: 220px;">Descripción del artículo / servicio</th>
                                <th style="width: 72px;">Almacén</th>
                                <th style="width: 74px;">UoM</th>
                                <th style="width: 82px;">Cantidad</th>
                                <th style="width: 96px;">Precio Info</th>
                                <th style="width: 68px;">% Desc</th>
                                <th style="width: 130px;">Impuesto</th>
                                <th style="width: 105px;">Total</th>
                                <th style="width: 165px;">Prov / Proy / Dim</th>
                                <?php if (!$isSynced): ?>
                                    <th style="width: 40px;"><i class="fas fa-trash"></i></th>
                                <?php endif; ?>
                            </tr>
                        </thead>
                        <tbody id="tbodyLinesReq">
                            <tr id="rowEmptyLines">
                                <td colspan="<?= $isSynced ? 11 : 12 ?>" class="text-center text-muted py-4">
                                    <i class="fas fa-inbox fa-lg d-block mb-1"></i>
                                    Aún no hay partidas agregadas. Selecciona el almacén y agrega artículos o servicios.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <hr class="my-3">

                <!-- =============================================================
                     PIE DEL DOCUMENTO: ENCARGADO (ROL COMPRAS), AUTORIZADOR, COMENTARIOS Y TOTALES
                     ============================================================= -->
                <div class="row">
                    <div class="col-lg-8">
                        <div class="row">
                            <div class="col-md-4 mb-2">
                                <label class="mb-1 small font-weight-bold">
                                    Encargado / Emp. Compra (Rol Compras) <span class="text-danger">*</span>
                                </label>
                                <select id="ownerCodeSAP" class="form-control form-control-sm select2-main" style="width:100%;" <?= $disabledAttr ?>>
                                    <option value="">Seleccione encargado de compras...</option>
                                </select>
                                <small id="hintPropietarios" class="form-text text-muted"></small>
                            </div>
                            <div class="col-md-4 mb-2">
                                <label class="mb-1 small font-weight-bold">
                                    Autorizador (@AUTORIZACOMPRADET) <span class="text-danger">*</span>
                                </label>
                                <select id="autorizadorUserId" class="form-control form-control-sm select2-main" style="width:100%;" <?= $disabledAttr ?>>
                                    <option value="">Seleccione almacén primero...</option>
                                </select>
                                <small id="hintAutorizadores" class="form-text text-muted"></small>
                            </div>
                            <div class="col-md-4 mb-2">
                                <label class="mb-1 small font-weight-bold">Nombre Autorizador (U_NombreEmpleado)</label>
                                <input type="text" id="nombreAutorizador" class="form-control form-control-sm bg-light"
                                       value="<?= esc($nombreAutorizador ?? '') ?>" readonly>
                            </div>
                        </div>

                        <div class="form-group mb-0">
                            <label class="mb-1 small font-weight-bold">Comentarios / Referencia</label>
                            <textarea id="observaciones" class="form-control form-control-sm" rows="3" maxlength="254"
                                      placeholder="Ej. Solicitud de refacciones o servicio para unidad..." <?= $readonlyAttr ?>><?= esc($observaciones ?? '') ?></textarea>
                        </div>
                    </div>

                    <div class="col-lg-4 mt-3 mt-lg-0">
                        <div class="card bg-light border mb-0">
                            <div class="card-body py-2 px-3">
                                <div class="d-flex justify-content-between mb-1 small">
                                    <span class="font-weight-bold text-muted">Total antes del descuento (Neto):</span>
                                    <span id="lblNeto" class="font-weight-bold">$0.00</span>
                                </div>
                                <div class="d-flex justify-content-between mb-1 small">
                                    <span class="font-weight-bold text-muted">Impuesto estimado:</span>
                                    <span id="lblImpuesto" class="font-weight-bold">$0.00</span>
                                </div>
                                <hr class="my-1">
                                <div class="d-flex justify-content-between align-items-center">
                                    <span class="font-weight-bold text-dark">Total Informativo (<span id="lblMonedaTotal"><?= esc($moneda ?? 'MXP') ?></span>):</span>
                                    <span id="lblTotal" class="h5 font-weight-bold mb-0 text-danger">$0.00</span>
                                </div>
                                <input type="hidden" id="neto" value="<?= esc($neto ?? '0.00') ?>">
                                <input type="hidden" id="impuesto" value="<?= esc($impuesto ?? '0.00') ?>">
                                <input type="hidden" id="total" value="<?= esc($total ?? '0.00') ?>">
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <?php if (!$isSynced): ?>
                <div class="card-footer d-flex flex-wrap justify-content-end" style="gap: 8px;">
                    <a href="<?= base_url('admin/purchaseRequestsSAP') ?>" class="btn btn-secondary">
                        <i class="fas fa-times mr-1"></i> Cancelar
                    </a>
                    <button type="button" id="btnSaveDraft" class="btn btn-primary">
                        <i class="fas fa-save mr-1"></i> Guardar Borrador
                    </button>
                    <?php if (!empty($canSendToSAP)): ?>
                        <button type="button" id="btnSaveAndSendSAP" class="btn btn-success">
                            <i class="fas fa-cloud-upload-alt mr-1"></i> Guardar y Enviar a SAP
                        </button>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- =========================================================================
     MODAL 1: BUSCADOR DE ARTÍCULOS DE COMPRA SAP (OITM)
     ========================================================================= -->
<div class="modal fade" id="modalProductsSAP" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-xl" role="document">
        <div class="modal-content">
            <div class="modal-header bg-navy text-white py-2">
                <h5 class="modal-title">
                    <i class="fas fa-boxes mr-1"></i> Seleccionar Artículos de Compra (OITM) — Almacén: <span id="lblModalWhs"></span>
                </h5>
                <button type="button" class="close text-white" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <div class="modal-body">
                <div class="table-responsive">
                    <table id="tableProductsSAP" class="table table-sm table-bordered table-striped table-hover w-100">
                        <thead class="bg-light text-center">
                            <tr>
                                <th>Clave</th>
                                <th>Descripción</th>
                                <th>UoM</th>
                                <th class="text-right">Stock Alm.</th>
                                <th class="text-right">Últ. Precio</th>
                                <th>Impuesto</th>
                                <th style="width: 70px;">Agregar</th>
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
     MODAL 2: DETALLES, PROVEEDOR SUGERIDO, DIMENSIONES Y FECHA DE PARTIDA
     ========================================================================= -->
<div class="modal fade" id="modalLineExtras" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header bg-dark text-white py-2">
                <h5 class="modal-title">
                    <i class="fas fa-sliders-h mr-1"></i> Detalles y Dimensiones — Partida #<span id="lblExtraLineIdx"></span>
                </h5>
                <button type="button" class="close text-white" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="extraRowIndex" value="-1">

                <div class="row">
                    <div class="col-md-6 mb-2">
                        <label class="mb-1 small font-weight-bold">Proveedor Sugerido (LineVendor - Opcional)</label>
                        <select id="extraLineVendor" class="form-control form-control-sm" style="width:100%;"></select>
                    </div>
                    <div class="col-md-6 mb-2">
                        <label class="mb-1 small font-weight-bold">Fecha necesaria de la partida</label>
                        <input type="date" id="extraFechaNecesaria" class="form-control form-control-sm">
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-6 mb-2">
                        <label class="mb-1 small font-weight-bold">Proyecto</label>
                        <select id="extraProyecto" class="form-control form-control-sm select2-modal-extras" style="width:100%;">
                            <option value="">Sin proyecto</option>
                        </select>
                    </div>
                    <div class="col-md-6 mb-2">
                        <label class="mb-1 small font-weight-bold">Dimensión 1 — Equipo AF (OcrCode)</label>
                        <select id="extraOcrCode" class="form-control form-control-sm select2-modal-extras" style="width:100%;">
                            <option value="">Ninguno</option>
                        </select>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-6 mb-2">
                        <label class="mb-1 small font-weight-bold">Dimensión 2 — Departamento (OcrCode2)</label>
                        <select id="extraOcrCode2" class="form-control form-control-sm select2-modal-extras" style="width:100%;">
                            <option value="">Ninguno</option>
                        </select>
                    </div>
                    <div class="col-md-6 mb-2">
                        <label class="mb-1 small font-weight-bold">Dimensión 3 — SubSucursal (OcrCode3)</label>
                        <select id="extraOcrCode3" class="form-control form-control-sm select2-modal-extras" style="width:100%;">
                            <option value="">Ninguno</option>
                        </select>
                    </div>
                </div>

                <div class="form-group mb-0">
                    <label class="mb-1 small font-weight-bold">Detalles de artículo / Texto libre (FreeText - máx 500)</label>
                    <textarea id="extraTextoLibre" class="form-control form-control-sm" rows="3" maxlength="500"
                              placeholder="Especificaciones técnicas, número de parte, modelo, etc."></textarea>
                </div>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Cancelar</button>
                <button type="button" id="btnApplyLineExtras" class="btn btn-corp-red btn-sm">
                    <i class="fas fa-check mr-1"></i> Aplicar a la Partida
                </button>
            </div>
        </div>
    </div>
</div>

<?= $this->endSection() ?>

<?= $this->section('js') ?>
<script>
    var IS_SYNCED = <?= $isSynced ? 'true' : 'false' ?>;
    var INIT_DATA = {
        idRequest: <?= (int) ($idRequest ?? 0) ?>,
        idSucursal: <?= (int) ($idSucursal ?? 0) ?>,
        seriesSAP: "<?= esc($seriesSAP ?? '') ?>",
        whsCode: "<?= esc($whsCode ?? '') ?>",
        reqType: 171,
        requesterCode: "<?= esc($requesterCode ?? '') ?>",
        requesterName: "<?= esc($requesterName ?? '') ?>",
        departmentCode: "<?= esc($departmentCode ?? '') ?>",
        requesterEmail: "<?= esc($requesterEmail ?? '') ?>",
        ownerCodeSAP: "<?= esc($ownerCodeSAP ?? '') ?>",
        autorizadorUserId: "<?= esc($autorizadorUserId ?? '') ?>",
        nombreAutorizador: "<?= esc($nombreAutorizador ?? '') ?>",
        moneda: "<?= esc($moneda ?? 'MXP') ?>",
        proyecto: "<?= esc($proyecto ?? '') ?>",
        docType: "<?= esc($docType ?? 'I') ?>"
    };

    var linesData = <?= json_encode($productos ?? [], JSON_UNESCAPED_UNICODE) ?>;
    var catalogsCache = {
        departamentos: [],
        proyectos: [],
        dimEquipoAF: [],
        dimDepto: [],
        dimSubSuc: [],
        impuestos: [],
        propietarios: [],
        monedas: []
    };
    var authorizersCache = [];
    var productsTable = null;
    var prevDocType = INIT_DATA.docType || 'I';
    var hasEmployeeLink = IS_SYNCED;
    var employeeLinkError = '';

    function csrfData(extra) {
        var d = extra || {};
        d[$('.txt_csrfname').attr('name')] = $('.txt_csrfname').val();
        return d;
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

    function getTaxRateByCode(code) {
        var found = catalogsCache.impuestos.find(t => t.id === code);
        if (found) return parseFloat(found.rate || 0);
        if (code === 'C8') return 8;
        if (code === 'C0' || code === 'EXENTO') return 0;
        return parseFloat($('#porcIva').val() || 16);
    }

    function getDefaultTaxCode() {
        var iva = parseFloat($('#porcIva').val() || 16);
        var pref = iva === 8 ? 'C8' : (iva === 0 ? 'C0' : 'C16');
        if (catalogsCache.impuestos.some(t => t.id === pref)) return pref;
        var byRate = catalogsCache.impuestos.find(t => parseFloat(t.rate) === iva);
        return byRate ? byRate.id : (catalogsCache.impuestos[0]?.id || pref);
    }

    function initStaticSelect2() {
        $('.select2-main').select2({
            width: '100%'
        });

        $('.select2-nosearch').select2({
            width: '100%',
            minimumResultsForSearch: Infinity
        });

        $('.select2-modal-extras').select2({
            dropdownParent: $('#modalLineExtras'),
            width: '100%'
        });
    }

    /**
     * Aplica el estado del enlace employee_sap_link -> OHEM:
     * bloquea siempre Tipo Solicitante (171) y Solicitante SAP,
     * y deshabilita creación/guardado/envío si no existe enlace válido.
     */
    function applyEmployeeLinkState(ri) {
        var $reqSel  = $('#requesterCode');
        var $hint    = $('#hintEmployeeLink').removeClass('text-danger text-success text-muted');
        var $alert   = $('#alertNoEmployeeLink');
        var $txtErr  = $('#txtNoEmployeeLink');

        if (IS_SYNCED) {
            hasEmployeeLink = true;
            employeeLinkError = '';
            $alert.hide();
            return;
        }

        if (ri && ri.hasLink && ri.requesterCode) {
            hasEmployeeLink = true;
            employeeLinkError = '';

            var label = ri.requesterCode + (ri.requesterName ? (' - ' + ri.requesterName) : '');
            $reqSel.empty().append(new Option(label, ri.requesterCode, true, true)).trigger('change.select2');
            $('#requesterName').val(ri.requesterName || ri.requesterCode);

            if (ri.departmentCode && (!INIT_DATA.departmentCode || parseInt($('#idRequest').val() || 0, 10) === 0)) {
                $('#departmentCode').val(ri.departmentCode).trigger('change.select2');
            }
            if (ri.requesterEmail && !$('#requesterEmail').val()) {
                $('#requesterEmail').val(ri.requesterEmail);
            }

            var slpTxt = ri.slpCode ? ` (SlpCode ${ri.slpCode} → empID ${ri.requesterCode})` : '';
            $hint.addClass('text-success').text('Enlazado desde employee_sap_link' + slpTxt);
            $alert.hide();

            $('#btnAddItemModal, #btnAddServiceLine, #btnApplyHeaderProj, #btnSaveDraft, #btnSaveAndSendSAP').prop('disabled', false);
        } else {
            hasEmployeeLink = false;
            employeeLinkError = (ri && ri.linkError)
                ? ri.linkError
                : 'Tu usuario no tiene un Empleado SAP enlazado (employee_sap_link) para esta empresa. No es posible crear requisiciones.';

            $reqSel.empty().append(new Option('Sin empleado SAP enlazado', '', true, true)).trigger('change.select2');
            $('#requesterName').val('');
            $hint.addClass('text-danger').text('Sin enlace activo en employee_sap_link.');
            $txtErr.text(employeeLinkError);
            $alert.show();

            $('#btnAddItemModal, #btnAddServiceLine, #btnApplyHeaderProj, #btnSaveDraft, #btnSaveAndSendSAP').prop('disabled', true);
        }
    }

    $(document).ready(function () {
        initStaticSelect2();
        initExtraVendorSelect2();
        toggleDocTypeUI();

        // Carga inicial estrictamente secuencial (evita colisión de tokens CSRF en CI4)
        loadCatalogsSAP(function () {
            loadUserContext(INIT_DATA.idSucursal, function () {
                if ($('#whsCode').val()) {
                    loadAuthorizersByWarehouse($('#whsCode').val(), INIT_DATA.autorizadorUserId);
                } else {
                    loadAuthorizersByWarehouse('', '');
                }
                renderLinesTable();
            });
        });

        // Cambio de Empresa
        $('#idEmpresa').on('change', function () {
            INIT_DATA.idSucursal = 0;
            INIT_DATA.whsCode = '';
            INIT_DATA.seriesSAP = '';
            INIT_DATA.departmentCode = '';
            INIT_DATA.ownerCodeSAP = '';
            INIT_DATA.autorizadorUserId = '';
            $('#idSucursal').html('<option value="">Cargando sucursales...</option>').trigger('change.select2');
            loadCatalogsSAP(function () {
                loadUserContext(0, function () {
                    loadAuthorizersByWarehouse($('#whsCode').val() || '', '');
                    syncWarehouseToLines();
                });
            });
        });

        // Cambio de Sucursal
        $('#idSucursal').on('change', function () {
            var idSuc = parseInt($(this).val() || 0, 10);
            var $opt = $(this).find('option:selected');
            $('#bplIdSAP').val($opt.data('bpl') || 0);
            if ($opt.data('iva') !== undefined) {
                $('#porcIva').val($opt.data('iva'));
            }
            INIT_DATA.whsCode = '';
            INIT_DATA.seriesSAP = '';
            loadUserContext(idSuc, function () {
                loadAuthorizersByWarehouse($('#whsCode').val() || '', '');
                syncWarehouseToLines();
            });
        });

        // Cambio de Almacén -> actualiza partidas y recarga autorizadores permitidos
        $('#whsCode').on('change', function () {
            var whs = $(this).val();
            syncWarehouseToLines();
            loadAuthorizersByWarehouse(whs, '');
        });

        // Cambio de Autorizador -> llena U_NombreEmpleado
        $('#autorizadorUserId').on('change', function () {
            var uid = parseInt($(this).val() || 0, 10);
            var found = authorizersCache.find(a => parseInt(a.id, 10) === uid);
            $('#nombreAutorizador').val(found ? found.name : '');
        });

        // Cambio de Moneda
        $('#moneda').on('change', function () {
            var m = $(this).val() || 'MXP';
            $('#lblMonedaTotal').text(m);
            if (m.toUpperCase() === 'MXP') {
                $('#tipoCambio').val(1);
            }
        });

        // Cambio de Clase (Artículo vs Servicio)
        $('#docType').on('change', function () {
            var nextType = $(this).val();
            if (linesData.length > 0 && nextType !== prevDocType) {
                Swal.fire({
                    title: '¿Cambiar clase de documento?',
                    text: 'Al cambiar entre Artículo y Servicio se limpiarán las partidas actuales.',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonText: 'Sí, cambiar',
                    cancelButtonText: 'Cancelar'
                }).then(function (r) {
                    if (r.isConfirmed || r.value) {
                        linesData = [];
                        prevDocType = nextType;
                        toggleDocTypeUI();
                        renderLinesTable();
                    } else {
                        $('#docType').val(prevDocType).trigger('change.select2');
                    }
                });
            } else {
                prevDocType = nextType;
                toggleDocTypeUI();
                renderLinesTable();
            }
        });

        // Abrir modal de Artículos SAP
        $('#btnAddItemModal').on('click', function () {
            if (!hasEmployeeLink) {
                Swal.fire('Sin enlace de Empleado SAP', employeeLinkError, 'error');
                return;
            }
            var whs = $('#whsCode').val();
            if (!whs) {
                Swal.fire('Almacén requerido', 'Selecciona primero el Almacén del documento.', 'warning');
                return;
            }
            $('#lblModalWhs').text(whs);
            $('#modalProductsSAP').modal('show');
            initOrReloadProductsTable();
        });

        // Agregar línea de Servicio
        $('#btnAddServiceLine').on('click', function () {
            if (!hasEmployeeLink) {
                Swal.fire('Sin enlace de Empleado SAP', employeeLinkError, 'error');
                return;
            }
            var whs = $('#whsCode').val();
            if (!whs) {
                Swal.fire('Almacén requerido', 'Selecciona primero el Almacén del documento.', 'warning');
                return;
            }
            var defTax = getDefaultTaxCode();
            linesData.push({
                clave: '',
                acctCode: '',
                acctDisplay: '',
                descripcion: '',
                textoLibre: '',
                lineVendor: '',
                lineVendorName: '',
                whsCode: whs,
                unidad: 'SERVICIO',
                cantidad: 1,
                precio: 0,
                descuento: 0,
                taxCode: defTax,
                vatPrcnt: getTaxRateByCode(defTax),
                total: 0,
                fechaNecesaria: $('#fechaNecesaria').val() || $('#fecha').val(),
                proyecto: $('#proyecto').val() || '',
                ocrCode: '',
                ocrCode2: '',
                ocrCode3: ''
            });
            renderLinesTable();
        });

        // Aplicar Proyecto General y Fecha Necesaria a todas las líneas
        $('#btnApplyHeaderProj').on('click', function () {
            if (!linesData.length) return;
            var proj = $('#proyecto').val() || '';
            var fNec = $('#fechaNecesaria').val() || '';
            linesData.forEach(function (ln) {
                if (proj) ln.proyecto = proj;
                if (fNec) ln.fechaNecesaria = fNec;
            });
            renderLinesTable();
            if (typeof Toast !== 'undefined') {
                Toast.fire({icon: 'info', title: 'Proyecto y fecha aplicados a las partidas.'});
            }
        });

        // Guardar Borrador
        $('#btnSaveDraft').on('click', function () {
            saveRequest(false);
        });

        // Guardar y Enviar a SAP
        $('#btnSaveAndSendSAP').on('click', function () {
            saveRequest(true);
        });

        // Autorizar desde vista sincronizada
        $('#btnAuthorizeSynced').on('click', function () {
            var idReq = parseInt($('#idRequest').val() || 0, 10);
            var idEmp = parseInt($('#idEmpresa').val() || 0, 10);
            var docEntry = parseInt($('#sapDocEntry').val() || 0, 10);
            var curAuth = "<?= strtoupper((string) ($authorizedStatus ?? 'U')) ?>";

            Swal.fire({
                title: 'Autorizar Requisición en SAP',
                html: `
                    <div class="text-left">
                        <div class="form-group mb-2">
                            <label class="small font-weight-bold">Estatus U_Authorized</label>
                            <select id="swalAuthDecision" class="form-control form-control-sm">
                                <option value="Y" ${curAuth === 'Y' ? 'selected' : ''}>Y - Autorizada</option>
                                <option value="N" ${curAuth === 'N' ? 'selected' : ''}>N - No autorizada</option>
                                <option value="U" ${curAuth === 'U' ? 'selected' : ''}>U - Sin definir</option>
                            </select>
                        </div>
                        <div class="form-group mb-0">
                            <label class="small font-weight-bold">Comentario</label>
                            <input type="text" id="swalAuthComment" class="form-control form-control-sm" maxlength="100" placeholder="Opcional...">
                        </div>
                    </div>
                `,
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#28a745',
                confirmButtonText: 'Guardar en SAP',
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
                    idRequest: idReq,
                    idEmpresa: idEmp,
                    sapDocEntry: docEntry,
                    decision: r.value.decision,
                    comment: r.value.comment
                }), function (res) {
                    updateCsrf(res);
                    if (!res.error) {
                        Swal.fire('¡Listo!', res.message, 'success').then(() => location.reload());
                    } else {
                        Swal.fire('Error SAP', res.message, 'error');
                    }
                }, 'json').fail(function (xhr) {
                    Swal.fire('Error HTTP ' + xhr.status, (xhr.responseText || 'Error de comunicación').substring(0, 300), 'error');
                });
            });
        });

        // Aplicar cambios del Modal de Detalles/Dimensiones
        $('#btnApplyLineExtras').on('click', function () {
            var idx = parseInt($('#extraRowIndex').val(), 10);
            if (isNaN(idx) || !linesData[idx]) return;

            var vendVal = $('#extraLineVendor').val() || '';
            var vendText = vendVal ? $('#extraLineVendor option:selected').text() : '';

            linesData[idx].lineVendor = vendVal;
            linesData[idx].lineVendorName = vendText;
            linesData[idx].fechaNecesaria = $('#extraFechaNecesaria').val() || '';
            linesData[idx].proyecto = $('#extraProyecto').val() || '';
            linesData[idx].ocrCode = $('#extraOcrCode').val() || '';
            linesData[idx].ocrCode2 = $('#extraOcrCode2').val() || '';
            linesData[idx].ocrCode3 = $('#extraOcrCode3').val() || '';
            linesData[idx].textoLibre = $('#extraTextoLibre').val() || '';

            $('#modalLineExtras').modal('hide');
            renderLinesTable();
        });
    });

    function toggleDocTypeUI() {
        var isSvc = ($('#docType').val() === 'S');
        $('#thColClave').text(isSvc ? 'Cuenta de Mayor (OACT)' : 'Núm. Artículo');
        $('#btnAddItemModal').toggle(!isSvc);
        $('#btnAddServiceLine').toggle(isSvc);
    }

    function syncWarehouseToLines() {
        var whs = $('#whsCode').val() || '';
        linesData.forEach(function (ln) {
            ln.whsCode = whs;
        });
        $('.lbl-line-whs').text(whs || '-');
    }

    // =========================================================================
    // CARGA DE CATÁLOGOS, CONTEXTO Y AUTORIZADORES POR ALMACÉN
    // =========================================================================

    function loadCatalogsSAP(doneCb) {
        var idEmp = $('#idEmpresa').val();
        $.post("<?= base_url('admin/purchaseRequestsSAP/getCatalogsSAPAjax') ?>", csrfData({idEmpresa: idEmp}), function (res) {
            updateCsrf(res);
            if (res && !res.error) {
                catalogsCache.departamentos = res.departamentos || [];
                catalogsCache.proyectos     = res.proyectos || [];
                catalogsCache.dimEquipoAF   = res.dimEquipoAF || [];
                catalogsCache.dimDepto      = res.dimDepto || [];
                catalogsCache.dimSubSuc     = res.dimSubSuc || [];
                catalogsCache.impuestos     = res.impuestos || [];
                catalogsCache.propietarios  = res.propietarios || [];
                catalogsCache.monedas       = res.monedas || [];

                fillSimpleSelect('#departmentCode', catalogsCache.departamentos, 'Sin departamento', INIT_DATA.departmentCode);
                fillSimpleSelect('#proyecto', catalogsCache.proyectos, 'Sin proyecto', INIT_DATA.proyecto);
                fillSimpleSelect('#ownerCodeSAP', catalogsCache.propietarios, 'Seleccione encargado de compras...', INIT_DATA.ownerCodeSAP);
                fillSimpleSelect('#moneda', catalogsCache.monedas, null, INIT_DATA.moneda || 'MXP');

                var $hintOwn = $('#hintPropietarios').removeClass('text-danger text-success text-muted');
                if (catalogsCache.propietarios.length) {
                    $hintOwn.addClass('text-muted').text(`${catalogsCache.propietarios.length} empleado(s) con rol Compras.`);
                } else {
                    $hintOwn.addClass('text-danger').text('No hay empleados activos con rol Compras en SAP (HEM6).');
                }

                // Llenar selects del modal de dimensiones
                fillSimpleSelect('#extraProyecto', catalogsCache.proyectos, 'Sin proyecto', '');
                fillSimpleSelect('#extraOcrCode', catalogsCache.dimEquipoAF, 'Ninguno', '');
                fillSimpleSelect('#extraOcrCode2', catalogsCache.dimDepto, 'Ninguno', '');
                fillSimpleSelect('#extraOcrCode3', catalogsCache.dimSubSuc, 'Ninguno', '');
            } else if (res && res.error) {
                Swal.fire('Error catálogos SAP', res.message || 'No se pudieron cargar los catálogos de SAP.', 'warning');
            }
            if (typeof doneCb === 'function') doneCb();
        }, 'json').fail(function (xhr) {
            Swal.fire('Error HTTP ' + xhr.status, 'Fallo al cargar catálogos SAP: ' + (xhr.responseText || '').substring(0, 250), 'error');
            if (typeof doneCb === 'function') doneCb();
        });
    }

    function loadUserContext(idSucursal, doneCb) {
        var idEmp = $('#idEmpresa').val();
        $.post("<?= base_url('admin/purchaseRequestsSAP/getUserContextAjax') ?>", csrfData({
            idEmpresa: idEmp,
            idSucursal: idSucursal || 0
        }), function (res) {
            updateCsrf(res);
            if (!res || res.error) {
                $('#idSucursal').html('<option value="">Error al cargar sucursales</option>').trigger('change.select2');
                $('#whsCode').html('<option value="">Sin almacenes disponibles</option>').trigger('change.select2');
                applyEmployeeLinkState({
                    hasLink: false,
                    linkError: (res && res.message) ? res.message : 'No se pudo validar el enlace de Empleado SAP.'
                });
                Swal.fire('Error cargando contexto', (res && res.message) ? res.message : 'No se pudieron cargar las sucursales del usuario.', 'error');
                if (typeof doneCb === 'function') doneCb();
                return;
            }

            // Sucursales
            var $suc = $('#idSucursal').empty();
            var sucursales = res.sucursales || [];
            var selectedSuc = parseInt(idSucursal || 0, 10);

            if (!sucursales.length) {
                $suc.append('<option value="">Sin sucursales asignadas a este usuario</option>');
                $('#bplIdSAP').val(0);
            } else {
                sucursales.forEach(function (s, idx) {
                    var isSel = selectedSuc > 0 ? (parseInt(s.idSucursal, 10) === selectedSuc) : (idx === 0);
                    var $opt = $('<option></option>').val(s.idSucursal).text(s.text).data('bpl', s.bplIdSAP).data('iva', s.porcIva);
                    if (isSel) {
                        $opt.prop('selected', true);
                        $('#bplIdSAP').val(s.bplIdSAP);
                        $('#porcIva').val(s.porcIva);
                    }
                    $suc.append($opt);
                });
            }
            $suc.trigger('change.select2');

            // Almacenes
            var $whs = $('#whsCode').empty().append('<option value="">Seleccione almacén...</option>');
            var almacenes = res.almacenes || [];
            almacenes.forEach(function (w) {
                var $opt = $('<option></option>').val(w.id).text(w.text);
                if (INIT_DATA.whsCode && INIT_DATA.whsCode === w.id) {
                    $opt.prop('selected', true);
                }
                $whs.append($opt);
            });
            if (!$('#whsCode').val() && almacenes.length === 1) {
                $whs.val(almacenes[0].id);
            }
            $whs.trigger('change.select2');

            // Series OPRQ (1470000113)
            var $ser = $('#seriesSAP').empty();
            if (!(res.series || []).length) {
                $ser.append('<option value="">Automática por sucursal</option>');
            } else {
                (res.series || []).forEach(function (sr, idx) {
                    var isSel = INIT_DATA.seriesSAP ? (String(sr.id) === String(INIT_DATA.seriesSAP)) : (idx === 0);
                    var $opt = $('<option></option>').val(sr.id).text(sr.text).data('sname', sr.seriesName);
                    if (isSel) $opt.prop('selected', true);
                    $ser.append($opt);
                });
            }
            $ser.trigger('change.select2');

            // Aplicar enlace obligatorio de Empleado SAP (employee_sap_link -> OHEM)
            applyEmployeeLinkState(res.requesterInfo || {});

            // Autoseleccionar Encargado SOLO si el empleado enlazado tiene rol Compras
            if (!INIT_DATA.ownerCodeSAP && res.employeeInfo && res.employeeInfo.empID) {
                var empIdStr = String(res.employeeInfo.empID);
                if (catalogsCache.propietarios.some(p => String(p.id) === empIdStr)) {
                    $('#ownerCodeSAP').val(empIdStr).trigger('change.select2');
                }
            }

            // Folio web sugerido si es nuevo
            if (parseInt($('#idRequest').val() || 0, 10) === 0 && res.nextFolio) {
                $('#lblCodigoWeb').text(res.nextFolio);
            }

            if (typeof doneCb === 'function') doneCb();
        }, 'json').fail(function (xhr) {
            $('#idSucursal').html('<option value="">Error HTTP ' + xhr.status + '</option>').trigger('change.select2');
            $('#whsCode').html('<option value="">Error al cargar almacenes</option>').trigger('change.select2');
            applyEmployeeLinkState({
                hasLink: false,
                linkError: 'Error de comunicación (HTTP ' + xhr.status + ') al validar el enlace de Empleado SAP.'
            });
            Swal.fire('Error HTTP ' + xhr.status, 'Fallo en getUserContextAjax: ' + (xhr.responseText || '').substring(0, 300), 'error');
            if (typeof doneCb === 'function') doneCb();
        });
    }

    function loadAuthorizersByWarehouse(whsCode, selectedUserId) {
        var $sel = $('#autorizadorUserId').empty();
        var $hint = $('#hintAutorizadores').removeClass('text-danger text-success').addClass('text-muted').text('');

        if (!whsCode) {
            $sel.append('<option value="">Seleccione almacén primero...</option>').trigger('change.select2');
            $('#nombreAutorizador').val('');
            authorizersCache = [];
            return;
        }

        $sel.append('<option value="">Cargando autorizadores...</option>').trigger('change.select2');
        $.post("<?= base_url('admin/purchaseRequestsSAP/getAuthorizersByWarehouseAjax') ?>", csrfData({
            idEmpresa: $('#idEmpresa').val(),
            whsCode: whsCode
        }), function (res) {
            updateCsrf(res);
            if (!res || res.error) {
                $sel.empty().append('<option value="">Error cargando autorizadores</option>').trigger('change.select2');
                $hint.removeClass('text-muted').addClass('text-danger').text((res && res.message) ? res.message : 'Error consultando @AUTORIZACOMPRADET.');
                authorizersCache = [];
                return;
            }

            authorizersCache = res.autorizadores || [];
            $sel.empty();

            if (!authorizersCache.length) {
                $sel.append('<option value="">Sin autorizadores en @AUTORIZACOMPRADET</option>').trigger('change.select2');
                $hint.removeClass('text-muted').addClass('text-danger').text(`No hay usuarios con U_SolComp='Y' para el almacén ${whsCode}.`);
                $('#nombreAutorizador').val('');
                return;
            }

            $sel.append('<option value="">Seleccione autorizador...</option>');
            var matchedName = '';
            authorizersCache.forEach(function (a) {
                var isSel = selectedUserId && String(a.id) === String(selectedUserId);
                var $opt = $('<option></option>').val(a.id).text(a.text);
                if (isSel) {
                    $opt.prop('selected', true);
                    matchedName = a.name;
                }
                $sel.append($opt);
            });

            if (!selectedUserId && authorizersCache.length === 1) {
                $sel.val(authorizersCache[0].id);
                matchedName = authorizersCache[0].name;
            }

            $sel.trigger('change.select2');
            $('#nombreAutorizador').val(matchedName || ($('#autorizadorUserId').val() ? INIT_DATA.nombreAutorizador : ''));
            $hint.removeClass('text-muted').addClass('text-success').text(`${authorizersCache.length} autorizador(es) habilitado(s) para ${whsCode}.`);
        }, 'json').fail(function (xhr) {
            $sel.empty().append('<option value="">Error HTTP ' + xhr.status + '</option>').trigger('change.select2');
            $hint.removeClass('text-muted').addClass('text-danger').text('No se pudieron consultar los autorizadores.');
            authorizersCache = [];
        });
    }

    function fillSimpleSelect(selector, items, emptyLabel, selectedVal) {
        var $el = $(selector).empty();
        if (emptyLabel !== null) {
            $el.append($('<option></option>').val('').text(emptyLabel));
        }
        (items || []).forEach(function (it) {
            var $opt = $('<option></option>').val(it.id).text(it.text);
            if (selectedVal !== undefined && selectedVal !== null && String(selectedVal) !== '' && String(it.id) === String(selectedVal)) {
                $opt.prop('selected', true);
            }
            $el.append($opt);
        });
        $el.trigger('change.select2');
    }

    // =========================================================================
    // SELECT2 AJAX: PROVEEDOR SUGERIDO POR PARTIDA (MODAL EXTRAS)
    // =========================================================================

    function initExtraVendorSelect2() {
        $('#extraLineVendor').select2({
            dropdownParent: $('#modalLineExtras'),
            placeholder: 'Opcional: buscar proveedor SAP...',
            allowClear: true,
            width: '100%',
            ajax: {
                url: "<?= base_url('admin/purchaseRequestsSAP/getSuppliersSAPAjax') ?>",
                type: 'POST',
                dataType: 'json',
                delay: 280,
                data: function (params) {
                    return csrfData({
                        idEmpresa: $('#idEmpresa').val(),
                        bplIdSAP: $('#bplIdSAP').val(),
                        searchTerm: params.term || ''
                    });
                },
                processResults: function (data) {
                    updateCsrf(data);
                    return {results: data.results || []};
                }
            }
        });
    }

    // =========================================================================
    // MODAL DE ARTÍCULOS SAP (OITM)
    // =========================================================================

    function initOrReloadProductsTable() {
        if (productsTable) {
            productsTable.ajax.reload();
            return;
        }
        productsTable = $('#tableProductsSAP').DataTable({
            processing: true,
            serverSide: true,
            pageLength: 10,
            ajax: {
                url: "<?= base_url('admin/purchaseRequestsSAP/getProductsSAPAjax') ?>",
                type: 'POST',
                data: function (d) {
                    d[$('.txt_csrfname').attr('name')] = $('.txt_csrfname').val();
                    d.idEmpresa = $('#idEmpresa').val();
                    d.whsCode = $('#whsCode').val();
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
            columns: [
                {data: 'ItemCode', className: 'font-weight-bold text-center'},
                {data: 'ItemName'},
                {data: 'Unidad', className: 'text-center'},
                {data: 'Stock', className: 'text-right', render: d => parseFloat(d || 0).toFixed(2)},
                {data: 'Price', className: 'text-right', render: d => fmtMoney(d)},
                {data: 'TaxCodeAP', className: 'text-center'},
                {
                    data: null,
                    orderable: false,
                    className: 'text-center',
                    render: function (d, t, row) {
                        var enc = encodeURIComponent(JSON.stringify(row));
                        return `<button type="button" class="btn btn-success btn-xs btnPickSapItem" data-item="${enc}" title="Agregar a la Requisición">
                                    <i class="fas fa-plus"></i>
                                </button>`;
                    }
                }
            ]
        });
    }

    $(document).on('click', '.btnPickSapItem', function () {
        var item = JSON.parse(decodeURIComponent($(this).attr('data-item')));
        var whs = $('#whsCode').val() || '';
        var taxCode = item.TaxCodeAP || getDefaultTaxCode();
        var price = parseFloat(item.Price || 0);

        linesData.push({
            clave: item.ItemCode,
            descripcion: item.ItemName,
            textoLibre: '',
            lineVendor: '',
            lineVendorName: '',
            whsCode: whs,
            unidad: item.Unidad || 'PIEZA',
            cantidad: 1,
            precio: price,
            descuento: 0,
            taxCode: taxCode,
            vatPrcnt: getTaxRateByCode(taxCode),
            total: price,
            fechaNecesaria: $('#fechaNecesaria').val() || $('#fecha').val(),
            proyecto: $('#proyecto').val() || '',
            ocrCode: '',
            ocrCode2: '',
            ocrCode3: ''
        });

        renderLinesTable();
        if (typeof Toast !== 'undefined') {
            Toast.fire({icon: 'success', title: `Agregado: ${item.ItemCode}`});
        }
    });

    // =========================================================================
    // RENDERIZADO DE PARTIDAS Y CÁLCULO DE TOTALES
    // =========================================================================

    function buildTaxOptionsHtml(selectedCode) {
        var list = catalogsCache.impuestos.length ? catalogsCache.impuestos : [
            {id: 'C16', text: 'C16 (16%)', rate: 16},
            {id: 'C8', text: 'C8 (8%)', rate: 8},
            {id: 'C0', text: 'C0 (0%)', rate: 0}
        ];
        var html = '';
        var found = false;
        list.forEach(function (t) {
            var sel = (t.id === selectedCode) ? ' selected' : '';
            if (sel) found = true;
            html += `<option value="${escHtml(t.id)}"${sel}>${escHtml(t.text)}</option>`;
        });
        if (!found && selectedCode) {
            html = `<option value="${escHtml(selectedCode)}" selected>${escHtml(selectedCode)}</option>` + html;
        }
        return html;
    }

    function renderLinesTable() {
        var $tb = $('#tbodyLinesReq').empty();
        var isSvc = ($('#docType').val() === 'S');
        var headerWhs = $('#whsCode').val() || '';

        if (!linesData.length) {
            $tb.html(`
                <tr id="rowEmptyLines">
                    <td colspan="${IS_SYNCED ? 11 : 12}" class="text-center text-muted py-4">
                        <i class="fas fa-inbox fa-lg d-block mb-1"></i>
                        Aún no hay partidas agregadas.
                    </td>
                </tr>
            `);
            recalcTotals();
            return;
        }

        linesData.forEach(function (ln, idx) {
            ln.whsCode = headerWhs || ln.whsCode || '';
            var qty = isSvc ? 1 : parseFloat(ln.cantidad || 1);
            var price = parseFloat(ln.precio || 0);
            var disc = parseFloat(ln.descuento || 0);
            var lineNet = qty * price * (1 - (disc / 100));
            ln.total = Math.round(lineNet * 100) / 100;
            ln.vatPrcnt = getTaxRateByCode(ln.taxCode || getDefaultTaxCode());

            var colClaveHtml = '';
            if (isSvc) {
                var optAcct = ln.acctCode
                    ? `<option value="${escHtml(ln.acctCode)}" selected>${escHtml(ln.acctDisplay || ln.acctCode)}</option>`
                    : '';
                colClaveHtml = `<select class="form-control form-control-sm sel-acct-line" data-idx="${idx}" style="width:100%;" ${IS_SYNCED ? 'disabled' : ''}>${optAcct}</select>`;
            } else {
                colClaveHtml = `<span class="font-weight-bold small">${escHtml(ln.clave)}</span>`;
            }

            var tags = [];
            if (ln.lineVendor) tags.push(`<span class="badge badge-info">Prov: ${escHtml(ln.lineVendor)}</span>`);
            if (ln.proyecto) tags.push(`<span class="badge badge-secondary">P: ${escHtml(ln.proyecto)}</span>`);
            if (ln.ocrCode) tags.push(`<span class="badge badge-dark">AF: ${escHtml(ln.ocrCode)}</span>`);
            if (ln.ocrCode2) tags.push(`<span class="badge badge-light border">D2: ${escHtml(ln.ocrCode2)}</span>`);
            if (ln.ocrCode3) tags.push(`<span class="badge badge-light border">D3: ${escHtml(ln.ocrCode3)}</span>`);
            if (ln.textoLibre) tags.push(`<span class="badge badge-warning" title="${escHtml(ln.textoLibre)}"><i class="fas fa-comment-dots"></i> Detalle</span>`);

            var extrasCell = `
                <div class="d-flex flex-column align-items-start">
                    ${!IS_SYNCED ? `<button type="button" class="btn btn-outline-secondary btn-xs btnEditExtras mb-1" data-idx="${idx}"><i class="fas fa-sliders-h mr-1"></i>Detalles/Dim</button>` : ''}
                    <div class="dim-tags">${tags.length ? tags.join(' ') : '<span class="text-muted">-</span>'}</div>
                </div>
            `;

            var rowHtml = `
                <tr data-idx="${idx}">
                    <td class="text-center font-weight-bold small">${idx + 1}</td>
                    <td>${colClaveHtml}</td>
                    <td>
                        <input type="text" class="form-control form-control-sm inp-desc" data-idx="${idx}"
                               maxlength="100" value="${escHtml(ln.descripcion || '')}"
                               placeholder="${isSvc ? 'Descripción del servicio...' : 'Descripción'}" ${IS_SYNCED ? 'readonly' : ''}>
                    </td>
                    <td class="text-center">
                        <span class="badge badge-light border lbl-line-whs">${escHtml(ln.whsCode || '-')}</span>
                    </td>
                    <td class="text-center small">${escHtml(isSvc ? 'SERVICIO' : (ln.unidad || 'PIEZA'))}</td>
                    <td>
                        <input type="number" class="form-control form-control-sm text-right inp-qty" data-idx="${idx}"
                               step="0.01" min="0.0001" value="${qty}" ${(IS_SYNCED || isSvc) ? 'readonly' : ''}>
                    </td>
                    <td>
                        <input type="number" class="form-control form-control-sm text-right inp-price" data-idx="${idx}"
                               step="0.01" min="0" value="${price}" ${IS_SYNCED ? 'readonly' : ''}>
                    </td>
                    <td>
                        <input type="number" class="form-control form-control-sm text-right inp-disc" data-idx="${idx}"
                               step="0.01" min="0" max="100" value="${disc}" ${IS_SYNCED ? 'readonly' : ''}>
                    </td>
                    <td>
                        <select class="form-control form-control-sm sel-tax" data-idx="${idx}" style="width:100%;" ${IS_SYNCED ? 'disabled' : ''}>
                            ${buildTaxOptionsHtml(ln.taxCode || getDefaultTaxCode())}
                        </select>
                    </td>
                    <td class="text-right font-weight-bold lbl-line-total">${fmtMoney(ln.total)}</td>
                    <td>${extrasCell}</td>
                    ${!IS_SYNCED ? `<td class="text-center"><button type="button" class="btn btn-danger btn-xs btnRemoveLine" data-idx="${idx}" title="Quitar"><i class="fas fa-times"></i></button></td>` : ''}
                </tr>
            `;
            $tb.append(rowHtml);
        });

        // Inicializar Select2 en selectores de Impuesto de cada partida
        $('.sel-tax').select2({
            width: '100%'
        });

        // Inicializar Select2 AJAX de Cuentas de Mayor (OACT) para filas de Servicio
        if (isSvc && !IS_SYNCED) {
            $('.sel-acct-line').each(function () {
                var $sel = $(this);
                var idx = parseInt($sel.data('idx'), 10);
                $sel.select2({
                    placeholder: 'Buscar cuenta contable...',
                    width: '100%',
                    ajax: {
                        url: "<?= base_url('admin/purchaseRequestsSAP/getAccountsSAPAjax') ?>",
                        type: 'POST',
                        dataType: 'json',
                        delay: 280,
                        data: function (params) {
                            return csrfData({
                                idEmpresa: $('#idEmpresa').val(),
                                searchTerm: params.term || ''
                            });
                        },
                        processResults: function (data) {
                            updateCsrf(data);
                            return {results: data.results || []};
                        }
                    }
                }).on('select2:select', function (e) {
                    var d = e.params.data || {};
                    if (linesData[idx]) {
                        linesData[idx].acctCode = d.id || '';
                        linesData[idx].acctDisplay = d.text || d.id || '';
                    }
                });
            });
        }

        recalcTotals();
    }

    function recalcTotals() {
        var neto = 0;
        var imp = 0;
        var isSvc = ($('#docType').val() === 'S');

        linesData.forEach(function (ln, idx) {
            var qty = isSvc ? 1 : parseFloat(ln.cantidad || 0);
            var price = parseFloat(ln.precio || 0);
            var disc = parseFloat(ln.descuento || 0);
            var lineNet = qty * price * (1 - (disc / 100));
            var rate = getTaxRateByCode(ln.taxCode || getDefaultTaxCode());
            var lineVat = lineNet * (rate / 100);

            ln.total = Math.round(lineNet * 100) / 100;
            ln.vatPrcnt = rate;

            neto += lineNet;
            imp += lineVat;

            $(`#tbodyLinesReq tr[data-idx="${idx}"] .lbl-line-total`).text(fmtMoney(ln.total));
        });

        var total = neto + imp;
        $('#neto').val(neto.toFixed(2));
        $('#impuesto').val(imp.toFixed(2));
        $('#total').val(total.toFixed(2));
        $('#lblNeto').text(fmtMoney(neto));
        $('#lblImpuesto').text(fmtMoney(imp));
        $('#lblTotal').text(fmtMoney(total));
    }

    // Eventos en línea de tabla
    $(document).on('input', '.inp-desc', function () {
        var idx = parseInt($(this).data('idx'), 10);
        if (linesData[idx]) linesData[idx].descripcion = $(this).val();
    });

    $(document).on('input', '.inp-qty, .inp-price, .inp-disc', function () {
        var idx = parseInt($(this).data('idx'), 10);
        if (!linesData[idx]) return;
        var $tr = $(this).closest('tr');
        linesData[idx].cantidad  = parseFloat($tr.find('.inp-qty').val() || 0);
        linesData[idx].precio    = parseFloat($tr.find('.inp-price').val() || 0);
        linesData[idx].descuento = parseFloat($tr.find('.inp-disc').val() || 0);
        recalcTotals();
    });

    $(document).on('change', '.sel-tax', function () {
        var idx = parseInt($(this).data('idx'), 10);
        if (!linesData[idx]) return;
        linesData[idx].taxCode = $(this).val();
        recalcTotals();
    });

    $(document).on('click', '.btnRemoveLine', function () {
        var idx = parseInt($(this).data('idx'), 10);
        linesData.splice(idx, 1);
        renderLinesTable();
    });

    $(document).on('click', '.btnEditExtras', function () {
        var idx = parseInt($(this).data('idx'), 10);
        var ln = linesData[idx];
        if (!ln) return;

        $('#extraRowIndex').val(idx);
        $('#lblExtraLineIdx').text(idx + 1);
        $('#extraFechaNecesaria').val(ln.fechaNecesaria || $('#fechaNecesaria').val() || '');
        $('#extraProyecto').val(ln.proyecto || '').trigger('change.select2');
        $('#extraOcrCode').val(ln.ocrCode || '').trigger('change.select2');
        $('#extraOcrCode2').val(ln.ocrCode2 || '').trigger('change.select2');
        $('#extraOcrCode3').val(ln.ocrCode3 || '').trigger('change.select2');
        $('#extraTextoLibre').val(ln.textoLibre || '');

        var $vend = $('#extraLineVendor').empty();
        if (ln.lineVendor) {
            $vend.append(new Option(ln.lineVendorName || ln.lineVendor, ln.lineVendor, true, true));
        }
        $vend.trigger('change.select2');

        $('#modalLineExtras').modal('show');
    });

    // =========================================================================
    // GUARDAR BORRADOR Y ENVIAR A SAP SERVICE LAYER
    // =========================================================================

    function saveRequest(andSendToSAP) {
        if (!hasEmployeeLink) {
            Swal.fire('Sin enlace de Empleado SAP', employeeLinkError, 'error');
            return;
        }

        var whs = $('#whsCode').val();
        var reqCode = $('#requesterCode').val();
        var owner = $('#ownerCodeSAP').val();
        var autorizador = $('#autorizadorUserId').val();
        var docType = $('#docType').val();

        if (!$('#idSucursal').val()) {
            Swal.fire('Campo obligatorio', 'Seleccione la Sucursal del documento.', 'warning');
            return;
        }
        if (!whs) {
            Swal.fire('Campo obligatorio', 'Seleccione el Almacén del documento.', 'warning');
            return;
        }
        if (!reqCode) {
            Swal.fire('Sin enlace de Empleado SAP', 'No hay un Empleado SAP enlazado para este usuario.', 'error');
            return;
        }
        if (!owner) {
            Swal.fire('Campo obligatorio', 'Seleccione el Encargado / Empleado de compra (Rol Compras).', 'warning');
            return;
        }
        if (!autorizador) {
            Swal.fire('Campo obligatorio', 'Seleccione el Autorizador permitido para este almacén.', 'warning');
            return;
        }
        if (!linesData.length) {
            Swal.fire('Sin partidas', 'Agrega al menos una partida antes de guardar.', 'warning');
            return;
        }

        for (var i = 0; i < linesData.length; i++) {
            var ln = linesData[i];
            if (docType === 'S') {
                if (!ln.acctCode) {
                    Swal.fire('Cuenta requerida', `Selecciona la Cuenta de Mayor en la partida de servicio #${i + 1}.`, 'warning');
                    return;
                }
                if (!String(ln.descripcion || '').trim()) {
                    Swal.fire('Descripción requerida', `Captura la descripción en la partida de servicio #${i + 1}.`, 'warning');
                    return;
                }
            } else {
                if (!ln.clave || parseFloat(ln.cantidad || 0) <= 0) {
                    Swal.fire('Partida inválida', `Revisa clave y cantidad en la partida #${i + 1}.`, 'warning');
                    return;
                }
            }
        }

        recalcTotals();

        var $serOpt = $('#seriesSAP option:selected');
        var payload = csrfData({
            idRequest: $('#idRequest').val(),
            UUID: $('#UUID').val(),
            idEmpresa: $('#idEmpresa').val(),
            idSucursal: $('#idSucursal').val(),
            bplIdSAP: $('#bplIdSAP').val(),
            seriesSAP: $('#seriesSAP').val(),
            seriesName: $serOpt.data('sname') || '',
            docType: docType,
            reqType: 171,
            requesterCode: reqCode,
            requesterName: $('#requesterName').val(),
            departmentCode: $('#departmentCode').val(),
            departmentName: $('#departmentCode').val() ? $('#departmentCode option:selected').text() : '',
            notifyEmail: $('#notifyEmail').is(':checked') ? 1 : 0,
            requesterEmail: $('#requesterEmail').val(),
            whsCode: whs,
            prioridad: $('#prioridad').val(),
            docEntryLLS: $('#docEntryLLS').val(),
            ownerCodeSAP: owner,
            ownerNameSAP: $('#ownerCodeSAP option:selected').text(),
            autorizadorUserId: autorizador,
            nombreAutorizador: $('#nombreAutorizador').val(),
            moneda: $('#moneda').val(),
            tipoCambio: $('#tipoCambio').val(),
            fecha: $('#fecha').val(),
            fechaValidoHasta: $('#fechaValidoHasta').val(),
            fechaDocumento: $('#fechaDocumento').val(),
            fechaNecesaria: $('#fechaNecesaria').val(),
            proyecto: $('#proyecto').val(),
            porcIva: $('#porcIva').val(),
            neto: $('#neto').val(),
            impuesto: $('#impuesto').val(),
            total: $('#total').val(),
            observaciones: $('#observaciones').val(),
            listaProductos: JSON.stringify(linesData)
        });

        Swal.fire({
            title: andSendToSAP ? 'Guardando y enviando a SAP...' : 'Guardando borrador...',
            allowOutsideClick: false,
            didOpen: () => Swal.showLoading()
        });

        $.post("<?= base_url('admin/purchaseRequestsSAP/save') ?>", payload, function (res) {
            updateCsrf(res);
            if (res.error) {
                Swal.fire('Error al guardar', res.message, 'error');
                return;
            }

            $('#idRequest').val(res.idRequest);
            if (res.uuid) $('#UUID').val(res.uuid);

            if (!andSendToSAP) {
                Swal.fire('¡Guardada!', res.message, 'success').then(function () {
                    window.location.href = "<?= base_url('admin/purchaseRequestsSAP/edit') ?>/" + res.uuid;
                });
                return;
            }

            // Paso 2: Enviar a SAP Service Layer (POST /PurchaseRequests)
            $.post("<?= base_url('admin/purchaseRequestsSAP/sendToSAP') ?>", csrfData({
                idRequest: res.idRequest
            }), function (sapRes) {
                updateCsrf(sapRes);
                if (!sapRes.error) {
                    Swal.fire('¡Enviada a SAP!', sapRes.message, 'success').then(function () {
                        window.location.href = "<?= base_url('admin/purchaseRequestsSAP') ?>";
                    });
                } else {
                    Swal.fire({
                        title: 'Borrador guardado, pero SAP rechazó el envío',
                        text: sapRes.message,
                        icon: 'error'
                    }).then(function () {
                        window.location.href = "<?= base_url('admin/purchaseRequestsSAP/edit') ?>/" + res.uuid;
                    });
                }
            }, 'json').fail(function (xhr) {
                Swal.fire('Error SAP', xhr.responseText || 'Error de comunicación con el Service Layer.', 'error');
            });
        }, 'json').fail(function (xhr) {
            Swal.fire('Error', xhr.responseText || 'Error de comunicación con el servidor.', 'error');
        });
    }
</script>
<?= $this->endSection() ?>
