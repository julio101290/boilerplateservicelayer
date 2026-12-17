<?= $this->include('julio101290\boilerplate\Views\load\select2') ?>
<?= $this->include('julio101290\boilerplate\Views\load\datatables') ?>
<?= $this->extend('julio101290\boilerplate\Views\layout\sweetalert') ?>
<?= $this->extend('julio101290\boilerplate\Views\layout\index') ?>
<?= $this->section('content') ?>

<?php
$canCreateCustomer  = has_permission('customersSAP-create');
$canEditCustomer    = has_permission('customersSAP-edit');
$canEditCreditLimit = has_permission('customersSAP-credit-limit');
?>

<!-- Modal para agregar/editar cliente -->
<div class="modal fade" id="modalCustomer" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-xl" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalCustomerLabel">Cliente SAP</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form id="formCustomer">
                    <input type="hidden" name="isEdit" id="isEdit" value="0">

                    <ul class="nav nav-tabs mb-3" id="customerTabs" role="tablist">
                        <li class="nav-item">
                            <a class="nav-link active" id="tab-general-link" data-toggle="tab" href="#tab-general" role="tab">
                                <i class="fas fa-user"></i> Datos Generales
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" id="tab-fiscal-link" data-toggle="tab" href="#tab-fiscal" role="tab">
                                <i class="fas fa-file-invoice-dollar"></i> Facturación CFDI 4.0 y Dirección Fiscal
                            </a>
                        </li>
                    </ul>

                    <div class="tab-content">
                        <!-- PESTAÑA 1: DATOS GENERALES -->
                        <div class="tab-pane fade show active" id="tab-general" role="tabpanel">
                            <div class="row">
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label for="Series">Serie SAP</label>
                                        <select class="form-control" name="Series" id="Series" style="width: 100%;" disabled>
                                            <option value="">Cargando serie C...</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label for="CardCode">Código Cliente</label>
                                        <input type="text" class="form-control" name="CardCode" id="CardCode" readonly placeholder="Automático (Serie C)">
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label for="CmpPrivate">Tipo de Persona</label>
                                        <select class="form-control" name="CmpPrivate" id="CmpPrivate">
                                            <option value="C">Persona Moral / Empresa</option>
                                            <option value="I">Persona Física / Privado</option>
                                            <option value="E">Gobierno</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label for="Active">Activo</label>
                                        <select class="form-control" name="Active" id="Active">
                                            <option value="Y">Sí</option>
                                            <option value="N">No (Inactivo / Bloqueado)</option>
                                        </select>
                                    </div>
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label for="CardName">Razón Social / Nombre (sin régimen societario CFDI 4.0) *</label>
                                        <input type="text" class="form-control text-uppercase" name="CardName" id="CardName" required>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label for="CardFName">Nombre Comercial / Extranjero</label>
                                        <input type="text" class="form-control" name="CardFName" id="CardFName">
                                    </div>
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label for="GroupCode">Grupo de Cliente</label>
                                        <select class="form-control" name="GroupCode" id="GroupCode" style="width: 100%;">
                                            <option value="">Cargando grupos...</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label for="Currency">Moneda</label>
                                        <select class="form-control" name="Currency" id="Currency" style="width: 100%;">
                                            <option value="">Cargando monedas...</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label for="SlpCode">Vendedor</label>
                                        <select class="form-control" name="SlpCode" id="SlpCode" style="width: 100%;">
                                            <option value="">Cargando vendedores...</option>
                                        </select>
                                    </div>
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label for="Phone1">Teléfono 1</label>
                                        <input type="text" class="form-control" name="Phone1" id="Phone1">
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label for="Phone2">Teléfono 2</label>
                                        <input type="text" class="form-control" name="Phone2" id="Phone2">
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label for="Cellular">Celular</label>
                                        <input type="text" class="form-control" name="Cellular" id="Cellular">
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label for="E_Mail">Correo General</label>
                                        <input type="email" class="form-control" name="E_Mail" id="E_Mail">
                                    </div>
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label for="GroupNum">Condición de Pago</label>
                                        <select class="form-control" name="GroupNum" id="GroupNum" style="width: 100%;">
                                            <option value="">Cargando condiciones...</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label for="ListNum">Lista de Precios</label>
                                        <select class="form-control" name="ListNum" id="ListNum" style="width: 100%;">
                                            <option value="">Cargando listas...</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label for="CreditLine">
                                            Límite de Crédito
                                            <?php if (!$canEditCreditLimit): ?>
                                                <i class="fas fa-lock text-muted ml-1" title="Requiere permiso para modificar límite de crédito"></i>
                                            <?php endif; ?>
                                        </label>
                                        <input type="number"
                                               step="0.01"
                                               min="0"
                                               class="form-control"
                                               name="CreditLine"
                                               id="CreditLine"
                                               value="0"
                                               <?= !$canEditCreditLimit ? 'readonly' : '' ?>>
                                    </div>
                                </div>
                            </div>

                            <!-- Sucursales Asignadas (Multi-Branch) -->
                            <div class="row mt-2" id="cardBranchesAssign">
                                <div class="col-md-12">
                                    <div class="card card-secondary card-outline">
                                        <div class="card-header py-2">
                                            <h6 class="card-title mb-0">Sucursales Asignadas al Cliente</h6>
                                        </div>
                                        <div class="card-body">
                                            <?php if ($canEditCustomer): ?>
                                                <div class="row mb-2">
                                                    <div class="col-md-8">
                                                        <select class="form-control" id="selectBranchAssign" style="width:100%;"></select>
                                                    </div>
                                                    <div class="col-md-4">
                                                        <button type="button" class="btn btn-secondary btn-block" id="btnAddBranch">
                                                            <i class="fas fa-plus"></i> Asignar Sucursal
                                                        </button>
                                                    </div>
                                                </div>
                                            <?php endif; ?>
                                            <div class="table-responsive">
                                                <table class="table table-sm table-bordered mb-0" id="tableBranchesAssign">
                                                    <thead>
                                                        <tr>
                                                            <th width="100">ID Sucursal</th>
                                                            <th>Nombre Sucursal</th>
                                                            <th width="80">Acciones</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody id="tbodyBranchesAssign">
                                                        <tr><td colspan="3" class="text-center">Guarde el cliente primero</td></tr>
                                                    </tbody>
                                                </table>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- PESTAÑA 2: FACTURACIÓN CFDI 4.0 Y DIRECCIÓN FISCAL -->
                        <div class="tab-pane fade" id="tab-fiscal" role="tabpanel">
                            <h6 class="text-primary border-bottom pb-1 mb-3">
                                <i class="fas fa-stamp"></i> Datos Fiscales CFDI 4.0
                            </h6>

                            <div class="row">
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label for="LicTradNum">RFC *</label>
                                        <input type="text" class="form-control text-uppercase" name="LicTradNum" id="LicTradNum" maxlength="13" placeholder="XAXX010101000">
                                    </div>
                                </div>
                                <div class="col-md-5">
                                    <div class="form-group">
                                        <label for="U_B1SYS_FiscRegime">Régimen Fiscal (SAT)</label>
                                        <select class="form-control" name="U_B1SYS_FiscRegime" id="U_B1SYS_FiscRegime" style="width: 100%;">
                                            <option value="">Cargando regímenes...</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label for="U_B1SYS_MainUsage">Uso de CFDI</label>
                                        <select class="form-control" name="U_B1SYS_MainUsage" id="U_B1SYS_MainUsage" style="width: 100%;">
                                            <option value="">Cargando usos...</option>
                                        </select>
                                    </div>
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label for="U_B1SYS_SubjToTax">Objeto de Impuesto</label>
                                        <select class="form-control" name="U_B1SYS_SubjToTax" id="U_B1SYS_SubjToTax" style="width: 100%;">
                                            <option value="02">02 - Sí objeto de impuesto</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label for="PymCode">Forma de Pago / Vía de Pago (OPYM)</label>
                                        <select class="form-control" name="PymCode" id="PymCode" style="width: 100%;">
                                            <option value="">Cargando formas de pago...</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label for="U_EMails">Correos para Envío de Factura (separados por ; )</label>
                                        <input type="text" class="form-control" name="U_EMails" id="U_EMails" placeholder="facturacion@cliente.com;pagos@cliente.com">
                                    </div>
                                </div>
                            </div>

                            <h6 class="text-primary border-bottom pb-1 mt-3 mb-3">
                                <i class="fas fa-map-marker-alt"></i> Dirección Fiscal (Bill-To / FACTURACION)
                            </h6>

                            <div class="row">
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label for="BillAddressName">ID Dirección Fiscal</label>
                                        <input type="text" class="form-control text-uppercase" name="BillAddressName" id="BillAddressName" value="FACTURACION" placeholder="FACTURACION">
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label for="BillZipCode">Código Postal *</label>
                                        <input type="text" class="form-control" name="BillZipCode" id="BillZipCode" maxlength="10" placeholder="Ej. 81200">
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label for="BillStreet">Calle y Número (Street)</label>
                                        <input type="text" class="form-control text-uppercase" name="BillStreet" id="BillStreet" placeholder="Ej. BLVD. ROSENDO G. CASTRO 123">
                                    </div>
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label for="BillStreetNo">No. Exterior (Opcional)</label>
                                        <input type="text" class="form-control text-uppercase" name="BillStreetNo" id="BillStreetNo">
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label for="BillBuilding">No. Interior / Edificio</label>
                                        <input type="text" class="form-control text-uppercase" name="BillBuilding" id="BillBuilding">
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label for="BillBlock">Colonia (Block)</label>
                                        <input type="text" class="form-control text-uppercase" name="BillBlock" id="BillBlock" placeholder="Ej. CENTRO">
                                    </div>
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label for="BillCity">Ciudad / Localidad</label>
                                        <input type="text" class="form-control text-uppercase" name="BillCity" id="BillCity" placeholder="Ej. LOS MOCHIS">
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label for="BillCounty">Municipio / Delegación</label>
                                        <input type="text" class="form-control text-uppercase" name="BillCounty" id="BillCounty" placeholder="Ej. AHOME">
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label for="BillCountry">País</label>
                                        <select class="form-control" name="BillCountry" id="BillCountry" style="width: 100%;">
                                            <option value="MX">MX - México</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label for="BillState">Estado</label>
                                        <select class="form-control" name="BillState" id="BillState" style="width: 100%;">
                                            <option value="">Seleccione estado...</option>
                                        </select>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal"><?= lang('boilerplate.global.close') ?></button>
                <button type="button" class="btn btn-primary" id="btnSaveCustomer"><?= lang('boilerplate.global.save') ?></button>
            </div>
        </div>
    </div>
