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
        color: #ffffff !important;
    }
    .btn-corp-red {
        background-color: var(--corp-red) !important;
        border-color: var(--corp-red-dark) !important;
        color: #ffffff !important;
    }
    .btn-corp-red:hover {
        background-color: var(--corp-red-dark) !important;
        color: #ffffff !important;
    }
    .card-corp-red.card-outline {
        border-top: 3px solid var(--corp-red) !important;
    }
    .select2-container--default .select2-results__option--highlighted[aria-selected] {
        background-color: var(--corp-red) !important;
    }

    #tableLineasOrden th {
        font-size: 11px;
        white-space: nowrap;
        vertical-align: middle;
    }
    #tableLineasOrden td {
        padding: 4px !important;
        vertical-align: middle;
    }
    #tableLineasOrden .form-control-sm {
        font-size: 12px;
        padding: 2px 5px;
        height: 28px;
    }
    .sap-section-label {
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.4px;
        color: var(--corp-red);
        border-bottom: 1px solid #e9ecef;
        padding-bottom: 3px;
        margin-bottom: 8px;
    }
</style>

<?php
$isReadOnly           = ((int) ($sapSynced ?? 0) === 1);
$orderStatus          = strtoupper((string) ($status ?? 'BOR'));
$canAuthorizeDiscount = !empty($canAuthorizeDiscount);
?>
<input type="hidden" class="txt_csrfname" name="<?= csrf_token() ?>" value="<?= csrf_hash() ?>">

<div class="row">
    <div class="col-12">
        <div class="card card-corp-red card-outline shadow-sm">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-center py-2">
                <div>
                    <h3 class="card-title font-weight-bold mb-0" style="color: var(--corp-red);">
                        <i class="fas fa-file-invoice mr-1"></i> <?= esc($title) ?>
                    </h3>
                    <?php if ($isReadOnly) : ?>
                        <?php if ($orderStatus === 'CAN') : ?>
                            <span class="badge badge-danger ml-2"><i class="fas fa-ban"></i> Cancelada en SAP #<?= esc($sapDocNum) ?></span>
                        <?php else : ?>
                            <span class="badge badge-success ml-2"><i class="fas fa-check-circle"></i> Sincronizada SAP #<?= esc($sapDocNum) ?></span>
                        <?php endif; ?>
                    <?php elseif ($orderStatus === 'AUT') : ?>
                        <span class="badge badge-danger ml-2"><i class="fas fa-user-shield"></i> Pendiente de Autorización (AUT)</span>
                    <?php elseif ($orderStatus === 'APR') : ?>
                        <span class="badge badge-info ml-2"><i class="fas fa-check-double"></i> Descuento Autorizado (APR)</span>
                    <?php elseif ($orderStatus === 'REJ') : ?>
                        <span class="badge badge-dark ml-2"><i class="fas fa-times-circle"></i> Descuento Rechazado (REJ)</span>
                    <?php else : ?>
                        <span class="badge badge-warning ml-2"><i class="fas fa-edit"></i> Borrador Local</span>
                    <?php endif; ?>
                </div>
                <div class="card-tools ml-auto">
                    <?php if (!$isReadOnly) : ?>
                        <button type="button" id="btnOpenCopyFromQuote" class="btn btn-info btn-xs mr-1">
                            <i class="fas fa-file-import mr-1"></i> Copiar de Oferta (OQUT)
                        </button>
                    <?php elseif ((int) ($idOrder ?? 0) > 0) : ?>
                        <a href="<?= base_url('admin/salesOrdersSAP/printOrder/' . (int) $idOrder) ?>" target="_blank" class="btn btn-danger btn-xs mr-1">
                            <i class="fas fa-file-pdf mr-1"></i> Imprimir PDF
                        </a>
                    <?php endif; ?>
                    <a href="<?= base_url('admin/salesOrdersSAP') ?>" class="btn btn-secondary btn-xs">
                        <i class="fas fa-arrow-left mr-1"></i> Volver al Listado
                    </a>
                </div>
            </div>

            <form id="formSalesOrderSAP">
                <div class="card-body p-3">
                    <input type="hidden" id="idOrder" name="idOrder" value="<?= esc($idOrder) ?>">
                    <input type="hidden" id="UUID" name="UUID" value="<?= esc($uuid) ?>">
                    <input type="hidden" id="bplIdSAP" name="bplIdSAP" value="<?= esc($bplIdSAP) ?>">
                    <input type="hidden" id="seriesName" name="seriesName" value="<?= esc($seriesName) ?>">
                    <input type="hidden" id="namePriceList" name="namePriceList" value="<?= esc($namePriceList) ?>">
                    <input type="hidden" id="groupNumName" name="groupNumName" value="<?= esc($groupNumName) ?>">
                    <input type="hidden" id="baseType" name="baseType" value="<?= esc($baseType) ?>">
                    <input type="hidden" id="baseEntry" name="baseEntry" value="<?= esc($baseEntry) ?>">
                    <input type="hidden" id="baseDocNum" name="baseDocNum" value="<?= esc($baseDocNum) ?>">
                    <input type="hidden" id="listaProductos" name="listaProductos" value='<?= esc(json_encode($productos, JSON_UNESCAPED_UNICODE)) ?>'>

                    <!-- Banner visible cuando la Orden proviene de una Oferta (Copiar de) -->
                    <div id="bannerBaseQuote" class="alert alert-info py-1 px-2 mb-3 justify-content-between align-items-center <?= empty($baseDocNum) ? 'd-none' : 'd-flex' ?>">
                        <div>
                            <i class="fas fa-link mr-1"></i>
                            <strong>Documento Base:</strong> Oferta de Venta SAP <strong>#<span id="lblBaseDocNum"><?= esc($baseDocNum) ?></span></strong>
                            (DocEntry: <span id="lblBaseEntry"><?= esc($baseEntry) ?></span>) — Al enviar a SAP se validará que siga abierta y sin ligas previas.
                        </div>
                        <?php if (!$isReadOnly) : ?>
                            <button type="button" id="btnClearBaseQuote" class="btn btn-outline-dark btn-xs">
                                <i class="fas fa-unlink"></i> Desvincular Oferta
                            </button>
                        <?php endif; ?>
                    </div>

                    <!-- Banner de estatus de autorización guardado -->
                    <?php if (!$isReadOnly && $orderStatus === 'AUT') : ?>
                        <div class="alert alert-warning py-2 px-3 mb-2 d-flex flex-wrap justify-content-between align-items-center">
                            <div class="small">
                                <i class="fas fa-user-shield mr-1"></i>
                                <strong>Pendiente de Autorización de Descuento:</strong>
                                <?= esc($auth_notes ?? 'El descuento supera el límite U_DesMax del almacén.') ?>
                            </div>
                            <?php if ($canAuthorizeDiscount && (int) ($idOrder ?? 0) > 0) : ?>
                                <div class="mt-2 mt-md-0">
                                    <button type="button" id="btnAutorizarOrdenForm" class="btn btn-success btn-xs mr-1">
                                        <i class="fas fa-check mr-1"></i> Autorizar Descuento
                                    </button>
                                    <button type="button" id="btnRechazarOrdenForm" class="btn btn-danger btn-xs">
                                        <i class="fas fa-times mr-1"></i> Rechazar
                                    </button>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php elseif (!$isReadOnly && $orderStatus === 'APR') : ?>
                        <div class="alert alert-success py-2 px-3 mb-2 small">
                            <i class="fas fa-check-double mr-1"></i>
                            <strong>Descuento Autorizado</strong>
                            <?php if (!empty($authorized_by_name)) : ?>
                                por <strong><?= esc($authorized_by_name) ?></strong>
                            <?php endif; ?>
                            <?php if (!empty($authorized_at)) : ?>
                                el <?= esc($authorized_at) ?>
                            <?php endif; ?>
                            <?php if (!empty($auth_notes)) : ?>
                                — <?= esc($auth_notes) ?>
                            <?php endif; ?>
                            <br><span class="text-muted">Si un usuario sin permiso modifica el borrador manteniendo o subiendo el descuento sobre el límite, volverá a requerir autorización.</span>
                        </div>
                    <?php elseif (!$isReadOnly && $orderStatus === 'REJ') : ?>
                        <div class="alert alert-danger py-2 px-3 mb-2 small">
                            <i class="fas fa-ban mr-1"></i>
                            <strong>Solicitud de Descuento Rechazada:</strong>
                            <?= esc($auth_notes ?? 'Ajusta el descuento dentro del límite permitido para continuar.') ?>
                        </div>
                    <?php endif; ?>

                    <!-- Alerta dinámica en vivo cuando el descuento capturado rebasa OWHS.U_DesMax -->
                    <div id="alertDescuentoMax" class="alert alert-warning py-2 px-3 mb-2 small d-none"></div>

                    <!-- =========================================================
                         CABECERA ESTILO SAP (IZQUIERDA: CLIENTE/PAGO | DERECHA: FECHAS/FISCAL)
                         ========================================================= -->
                    <div class="row">
                        <!-- Columna Izquierda -->
                        <div class="col-lg-7">
                            <div class="sap-section-label"><i class="fas fa-store mr-1"></i> Datos Generales y Cliente</div>

                            <div class="form-row">
                                <div class="form-group col-md-4 col-sm-6">
                                    <label class="mb-0 small font-weight-bold">Empresa</label>
                                    <select class="form-control form-control-sm select2" id="idEmpresa" name="idEmpresa" style="width:100%;" <?= $isReadOnly ? 'disabled' : '' ?>>
                                        <?php foreach ($empresas as $emp) : ?>
                                            <option value="<?= $emp['id'] ?>" <?= (int) $emp['id'] === (int) $idEmpresa ? 'selected' : '' ?>>
                                                <?= $emp['id'] ?> - <?= esc($emp['nombre']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="form-group col-md-5 col-sm-6">
                                    <label class="mb-0 small font-weight-bold">Sucursal (`BPLId`)</label>
                                    <select class="form-control form-control-sm select2" id="idSucursal" name="idSucursal" required style="width:100%;" <?= $isReadOnly ? 'disabled' : '' ?>>
                                        <option value="0">Cargando sucursales...</option>
                                    </select>
                                </div>
                                <div class="form-group col-md-3 col-12">
                                    <label class="mb-0 small font-weight-bold">Tipo Venta</label>
                                    <select class="form-control form-control-sm" id="tipoVenta" name="tipoVenta" <?= $isReadOnly ? 'disabled' : '' ?>>
                                        <?php foreach ($tiposVenta as $tv) : ?>
                                            <option value="<?= $tv['id'] ?>" <?= $tv['id'] === $tipoVenta ? 'selected' : '' ?>>
                                                <?= esc($tv['texto']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="form-group col-md-6">
                                    <label class="mb-0 small font-weight-bold">Cliente SAP (`CardCode`)</label>
                                    <select class="form-control form-control-sm select2" id="cardCode" name="cardCode" required style="width:100%;" <?= $isReadOnly ? 'disabled' : '' ?>>
                                        <?php if (!empty($cardCode)) : ?>
                                            <option value="<?= esc($cardCode) ?>" selected><?= esc($cardCode) ?> - <?= esc($cardName) ?></option>
                                        <?php else : ?>
                                            <option value="">Buscar Cliente SAP por código, nombre o RFC...</option>
                                        <?php endif; ?>
                                    </select>
                                </div>
                                <div class="form-group col-md-6">
                                    <label class="mb-0 small font-weight-bold">Nombre (`CardName` en ORDR)</label>
                                    <input type="text" class="form-control form-control-sm" id="cardName" name="cardName" maxlength="100"
                                           value="<?= esc($cardName) ?>" placeholder="Nombre editable del cliente en la orden..." required <?= $isReadOnly ? 'readonly' : '' ?>>
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="form-group col-md-3 col-sm-6">
                                    <label class="mb-0 small font-weight-bold">Contacto</label>
                                    <select class="form-control form-control-sm select2" id="cntctCode" name="cntctCode" style="width:100%;" <?= $isReadOnly ? 'disabled' : '' ?>>
                                        <option value="">-- Sin contacto --</option>
                                    </select>
                                </div>
                                <div class="form-group col-md-3 col-sm-6">
                                    <label class="mb-0 small">No. Ref. Cliente</label>
                                    <input type="text" class="form-control form-control-sm" id="numAtCard" name="numAtCard" value="<?= esc($numAtCard) ?>" placeholder="OC / Referencia" <?= $isReadOnly ? 'readonly' : '' ?>>
                                </div>
                                <div class="form-group col-md-3 col-sm-6">
                                    <label class="mb-0 small font-weight-bold">Condiciones (`OCTG`)</label>
                                    <select class="form-control form-control-sm select2" id="groupNum" name="groupNum" style="width:100%;" <?= $isReadOnly ? 'disabled' : '' ?>>
                                        <option value="">Cargando...</option>
                                    </select>
                                </div>
                                <div class="form-group col-md-3 col-sm-6">
                                    <label class="mb-0 small font-weight-bold">Forma Pago (`OPYM`)</label>
                                    <select class="form-control form-control-sm select2" id="paymentMethod" name="paymentMethod" style="width:100%;" <?= $isReadOnly ? 'disabled' : '' ?>>
                                        <option value="">Cargando...</option>
                                    </select>
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="form-group col-md-4 col-sm-6">
                                    <label class="mb-0 small font-weight-bold">
                                        Almacén (`U_WhsCode`)
                                        <span id="lblWhsDesMax" class="badge badge-light border ml-1"></span>
                                    </label>
                                    <select class="form-control form-control-sm select2" id="whsCode" name="whsCode" style="width:100%;" <?= $isReadOnly ? 'disabled' : '' ?>>
                                        <option value="">Cargando almacenes...</option>
                                    </select>
                                </div>
                                <div class="form-group col-md-5 col-sm-6">
                                    <label class="mb-0 small font-weight-bold">Lista de Precios (`U_ListName`)</label>
                                    <select class="form-control form-control-sm select2" id="idPriceList" name="idPriceList" required style="width:100%;" <?= $isReadOnly ? 'disabled' : '' ?>>
                                        <option value="0">Cargando listas...</option>
                                    </select>
                                </div>
                                <div class="form-group col-md-3 col-12">
                                    <label class="mb-0 small">Moneda / T.C.</label>
                                    <div class="input-group input-group-sm">
                                        <input type="text" class="form-control form-control-sm text-center font-weight-bold" id="moneda" name="moneda" value="<?= esc($moneda) ?>" style="max-width: 58px;" <?= $isReadOnly ? 'readonly' : '' ?>>
                                        <input type="number" step="any" class="form-control form-control-sm text-right" id="tipoCambio" name="tipoCambio" value="<?= esc($tipoCambio) ?>" <?= $isReadOnly ? 'readonly' : '' ?>>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Columna Derecha -->
                        <div class="col-lg-5">
                            <div class="sap-section-label"><i class="fas fa-calendar-alt mr-1"></i> Serie, Fechas y Datos Fiscales</div>

                            <div class="form-row">
                                <div class="form-group col-md-6 col-6">
                                    <label class="mb-0 small font-weight-bold">Serie SAP (`NNM1` - 17)</label>
                                    <select class="form-control form-control-sm" id="seriesSAP" name="seriesSAP" <?= $isReadOnly ? 'disabled' : '' ?>>
                                        <option value="">Cargando series...</option>
                                    </select>
                                </div>
                                <div class="form-group col-md-3 col-3">
                                    <label class="mb-0 small">Folio Web</label>
                                    <input type="text" class="form-control form-control-sm text-center font-weight-bold" id="codigo" name="codigo" value="<?= esc($codigo) ?>" readonly style="color: var(--corp-red);">
                                </div>
                                <div class="form-group col-md-3 col-3">
                                    <label class="mb-0 small">DocNum SAP</label>
                                    <input type="text" class="form-control form-control-sm text-center font-weight-bold bg-light" value="<?= $sapDocNum ? esc($sapDocNum) : '-' ?>" readonly>
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="form-group col-md-4 col-4">
                                    <label class="mb-0 small">Contabilización</label>
                                    <input type="date" class="form-control form-control-sm" id="fecha" name="fecha" value="<?= esc($fecha) ?>" required <?= $isReadOnly ? 'readonly' : '' ?>>
                                </div>
                                <div class="form-group col-md-4 col-4">
                                    <label class="mb-0 small">Entrega</label>
                                    <input type="date" class="form-control form-control-sm" id="fechaEntrega" name="fechaEntrega" value="<?= esc($fechaEntrega) ?>" required <?= $isReadOnly ? 'readonly' : '' ?>>
                                </div>
                                <div class="form-group col-md-4 col-4">
                                    <label class="mb-0 small">Documento</label>
                                    <input type="date" class="form-control form-control-sm" id="fechaDocumento" name="fechaDocumento" value="<?= esc($fechaDocumento) ?>" required <?= $isReadOnly ? 'readonly' : '' ?>>
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="form-group col-md-7">
                                    <label class="mb-0 small font-weight-bold">Régimen Fiscal (`U_RegimenFiscal`)</label>
                                    <select class="form-control form-control-sm select2" id="regimenFiscal" name="regimenFiscal" style="width:100%;" <?= $isReadOnly ? 'disabled' : '' ?>>
                                        <?php foreach ($regimenesFiscales as $rf) : ?>
                                            <option value="<?= $rf['id'] ?>" <?= $rf['id'] === $regimenFiscal ? 'selected' : '' ?>>
                                                <?= esc($rf['texto']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="form-group col-md-5">
                                    <label class="mb-0 small">RFC</label>
                                    <input type="text" class="form-control form-control-sm font-weight-bold" id="rfc" name="rfc" value="<?= esc($rfc) ?>" readonly>
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="form-group col-md-6">
                                    <label class="mb-0 small font-weight-bold">Proyecto Cabecera (`OPRJ`)</label>
                                    <select class="form-control form-control-sm select2" id="proyecto" name="proyecto" style="width:100%;" <?= $isReadOnly ? 'disabled' : '' ?>>
                                        <option value="">-- Sin proyecto --</option>
                                    </select>
                                </div>
                                <div class="form-group col-md-6">
                                    <label class="mb-0 small font-weight-bold">Vendedor Web</label>
                                    <input type="text" class="form-control form-control-sm" value="<?= esc($nombreVendedor) ?>" readonly>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- =========================================================
                         PESTAÑAS: CONTENIDO (PARTIDAS) | TIMBRADO Y UDFs CFDI
                         ========================================================= -->
                    <ul class="nav nav-tabs mt-2" id="tabsOrderSAP" role="tablist">
                        <li class="nav-item">
                            <a class="nav-link active font-weight-bold" data-toggle="tab" href="#tabContenido" role="tab">
                                <i class="fas fa-list mr-1"></i> Contenido / Partidas (<span id="lblCountLineas">0</span>)
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link font-weight-bold" data-toggle="tab" href="#tabTimbrado" role="tab">
                                <i class="fas fa-stamp mr-1"></i> Datos de Timbrado / CFDI 4.0
                            </a>
                        </li>
                    </ul>

                    <div class="tab-content border border-top-0 p-2 mb-3 bg-white">
                        <!-- TAB 1: PARTIDAS -->
                        <div class="tab-pane fade show active" id="tabContenido" role="tabpanel">
                            <div class="d-flex flex-wrap justify-content-between align-items-center mb-2">
                                <small class="text-muted">
                                    Dimensiones activas: <strong>Dim 1</strong> = Equipo AF | <strong>Dim 2</strong> = Departamento | <strong>Dim 3</strong> = SubSucursal
                                </small>
                                <?php if (!$isReadOnly) : ?>
                                    <div>
                                        <button type="button" id="btnAplicarAlmacenLineas" class="btn btn-outline-secondary btn-xs mr-1" title="Aplicar almacén de cabecera a todas las partidas">
                                            <i class="fas fa-warehouse mr-1"></i> Aplicar Almacén a Líneas
                                        </button>
                                        <button type="button" id="btnOpenCatalogoSAP" class="btn btn-corp-red btn-sm">
                                            <i class="fas fa-plus-circle mr-1"></i> Agregar Artículos SAP
                                        </button>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <div class="table-responsive">
                                <table id="tableLineasOrden" class="table table-bordered table-sm table-hover mb-0">
                                    <thead class="bg-corp-red text-center">
                                        <tr>
                                            <th style="width: 34px;">#</th>
                                            <th style="min-width: 110px;">Artículo</th>
                                            <th style="min-width: 190px;">Descripción</th>
                                            <th style="min-width: 90px;">Almacén</th>
                                            <th style="width: 60px;">UoM</th>
                                            <th style="min-width: 82px;">Cantidad</th>
                                            <th style="min-width: 92px;">Precio Unit.</th>
                                            <th style="min-width: 70px;">% Desc</th>
                                            <th style="min-width: 105px;">Impuesto</th>
                                            <th style="min-width: 115px;">Proyecto</th>
                                            <th style="min-width: 115px;">Equipo AF</th>
                                            <th style="min-width: 115px;">Departamento</th>
                                            <th style="min-width: 115px;">SubSucursal</th>
                                            <th style="min-width: 100px;">Importe Total</th>
                                        </tr>
                                    </thead>
                                    <tbody id="tbodyLineasOrden"></tbody>
                                </table>
                            </div>
                        </div>

                        <!-- TAB 2: DATOS DE TIMBRADO / CFDI -->
                        <div class="tab-pane fade" id="tabTimbrado" role="tabpanel">
                            <p class="small text-muted mb-2">
                                Estos campos se precargan desde el Socio de Negocios (`OCRD`), se guardan en los UDFs de la Orden de Venta (`ORDR`) y se heredarán automáticamente al copiar a Factura de Deudores (`OINV`) para timbrado.
                            </p>

                            <div class="form-row">
                                <div class="form-group col-md-2 col-6">
                                    <label class="mb-0 small font-weight-bold">Timbrar (`U_Timbrar`)</label>
                                    <select class="form-control form-control-sm" id="timbrar" name="timbrar" <?= $isReadOnly ? 'disabled' : '' ?>>
                                        <option value="Y" <?= $timbrar === 'Y' ? 'selected' : '' ?>>SI</option>
                                        <option value="N" <?= $timbrar === 'N' ? 'selected' : '' ?>>NO</option>
                                    </select>
                                </div>
                                <div class="form-group col-md-4 col-6">
                                    <label class="mb-0 small font-weight-bold">Uso CFDI (`U_UsoCFDI`)</label>
                                    <select class="form-control form-control-sm select2" id="usoCFDI" name="usoCFDI" style="width:100%;" <?= $isReadOnly ? 'disabled' : '' ?>>
                                        <?php foreach ($usosCFDI as $uc) : ?>
                                            <option value="<?= $uc['id'] ?>" <?= $uc['id'] === $usoCFDI ? 'selected' : '' ?>>
                                                <?= esc($uc['texto']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="form-group col-md-3 col-6">
                                    <label class="mb-0 small font-weight-bold">Método Pago (`U_MetodoPago`)</label>
                                    <select class="form-control form-control-sm" id="metodoPago" name="metodoPago" <?= $isReadOnly ? 'disabled' : '' ?>>
                                        <?php foreach ($metodosPago as $mp) : ?>
                                            <option value="<?= $mp['id'] ?>" <?= $mp['id'] === $metodoPago ? 'selected' : '' ?>>
                                                <?= esc($mp['texto']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="form-group col-md-1 col-3">
                                    <label class="mb-0 small">Versión</label>
                                    <input type="text" class="form-control form-control-sm text-center" id="cfdiVersion" name="cfdiVersion" value="<?= esc($cfdiVersion) ?>" readonly>
                                </div>
                                <div class="form-group col-md-2 col-3">
                                    <label class="mb-0 small">Reembolso</label>
                                    <select class="form-control form-control-sm" id="reembolso" name="reembolso" <?= $isReadOnly ? 'disabled' : '' ?>>
                                        <option value="N" <?= $reembolso !== 'Y' ? 'selected' : '' ?>>N - No</option>
                                        <option value="Y" <?= $reembolso === 'Y' ? 'selected' : '' ?>>Y - Sí</option>
                                    </select>
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="form-group col-md-4">
                                    <label class="mb-0 small">CFDI Tipo Relación (`U_CFDI_TipoRel`)</label>
                                    <select class="form-control form-control-sm select2" id="cfdiTipoRel" name="cfdiTipoRel" style="width:100%;" <?= $isReadOnly ? 'disabled' : '' ?>>
                                        <?php foreach ($tiposRelacionCFDI as $tr) : ?>
                                            <option value="<?= $tr['id'] ?>" <?= $tr['id'] === $cfdiTipoRel ? 'selected' : '' ?>>
                                                <?= esc($tr['texto']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="form-group col-md-8">
                                    <label class="mb-0 small">CFDI UUID Relacionado (`U_CFDI_RelUUID`)</label>
                                    <input type="text" class="form-control form-control-sm" id="cfdiRelUUID" name="cfdiRelUUID" value="<?= esc($cfdiRelUUID) ?>" placeholder="UUID(s) relacionados separados por coma si aplica" <?= $isReadOnly ? 'readonly' : '' ?>>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- =========================================================
                         PIE DE DOCUMENTO: EMPLEADO/PROPIETARIO/COMENTARIOS + TOTALES
                         ========================================================= -->
                    <div class="row">
                        <div class="col-lg-7">
                            <div class="form-row">
                                <div class="form-group col-md-6">
                                    <label class="mb-0 small font-weight-bold">Empleado de Ventas (`OSLP`)</label>
                                    <select class="form-control form-control-sm select2" id="slpCodeSAP" name="slpCodeSAP" style="width:100%;" <?= $isReadOnly ? 'disabled' : '' ?>>
                                        <option value="">Cargando vendedores...</option>
                                    </select>
                                </div>
                                <div class="form-group col-md-6">
                                    <label class="mb-0 small font-weight-bold">Propietario (`OHEM`)</label>
                                    <select class="form-control form-control-sm select2" id="ownerCodeSAP" name="ownerCodeSAP" style="width:100%;" <?= $isReadOnly ? 'disabled' : '' ?>>
                                        <option value="">Cargando propietarios...</option>
                                    </select>
                                </div>
                            </div>
                            <div class="form-group mb-0">
                                <label class="mb-0 small">Comentarios (`Comments`)</label>
                                <textarea class="form-control form-control-sm" id="observaciones" name="observaciones" rows="3" placeholder="Comentarios de la Orden de Venta..." <?= $isReadOnly ? 'readonly' : '' ?>><?= esc($observaciones) ?></textarea>
                            </div>
                        </div>

                        <div class="col-lg-5 mt-3 mt-lg-0">
                            <div class="input-group input-group-sm mb-2">
                                <div class="input-group-prepend">
                                    <span class="input-group-text font-weight-bold" style="width: 155px;">Total antes desc. $:</span>
                                </div>
                                <input type="text" class="form-control text-right font-weight-bold" id="lblAntesDescuento" value="<?= esc($neto) ?>" readonly>
                            </div>

                            <div class="input-group input-group-sm mb-2">
                                <div class="input-group-prepend">
                                    <span class="input-group-text font-weight-bold" style="width: 155px;">Descuento % / $:</span>
                                </div>
                                <input type="number" step="any" min="0" max="100" class="form-control text-right" id="descuentoPrcnt" name="descuentoPrcnt" value="<?= esc($descuentoPrcnt) ?>" style="max-width: 85px;" <?= $isReadOnly ? 'readonly' : '' ?>>
                                <input type="text" class="form-control text-right" id="descuentoSum" name="descuentoSum" value="<?= esc($descuentoSum) ?>" readonly>
                            </div>

                            <div class="input-group input-group-sm mb-2">
                                <div class="input-group-prepend">
                                    <span class="input-group-text font-weight-bold" style="width: 155px;">Subtotal Neto $:</span>
                                </div>
                                <input type="text" class="form-control text-right font-weight-bold" id="neto" name="neto" value="<?= esc($neto) ?>" readonly>
                            </div>

                            <div class="input-group input-group-sm mb-2">
                                <div class="input-group-prepend">
                                    <span class="input-group-text font-weight-bold" style="width: 155px;">IVA Base % / $:</span>
                                </div>
                                <input type="number" step="any" min="0" class="form-control text-right" id="porcIva" name="porcIva" value="<?= esc($porcIva) ?>" style="max-width: 85px;" <?= $isReadOnly ? 'readonly' : '' ?>>
                                <input type="text" class="form-control text-right font-weight-bold" id="impuesto" name="impuesto" value="<?= esc($impuesto) ?>" readonly>
                            </div>

                            <div class="input-group input-group-sm">
                                <div class="input-group-prepend">
                                    <span class="input-group-text bg-corp-red font-weight-bold" style="width: 155px;">Total Documento $:</span>
                                </div>
                                <input type="text" class="form-control text-right font-weight-bold" id="total" name="total" value="<?= esc($total) ?>" readonly style="color: var(--corp-red); font-size: 15px;">
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card-footer d-flex flex-wrap justify-content-between align-items-center">
                    <div class="mb-2 mb-sm-0">
                        <?php if (!$isReadOnly) : ?>
                            <button type="button" id="btnOpenCopyFromQuoteFooter" class="btn btn-info btn-sm">
                                <i class="fas fa-file-import mr-1"></i> Copiar de Oferta
                            </button>
                        <?php endif; ?>
                    </div>
                    <div>
                        <?php if (!$isReadOnly) : ?>
                            <button type="submit" class="btn btn-corp-red btn-sm mr-1" id="btnGuardarOrder">
                                <i class="fas fa-save mr-1"></i> Guardar Borrador
                            </button>
                            <button type="button" class="btn btn-success btn-sm" id="btnGuardarYEnviarSAP">
                                <i class="fas fa-cloud-upload-alt mr-1"></i> Guardar y Enviar a SAP
                            </button>
                        <?php else : ?>
                            <?php if ($orderStatus === 'CAN') : ?>
                                <span class="badge badge-danger p-2 mr-2">
                                    <i class="fas fa-ban mr-1"></i> Orden cancelada en SAP (DocNum: <?= esc($sapDocNum) ?>)
                                </span>
                            <?php else : ?>
                                <span class="badge badge-success p-2 mr-2">
                                    <i class="fas fa-lock mr-1"></i> Orden registrada en SAP (DocNum: <?= esc($sapDocNum) ?>)
                                </span>
                            <?php endif; ?>
                            <?php if ((int) ($idOrder ?? 0) > 0) : ?>
                                <a href="<?= base_url('admin/salesOrdersSAP/printOrder/' . (int) $idOrder) ?>" target="_blank" class="btn btn-danger btn-sm mr-1">
                                    <i class="fas fa-file-pdf mr-1"></i> Imprimir PDF
                                </a>
                            <?php endif; ?>
                            <a href="<?= base_url('admin/salesOrdersSAP') ?>" class="btn btn-navy bg-navy btn-sm">
                                <i class="fas fa-tasks mr-1"></i> Ir a Vales / Copiar A / Mapa
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- =========================================================================
     MODAL A: CATÁLOGO DE ARTÍCULOS SAP (CON STOCK Y BANDERA DE VALE)
     ========================================================================= -->
<div class="modal fade" id="modalCatalogoProductosSAP" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-xl" role="document">
        <div class="modal-content">
            <div class="modal-header bg-corp-red text-white py-2">
                <h5 class="modal-title">
                    <i class="fas fa-boxes mr-1"></i> Catálogo de Artículos SAP (Lista: <span id="lblCatalogoLista"></span>)
                </h5>
                <button type="button" class="close text-white" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <div class="modal-body p-2">
                <div class="table-responsive">
                    <table id="tableProductsSAP" class="table table-bordered table-striped table-hover table-sm w-100">
                        <thead class="bg-navy text-white text-center">
                            <tr>
                                <th>Clave</th>
                                <th>Descripción</th>
                                <th>UoM</th>
                                <th class="text-right">Stock Alm.</th>
                                <th class="text-right">Precio</th>
                                <th>Vale</th>
                                <th>Agregar</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Listo / Cerrar</button>
            </div>
        </div>
    </div>
</div>

<!-- =========================================================================
     MODAL B: COPIAR DE OFERTA DE VENTA ABIERTA (OQUT / OBJTYPE 23)
     ========================================================================= -->
<div class="modal fade" id="modalCopiarDeOferta" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-xl" role="document">
        <div class="modal-content">
            <div class="modal-header bg-info text-white py-2">
                <h5 class="modal-title">
                    <i class="fas fa-file-import mr-1"></i> Copiar de Oferta de Venta Abierta (`OQUT`)
                </h5>
                <button type="button" class="close text-white" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <div class="modal-body">
                <div class="table-responsive">
                    <table id="tableOpenQuotesSAP" class="table table-sm table-bordered table-hover w-100">
                        <thead class="bg-light text-center">
                            <tr>
                                <th>DocNum</th>
                                <th>Fecha</th>
                                <th>Vencimiento</th>
                                <th>Referencia</th>
                                <th>Partidas Abiertas</th>
                                <th class="text-right">Total</th>
                                <th>Comentarios</th>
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

<?= $this->endSection() ?>

<?= $this->section('js') ?>
<script>
    var isReadOnly = <?= $isReadOnly ? 'true' : 'false' ?>;
    var tableProductsSAP = null;
    var isInitializing = true;
    var isUpdatingLineFromTotal = false;

    var canAuthorizeDiscount = <?= $canAuthorizeDiscount ? 'true' : 'false' ?>;
    var savedOrderStatus     = "<?= esc($orderStatus) ?>";
    var savedAuthMaxApplied  = <?= (isset($auth_max_applied) && $auth_max_applied !== null && $auth_max_applied !== '') ? (float) $auth_max_applied : 'null' ?>;
    var lastDiscountEval     = { required: false, approved: false, violations: [], maxApplied: 0 };

    var savedState = {
        idOrder: <?= (int) ($idOrder ?? 0) ?>,
        idSucursal: "<?= esc($idSucursal ?? 0) ?>",
        bplIdSAP: "<?= esc($bplIdSAP ?? 0) ?>",
        seriesSAP: "<?= esc($seriesSAP ?? '') ?>",
        whsCode: "<?= esc($whsCode ?? '') ?>",
        idPriceList: "<?= esc($idPriceList ?? 0) ?>",
        groupNum: "<?= esc($groupNum ?? '') ?>",
        paymentMethod: "<?= esc($paymentMethod ?? '03') ?>",
        proyecto: "<?= esc($proyecto ?? '') ?>",
        slpCodeSAP: "<?= esc($slpCodeSAP ?? '') ?>",
        ownerCodeSAP: "<?= esc($ownerCodeSAP ?? '') ?>",
        cntctCode: "<?= esc($cntctCode ?? '') ?>",
        cardCode: "<?= esc($cardCode ?? '') ?>"
    };

    var initialProducts = <?= json_encode($productos ?: [], JSON_UNESCAPED_UNICODE) ?>;

    var catalogsSAP = {
        almacenes: [],
        condiciones: [],
        formasPago: [],
        proyectos: [],
        dimEquipoAF: [],
        dimDepto: [],
        dimSubSuc: [],
        impuestos: [],
        vendedores: [],
        propietarios: []
    };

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

    function buildOptionsHtml(list, selectedVal, emptyLabel) {
        var html = emptyLabel !== null ? `<option value="">${escHtml(emptyLabel)}</option>` : '';
        var sel = String(selectedVal ?? '');
        var found = false;

        (list || []).forEach(function (item) {
            var id = String(item.id ?? '');
            var isSel = (id === sel && sel !== '');
            if (isSel) found = true;
            var extraAttr = (item.rate !== undefined) ? ` data-rate="${item.rate}"` : '';
            html += `<option value="${escHtml(id)}"${extraAttr}${isSel ? ' selected' : ''}>${escHtml(item.text || id)}</option>`;
        });

        if (sel !== '' && !found) {
            html += `<option value="${escHtml(sel)}" selected>${escHtml(sel)}</option>`;
        }
        return html;
    }

    function setSelectValueSafe($select, val) {
        var strVal = String(val ?? '').trim();
        if (strVal === '') return;

        var exists = false;
        $select.find('option').each(function () {
            if (String($(this).val()) === strVal) {
                exists = true;
                return false;
            }
        });

        if (!exists) {
            $select.append(new Option(strVal, strVal, true, true));
        }
        $select.val(strVal).trigger('change');
    }

    function getDefaultTaxCodeByRate(rate) {
        var r = parseFloat(rate);
        var match = (catalogsSAP.impuestos || []).find(t => Math.abs(parseFloat(t.rate) - r) < 0.01);
        if (match) return match.id;
        return r === 8 ? 'IVA8' : (r === 0 ? 'IVA0' : 'IVA16');
    }

    function getTaxRateByCode(code) {
        var match = (catalogsSAP.impuestos || []).find(t => String(t.id) === String(code));
        if (match) return parseFloat(match.rate) || 0;
        return parseFloat($('#porcIva').val()) || 0;
    }

    function getWhsDesMax(whsCode) {
        var code = String(whsCode || '').trim();
        if (!code) return null;
        var match = (catalogsSAP.almacenes || []).find(function (a) {
            return String(a.id) === code;
        });
        if (!match || match.desMax === null || match.desMax === undefined || match.desMax === '') {
            return null;
        }
        var num = parseFloat(match.desMax);
        return isNaN(num) ? null : num;
    }

    function updateWhsDesMaxBadge() {
        var whs = $('#whsCode').val();
        var lim = getWhsDesMax(whs);
        var $badge = $('#lblWhsDesMax');
        if (!whs) {
            $badge.text('').removeClass('badge-info badge-light');
        } else if (lim !== null) {
            $badge.text('Desc. máx: ' + lim.toFixed(2) + '%')
                  .removeClass('badge-light').addClass('badge-info');
        } else {
            $badge.text('Sin límite desc.')
                  .removeClass('badge-info').addClass('badge-light');
        }
    }

    function evaluarLimiteDescuentoUI() {
        updateWhsDesMaxBadge();
        if (isReadOnly) return;

        var headerWhs  = ($('#whsCode').val() || '').trim();
        var headerDisc = Math.max(0, Math.min(100, parseFloat($('#descuentoPrcnt').val()) || 0));
        var violations = [];
        var maxApplied = headerDisc;
        var headerViolated = false;

        $('#descuentoPrcnt').removeClass('is-invalid');
        $('#tbodyLineasOrden tr.linea-orden .linea-desc').removeClass('is-invalid');

        $('#tbodyLineasOrden tr.linea-orden').each(function (idx) {
            var $tr      = $(this);
            var lineWhs  = ($tr.find('.linea-whs').val() || '').trim() || headerWhs;
            var lineDisc = Math.max(0, Math.min(100, parseFloat($tr.find('.linea-desc').val()) || 0));
            var clave    = $tr.find('.linea-clave').val() || ('Renglón ' + (idx + 1));

            // Descuento efectivo compuesto: línea + cabecera
            var effDisc = (1 - (1 - (lineDisc / 100)) * (1 - (headerDisc / 100))) * 100;
            effDisc = Math.round(effDisc * 10000) / 10000;

            if (effDisc > maxApplied) {
                maxApplied = effDisc;
            }

            var lim = getWhsDesMax(lineWhs);
            if (lim !== null && effDisc > (lim + 0.0001)) {
                violations.push(
                    `${escHtml(clave)} (Alm. <strong>${escHtml(lineWhs)}</strong>): <strong>${effDisc.toFixed(2)}%</strong> &gt; límite ${lim.toFixed(2)}%`
                );
                $tr.find('.linea-desc').addClass('is-invalid');
                if (headerDisc > 0) {
                    headerViolated = true;
                }
            }
        });

        // Respaldo si solo hay descuento en cabecera
        if (!violations.length && headerWhs) {
            var limHdr = getWhsDesMax(headerWhs);
            if (limHdr !== null && headerDisc > (limHdr + 0.0001)) {
                violations.push(
                    `Descuento cabecera (Alm. <strong>${escHtml(headerWhs)}</strong>): <strong>${headerDisc.toFixed(2)}%</strong> &gt; límite ${limHdr.toFixed(2)}%`
                );
                headerViolated = true;
            }
        }

        if (headerViolated) {
            $('#descuentoPrcnt').addClass('is-invalid');
        }

        var required = violations.length > 0;
        var alreadyApproved = (
            required
            && savedOrderStatus === 'APR'
            && savedAuthMaxApplied !== null
            && maxApplied <= (savedAuthMaxApplied + 0.0001)
        );

        lastDiscountEval = {
            required:   required,
            approved:   alreadyApproved,
            violations: violations,
            maxApplied: maxApplied
        };

        var $alert   = $('#alertDescuentoMax');
        var $btnSave = $('#btnGuardarOrder');
        var $btnSend = $('#btnGuardarYEnviarSAP');

        if (!required) {
            $alert.addClass('d-none').html('');
            $btnSave.html('<i class="fas fa-save mr-1"></i> Guardar Borrador');
            $btnSend.prop('disabled', false).attr('title', '');
            return;
        }

        var listHtml = '<ul class="mb-0 pl-3">' + violations.map(v => '<li>' + v + '</li>').join('') + '</ul>';

        if (canAuthorizeDiscount) {
            $alert.removeClass('d-none alert-warning alert-danger').addClass('alert-info').html(
                '<i class="fas fa-user-check mr-1"></i> <strong>Descuento sobre límite <code>U_DesMax</code> detectado:</strong> ' +
                'cuentas con permiso <code>salesOrdersSAP-authorize</code>, por lo que se aprobará automáticamente al guardar o enviar a SAP.' +
                listHtml
            );
            $btnSave.html('<i class="fas fa-check-double mr-1"></i> Guardar y Autorizar');
            $btnSend.prop('disabled', false).attr('title', '');
        } else if (alreadyApproved) {
            $alert.removeClass('d-none alert-warning alert-danger').addClass('alert-info').html(
                '<i class="fas fa-check-circle mr-1"></i> <strong>Descuento dentro del porcentaje ya autorizado (' + savedAuthMaxApplied.toFixed(2) + '%):</strong> ' +
                'puedes enviarla directamente a SAP sin perder la autorización.' +
                listHtml
            );
            $btnSave.html('<i class="fas fa-save mr-1"></i> Guardar Borrador');
            $btnSend.prop('disabled', false).attr('title', '');
        } else {
            $alert.removeClass('d-none alert-info alert-danger').addClass('alert-warning').html(
                '<i class="fas fa-exclamation-triangle mr-1"></i> <strong>Requiere Autorización de Descuento:</strong> ' +
                'el porcentaje rebasa <code>OWHS.U_DesMax</code>. Guarda el borrador para enviarlo a estatus <strong>AUT (Pendiente de Autorización)</strong>.' +
                listHtml
            );
            $btnSave.html('<i class="fas fa-user-shield mr-1"></i> Guardar y Solicitar Autorización');
            $btnSend.prop('disabled', true).attr('title', 'Requiere autorización de descuento antes de enviarse a SAP');
        }
    }

    $(document).ready(function () {
        $('.select2').select2({width: '100%'});

        // Select2 AJAX de Clientes SAP (OCRD)
        $('#cardCode').select2({
            width: '100%',
            placeholder: 'Buscar Cliente SAP por código, nombre o RFC...',
            ajax: {
                url: "<?= site_url('admin/salesOrdersSAP/getClientsSAPAjax') ?>",
                type: "POST",
                dataType: 'json',
                delay: 300,
                data: function (params) {
                    return csrfData({
                        searchTerm: params.term || '',
                        idEmpresa: $('#idEmpresa').val(),
                        bplIdSAP: $('#bplIdSAP').val()
                    });
                },
                processResults: function (res) {
                    updateCsrf(res);
                    return {results: res.results || []};
                },
                cache: true
            }
        });

        // Cargar catálogos ODBC + contexto del usuario y luego renderizar partidas iniciales
        inicializarPantalla(true);

        // =====================================================================
        // EVENTOS DE CABECERA
        // =====================================================================
        $('#idEmpresa').on('change', function () {
            if (isInitializing) return;
            savedState.idSucursal = "0";
            savedState.seriesSAP = "";
            savedState.whsCode = "";
            savedState.idPriceList = "0";
            inicializarPantalla(false);
        });

        $('#idSucursal').on('change', function () {
            if (isInitializing) return;
            var $opt = $(this).find('option:selected');
            var porcIva = $opt.attr('data-iva');
            var bplId = $opt.attr('data-bpl');
            if (bplId) $('#bplIdSAP').val(bplId);
            if (porcIva !== undefined) $('#porcIva').val(porcIva);

            if (!isInitializing) {
                $('#cardCode').val(null).trigger('change');
                $('#cardName, #rfc').val('');
            }

            cargarContextoUsuario(false);
        });

        $('#seriesSAP').on('change', function () {
            var sName = $(this).find('option:selected').attr('data-seriesname') || '';
            $('#seriesName').val(sName);
        });

        $('#whsCode').on('change', function () {
            recalcularTotales();
        });

        $('#cardCode').on('select2:select', function (e) {
            var d = e.params.data || {};
            if (d.cardName) $('#cardName').val(d.cardName);
            if (d.rfc !== undefined) $('#rfc').val(d.rfc);
        });

        $('#idPriceList').on('change', function () {
            $('#namePriceList').val($(this).find('option:selected').text().trim());
        });

        $('#groupNum').on('change', function () {
            $('#groupNumName').val($(this).find('option:selected').text().trim());
        });

        $('#cardCode').on('change', function () {
            if (isInitializing) return;
            var code = $(this).val();
            if (!code) return;
            savedState.cntctCode = '';
            cargarDatosClienteSAP(code, false);
        });

        // =====================================================================
        // EVENTOS DE PARTIDAS Y CÁLCULO DE TOTALES
        // =====================================================================
        $('#btnAplicarAlmacenLineas').on('click', function () {
            var whs = $('#whsCode').val();
            if (!whs) {
                Toast.fire({icon: 'warning', title: 'Selecciona un almacén en cabecera primero.'});
                return;
            }
            $('.linea-whs').each(function () {
                if ($(this).find(`option[value="${whs}"]`).length === 0) {
                    $(this).append(new Option(whs, whs));
                }
                $(this).val(whs);
            });
            recalcularTotales();
            Toast.fire({icon: 'success', title: 'Almacén aplicado a todas las partidas.'});
        });

        $(document).on('change keyup', '.linea-cant, .linea-precio, .linea-desc', function () {
            $(this).closest('tr.linea-orden').find('.linea-total').removeData('manualTotal');
            recalcularTotales();
        });

        $(document).on('change keyup', '.linea-tax, #descuentoPrcnt, #porcIva', function () {
            recalcularTotales();
        });

        // Edición inversa en Importe Total hacia abajo -> calcula % Desc
        $(document).on('change blur', '.linea-total', function () {
            if (isReadOnly || isUpdatingLineFromTotal) return;

            var $tr = $(this).closest('tr.linea-orden');
            var qty = parseFloat($tr.find('.linea-cant').val()) || 0;
            var price = parseFloat($tr.find('.linea-precio').val()) || 0;
            var bruto = qty * price;

            if (bruto <= 0) {
                $(this).data('manualTotal', 0).val('0.00');
                $tr.find('.linea-desc').val('0');
                recalcularTotales();
                return;
            }

            var nuevoImporte = parseFloat($(this).val());
            if (isNaN(nuevoImporte) || nuevoImporte < 0) {
                nuevoImporte = 0;
            }

            if (nuevoImporte > bruto) {
                nuevoImporte = bruto;
                Toast.fire({icon: 'info', title: 'El importe de línea no puede superar el subtotal sin descuento.'});
            }

            var nuevoDesc = ((bruto - nuevoImporte) / bruto) * 100;
            nuevoDesc = Math.min(100, Math.max(0, Math.round(nuevoDesc * 10000) / 10000));

            isUpdatingLineFromTotal = true;
            $(this).data('manualTotal', nuevoImporte);
            $tr.find('.linea-desc').val(nuevoDesc);
            $(this).val(nuevoImporte.toFixed(2));
            isUpdatingLineFromTotal = false;

            recalcularTotales();
        });

        $(document).on('change', '.linea-whs', function () {
            recalcularTotales();
        });

        $(document).on('change keyup', '.linea-desc-txt, .linea-proy, .linea-dim1, .linea-dim2, .linea-dim3', function () {
            serializarPartidas();
        });

        $(document).on('click', '.btnQuitarLinea', function () {
            $(this).closest('tr').remove();
            recalcularTotales();
        });

        // =====================================================================
        // MODAL CATÁLOGO DE PRODUCTOS SAP
        // =====================================================================
        $('#btnOpenCatalogoSAP').on('click', function () {
            var idPL = parseInt($('#idPriceList').val(), 10) || 0;
            if (idPL <= 0) {
                Swal.fire('Atención', 'Selecciona una Lista de Precios válida antes de agregar artículos.', 'warning');
                return;
            }
            $('#lblCatalogoLista').text($('#idPriceList option:selected').text());
            $('#modalCatalogoProductosSAP').modal('show');
            cargarTablaProductosSAP();
        });

        $(document).on('click', '.btnAddProductSAP', function () {
            var defaultTax = getDefaultTaxCodeByRate($('#porcIva').val());
            agregarRenglonDOM({
                clave: $(this).attr('data-code'),
                descripcion: $(this).attr('data-name'),
                unidad: $(this).attr('data-unit') || 'PZA',
                whsCode: $('#whsCode').val() || '',
                cantidad: 1,
                precio: parseFloat($(this).attr('data-price')) || 0,
                descuento: 0,
                taxCode: defaultTax,
                proyecto: $('#proyecto').val() || '',
                ocrCode: '',
                ocrCode2: '',
                ocrCode3: '',
                baseType: '',
                baseEntry: '',
                baseLine: ''
            });
            recalcularTotales();
            Toast.fire({icon: 'success', title: 'Agregado: ' + $(this).attr('data-code')});
        });

        // =====================================================================
        // MODAL COPIAR DE OFERTA DE VENTA (OQUT / OBJTYPE 23)
        // =====================================================================
        $('#btnOpenCopyFromQuote, #btnOpenCopyFromQuoteFooter').on('click', function () {
            var cardCode = $('#cardCode').val();
            if (!cardCode) {
                Swal.fire('Selecciona un cliente', 'Primero elige un Cliente SAP para listar sus Ofertas de Venta abiertas.', 'warning');
                return;
            }

            $('#tableOpenQuotesSAP tbody').html('<tr><td colspan="8" class="text-center"><i class="fas fa-spinner fa-spin mr-1"></i> Buscando ofertas abiertas en SAP...</td></tr>');
            $('#modalCopiarDeOferta').modal('show');

            $.post("<?= site_url('admin/salesOrdersSAP/getOpenQuotesSAPAjax') ?>", csrfData({
                idEmpresa: $('#idEmpresa').val(),
                cardCode: cardCode,
                bplIdSAP: $('#bplIdSAP').val()
            }), function (res) {
                updateCsrf(res);
                var tbody = $('#tableOpenQuotesSAP tbody').empty();
                if (res.error) {
                    tbody.append(`<tr><td colspan="8" class="text-center text-danger">${escHtml(res.message)}</td></tr>`);
                    return;
                }
                if (!res.data || !res.data.length) {
                    tbody.append('<tr><td colspan="8" class="text-center text-muted">No hay Ofertas de Venta abiertas para este cliente en la sucursal actual.</td></tr>');
                    return;
                }

                res.data.forEach(function (q) {
                    var linkedWarn = parseInt(q.LinkedOrders || 0) > 0
                        ? `<span class="badge badge-danger ml-1" title="Ya tiene ${q.LinkedOrders} pedido(s) ligado(s)">Ligada (${q.LinkedOrders})</span>`
                        : `<span class="badge badge-success ml-1">Libre</span>`;

                    tbody.append(`
                        <tr>
                            <td class="text-center font-weight-bold">#${q.DocNum} ${linkedWarn}</td>
                            <td class="text-center">${escHtml(q.DocDate)}</td>
                            <td class="text-center">${escHtml(q.DocDueDate)}</td>
                            <td>${escHtml(q.NumAtCard)}</td>
                            <td class="text-center"><span class="badge badge-info">${q.OpenLines}</span></td>
                            <td class="text-right font-weight-bold">$${parseFloat(q.DocTotal || 0).toFixed(2)}</td>
                            <td class="small">${escHtml(q.Comments)}</td>
                            <td class="text-center">
                                <button type="button" class="btn btn-info btn-xs btnSelectBaseQuote"
                                        data-docentry="${q.DocEntry}" data-docnum="${q.DocNum}"
                                        ${parseInt(q.LinkedOrders || 0) > 0 ? 'disabled title="Esta oferta ya fue tomada por otro pedido"' : ''}>
                                    <i class="fas fa-check mr-1"></i> Copiar
                                </button>
                            </td>
                        </tr>
                    `);
                });
            }, 'json');
        });

        $(document).on('click', '.btnSelectBaseQuote', function () {
            var docEntry = $(this).data('docentry');
            var docNum = $(this).data('docnum');

            Swal.fire({title: `Cargando Oferta #${docNum}...`, allowOutsideClick: false, didOpen: () => Swal.showLoading()});

            $.post("<?= site_url('admin/salesOrdersSAP/getQuoteLinesSAPAjax') ?>", csrfData({
                idEmpresa: $('#idEmpresa').val(),
                docEntry: docEntry
            }), function (res) {
                Swal.close();
                updateCsrf(res);
                if (res.error) {
                    Swal.fire('Oferta no disponible', res.message, 'warning');
                    return;
                }

                var h = res.header || {};
                $('#baseType').val(h.baseType || 23);
                $('#baseEntry').val(h.baseEntry || docEntry);
                $('#baseDocNum').val(h.baseDocNum || docNum);
                $('#lblBaseDocNum').text(h.baseDocNum || docNum);
                $('#lblBaseEntry').text(h.baseEntry || docEntry);
                $('#bannerBaseQuote').removeClass('d-none').addClass('d-flex');

                if (h.cardName) $('#cardName').val(h.cardName);
                if (h.numAtCard) $('#numAtCard').val(h.numAtCard);
                if (h.groupNum !== '' && h.groupNum !== null && h.groupNum !== undefined) setSelectValueSafe($('#groupNum'), h.groupNum);
                if (h.paymentMethod) setSelectValueSafe($('#paymentMethod'), h.paymentMethod);
                if (h.slpCode) setSelectValueSafe($('#slpCodeSAP'), h.slpCode);
                if (h.ownerCode) setSelectValueSafe($('#ownerCodeSAP'), h.ownerCode);
                if (h.proyecto) setSelectValueSafe($('#proyecto'), h.proyecto);
                if (h.whsCode) setSelectValueSafe($('#whsCode'), h.whsCode);
                if (h.tipoVenta) $('#tipoVenta').val(h.tipoVenta);
                if (h.usoCFDI) setSelectValueSafe($('#usoCFDI'), h.usoCFDI);
                if (h.regimenFiscal) setSelectValueSafe($('#regimenFiscal'), h.regimenFiscal);
                if (h.metodoPago) setSelectValueSafe($('#metodoPago'), h.metodoPago);
                if (h.timbrar) $('#timbrar').val(h.timbrar);
                if (h.discPrcnt !== undefined) $('#descuentoPrcnt').val(h.discPrcnt);
                if (h.comments) $('#observaciones').val(h.comments);

                $('#tbodyLineasOrden').empty();
                (res.lines || []).forEach(function (l) {
                    agregarRenglonDOM(l);
                });
                recalcularTotales();

                $('#modalCopiarDeOferta').modal('hide');
                Toast.fire({icon: 'success', title: `Oferta #${h.baseDocNum} copiada (${(res.lines || []).length} partidas).`});
            }, 'json');
        });

        $('#btnClearBaseQuote').on('click', function () {
            $('#baseType, #baseEntry, #baseDocNum').val('');
            $('#bannerBaseQuote').removeClass('d-flex').addClass('d-none');
            $('.linea-basetype, .linea-baseentry, .linea-baseline').val('');
            serializarPartidas();
            Toast.fire({icon: 'info', title: 'Oferta base desvinculada. La orden se enviará independiente.'});
        });

        // =====================================================================
        // AUTORIZAR / RECHAZAR DESDE EL FORMULARIO
        // =====================================================================
        $('#btnAutorizarOrdenForm').on('click', function () {
            var idOrder = parseInt($('#idOrder').val(), 10) || 0;
            if (!idOrder) return;

            Swal.fire({
                title: '¿Autorizar descuento de esta Orden?',
                input: 'text',
                inputLabel: 'Comentario de autorización (opcional)',
                inputPlaceholder: 'Ej. Autorizado por volumen',
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#28a745',
                confirmButtonText: 'Sí, autorizar',
                cancelButtonText: 'Cancelar'
            }).then(function (r) {
                if (r.dismiss || (!r.isConfirmed && r.value === undefined)) return;
                Swal.fire({title: 'Autorizando...', allowOutsideClick: false, didOpen: () => Swal.showLoading()});
                $.post("<?= base_url('admin/salesOrdersSAP/authorizeOrder') ?>", csrfData({
                    idOrder: idOrder,
                    notes: r.value || ''
                }), function (res) {
                    updateCsrf(res);
                    if (!res.error) {
                        Swal.fire('¡Autorizada!', res.message, 'success').then(function () {
                            window.location.reload();
                        });
                    } else {
                        Swal.fire('Error', res.message, 'error');
                    }
                }, 'json').fail(function (xhr) {
                    Swal.fire('Error', xhr.responseText || 'Error de comunicación.', 'error');
                });
            });
        });

        $('#btnRechazarOrdenForm').on('click', function () {
            var idOrder = parseInt($('#idOrder').val(), 10) || 0;
            if (!idOrder) return;

            Swal.fire({
                title: 'Rechazar solicitud de descuento',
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
                    idOrder: idOrder,
                    notes: r.value || ''
                }), function (res) {
                    updateCsrf(res);
                    if (!res.error) {
                        Swal.fire('Rechazada', res.message, 'info').then(function () {
                            window.location.reload();
                        });
                    } else {
                        Swal.fire('Error', res.message, 'error');
                    }
                }, 'json').fail(function (xhr) {
                    Swal.fire('Error', xhr.responseText || 'Error de comunicación.', 'error');
                });
            });
        });

        // =====================================================================
        // GUARDAR BORRADOR / GUARDAR Y ENVIAR A SAP
        // =====================================================================
        $('#formSalesOrderSAP').on('submit', function (e) {
            e.preventDefault();
            guardarOrdenVenta(false);
        });

        $('#btnGuardarYEnviarSAP').on('click', function () {
            Swal.fire({
                title: '¿Guardar y enviar Orden de Venta a SAP?',
                text: 'Primero se guardará en MariaDB y luego se enviará por Service Layer (validando oferta base y límite de descuento).',
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: 'Sí, guardar y enviar'
            }).then(function (r) {
                if (r.isConfirmed || r.value) {
                    guardarOrdenVenta(true);
                }
            });
        });
    });

    // =========================================================================
    // FUNCIONES DE INICIALIZACIÓN Y CATÁLOGOS
    // =========================================================================

    function inicializarPantalla(primeraCarga) {
        isInitializing = true;
        var idEmpresa = $('#idEmpresa').val();

        $.post("<?= site_url('admin/salesOrdersSAP/getCatalogsSAPAjax') ?>", csrfData({idEmpresa: idEmpresa}), function (resCat) {
            updateCsrf(resCat);
            if (!resCat.error) {
                catalogsSAP.condiciones = resCat.condiciones || [];
                catalogsSAP.formasPago = resCat.formasPago || [];
                catalogsSAP.proyectos = resCat.proyectos || [];
                catalogsSAP.dimEquipoAF = resCat.dimEquipoAF || [];
                catalogsSAP.dimDepto = resCat.dimDepto || [];
                catalogsSAP.dimSubSuc = resCat.dimSubSuc || [];
                catalogsSAP.impuestos = resCat.impuestos || [];
                catalogsSAP.vendedores = resCat.vendedores || [];
                catalogsSAP.propietarios = resCat.propietarios || [];

                $('#groupNum').html(buildOptionsHtml(catalogsSAP.condiciones, savedState.groupNum, '-- Seleccione --')).trigger('change.select2');
                $('#paymentMethod').html(buildOptionsHtml(catalogsSAP.formasPago, savedState.paymentMethod, '-- Seleccione --')).trigger('change.select2');
                $('#proyecto').html(buildOptionsHtml(catalogsSAP.proyectos, savedState.proyecto, '-- Sin proyecto --')).trigger('change.select2');
                $('#slpCodeSAP').html(buildOptionsHtml(catalogsSAP.vendedores, savedState.slpCodeSAP, '-- Empleado de Ventas --')).trigger('change.select2');
                $('#ownerCodeSAP').html(buildOptionsHtml(catalogsSAP.propietarios, savedState.ownerCodeSAP, '-- Propietario --')).trigger('change.select2');
            }

            cargarContextoUsuario(primeraCarga);
        }, 'json').fail(function () {
            cargarContextoUsuario(primeraCarga);
        });
    }

    function cargarContextoUsuario(primeraCarga) {
        isInitializing = true;
        var idEmpresa = $('#idEmpresa').val();
        var idSucursal = primeraCarga ? savedState.idSucursal : $('#idSucursal').val();

        $.post("<?= site_url('admin/salesOrdersSAP/getUserContextAjax') ?>", csrfData({
            idEmpresa: idEmpresa,
            idSucursal: idSucursal
        }), function (res) {
            updateCsrf(res);
            if (res.error) {
                Toast.fire({icon: 'error', title: res.message || 'Error al cargar contexto'});
            }

            // 1. Sucursales
            var $suc = $('#idSucursal').empty();
            if (!res.sucursales || !res.sucursales.length) {
                $suc.append('<option value="0">Sin sucursales asignadas</option>');
            } else {
                res.sucursales.forEach(function (s, idx) {
                    var sel = (String(s.idSucursal) === String(idSucursal)) || (idSucursal == "0" && idx === 0);
                    $suc.append(new Option(s.text, s.idSucursal, sel, sel));
                    $suc.find(`option[value="${s.idSucursal}"]`)
                        .attr('data-iva', s.porcIva)
                        .attr('data-bpl', s.bplIdSAP);
                });
            }
            $suc.trigger('change.select2');

            var bplSel = $('#idSucursal option:selected').attr('data-bpl') || res.bplIdSAP || 0;
            $('#bplIdSAP').val(bplSel);

            // 2. Series ORDR (17)
            var $ser = $('#seriesSAP').empty();
            if (!res.series || !res.series.length) {
                $ser.append('<option value="">Serie automática SAP</option>');
            } else {
                res.series.forEach(function (sr, idx) {
                    var sel = (primeraCarga && String(sr.id) === String(savedState.seriesSAP))
                        || (!savedState.seriesSAP && idx === 0);
                    var opt = new Option(sr.text, sr.id, sel, sel);
                    $(opt).attr('data-seriesname', sr.seriesName);
                    $ser.append(opt);
                });
            }
            $('#seriesName').val($('#seriesSAP option:selected').attr('data-seriesname') || '');

            // 3. Almacenes (incluye desMax de OWHS.U_DesMax)
            catalogsSAP.almacenes = res.almacenes || [];
            var defaultWhs = (primeraCarga && savedState.whsCode)
                ? savedState.whsCode
                : (catalogsSAP.almacenes.length ? catalogsSAP.almacenes[0].id : '');
            $('#whsCode').html(buildOptionsHtml(catalogsSAP.almacenes, defaultWhs, '-- Almacén --')).trigger('change.select2');

            // 4. Listas de precios
            var $lp = $('#idPriceList').empty();
            if (!res.listasPrecios || !res.listasPrecios.length) {
                $lp.append('<option value="0">Sin listas asignadas</option>');
            } else {
                res.listasPrecios.forEach(function (l, idx) {
                    var sel = (primeraCarga && String(l.id) === String(savedState.idPriceList))
                        || ((!savedState.idPriceList || savedState.idPriceList == "0") && idx === 0);
                    $lp.append(new Option(l.text, l.id, sel, sel));
                });
            }
            $lp.trigger('change.select2');
            $('#namePriceList').val($('#idPriceList option:selected').text().trim());

            // 5. Empleado y Propietario por defecto si es orden nueva
            if (savedState.idOrder === 0) {
                if (res.nextFolio) $('#codigo').val(res.nextFolio);
                var ivaSuc = $('#idSucursal option:selected').attr('data-iva');
                if (ivaSuc !== undefined) $('#porcIva').val(ivaSuc);

                if (res.employeeInfo) {
                    if (res.employeeInfo.slpCode && !$('#slpCodeSAP').val()) {
                        $('#slpCodeSAP').val(String(res.employeeInfo.slpCode)).trigger('change.select2');
                    }
                    if (res.employeeInfo.ownerCode && !$('#ownerCodeSAP').val()) {
                        $('#ownerCodeSAP').val(String(res.employeeInfo.ownerCode)).trigger('change.select2');
                    }
                }
            }

            // 6. En primera carga, pintar partidas guardadas y cargar contactos si ya hay cliente
            if (primeraCarga) {
                if (initialProducts.length > 0 && $('#tbodyLineasOrden tr').length === 0) {
                    initialProducts.forEach(function (item) {
                        agregarRenglonDOM(item);
                    });
                    recalcularTotales();
                }
                if (savedState.cardCode) {
                    cargarDatosClienteSAP(savedState.cardCode, true);
                }
            }

            evaluarLimiteDescuentoUI();
            isInitializing = false;
        }, 'json').fail(function () {
            isInitializing = false;
        });
    }

    function cargarDatosClienteSAP(cardCode, soloContactos) {
        $.post("<?= site_url('admin/salesOrdersSAP/getClientDataSAPAjax') ?>", csrfData({
            idEmpresa: $('#idEmpresa').val(),
            cardCode: cardCode
        }), function (res) {
            updateCsrf(res);
            if (res.error) return;

            $('#cntctCode').html(buildOptionsHtml(res.contacts || [], savedState.cntctCode, '-- Sin contacto --')).trigger('change.select2');

            if (soloContactos) return;

            if (res.cardName) $('#cardName').val(res.cardName);
            if (res.rfc !== undefined) $('#rfc').val(res.rfc);
            if (res.moneda) $('#moneda').val(res.moneda);

            // Condición de Pago, Forma de Pago, Régimen Fiscal, Método de Pago y Uso CFDI por default desde OCRD
            if (res.groupNum !== '' && res.groupNum !== null && res.groupNum !== undefined) {
                setSelectValueSafe($('#groupNum'), res.groupNum);
            }
            if (res.paymentMethod) {
                setSelectValueSafe($('#paymentMethod'), res.paymentMethod);
            }
            if (res.regimenFiscal) {
                setSelectValueSafe($('#regimenFiscal'), res.regimenFiscal);
            }
            if (res.metodoPago) {
                setSelectValueSafe($('#metodoPago'), res.metodoPago);
            }
            if (res.usoCFDI) {
                setSelectValueSafe($('#usoCFDI'), res.usoCFDI);
            }
            if (res.slpCode && res.slpCode > 0 && !$('#slpCodeSAP').val()) {
                setSelectValueSafe($('#slpCodeSAP'), res.slpCode);
            }
            if (res.listNum && $(`#idPriceList option[value="${res.listNum}"]`).length > 0) {
                $('#idPriceList').val(String(res.listNum)).trigger('change');
            }
        }, 'json');
    }

    function cargarTablaProductosSAP() {
        if (tableProductsSAP) {
            tableProductsSAP.destroy();
        }

        tableProductsSAP = $('#tableProductsSAP').DataTable({
            processing: true,
            serverSide: true,
            autoWidth: false,
            pageLength: 8,
            lengthMenu: [5, 8, 15, 30],
            ajax: {
                url: "<?= site_url('admin/salesOrdersSAP/getProductsSAPAjax') ?>",
                type: "POST",
                data: function (d) {
                    d.idEmpresa = $('#idEmpresa').val();
                    d.idPriceList = $('#idPriceList').val();
                    d.whsCode = $('#whsCode').val();
                    d[$('.txt_csrfname').attr('name')] = $('.txt_csrfname').val();
                },
                dataSrc: function (json) {
                    updateCsrf(json);
                    return json.data || [];
                }
            },
            columns: [
                {data: 'ItemCode', className: 'font-weight-bold text-danger text-center'},
                {data: 'ItemName'},
                {data: 'Unidad', className: 'text-center'},
                {
                    data: 'Stock',
                    className: 'text-right',
                    render: function (d) { return parseFloat(d || 0).toFixed(2); }
                },
                {
                    data: 'Price',
                    className: 'text-right font-weight-bold',
                    render: function (d) { return '$' + parseFloat(d || 0).toFixed(2); }
                },
                {
                    data: 'UsaVale',
                    className: 'text-center',
                    render: function (d) {
                        return d ? '<span class="badge badge-purple" style="background:#6f42c1;color:#fff;">Sí</span>' : '<span class="text-muted">No</span>';
                    }
                },
                {
                    data: null,
                    orderable: false,
                    className: 'text-center',
                    render: function (d, t, row) {
                        return `<button type="button" class="btn btn-corp-red btn-xs btnAddProductSAP"
                                    data-code="${escHtml(row.ItemCode)}"
                                    data-name="${escHtml(row.ItemName)}"
                                    data-unit="${escHtml(row.Unidad)}"
                                    data-price="${row.Price}">
                                    <i class="fas fa-plus"></i>
                                </button>`;
                    }
                }
            ]
        });
    }

    // =========================================================================
    // RENGLONES DINÁMICOS, CÁLCULOS Y SERIALIZACIÓN
    // =========================================================================

    function agregarRenglonDOM(it) {
        var disAttr = isReadOnly ? 'disabled' : '';
        var roAttr = isReadOnly ? 'readonly' : '';
        var whsVal = it.whsCode || $('#whsCode').val() || '';
        var taxVal = it.taxCode || getDefaultTaxCodeByRate($('#porcIva').val());
        var qty = parseFloat(it.cantidad ?? 1) || 0;
        var price = parseFloat(it.precio ?? 0) || 0;
        var disc = parseFloat(it.descuento ?? 0) || 0;
        var lineTotal = qty * price * (1 - (disc / 100));
        var baseBadge = it.baseEntry ? `<span class="badge badge-info" title="Base OQUT Line ${it.baseLine}">OQUT</span>` : '';

        var btnDel = isReadOnly
            ? `<span class="text-muted small"><i class="fas fa-lock"></i></span>`
            : `<button type="button" class="btn btn-danger btn-xs btnQuitarLinea" title="Quitar renglón"><i class="fas fa-times"></i></button>`;

        var tr = `
            <tr class="linea-orden">
                <td class="text-center">${btnDel}</td>
                <td>
                    <span class="font-weight-bold text-danger small">${escHtml(it.clave)}</span> ${baseBadge}
                    <input type="hidden" class="linea-clave" value="${escHtml(it.clave)}">
                    <input type="hidden" class="linea-basetype" value="${escHtml(it.baseType ?? '')}">
                    <input type="hidden" class="linea-baseentry" value="${escHtml(it.baseEntry ?? '')}">
                    <input type="hidden" class="linea-baseline" value="${escHtml(it.baseLine ?? '')}">
                </td>
                <td><input type="text" class="form-control form-control-sm linea-desc-txt" value="${escHtml(it.descripcion)}" ${roAttr} required></td>
                <td><select class="form-control form-control-sm linea-whs" ${disAttr}>${buildOptionsHtml(catalogsSAP.almacenes, whsVal, '-')}</select></td>
                <td><input type="text" class="form-control form-control-sm text-center linea-uom" value="${escHtml(it.unidad || 'PZA')}" readonly></td>
                <td><input type="number" step="any" min="0.0001" class="form-control form-control-sm text-right linea-cant" value="${qty}" ${roAttr} required></td>
                <td><input type="number" step="any" min="0" class="form-control form-control-sm text-right linea-precio" value="${price}" ${roAttr} required></td>
                <td><input type="number" step="any" min="0" max="100" class="form-control form-control-sm text-right linea-desc" value="${disc}" ${roAttr}></td>
                <td><select class="form-control form-control-sm linea-tax" ${disAttr}>${buildOptionsHtml(catalogsSAP.impuestos, taxVal, null)}</select></td>
                <td><select class="form-control form-control-sm linea-proy" ${disAttr}>${buildOptionsHtml(catalogsSAP.proyectos, it.proyecto || '', '-')}</select></td>
                <td><select class="form-control form-control-sm linea-dim1" ${disAttr}>${buildOptionsHtml(catalogsSAP.dimEquipoAF, it.ocrCode || '', '-')}</select></td>
                <td><select class="form-control form-control-sm linea-dim2" ${disAttr}>${buildOptionsHtml(catalogsSAP.dimDepto, it.ocrCode2 || '', '-')}</select></td>
                <td><select class="form-control form-control-sm linea-dim3" ${disAttr}>${buildOptionsHtml(catalogsSAP.dimSubSuc, it.ocrCode3 || '', '-')}</select></td>
                <td><input type="number" step="any" min="0" class="form-control form-control-sm text-right font-weight-bold linea-total" value="${lineTotal.toFixed(2)}" ${roAttr}></td>
            </tr>
        `;

        $('#tbodyLineasOrden').append(tr);
    }

    function recalcularTotales() {
        var antesDesc = 0;
        var descDocPrcnt = parseFloat($('#descuentoPrcnt').val()) || 0;
        var factorDoc = 1 - (descDocPrcnt / 100);
        var impuestoTotal = 0;

        $('#tbodyLineasOrden tr.linea-orden').each(function () {
            var $totalInput = $(this).find('.linea-total');
            var qty = parseFloat($(this).find('.linea-cant').val()) || 0;
            var price = parseFloat($(this).find('.linea-precio').val()) || 0;
            var disc = parseFloat($(this).find('.linea-desc').val()) || 0;
            var taxCode = $(this).find('.linea-tax').val();
            var taxRate = getTaxRateByCode(taxCode);

            var manualTotal = $totalInput.data('manualTotal');
            var importe = (manualTotal !== undefined && manualTotal !== null)
                ? parseFloat(manualTotal)
                : (qty * price * (1 - (disc / 100)));

            if (!isUpdatingLineFromTotal) {
                $totalInput.val(importe.toFixed(2));
            }

            antesDesc += importe;
            impuestoTotal += (importe * factorDoc) * (taxRate / 100);
        });

        var descSum = antesDesc * (descDocPrcnt / 100);
        var neto = antesDesc - descSum;
        var total = neto + impuestoTotal;

        $('#lblAntesDescuento').val(antesDesc.toFixed(2));
        $('#descuentoSum').val(descSum.toFixed(2));
        $('#neto').val(neto.toFixed(2));
        $('#impuesto').val(impuestoTotal.toFixed(2));
        $('#total').val(total.toFixed(2));

        serializarPartidas();
        evaluarLimiteDescuentoUI();
    }

    function serializarPartidas() {
        var lista = [];
        $('#tbodyLineasOrden tr.linea-orden').each(function (idx) {
            var taxCode = $(this).find('.linea-tax').val() || '';
            lista.push({
                renglon: idx + 1,
                clave: $(this).find('.linea-clave').val(),
                descripcion: $(this).find('.linea-desc-txt').val(),
                whsCode: $(this).find('.linea-whs').val() || '',
                unidad: $(this).find('.linea-uom').val() || 'PZA',
                cantidad: parseFloat($(this).find('.linea-cant').val()) || 0,
                precio: parseFloat($(this).find('.linea-precio').val()) || 0,
                descuento: parseFloat($(this).find('.linea-desc').val()) || 0,
                taxCode: taxCode,
                vatPrcnt: getTaxRateByCode(taxCode),
                total: parseFloat($(this).find('.linea-total').val()) || 0,
                proyecto: $(this).find('.linea-proy').val() || '',
                ocrCode: $(this).find('.linea-dim1').val() || '',
                ocrCode2: $(this).find('.linea-dim2').val() || '',
                ocrCode3: $(this).find('.linea-dim3').val() || '',
                baseType: $(this).find('.linea-basetype').val() || '',
                baseEntry: $(this).find('.linea-baseentry').val() || '',
                baseLine: $(this).find('.linea-baseline').val() || ''
            });
        });

        $('#lblCountLineas').text(lista.length);
        $('#listaProductos').val(JSON.stringify(lista));
    }

    function guardarOrdenVenta(enviarASAP) {
        recalcularTotales();

        var lista = $('#listaProductos').val();
        if (!lista || lista === '[]') {
            Swal.fire('Atención', 'Debe agregar al menos una partida a la Orden de Venta.', 'warning');
            return;
        }
        if (!$('#cardCode').val()) {
            Swal.fire('Atención', 'Seleccione un Cliente SAP.', 'warning');
            return;
        }
        if (!$('#cardName').val().trim()) {
            Swal.fire('Atención', 'Capture el Nombre del Cliente (CardName).', 'warning');
            $('#cardName').focus();
            return;
        }

        if (enviarASAP && lastDiscountEval.required && !canAuthorizeDiscount && !lastDiscountEval.approved) {
            Swal.fire(
                'Autorización requerida',
                'El descuento rebasa el límite U_DesMax del almacén. Guarda primero el borrador para solicitar autorización.',
                'warning'
            );
            return;
        }

        // Si ya está APR y el vendedor solo quiere enviarla a SAP sin re-guardar encima (lo cual la regresaría a AUT)
        if (enviarASAP && !canAuthorizeDiscount && savedOrderStatus === 'APR' && lastDiscountEval.approved && parseInt($('#idOrder').val(), 10) > 0) {
            $('#btnGuardarOrder, #btnGuardarYEnviarSAP').prop('disabled', true);
            Swal.fire({title: 'Enviando orden autorizada a SAP...', allowOutsideClick: false, didOpen: () => Swal.showLoading()});
            $.post("<?= base_url('admin/salesOrdersSAP/sendToSAP') ?>", csrfData({idOrder: $('#idOrder').val()}), function (resSap) {
                updateCsrf(resSap);
                $('#btnGuardarOrder, #btnGuardarYEnviarSAP').prop('disabled', false);
                if (!resSap.error) {
                    Swal.fire('¡Orden creada en SAP!', resSap.message, 'success').then(function () {
                        window.location.href = "<?= base_url('admin/salesOrdersSAP') ?>";
                    });
                } else {
                    Swal.fire('Validación / Error SAP', resSap.message, 'warning');
                }
            }, 'json').fail(function (xhr) {
                $('#btnGuardarOrder, #btnGuardarYEnviarSAP').prop('disabled', false);
                Swal.fire('Error en SAP', xhr.responseText || 'Error de comunicación con Service Layer.', 'error');
            });
            return;
        }

        $('#btnGuardarOrder, #btnGuardarYEnviarSAP').prop('disabled', true);
        Swal.fire({
            title: enviarASAP ? 'Guardando y enviando a SAP...' : 'Guardando borrador...',
            allowOutsideClick: false,
            didOpen: () => Swal.showLoading()
        });

        var formData = new FormData(document.getElementById('formSalesOrderSAP'));
        formData.append($('.txt_csrfname').attr('name'), $('.txt_csrfname').val());

        $.ajax({
            url: "<?= base_url('admin/salesOrdersSAP/save') ?>",
            method: "POST",
            data: formData,
            processData: false,
            contentType: false,
            dataType: "json",
            success: function (res) {
                updateCsrf(res);
                if (res.error) {
                    $('#btnGuardarOrder, #btnGuardarYEnviarSAP').prop('disabled', false);
                    Swal.fire('Error al guardar', res.message, 'error');
                    return;
                }

                $('#idOrder').val(res.idOrder);
                savedState.idOrder = parseInt(res.idOrder, 10) || 0;
                savedOrderStatus = res.status || savedOrderStatus;

                // Si quedó pendiente de autorización (AUT), detener aquí y avisar
                if (res.authRequired) {
                    $('#btnGuardarOrder, #btnGuardarYEnviarSAP').prop('disabled', false);
                    Swal.fire('Pendiente de Autorización', res.message, 'warning').then(function () {
                        window.location.href = "<?= base_url('admin/salesOrdersSAP') ?>";
                    });
                    return;
                }

                if (!enviarASAP) {
                    Swal.fire('¡Guardado!', res.message, 'success').then(function () {
                        window.location.href = "<?= base_url('admin/salesOrdersSAP') ?>";
                    });
                    return;
                }

                $.post("<?= base_url('admin/salesOrdersSAP/sendToSAP') ?>", csrfData({idOrder: res.idOrder}), function (resSap) {
                    updateCsrf(resSap);
                    $('#btnGuardarOrder, #btnGuardarYEnviarSAP').prop('disabled', false);
                    if (!resSap.error) {
                        Swal.fire('¡Orden creada en SAP!', resSap.message, 'success').then(function () {
                            window.location.href = "<?= base_url('admin/salesOrdersSAP') ?>";
                        });
                    } else {
                        Swal.fire(
                            'Borrador guardado, pero SAP bloqueó el envío',
                            resSap.message,
                            'warning'
                        );
                    }
                }, 'json').fail(function (xhr) {
                    $('#btnGuardarOrder, #btnGuardarYEnviarSAP').prop('disabled', false);
                    Swal.fire('Error en SAP', xhr.responseText || 'Error de comunicación con Service Layer.', 'error');
                });
            },
            error: function (jqXHR) {
                $('#btnGuardarOrder, #btnGuardarYEnviarSAP').prop('disabled', false);
                Swal.fire('Error', jqXHR.responseText || 'Error de servidor', 'error');
            }
        });
    }
</script>
<?= $this->endSection() ?>