</div>

<div class="card card-default">
    <div class="card-header">
        <h3 class="card-title">Lista de Clientes SAP</h3>
        <div class="card-tools">
            <?php if ($canCreateCustomer): ?>
                <button class="btn btn-success btn-sm" id="btnNewCustomer">
                    <i class="fas fa-plus"></i> Nuevo Cliente
                </button>
            <?php endif; ?>
        </div>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table id="tableCustomers" class="table table-striped table-hover">
                <thead>
                    <tr>
                        <th width="60">Acciones</th>
                        <th>Código</th>
                        <th>Nombre / Razón Social</th>
                        <th>RFC</th>
                        <th>C.P.</th>
                        <th>Régimen</th>
                        <th>Grupo</th>
                        <th>Teléfono</th>
                        <th>Vendedor</th>
                        <th>Saldo</th>
                        <th>Activo</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>

<?= $this->endSection() ?>

<?= $this->section('js') ?>
<script>
    $(function () {
        var canCreateCustomer  = <?= $canCreateCustomer ? 'true' : 'false' ?>;
        var canEditCustomer    = <?= $canEditCustomer ? 'true' : 'false' ?>;
        var canEditCreditLimit = <?= $canEditCreditLimit ? 'true' : 'false' ?>;

        var caches = {
            series: [],
            groups: [],
            salesPersons: [],
            paymentTerms: [],
            priceLists: [],
            currencies: [],
            branches: [],
            regimenFiscal: [],
            mainUsage: [],
            subjToTax: [],
            paymentMethods: [],
            countries: []
        };

        function setSelectValueSafe($select, val) {
            val = (val !== null && val !== undefined) ? String(val).trim() : '';
            if (val !== '' && $select.find('option[value="' + val.replace(/"/g, '\\"') + '"]').length === 0) {
                $select.append(new Option(val, val));
            }
            $select.val(val).trigger('change');
        }

        function loadSeriesCatalog() {
            return $.getJSON('<?= base_url('admin/servicelayer/customers/getSeriesAjax') ?>', function (data) {
                caches.series = data || [];
                var $s = $('#Series').empty();
                if (caches.series.length > 0) {
                    $.each(caches.series, function (i, item) {
                        var label = item.SeriesName + (item.BeginStr ? ' (Prefijo ' + item.BeginStr + ')' : '');
                        $s.append(new Option(label, item.Series));
                    });
                    $s.val(caches.series[0].Series).prop('disabled', true);
                } else {
                    $s.append(new Option('Sin serie C activa', '')).prop('disabled', true);
                }
            });
        }

        function loadGroupsCatalog() {
            return $.getJSON('<?= base_url('admin/servicelayer/customers/getGroupsAjax') ?>', function (data) {
                caches.groups = data || [];
                var $s = $('#GroupCode').empty().append(new Option('Seleccione grupo...', ''));
                $.each(caches.groups, function (i, item) { $s.append(new Option(item.GroupName, item.GroupCode)); });
            });
        }

        function loadSalesPersonsCatalog() {
            return $.getJSON('<?= base_url('admin/servicelayer/customers/getSalesPersonsAjax') ?>', function (data) {
                caches.salesPersons = data || [];
                var $s = $('#SlpCode').empty().append(new Option('Sin vendedor / Por defecto', ''));
                $.each(caches.salesPersons, function (i, item) { $s.append(new Option(item.SlpName, item.SlpCode)); });
            });
        }

        function loadPaymentTermsCatalog() {
            return $.getJSON('<?= base_url('admin/servicelayer/customers/getPaymentTermsAjax') ?>', function (data) {
                caches.paymentTerms = data || [];
                var $s = $('#GroupNum').empty().append(new Option('Seleccione condición...', ''));
                $.each(caches.paymentTerms, function (i, item) { $s.append(new Option(item.PymntGroup, item.GroupNum)); });
            });
        }

        function loadPriceListsCatalog() {
            return $.getJSON('<?= base_url('admin/servicelayer/customers/getPriceListsAjax') ?>', function (data) {
                caches.priceLists = data || [];
                var $s = $('#ListNum').empty().append(new Option('Seleccione lista...', ''));
                $.each(caches.priceLists, function (i, item) { $s.append(new Option(item.ListNum + ' - ' + item.ListName, item.ListNum)); });
            });
        }

        function loadCurrenciesCatalog() {
            return $.getJSON('<?= base_url('admin/servicelayer/customers/getCurrenciesAjax') ?>', function (data) {
                caches.currencies = data || [];
                var $s = $('#Currency').empty().append(new Option('Seleccione moneda...', ''));
                $.each(caches.currencies, function (i, item) { $s.append(new Option(item.CurrName, item.CurrCode)); });
            });
        }

        function loadRegimenFiscalCatalog() {
            return $.getJSON('<?= base_url('admin/servicelayer/customers/getRegimenFiscalAjax') ?>', function (data) {
                caches.regimenFiscal = data || [];
                var $s = $('#U_B1SYS_FiscRegime').empty().append(new Option('Seleccione régimen fiscal...', ''));
                $.each(caches.regimenFiscal, function (i, item) { $s.append(new Option(item.Name, item.Code)); });
            });
        }

        function loadMainUsageCatalog() {
            return $.getJSON('<?= base_url('admin/servicelayer/customers/getMainUsageAjax') ?>', function (data) {
                caches.mainUsage = data || [];
                var $s = $('#U_B1SYS_MainUsage').empty().append(new Option('Seleccione uso de CFDI...', ''));
                $.each(caches.mainUsage, function (i, item) { $s.append(new Option(item.Name, item.Code)); });
            });
        }

        function loadSubjectToTaxCatalog() {
            return $.getJSON('<?= base_url('admin/servicelayer/customers/getSubjectToTaxAjax') ?>', function (data) {
                caches.subjToTax = data || [];
                var $s = $('#U_B1SYS_SubjToTax').empty();
                $.each(caches.subjToTax, function (i, item) { $s.append(new Option(item.Name, item.Code)); });
                $s.val('02');
            });
        }

        function loadPaymentMethodsCatalog() {
            return $.getJSON('<?= base_url('admin/servicelayer/customers/getPaymentMethodsAjax') ?>', function (data) {
                caches.paymentMethods = data || [];
                var $s = $('#PymCode').empty().append(new Option('Seleccione forma de pago...', ''));
                $.each(caches.paymentMethods, function (i, item) { $s.append(new Option(item.Name, item.Code)); });
            });
        }

        function loadCountriesCatalog() {
            return $.getJSON('<?= base_url('admin/servicelayer/customers/getCountriesAjax') ?>', function (data) {
                caches.countries = data || [];
                var $s = $('#BillCountry').empty();
                $.each(caches.countries, function (i, item) { $s.append(new Option(item.Name, item.Code)); });
                $s.val('MX');
            });
        }

        function loadStatesCatalog(country, selectedState) {
            country = country || 'MX';
            return $.getJSON('<?= base_url('admin/servicelayer/customers/getStatesAjax') ?>', {country: country}, function (data) {
                var $s = $('#BillState').empty().append(new Option('Seleccione estado...', ''));
                $.each(data || [], function (i, item) {
                    $s.append(new Option(item.Name, item.Code));
                });
                if (selectedState) {
                    setSelectValueSafe($s, selectedState);
                }
            });
        }

        function loadBranchesCatalog() {
            return $.getJSON('<?= base_url('admin/servicelayer/customers/getBranchesAjax') ?>', function (data) {
                caches.branches = data || [];
                var $s = $('#selectBranchAssign').empty().append(new Option('Seleccione sucursal para asignar...', ''));
                if (caches.branches.length === 0) {
                    $('#cardBranchesAssign').hide();
                } else {
                    $('#cardBranchesAssign').show();
                    $.each(caches.branches, function (i, item) {
                        $s.append(new Option(item.BPLId + ' - ' + item.BPLName, item.BPLId));
                    });
                }
            });
        }

        // Carga inicial de catálogos
        loadSeriesCatalog();
        loadGroupsCatalog();
        loadSalesPersonsCatalog();
        loadPaymentTermsCatalog();
        loadPriceListsCatalog();
        loadCurrenciesCatalog();
        loadRegimenFiscalCatalog();
        loadMainUsageCatalog();
        loadSubjectToTaxCatalog();
        loadPaymentMethodsCatalog();
        loadCountriesCatalog();
        loadStatesCatalog('MX');
        loadBranchesCatalog();

        // Cascada País -> Estado
        $('#BillCountry').on('change', function () {
            if ($(this).data('skip-state-reload')) {
                return;
            }
            loadStatesCatalog($(this).val() || 'MX');
        });

        // DataTable de Clientes
        var tableCustomers = $('#tableCustomers').DataTable({
            processing: true,
            serverSide: true,
            responsive: true,
            autoWidth: false,
            order: [[1, 'asc']],
            ajax: {
                url: '<?= base_url('admin/servicelayer/customers') ?>',
                method: 'GET',
                dataType: 'json',
                dataSrc: function (json) {
                    return json.data || [];
                }
            },
            columnDefs: [
                {targets: 0, orderable: false, searchable: false, width: '60px'},
                {targets: 9, className: 'text-right'}
            ],
            columns: [
                {
                    data: null,
                    defaultContent: '',
                    render: function (data, type, row) {
                        var cardCode = $('<div>').text(row.CardCode || '').html();
                        var icon = canEditCustomer ? 'fa-edit' : 'fa-eye';
                        var btnClass = canEditCustomer ? 'btn-warning' : 'btn-info';
                        var title = canEditCustomer ? 'Editar' : 'Ver';
                        return `
                        <div class="btn-group" role="group">
                            <button class="btn ${btnClass} btn-sm btnEditCustomer" data-cardcode="${cardCode}" title="${title}">
                                <i class="fas ${icon}"></i>
                            </button>
                        </div>`;
                    }
                },
                {data: 'CardCode'},
                {data: 'CardName'},
                {data: 'LicTradNum', defaultContent: ''},
                {data: 'ZipCode', defaultContent: ''},
                {data: 'Regimen', defaultContent: ''},
                {data: 'GroupName', defaultContent: ''},
                {data: 'Phone1', defaultContent: ''},
                {data: 'SlpName', defaultContent: ''},
                {
                    data: 'Balance',
                    render: function (data, type, row) {
                        return (data || '0.00') + (row.Currency ? ' ' + row.Currency : '');
                    }
                },
                {
                    data: 'Active',
                    render: function (data) {
                        return data === 'Y'
                            ? '<span class="badge badge-success">Sí</span>'
                            : '<span class="badge badge-danger">No</span>';
                    }
                }
            ],
            language: {
                processing: 'Cargando...',
                search: 'Buscar:',
                lengthMenu: 'Mostrar _MENU_ registros',
                info: 'Mostrando _START_ a _END_ de _TOTAL_ clientes',
                infoEmpty: 'Mostrando 0 a 0 de 0 clientes',
                infoFiltered: '(filtrado de _MAX_ registros totales)',
                zeroRecords: 'No se encontraron clientes',
                emptyTable: 'No hay clientes disponibles',
                paginate: {
                    first: 'Primero',
                    previous: 'Anterior',
                    next: 'Siguiente',
                    last: 'Último'
                }
            }
        });

        // Nuevo Cliente (siempre con Serie C automática)
        $('#btnNewCustomer').on('click', function () {
            if (!canCreateCustomer) {
                return;
            }

            $('#formCustomer')[0].reset();
            $('#isEdit').val('0');
            $('#tab-general-link').tab('show');

            if (caches.series.length > 0) {
                $('#Series').val(caches.series[0].Series).prop('disabled', true);
            }
            $('#CardCode').val('').prop('readonly', true).attr('placeholder', 'Automático (Serie C)');
            $('#CmpPrivate').val('C');
            $('#Active').val('Y');
            $('#GroupCode, #Currency, #SlpCode, #GroupNum, #ListNum, #U_B1SYS_FiscRegime, #U_B1SYS_MainUsage, #PymCode').val('').trigger('change');
            $('#U_B1SYS_SubjToTax').val('02').trigger('change');
            $('#CreditLine').val('0').prop('readonly', !canEditCreditLimit);

            $('#BillAddressName').val('FACTURACION').prop('readonly', false);
            $('#BillCountry').data('skip-state-reload', true).val('MX').trigger('change').data('skip-state-reload', false);
            loadStatesCatalog('MX');

            $('#tbodyBranchesAssign').html('<tr><td colspan="3" class="text-center">Guarde el cliente primero</td></tr>');
            $('#btnSaveCustomer').show();
            $('#modalCustomerLabel').text('Nuevo Cliente SAP (Serie C)');
            $('#modalCustomer').modal('show');
        });

        // Editar / Ver Cliente
        $('#tableCustomers tbody').on('click', '.btnEditCustomer', function () {
            var cardCode = $(this).attr('data-cardcode');
            if (!cardCode) {
                Swal.fire('Error', 'Código de cliente no válido', 'error');
                return;
            }

            $.when(
                caches.series.length === 0 ? loadSeriesCatalog() : true,
                caches.groups.length === 0 ? loadGroupsCatalog() : true,
                caches.salesPersons.length === 0 ? loadSalesPersonsCatalog() : true,
                caches.paymentTerms.length === 0 ? loadPaymentTermsCatalog() : true,
                caches.priceLists.length === 0 ? loadPriceListsCatalog() : true,
                caches.currencies.length === 0 ? loadCurrenciesCatalog() : true,
                caches.regimenFiscal.length === 0 ? loadRegimenFiscalCatalog() : true,
                caches.mainUsage.length === 0 ? loadMainUsageCatalog() : true,
                caches.subjToTax.length === 0 ? loadSubjectToTaxCatalog() : true,
                caches.paymentMethods.length === 0 ? loadPaymentMethodsCatalog() : true,
                caches.countries.length === 0 ? loadCountriesCatalog() : true,
                caches.branches.length === 0 ? loadBranchesCatalog() : true
            ).done(function () {
                $.ajax({
                    url: '<?= base_url('admin/servicelayer/customers/getCustomer') ?>',
                    method: 'GET',
                    data: {cardCode: cardCode},
                    dataType: 'json',
                    success: function (resp) {
                        if (!resp.CardCode) {
                            Swal.fire('Error', resp.message || 'No se pudo obtener el cliente', 'error');
                            return;
                        }

                        $('#isEdit').val('1');
                        $('#tab-general-link').tab('show');

                        setSelectValueSafe($('#Series'), resp.Series || (caches.series[0]?.Series || ''));
                        $('#Series').prop('disabled', true);
                        $('#CardCode').val(resp.CardCode).prop('readonly', true);
                        $('#CmpPrivate').val(resp.CmpPrivate || 'C');
                        $('#Active').val(resp.Active || 'Y');
                        $('#CardName').val(resp.CardName || '');
                        $('#CardFName').val(resp.CardFName || '');
                        $('#Phone1').val(resp.Phone1 || '');
                        $('#Phone2').val(resp.Phone2 || '');
                        $('#Cellular').val(resp.Cellular || '');
                        $('#E_Mail').val(resp.E_Mail || '');
                        $('#CreditLine').val(resp.CreditLine || 0).prop('readonly', !(canEditCustomer && canEditCreditLimit));

                        setSelectValueSafe($('#GroupCode'), resp.GroupCode);
                        setSelectValueSafe($('#Currency'), resp.Currency);
                        setSelectValueSafe($('#SlpCode'), resp.SlpCode);
                        setSelectValueSafe($('#GroupNum'), resp.GroupNum);
                        setSelectValueSafe($('#ListNum'), resp.ListNum);

                        // Fiscales CFDI 4.0
                        $('#LicTradNum').val(resp.LicTradNum || '');
                        setSelectValueSafe($('#U_B1SYS_FiscRegime'), resp.U_B1SYS_FiscRegime);
                        setSelectValueSafe($('#U_B1SYS_MainUsage'), resp.U_B1SYS_MainUsage);
                        setSelectValueSafe($('#U_B1SYS_SubjToTax'), resp.U_B1SYS_SubjToTax || '02');
                        setSelectValueSafe($('#PymCode'), resp.PymCode);
                        $('#U_EMails').val(resp.U_EMails || '');

                        // Dirección Fiscal
                        $('#BillAddressName').val(resp.BillAddressName || 'FACTURACION').prop('readonly', true);
                        $('#BillZipCode').val(resp.BillZipCode || '');
                        $('#BillStreet').val(resp.BillStreet || '');
                        $('#BillStreetNo').val(resp.BillStreetNo || '');
                        $('#BillBuilding').val(resp.BillBuilding || '');
                        $('#BillBlock').val(resp.BillBlock || '');
                        $('#BillCity').val(resp.BillCity || '');
                        $('#BillCounty').val(resp.BillCounty || '');

                        var country = resp.BillCountry || 'MX';
                        $('#BillCountry').data('skip-state-reload', true);
                        setSelectValueSafe($('#BillCountry'), country);
                        $('#BillCountry').data('skip-state-reload', false);
                        loadStatesCatalog(country, resp.BillState || '');

                        if (caches.branches.length > 0) {
                            loadCustomerBranches(resp.CardCode);
                        }

                        if (canEditCustomer) {
                            $('#btnSaveCustomer').show();
                            $('#modalCustomerLabel').text('Editar Cliente: ' + resp.CardCode);
                        } else {
                            $('#btnSaveCustomer').hide();
                            $('#modalCustomerLabel').text('Detalle de Cliente: ' + resp.CardCode);
                        }

                        $('#modalCustomer').modal('show');
                    },
                    error: function () {
                        Swal.fire('Error', 'Error de comunicación al cargar el cliente', 'error');
                    }
                });
            });
        });

        // Guardar Cliente (Alta con Serie C / Edición)
        $('#btnSaveCustomer').on('click', function () {
            var isEdit = $('#isEdit').val() === '1';
            var cardName = ($('#CardName').val() || '').trim();
            var zipCode = ($('#BillZipCode').val() || '').trim();
            var country = $('#BillCountry').val() || 'MX';

            if (!isEdit && !canCreateCustomer) {
                Swal.fire('Sin permiso', 'No tienes permiso para crear clientes', 'warning');
                return;
            }
            if (isEdit && !canEditCustomer) {
                Swal.fire('Sin permiso', 'No tienes permiso para editar clientes', 'warning');
                return;
            }

            if (cardName === '') {
                $('#tab-general-link').tab('show');
                Swal.fire('Atención', 'La Razón Social / Nombre es obligatoria', 'warning');
                return;
            }

            if (zipCode !== '' && country === 'MX' && !/^\d{5}$/.test(zipCode)) {
                $('#tab-fiscal-link').tab('show');
                Swal.fire('Atención', 'El Código Postal en México debe tener 5 dígitos', 'warning');
                return;
            }

            var $btn = $(this);
            $btn.prop('disabled', true);

            $.ajax({
                url: '<?= base_url('admin/servicelayer/customers/save') ?>',
                method: 'POST',
                data: $('#formCustomer').serialize(),
                dataType: 'json',
                success: function (resp) {
                    if (resp.status === 200 || resp.status === 201) {
                        $('#modalCustomer').modal('hide');
                        Swal.fire({
                            toast: true,
                            position: 'top-end',
                            icon: 'success',
                            title: resp.message || 'Operación exitosa',
                            showConfirmButton: false,
                            timer: 2500
                        });
                        tableCustomers.ajax.reload(null, false);
                    } else {
                        Swal.fire('Error', resp.message || 'Error al guardar', 'error');
                    }
                },
                error: function (xhr) {
                    var msg = xhr.responseJSON?.message || 'Error de red';
                    Swal.fire('Error', msg, 'error');
                },
                complete: function () {
                    $btn.prop('disabled', false);
                }
            });
        });

        // ===== GESTIÓN DE SUCURSALES ASIGNADAS =====
        function loadCustomerBranches(cardCode) {
            $.ajax({
                url: '<?= base_url('admin/servicelayer/customers/getCustomerBranches') ?>',
                method: 'GET',
                data: {cardCode: cardCode},
                dataType: 'json',
                success: function (resp) {
                    var tbody = $('#tbodyBranchesAssign').empty();
                    if (!resp || resp.length === 0) {
                        tbody.append('<tr><td colspan="3" class="text-center">Sin sucursales asignadas</td></tr>');
                        return;
                    }
                    $.each(resp, function (i, b) {
                        var actionBtn = canEditCustomer
                            ? '<button type="button" class="btn btn-danger btn-sm btnRemoveBranch" data-bplid="' + b.BPLId + '"><i class="fas fa-trash"></i></button>'
                            : '-';
                        tbody.append(
                            '<tr>' +
                            '<td>' + b.BPLId + '</td>' +
                            '<td>' + $('<div>').text(b.BPLName || '').html() + '</td>' +
                            '<td class="text-center">' + actionBtn + '</td>' +
                            '</tr>'
                        );
                    });
                }
            });
        }

        $('#btnAddBranch').on('click', function () {
            if (!canEditCustomer) {
                return;
            }
            if ($('#isEdit').val() !== '1') {
                Swal.fire('Atención', 'Primero guarda el cliente para asignar sucursales', 'warning');
                return;
            }
            var cardCode = $('#CardCode').val();
            var bplId = $('#selectBranchAssign').val();
            if (!bplId) {
                Swal.fire('Atención', 'Selecciona una sucursal para asignar', 'warning');
                return;
            }

            $.ajax({
                url: '<?= base_url('admin/servicelayer/customers/addCustomerBranch') ?>',
                method: 'POST',
                data: {CardCode: cardCode, BPLId: bplId},
                dataType: 'json',
                success: function (resp) {
                    if (resp.status === 200) {
                        loadCustomerBranches(cardCode);
                        $('#selectBranchAssign').val('').trigger('change');
                    } else {
                        Swal.fire('Error', resp.message || 'Error al asignar sucursal', 'error');
                    }
                },
                error: function (xhr) {
                    Swal.fire('Error', xhr.responseJSON?.message || 'Error al asignar sucursal', 'error');
                }
            });
        });

        $(document).off('click', '#tbodyBranchesAssign .btnRemoveBranch').on('click', '#tbodyBranchesAssign .btnRemoveBranch', function (e) {
            e.preventDefault();
            if (!canEditCustomer) {
                return;
            }
            var cardCode = $('#CardCode').val();
            var bplId = $(this).attr('data-bplid');

            $.ajax({
                url: '<?= base_url('admin/servicelayer/customers/removeCustomerBranch') ?>',
                method: 'POST',
                data: {CardCode: cardCode, BPLId: bplId},
                dataType: 'json',
                success: function (resp) {
                    if (resp.status === 200) {
                        loadCustomerBranches(cardCode);
                    } else {
                        Swal.fire('Error', resp.message || 'Error al remover sucursal', 'error');
                    }
                },
                error: function (xhr) {
                    Swal.fire('Error', xhr.responseJSON?.message || 'Error al remover sucursal', 'error');
                }
            });
        });

        $('#modalCustomer').draggable({
            handle: '.modal-header'
        });
    });
</script>
<?= $this->endSection() ?>
