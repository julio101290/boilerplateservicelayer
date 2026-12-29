<?php

$routes->group('admin', function ($routes) {

    $routes->resource('sapservicelayer', [
        'filter' => 'permission:servicelayer-permission',
        'controller' => 'SapservicelayerController',
        'namespace' => 'julio101290\boilerplateservicelayer\Controllers'
    ]);

    $routes->post('sapservicelayer/save'
            , 'SapservicelayerController::save'
            , ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    $routes->post('sapservicelayer/getSapservicelayer'
            , 'SapservicelayerController::getSapservicelayer'
            , ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    $routes->resource('user_sap_link', [
        'filter' => 'permission:user_sap_link-permission',
        'controller' => 'user_sap_linkController',
        'namespace' => 'julio101290\boilerplateservicelayer\Controllers',
        'except' => 'show'
    ]);

    $routes->post('user_sap_link/save'
            , 'User_sap_linkController::save'
            , ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    $routes->post('sapservicelayer/getUsersSAPAjax'
            , 'User_sap_linkController::usersSAPSelect2'
            , ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    $routes->post('sapservicelayer/getUsersAjax'
            , 'User_sap_linkController::getUsersAjaxSelect2'
            , ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    $routes->post('user_sap_link/getUser_sap_link'
            , 'User_sap_linkController::getUser_sap_link'
            , ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    $routes->resource('servicelayer/getauthreq', [
        'filter' => 'permission:reqauth-permission',
        'controller' => 'RequisitionAuthController',
        'namespace' => 'julio101290\boilerplateservicelayer\Controllers'
    ]);

    $routes->post('servicelayer/authorizeReq'
            , 'RequisitionAuthController::authorizeReq'
            , ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    $routes->post('servicelayer/authorizeReq',
            'ServiceLayerController::authorizeReq',
            [
                'filter' => 'permission:authorize-permission',
                'namespace' => 'julio101290\boilerplateservicelayer\Controllers'
            ]
    );

    $routes->post('servicelayer/deauthorizeReq',
            'ServiceLayerController::deauthorizeReq',
            [
                'filter' => 'permission:authorize-permission',
                'namespace' => 'julio101290\boilerplateservicelayer\Controllers'
            ]
    );

    $routes->post('servicelayer/showlistProductsReq',
            'RequisitionAuthController::showReqItems',
            [
                'namespace' => 'julio101290\boilerplateservicelayer\Controllers'
            ]
    );

    // Purchase Orders (mismo esquema que RequisitionAuth)
    $routes->resource('servicelayer/getauthpo', [
        'filter' => 'permission:poauth-permission', // cambia el permiso si quieres otro
        'controller' => 'PurchaseAuthController',
        'namespace' => 'julio101290\boilerplateservicelayer\Controllers'
    ]);

    // Autorizar Purchase Order (PATCH via controlador)
    $routes->post('servicelayer/authorizePO',
            'PurchaseAuthController::authorizeOrder',
            [
                'namespace' => 'julio101290\boilerplateservicelayer\Controllers'
            ]
    );

    $routes->post('servicelayer/deauthorizeOrder',
            'PurchaseAuthController::deauthorizeOrder',
            [
                'namespace' => 'julio101290\boilerplateservicelayer\Controllers'
            ]
    );

    // Obtener/mostrar líneas del PO (DataTables / modal)
    $routes->post('servicelayer/showlistProductsPO',
            'PurchaseAuthController::showPOItems',
            [
                'namespace' => 'julio101290\boilerplateservicelayer\Controllers'
            ]
    );

    // Select2 users (reutiliza el método getUsersAjaxSelect2 si lo tienes)
    $routes->post('servicelayer/getUsersAjaxSelect2',
            'PurchaseOrderAuthController::getUsersAjaxSelect2',
            [
                'namespace' => 'julio101290\boilerplateservicelayer\Controllers'
            ]
    );

    // Purchase Orders (mismo esquema que RequisitionAuth)
    $routes->resource('servicelayer/pricelistsap', [
        'filter' => 'permission:listprice-permission', // cambia el permiso si quieres otro
        'controller' => 'PricelistController',
        'namespace' => 'julio101290\boilerplateservicelayer\Controllers'
    ]);

    // Select2 users (reutiliza el método getUsersAjaxSelect2 si lo tienes)
    $routes->post('servicelayer/loaddatatable',
            'PricelistController::loadDatatable',
            [
                'namespace' => 'julio101290\boilerplateservicelayer\Controllers'
            ]
    );

    $routes->resource('link_sap_branchoffice', [
        'filter' => 'permission:link_sap_branchoffice-permission',
        'controller' => 'link_sap_branchofficeController',
        'namespace' => 'julio101290\boilerplateservicelayer\Controllers',
        'except' => 'show'
    ]);

    $routes->post('link_sap_branchoffice/save'
            , 'Link_sap_branchofficeController::save',
            [
                'namespace' => 'julio101290\boilerplateservicelayer\Controllers'
            ]
    );

    $routes->post('link_sap_branchoffice/getLink_sap_branchoffice'
            , 'Link_sap_branchofficeController::getLink_sap_branchoffice',
            [
                'namespace' => 'julio101290\boilerplateservicelayer\Controllers'
            ]
    );

    // Select2 users (reutiliza el método getUsersAjaxSelect2 si lo tienes)
    $routes->post('branchoffice/getBranchOfficeSAPAjax',
            'Link_sap_branchofficeController::getSucursalesAjax',
            [
                'namespace' => 'julio101290\boilerplateservicelayer\Controllers'
            ]
    );

    $routes->get('servicelayer/analizadorSAPXML',
            'CFDISAPController::analizadorCFDI',
            ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    $routes->get('servicelayer/analizadorSAPXML',
            'CFDISAPController::analizadorCFDI',
            [
                'namespace' => 'julio101290\boilerplateservicelayer\Controllers',
                'filter' => 'permission:analizadorCFDI-permission'
            ]
    );

    // Para procesar el archivo Excel
    $routes->post('servicelayer/procesarAnalisisCFDI',
            'CFDISAPController::procesarAnalisisCFDI',
            ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    $routes->get('refundsauth',
            'RefundsAuthController::index',
            [
                'namespace' => 'julio101290\boilerplateservicelayer\Controllers',
                'filter' => 'permission:refundsauth-permission',
            ]
    );

    $routes->get('servicelayer/refundsauth',
            'RefundsAuthController::index',
            [
                'namespace' => 'julio101290\boilerplateservicelayer\Controllers',
            ]
    );

    //$routes->get('refundsauth', 'RefundsAuthController::index');
    $routes->post('servicelayer/refundsauth/authorizeVoucher'
            , 'RefundsAuthController::authorizeVoucher'
            , [
        'namespace' => 'julio101290\boilerplateservicelayer\Controllers',
            ]
    );

    $routes->post('servicelayer/refundsauth/showVoucherDetails'
            , 'RefundsAuthController::showVoucherDetails'
            , [
        'namespace' => 'julio101290\boilerplateservicelayer\Controllers',
            ]
    );

    /**
     * Refunds
     */
    $routes->get('servicelayer/listRefunds'
            , 'RefundsController::index'
            , ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    $routes->get('servicelayer/newRefund'
            , 'RefundsController::newRefund'
            , ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    $routes->post('servicelayer/refunds/sendToSAP'
            , 'RefundsController::sendToSAP'
            , [
        'namespace' => 'julio101290\boilerplateservicelayer\Controllers',
        'filter' => 'permission:refundssendsap-permission'
            ]
    );

    $routes->post('servicelayer/refunds/notifyVoucher'
            , 'RefundsController::notifyVoucher'
            , [
        'namespace' => 'julio101290\boilerplateservicelayer\Controllers',
        'filter' => 'permission:refundsnotify-permission'
            ]
    );

    $routes->post('servicelayer/refunds/authorizeVoucher'
            , 'RefundsController::authorizeVoucher'
            , [
        'namespace' => 'julio101290\boilerplateservicelayer\Controllers',
        'filter' => 'permission:refundsauth-permission'
            ]
    );

    $routes->post('servicelayer/refunds/rejectVoucher'
            , 'RefundsController::rejectVoucher'
            , [
        'namespace' => 'julio101290\boilerplateservicelayer\Controllers',
        'filter' => 'permission:refundsauth-permission'
            ]
    );

    $routes->post('servicelayer/refunds/payRefundInvoicesSAP'
            , 'RefundsController::payRefundInvoicesSAP'
            , [
        'namespace' => 'julio101290\boilerplateservicelayer\Controllers',
        'filter' => 'permission:refundspay-permission'
            ]
    );

    $routes->post('servicelayer/refunds/payRefundToEmployeeSAP'
            , 'RefundsController::payRefundToEmployeeSAP'
            , [
        'namespace' => 'julio101290\boilerplateservicelayer\Controllers',
        'filter' => 'permission:refundspay-permission'
            ]
    );

    $routes->post('servicelayer/refunds/showVoucherDetails'
            , 'RefundsController::showVoucherDetails'
            , ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    $routes->post('refunds/cancelSAP', 'RefundsController::cancelRefundSAP'
            , ['namespace' => 'julio101290\boilerplateservicelayer\Controllers'
        , 'filter' => 'permission:refundscancelsap-permission'
    ]);

    // ==========================================
    // REEMBOLSOS / COMPROBANTES (REFUNDSAUTH)
    // ==========================================
    $routes->group('servicelayer/refundsauth', [
        'namespace' => 'julio101290\boilerplateservicelayer\Controllers',
        'filter' => 'permission:refundsauth-permission'
            ], function ($routes) {
                $routes->get('/', 'RefundsAuthController::index');
                $routes->get('getAuthorized', 'RefundsAuthController::getAuthorized');
                $routes->post('authorizeVoucher', 'RefundsAuthController::authorizeVoucher');
                $routes->post('unauthorizeVoucher', 'RefundsAuthController::unauthorizeVoucher');
                $routes->post('showVoucherDetails', 'RefundsAuthController::showVoucherDetails');
            });

    $routes->post('servicelayer/refunds/getUser_sap_link'
            , 'RefundsController::getUser_sap_link'
            , ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    $routes->post('servicelayer/refunds/save'
            , 'RefundsController::save'
            , ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    $routes->get('servicelayer/refunds/delete/(:num)'
            , 'RefundsController::delete/$1'
            , ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    $routes->post('servicelayer/refunds/getUsersAjaxSelect2'
            , 'RefundsController::getUsersAjaxSelect2'
            , ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    $routes->post('brachofficeSAP/getBranchofficeAjax'
            , 'BranchofficesController::getBranchofficeAjax'
            , ['namespace' => 'julio101290\boilerplatebranchoffice\Controllers']
    );

    $routes->post('sapBranchOffice/getBranchOfficesAjax'
            , 'SapBranchofficeController::getBranchofficeAjax'
            , ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    $routes->post('SAPEmployess/getSAPEmployeAjax'
            , 'SapEmployeesController::getEmployeesAjax'
            , ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    // EmployeeSAPController

    $routes->get('servicelayer/employees', 'EmployeeSAPController::index', ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']);
    $routes->get('servicelayer/employees/getBranchesAjax', 'EmployeeSAPController::getBranchesAjax', ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']);
    $routes->get('servicelayer/employees/getEmployee/(:num)', 'EmployeeSAPController::getEmployee/$1', ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']);
    $routes->post('servicelayer/employees/save', 'EmployeeSAPController::save', ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']);
    $routes->post('servicelayer/employees/getEmployeesAjaxSelect2', 'EmployeeSAPController::getEmployeesAjaxSelect2', ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']);
    $routes->get('servicelayer/employees/getDepartmentsAjax', 'EmployeeSAPController::getDepartmentsAjax', ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']);
    $routes->get('servicelayer/employees/getPositionsAjax', 'EmployeeSAPController::getPositionsAjax', ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']);
    // Roles de empleados
    $routes->get('servicelayer/employees/getEmployeeRoles/(:num)', 'EmployeeSAPController::getEmployeeRoles/$1', ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']);
    $routes->post('servicelayer/employees/getRolesAjaxSelect2', 'EmployeeSAPController::getRolesAjaxSelect2', ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']);
    $routes->post('servicelayer/employees/addEmployeeRole', 'EmployeeSAPController::addEmployeeRole', ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']);
    $routes->post('servicelayer/employees/updateEmployeeRole', 'EmployeeSAPController::updateEmployeeRole', ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']);
    $routes->delete('servicelayer/employees/removeEmployeeRole/(:num)/(:any)', 'EmployeeSAPController::removeEmployeeRole/$1/$2', ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']);

    // Múltiples sucursales
    $routes->get('servicelayer/employees/getEmployeeBranches/(:num)', 'EmployeeSAPController::getEmployeeBranches/$1', ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']);
    $routes->post('servicelayer/employees/addEmployeeBranch', 'EmployeeSAPController::addEmployeeBranch', ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']);
    $routes->delete('servicelayer/employees/removeEmployeeBranch/(:num)/(:num)', 'EmployeeSAPController::removeEmployeeBranch/$1/$2', ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']);

    $routes->get('servicelayer/employees/getDepartmentsAjax', 'EmployeeSAPController::getDepartmentsAjax', ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']);
    $routes->get('servicelayer/employees/getPositionsAjax', 'EmployeeSAPController::getPositionsAjax', ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']);

    // ==========================================
    // RUTAS PARA ARTÍCULOS SAP (OITM)
    // ==========================================
    // Consulta rápida vía ODBC para Select2 general
    $routes->post('SAPMaterials/getSAPMaterialAjax'
            , 'SapMaterialController::getItemsAjax'
            , ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    // Listado y AJAX para Datatables (con filtro de grupo)
    $routes->get('servicelayer/materials'
            , 'SapMaterialController::index'
            , [
        'filter' => 'permission:SAPMaterials-permission',
        'namespace' => 'julio101290\boilerplateservicelayer\Controllers'
            ]
    );

    // Consecutivo automático con 5 ceros (ej. RMM -> RMM00003)
    $routes->get('servicelayer/materials/getNextItemCode/(:segment)'
            , 'SapMaterialController::getNextItemCode/$1'
            , ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    // Catálogo de Grupos de Artículos (OITB) para los Select2 (Filtro y Modal)
    $routes->get('servicelayer/materials/getItemGroupsAjax'
            , 'SapMaterialController::getItemGroupsAjax'
            , ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    // Obtener datos del artículo para editar
    $routes->get('servicelayer/materials/getMaterial/(:segment)'
            , 'SapMaterialController::getMaterial/$1'
            , ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    // Guardar / Actualizar en Service Layer
    $routes->post('servicelayer/materials/save'
            , 'SapMaterialController::save'
            , ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    // Búsqueda AJAX para selects dentro de otros formularios
    $routes->post('servicelayer/materials/getMaterialsAjaxSelect2'
            , 'SapMaterialController::getItemsAjax'
            , ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    // Catálogo de Unidades de Medida (OUOM) para Select2
    $routes->get('servicelayer/materials/getUnitsAjax'
            , 'SapMaterialController::getUnitsAjax'
            , ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    // =========================================================================
    // RUTAS PARA AUTORIZACIÓN DE ALMACENES SAP (@AUTORIZACOMPRA / AutCompra)
    // =========================================================================
    // Listado y AJAX para DataTables
    $routes->get('servicelayer/sapuserauthwh',
            'SapUserAuthWHController::index',
            [
                'filter' => 'permission:SAPUserAuthWH-permission',
                'namespace' => 'julio101290\boilerplateservicelayer\Controllers'
            ]
    );

    // Obtener cabecera y detalle por código de almacén para edición
    $routes->get('servicelayer/sapuserauthwh/getAuthWH/(:segment)',
            'SapUserAuthWHController::getAuthWH/$1',
            ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    // Catálogo de Almacenes SAP (OWHS) para Select2
    $routes->get('servicelayer/sapuserauthwh/getWarehousesAjax',
            'SapUserAuthWHController::getWarehousesAjax',
            ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    // Catálogo de Usuarios SAP (OUSR) para Select2 en el detalle
    $routes->get('servicelayer/sapuserauthwh/getSapUsersAjax',
            'SapUserAuthWHController::getSapUsersAjax',
            ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    // Guardar / Actualizar UDO en Service Layer (Cabecera y líneas)
    $routes->post('servicelayer/sapuserauthwh/save',
            'SapUserAuthWHController::save',
            ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    // Eliminar registro UDO por código de almacén
    $routes->post('servicelayer/sapuserauthwh/delete/(:segment)',
            'SapUserAuthWHController::delete/$1',
            ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    // =========================================================================
    // RUTAS PARA USUARIOS Y ALMACENES SAP (@USUARIOALMACEN / UsuarioAlmacen)
    // =========================================================================
    // Listado y AJAX para DataTables
    $routes->get('servicelayer/sapuserwh',
            'SapUserWHController::index',
            [
                'filter' => 'permission:SAPUserWH-permission',
                'namespace' => 'julio101290\boilerplateservicelayer\Controllers'
            ]
    );

    // Obtener cabecera y detalle por DocEntry para edición
    $routes->get('servicelayer/sapuserwh/getUserWH/(:segment)',
            'SapUserWHController::getUserWH/$1',
            ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    // Catálogo de Empleados SAP (OHEM) para Select2 en la cabecera
    $routes->get('servicelayer/sapuserwh/getEmployeesAjax',
            'SapUserWHController::getEmployeesAjax',
            ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    // Catálogo de Almacenes SAP (OWHS) para Select2 en el detalle
    $routes->get('servicelayer/sapuserwh/getWarehousesAjax',
            'SapUserWHController::getWarehousesAjax',
            ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    // Guardar / Actualizar UDO en Service Layer (Cabecera y líneas)
    $routes->post('servicelayer/sapuserwh/save',
            'SapUserWHController::save',
            ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    // Eliminar registro UDO por DocEntry
    $routes->post('servicelayer/sapuserwh/delete/(:segment)',
            'SapUserWHController::delete/$1',
            ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    // =========================================================================
    // RUTAS PARA CORRECCIÓN DE ODÓMETRO / HORÓMETRO (OIGE / IGE1 / InventoryGenExits)
    // =========================================================================
    // Vista principal del módulo
    $routes->get('servicelayer/sapodometro',
            'SapOdometroController::index',
            [
                'filter' => 'permission:SAPOdometro-permission',
                'namespace' => 'julio101290\boilerplateservicelayer\Controllers'
            ]
    );

    // Búsqueda de líneas de salida por DocNum y OcrCode (ODBC)
    $routes->get('servicelayer/sapodometro/searchLines',
            'SapOdometroController::searchLines',
            ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    // Actualización de U_Odometro en SAP vía Service Layer (PATCH)
    $routes->post('servicelayer/sapodometro/update',
            'SapOdometroController::update',
            ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    // FACTURA DE PROVEEDOR
    $routes->resource('vendorInvoice', [
        'filter' => 'permission:vendorinvoice-permission',
        'controller' => 'VendorInvoiceController',
        'except' => 'show',
        'namespace' => 'julio101290\boilerplateservicelayer\Controllers',
    ]);

    $routes->get('newVendorInvoice',
            'VendorInvoiceController::newVendorInvoice',
            ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    $routes->get('editVendorInvoice/(:any)',
            'VendorInvoiceController::editVendorInvoice/$1',
            ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    $routes->get('fromXMLVendorInvoice/(:any)',
            'VendorInvoiceController::fromXMLVendorInvoice/$1',
            ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    $routes->post('vendorInvoice/save',
            'VendorInvoiceController::save',
            ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    $routes->post('vendorInvoice/getLastCode',
            'VendorInvoiceController::getLastCode',
            ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    $routes->get('vendorInvoice/report/(:any)',
            'VendorInvoiceController::report/$1',
            ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    $routes->get('vendorInvoice/(:any)/(:any)/(:any)/(:any)/(:any)/(:any)',
            'VendorInvoiceController::vendorInvoiceFilters/$1/$2/$3/$4/$5/$6',
            ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    $routes->get('listVendorInvoice/(:any)/(:any)/(:any)/(:any)/(:any)/(:any)',
            'VendorInvoiceController::vendorInvoiceListFilters/$1/$2/$3/$4/$5/$6',
            ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    $routes->get('reporteVendorInvoice',
            'VendorInvoiceController::reportVendorInvoiceProducts',
            ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    $routes->get('vendorInvoiceReport/(:any)/(:any)/(:any)/(:any)/(:any)/(:any)',
            'VendorInvoiceController::vendorInvoiceReport/$1/$2/$3/$4/$5/$6',
            ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    // Pagos
    $routes->post('payments/save',
            'PaymentsController::save',
            ['namespace' => 'julio101290\boilerplatesells\Controllers']
    );

    $routes->get('payments/getPayments/(:any)',
            'PaymentsController::ctrGetPayments/$1',
            ['namespace' => 'julio101290\boilerplatesells\Controllers']
    );

    $routes->get('payments/delete/(:any)',
            'PaymentsController::delete/$1',
            ['namespace' => 'julio101290\boilerplatesells\Controllers']
    );

    // Enlace y gestión XML / CFDI
    $routes->get('xmlenlace/getXMLEnlazados/(:any)',
            'VendorInvoiceController::getXMLEnlazados/$1',
            ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    $routes->get('xml/xmlSinAsignar/(:any)',
            'VendorInvoiceController::xmlSinAsignar/$1',
            ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    $routes->get('enlacexml/delete/(:num)',
            'EnlacexmlController::delete/$1',
            ['namespace' => 'julio101290\boilerplatesells\Controllers']
    );

    $routes->post('xmlenlace/enlazaFactura',
            'VendorInvoiceController::enlazaFactura',
            ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    $routes->get('xml/generarPDFDesdeFactura/(:any)',
            'VendorInvoiceController::generaPDFDesdeFactura/$1',
            ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    $routes->get('xml/descargaAcuseCancelacion/(:any)',
            'VendorInvoiceController::descargaAcuseCancelacion/$1',
            ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    // Módulo de Control de Vales SAP (@VALESINFO)
    $routes->get('servicelayer/vouchers', 'SapVouchersController::index', [
        'namespace' => 'julio101290\boilerplateservicelayer\Controllers',
        'filter' => 'permission:sapvouchers'
    ]);

    $routes->get('servicelayer/vouchers/getWarehousesAjax', 'SapVouchersController::getWarehousesAjax', [
        'namespace' => 'julio101290\boilerplateservicelayer\Controllers',
        'filter' => 'permission:sapvouchers'
    ]);

    $routes->get('servicelayer/vouchers/getVoucher/(:any)', 'SapVouchersController::getVoucher/$1', [
        'namespace' => 'julio101290\boilerplateservicelayer\Controllers',
        'filter' => 'permission:sapvouchers'
    ]);

    $routes->post('servicelayer/vouchers/save', 'SapVouchersController::save', [
        'namespace' => 'julio101290\boilerplateservicelayer\Controllers',
        'filter' => 'permission:sapvouchers'
    ]);

    // Buscadores AJAX SAP para renglones de Factura de Proveedor
    $routes->post('vendorInvoice/getItemCodeAjax',
            'VendorInvoiceController::getItemCodeAjax',
            ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    $routes->post('vendorInvoice/getPrjCodeAjax',
            'VendorInvoiceController::getPrjCodeAjax',
            ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    $routes->post('vendorInvoice/getOcrCodeAjax',
            'VendorInvoiceController::getOcrCodeAjax',
            ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    $routes->post('vendorInvoice/getOcrCode2Ajax',
            'VendorInvoiceController::getOcrCode2Ajax',
            ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    $routes->post(
            'vendorInvoice/sendToSAP',
            'VendorInvoiceController::sendToSAP',
            ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    // =====================================================================
    // RUTAS DEL MÓDULO DE REEMBOLSOS Y COMPROBACIÓN DE GASTOS SAP
    // =====================================================================
    $routes->get('refunds', 'RefundsController::index', [
        'namespace' => 'julio101290\boilerplateservicelayer\Controllers'
    ]);
    $routes->get('refunds/newRefund', 'RefundsController::newRefund', [
        'namespace' => 'julio101290\boilerplateservicelayer\Controllers'
    ]);
    $routes->get('refunds/edit/(:any)', 'RefundsController::editRefund/$1', [
        'namespace' => 'julio101290\boilerplateservicelayer\Controllers'
    ]);
    $routes->post('refunds/save', 'RefundsController::save', [
        'namespace' => 'julio101290\boilerplateservicelayer\Controllers'
    ]);
    $routes->delete('refunds/delete/(:num)', 'RefundsController::delete/$1', [
        'namespace' => 'julio101290\boilerplateservicelayer\Controllers'
    ]);

    // Bóveda de XML sin asignar y Subida de PDF opcional de Notas a writable/
    $routes->match(['get', 'post'], 'refunds/xmlSinAsignar/(:any)', 'RefundsController::xmlSinAsignar/$1', [
        'namespace' => 'julio101290\boilerplateservicelayer\Controllers'
    ]);
    $routes->post('refunds/uploadNoteFileAjax', 'RefundsController::uploadNoteFileAjax', [
        'namespace' => 'julio101290\boilerplateservicelayer\Controllers'
    ]);

    // Sincronización y Operaciones de Escritura vía SAP Service Layer (Protegidas por permiso)
    $routes->post('refunds/sendToSAP', 'RefundsController::sendToSAP', [
        'namespace' => 'julio101290\boilerplateservicelayer\Controllers',
        'filter' => 'permission:refundssendsap-permission'
    ]);
    $routes->post('refunds/notifyVoucher', 'RefundsController::notifyVoucher', [
        'namespace' => 'julio101290\boilerplateservicelayer\Controllers',
        'filter' => 'permission:refundsnotify-permission'
    ]);
    $routes->post('refunds/authorizeVoucher', 'RefundsController::authorizeVoucher', [
        'namespace' => 'julio101290\boilerplateservicelayer\Controllers',
        'filter' => 'permission:refundsauth-permission'
    ]);
    $routes->post('refunds/rejectVoucher', 'RefundsController::rejectVoucher', [
        'namespace' => 'julio101290\boilerplateservicelayer\Controllers',
        'filter' => 'permission:refundsauth-permission'
    ]);
    $routes->post('refunds/payRefundInvoicesSAP', 'RefundsController::payRefundInvoicesSAP', [
        'namespace' => 'julio101290\boilerplateservicelayer\Controllers',
        'filter' => 'permission:refundspay-permission'
    ]);
    $routes->post('refunds/payRefundToEmployeeSAP', 'RefundsController::payRefundToEmployeeSAP', [
        'namespace' => 'julio101290\boilerplateservicelayer\Controllers',
        'filter' => 'permission:refundspay-permission'
    ]);

    // Consultas y Buscadores Select2 / DataTables vía ODBC (Solo Lectura)
    $routes->post('refunds/showVoucherDetails', 'RefundsController::showVoucherDetails', [
        'namespace' => 'julio101290\boilerplateservicelayer\Controllers'
    ]);
    $routes->post('refunds/getXmlDataAjax', 'RefundsController::getXmlDataAjax', [
        'namespace' => 'julio101290\boilerplateservicelayer\Controllers'
    ]);
    $routes->post('refunds/getEmployeesAjax', 'RefundsController::getEmployeesAjax', [
        'namespace' => 'julio101290\boilerplateservicelayer\Controllers'
    ]);
    $routes->post('refunds/getAccountsAjax', 'RefundsController::getAccountsAjax', [
        'namespace' => 'julio101290\boilerplateservicelayer\Controllers'
    ]);
    $routes->post('refunds/getDimensionAjax/(:num)', 'RefundsController::getDimensionAjax/$1', [
        'namespace' => 'julio101290\boilerplateservicelayer\Controllers'
    ]);
    $routes->post('refunds/getItemCodeAjax', 'RefundsController::getItemCodeAjax', [
        'namespace' => 'julio101290\boilerplateservicelayer\Controllers'
    ]);
    $routes->post('refunds/getPrjCodeAjax', 'RefundsController::getPrjCodeAjax', [
        'namespace' => 'julio101290\boilerplateservicelayer\Controllers'
    ]);
    $routes->post('refunds/getWarehousesAjax', 'RefundsController::getWarehousesAjax', [
        'namespace' => 'julio101290\boilerplateservicelayer\Controllers'
    ]);

    $routes->resource('user_pricelist', [
        'filter' => 'permission:user_pricelist-permission',
        'controller' => 'User_pricelistController',
        'namespace' => 'julio101290\boilerplateservicelayer\Controllers',
        'except' => 'show'
    ]);

    $routes->post('user_pricelist/save',
            'User_pricelistController::save',
            ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    $routes->post('user_pricelist/getUser_pricelist',
            'User_pricelistController::getUser_pricelist',
            ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    $routes->post('user_pricelist/getUsersAjax',
            'User_pricelistController::getUsersAjaxSelect2',
            ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    $routes->post('user_pricelist/getPriceListsAjax',
            'User_pricelistController::getPriceListsAjaxSelect2',
            ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    /*
     * COTIZACIONES
     */

    // =========================================================================
    // RUTAS: LISTA DE PRECIOS POR USUARIO (MARIADB + SAP OPLN)
    // =========================================================================
    $routes->resource('user_pricelist', [
        'filter' => 'permission:user_pricelist-permission',
        'controller' => 'User_pricelistController',
        'namespace' => 'julio101290\boilerplateservicelayer\Controllers',
        'except' => 'show'
    ]);

    $routes->post(
            'user_pricelist/save',
            'User_pricelistController::save',
            ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    $routes->post(
            'user_pricelist/getUser_pricelist',
            'User_pricelistController::getUser_pricelist',
            ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    $routes->post(
            'user_pricelist/getUsersAjax',
            'User_pricelistController::getUsersAjaxSelect2',
            ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    $routes->post(
            'user_pricelist/getPriceListsAjax',
            'User_pricelistController::getPriceListsAjaxSelect2',
            ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    // =========================================================================
    // RUTAS: COTIZACIONES SAP (QuotesSAPController)
    // =========================================================================
    $routes->get(
            'quotesSAP',
            'QuotesSAPController::index',
            [
                'filter' => 'permission:quotesSAP-permission',
                'namespace' => 'julio101290\boilerplateservicelayer\Controllers'
            ]
    );

    $routes->get(
            'quotesSAP/newQuote',
            'QuotesSAPController::newQuote',
            [
                'filter' => 'permission:quotesSAP-permission',
                'namespace' => 'julio101290\boilerplateservicelayer\Controllers'
            ]
    );

    $routes->get(
            'quotesSAP/edit/(:any)',
            'QuotesSAPController::editQuote/$1',
            [
                'filter' => 'permission:quotesSAP-permission',
                'namespace' => 'julio101290\boilerplateservicelayer\Controllers'
            ]
    );

    $routes->get(
            'quotesSAP/report/(:any)',
            'QuotesSAPController::report/$1',
            [
                'namespace' => 'julio101290\boilerplateservicelayer\Controllers'
            ]
    );

    $routes->get(
            'cotizacion-pdf/(:segment)/(:segment)',
            '\julio101290\boilerplateservicelayer\Controllers\QuotesSAPController::publicReport/$1/$2'
    );

    // Operaciones CRUD y Sincronización con SAP Service Layer (OQUT)
    $routes->post(
            'quotesSAP/save',
            'QuotesSAPController::save',
            ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    $routes->delete(
            'quotesSAP/delete/(:num)',
            'QuotesSAPController::delete/$1',
            ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    $routes->post(
            'quotesSAP/changeStatus',
            'QuotesSAPController::changeStatus',
            ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    $routes->post(
            'quotesSAP/sendToSAP',
            'QuotesSAPController::sendToSAP',
            ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    $routes->post(
            'quotesSAP/showQuoteDetails',
            'QuotesSAPController::showQuoteDetails',
            ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    // Endpoints AJAX (Contexto de Usuario, Clientes SAP, Productos SAP y Plantillas en Writable)
    $routes->post(
            'quotesSAP/getUserContextAjax',
            'QuotesSAPController::getUserContextAjax',
            ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    $routes->post(
            'quotesSAP/getClientsSAPAjax',
            'QuotesSAPController::getClientsSAPAjax',
            ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    $routes->post(
            'quotesSAP/getClientDataSAPAjax',
            'QuotesSAPController::getClientDataSAPAjax',
            ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    $routes->post(
            'quotesSAP/getProductsSAPAjax',
            'QuotesSAPController::getProductsSAPAjax',
            ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    $routes->match(
            ['get', 'post'],
            'quotesSAP/getTemplatesListAjax',
            'QuotesSAPController::getTemplatesListAjax',
            ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']
    );

    $routes->resource('employee_sap_link', [
        'filter' => 'permission:employee_sap_link-permission',
        'controller' => 'Employee_sap_linkController',
        'except' => 'show',
        'namespace' => 'julio101290\boilerplateservicelayer\Controllers',
    ]);

    $routes->post('employee_sap_link/save', 'Employee_sap_linkController::save', ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']);
    $routes->post('employee_sap_link/getEmployee_sap_link', 'Employee_sap_linkController::getEmployee_sap_link', ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']);
    $routes->post('employee_sap_link/employeesSAPSelect2', 'Employee_sap_linkController::employeesSAPSelect2', ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']);
    $routes->post('employee_sap_link/getUsersAjaxSelect2', 'Employee_sap_linkController::getUsersAjaxSelect2', ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']);

    $routes->get(
            'sihistorial_eq',
            'Sihistorial_eqController::index',
            [
                'namespace' => 'julio101290\boilerplateservicelayer\Controllers',
                'filter' => 'permission:sihistorial_eq-permission'
            ]
    );

    $routes->post(
            'sihistorial_eq/getSihistorial_eq',
            'Sihistorial_eqController::getSihistorial_eq',
            [
                'namespace' => 'julio101290\boilerplateservicelayer\Controllers',
                'filter' => 'permission:sihistorial_eq-permission'
            ]
    );

    $routes->post(
            'sihistorial_eq/save',
            'Sihistorial_eqController::save',
            [
                'namespace' => 'julio101290\boilerplateservicelayer\Controllers',
                'filter' => 'permission:sihistorial_eq-permission'
            ]
    );

    $routes->delete(
            'sihistorial_eq/(:any)',
            'Sihistorial_eqController::delete/$1',
            [
                'namespace' => 'julio101290\boilerplateservicelayer\Controllers',
                'filter' => 'permission:sihistorial_eq-permission'
            ]
    );

    $routes->resource('mttoconfig', [
        'filter' => 'permission:mttoconfig-permission',
        'controller' => 'MttoconfigController',
        'except' => 'show',
        'namespace' => 'julio101290\boilerplateservicelayer\Controllers',
    ]);

    $routes->post('mttoconfig/save', 'MttoconfigController::save', [
        'namespace' => 'julio101290\boilerplateservicelayer\Controllers'
    ]);

    $routes->post('mttoconfig/getMttoconfig', 'MttoconfigController::getMttoconfig', [
        'namespace' => 'julio101290\boilerplateservicelayer\Controllers'
    ]);

    $routes->post('mttoconfig/getCodigosDisponibles', 'MttoconfigController::getCodigosDisponibles', [
        'namespace' => 'julio101290\boilerplateservicelayer\Controllers'
    ]);

    $routes->get('mttoconfig/getTiposMtto', 'MttoconfigController::getTiposMtto', [
        'namespace' => 'julio101290\boilerplateservicelayer\Controllers'
    ]);

    /**
     * Reporte de mantenimientos vencidos
     */
    $routes->get('reportMttoSAP', '\julio101290\boilerplateservicelayer\Controllers\ReportMttoSAPController::index');
    $routes->post('reportMttoSAP/getFiltersAjax', '\julio101290\boilerplateservicelayer\Controllers\ReportMttoSAPController::getFiltersAjax');
    $routes->post('reportMttoSAP/getReportDataAjax', '\julio101290\boilerplateservicelayer\Controllers\ReportMttoSAPController::getReportDataAjax');

    // FixedAssetsSAPController
    $routes->get('servicelayer/fixedassets', 'FixedAssetsSAPController::index', ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']);
    $routes->get('servicelayer/fixedassets/getBranchesAjax', 'FixedAssetsSAPController::getBranchesAjax', ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']);
    $routes->get('servicelayer/fixedassets/getTipoEquipoAjax', 'FixedAssetsSAPController::getTipoEquipoAjax', ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']);
    $routes->post('servicelayer/fixedassets/getAsset', 'FixedAssetsSAPController::getAsset', ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']);
    $routes->post('servicelayer/fixedassets/save', 'FixedAssetsSAPController::save', ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']);

    $routes->get('typemtto', 'TypemttoController::index', ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']);
    $routes->post('typemtto/getTypemtto', 'TypemttoController::getTypemtto', ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']);
    $routes->post('typemtto/save', 'TypemttoController::save', ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']);
    $routes->post('typemtto/delete', 'TypemttoController::delete', ['namespace' => 'julio101290\boilerplateservicelayer\Controllers']);

    $routes->group('clientStatementSAP', [
        'namespace' => 'julio101290\boilerplateservicelayer\Controllers',
        'filter' => 'permission:clientStatementSAP-permission',
            ], function ($routes) {
                $routes->get('/', 'ClientStatementSAPController::index');
                $routes->post('getBranchesAjax', 'ClientStatementSAPController::getBranchesAjax');
                $routes->get('searchClientsAjax', 'ClientStatementSAPController::searchClientsAjax');
                $routes->post('getStatementAjax', 'ClientStatementSAPController::getStatementAjax');
                $routes->post('getDocumentDetailAjax', 'ClientStatementSAPController::getDocumentDetailAjax');
                $routes->post('getRelationshipMapAjax', 'ClientStatementSAPController::getRelationshipMapAjax');
                $routes->get('report', 'ClientStatementSAPController::report');
            });

    $routes->group('supplierStatementSAP', [
        'namespace' => 'julio101290\boilerplateservicelayer\Controllers',
        'filter' => 'permission:supplierStatementSAP-permission',
            ], function ($routes) {
                $routes->get('/', 'SupplierStatementSAPController::index');
                $routes->post('getBranchesAjax', 'SupplierStatementSAPController::getBranchesAjax');
                $routes->get('searchSuppliersAjax', 'SupplierStatementSAPController::searchSuppliersAjax');
                $routes->post('getStatementAjax', 'SupplierStatementSAPController::getStatementAjax');
                $routes->post('getDocumentDetailAjax', 'SupplierStatementSAPController::getDocumentDetailAjax');
                $routes->post('getRelationshipMapAjax', 'SupplierStatementSAPController::getRelationshipMapAjax');
                $routes->get('report', 'SupplierStatementSAPController::report');
            });

    $routes->group('inventoryMovementsSAP', [
        'namespace' => 'julio101290\boilerplateservicelayer\Controllers',
        'filter' => 'permission:inventoryMovementsSAP-permission',
            ], function ($routes) {
                $routes->get('/', 'InventoryMovementsSAPController::index');
                $routes->post('getBranchesAjax', 'InventoryMovementsSAPController::getBranchesAjax');
                $routes->post('getWarehousesAjax', 'InventoryMovementsSAPController::getWarehousesAjax');
                $routes->post('getItemGroupsAjax', 'InventoryMovementsSAPController::getItemGroupsAjax');
                $routes->get('searchItemsAjax', 'InventoryMovementsSAPController::searchItemsAjax');
                $routes->get('searchSuppliersAjax', 'InventoryMovementsSAPController::searchSuppliersAjax');
                $routes->post('getMovementsAjax', 'InventoryMovementsSAPController::getMovementsAjax');
                $routes->post('getDocumentDetailAjax', 'InventoryMovementsSAPController::getDocumentDetailAjax');
                $routes->post('getRelationshipMapAjax', 'InventoryMovementsSAPController::getRelationshipMapAjax');
                $routes->post('getChangeLogAjax', 'InventoryMovementsSAPController::getChangeLogAjax');
                $routes->get('report', 'InventoryMovementsSAPController::report');
                $routes->get('exportCsv', 'InventoryMovementsSAPController::exportCsv');
            });

    // =========================================================================
    // ÓRDENES DE VENTA SAP (ORDR) + VALES + COPIAR DE / A + MAPA RELACIONES
    // =========================================================================
    $routes->group('salesOrdersSAP', [
        'namespace' => 'julio101290\boilerplateservicelayer\Controllers',
        'filter' => 'permission:salesOrdersSAP-permission',
            ], static function ($routes) {
                $routes->get('', 'SalesOrdersSAPController::index');
                $routes->get('newOrder', 'SalesOrdersSAPController::newOrder');
                $routes->get('edit/(:segment)', 'SalesOrdersSAPController::editOrder/$1');

                // Contexto y catálogos ODBC
                $routes->post('getUserContextAjax', 'SalesOrdersSAPController::getUserContextAjax');
                $routes->post('getClientsSAPAjax', 'SalesOrdersSAPController::getClientsSAPAjax');
                $routes->post('getClientDataSAPAjax', 'SalesOrdersSAPController::getClientDataSAPAjax');
                $routes->post('getProductsSAPAjax', 'SalesOrdersSAPController::getProductsSAPAjax');
                $routes->post('getCatalogsSAPAjax', 'SalesOrdersSAPController::getCatalogsSAPAjax');

                // Copiar de Oferta (OQUT)
                $routes->post('getOpenQuotesSAPAjax', 'SalesOrdersSAPController::getOpenQuotesSAPAjax');
                $routes->post('getQuoteLinesSAPAjax', 'SalesOrdersSAPController::getQuoteLinesSAPAjax');

                // CRUD local, Log y Envío a SAP (ORDR)
                $routes->post('save', 'SalesOrdersSAPController::save');
                $routes->post('showOrderDetails', 'SalesOrdersSAPController::showOrderDetails');
                $routes->post('sendToSAP', 'SalesOrdersSAPController::sendToSAP');
                $routes->delete('delete/(:num)', 'SalesOrdersSAPController::delete/$1');

                // Log de modificaciones y Mapa de Relaciones
                $routes->post('getOrderLogsAjax', 'SalesOrdersSAPController::getOrderLogsAjax');
                $routes->post('getRelationshipMapAjax', 'SalesOrdersSAPController::getRelationshipMapAjax');

                // Copiar A (Entrega ODLN / Factura OINV)
                $routes->post('getCopyToPreviewAjax', 'SalesOrdersSAPController::getCopyToPreviewAjax');
                $routes->post('copyToSAPDocument', 'SalesOrdersSAPController::copyToSAPDocument');

                // Módulo de Vales (@VALESINFO + OWHS.U_folioVale)
                $routes->post('getValesItemsAjax', 'SalesOrdersSAPController::getValesItemsAjax');
                $routes->post('getValesListAjax', 'SalesOrdersSAPController::getValesListAjax');
                $routes->post('createValesAjax', 'SalesOrdersSAPController::createValesAjax');
                $routes->post('cancelValesAjax', 'SalesOrdersSAPController::cancelValesAjax');
                $routes->post('reprintValesAjax', 'SalesOrdersSAPController::reprintValesAjax');

                $routes->get('printVales/(:num)', 'SalesOrdersSAPController::printVales/$1');
                $routes->get('printOrder/(:num)', 'SalesOrdersSAPController::printOrder/$1');
            });

    // =========================================================================
    // FACTURACIÓN CLIENTES SAP (OINV, RESERVA, ANTICIPO ODPI, NOTA CRÉDITO ORIN)
    // =========================================================================
    $routes->group('invoicesSAP', [
        'namespace' => 'julio101290\boilerplateservicelayer\Controllers',
        'filter' => 'permission:invoicesSAP-permission',
            ], static function ($routes) {
                $routes->get('', 'InvoicesSAPController::index');

                // Altas protegidas por tipo de documento (INV / RES / DPM / CN)
                $routes->get('newInvoice', 'InvoicesSAPController::newInvoice', ['filter' => 'permission:invoicesSAP-inv-permission']);
                $routes->get('newInvoice/INV', 'InvoicesSAPController::newInvoice/INV', ['filter' => 'permission:invoicesSAP-inv-permission']);
                $routes->get('newInvoice/RES', 'InvoicesSAPController::newInvoice/RES', ['filter' => 'permission:invoicesSAP-res-permission']);
                $routes->get('newInvoice/DPM', 'InvoicesSAPController::newInvoice/DPM', ['filter' => 'permission:invoicesSAP-dpm-permission']);
                $routes->get('newInvoice/CN', 'InvoicesSAPController::newInvoice/CN', ['filter' => 'permission:invoicesSAP-cn-permission']);

                // Edición / Consulta (valida permiso por categoría y solo lectura dentro del controlador)
                $routes->get('edit/(:segment)', 'InvoicesSAPController::editInvoice/$1');

                // Contexto, catálogos y direcciones de logística (CRD1 + OCST)
                $routes->post('getUserContextAjax', 'InvoicesSAPController::getUserContextAjax');
                $routes->post('getClientsSAPAjax', 'InvoicesSAPController::getClientsSAPAjax');
                $routes->post('getClientDataSAPAjax', 'InvoicesSAPController::getClientDataSAPAjax');
                $routes->post('getProductsSAPAjax', 'InvoicesSAPController::getProductsSAPAjax');
                $routes->post('getCatalogsSAPAjax', 'InvoicesSAPController::getCatalogsSAPAjax');

                // Copiar De (OQUT=23, ORDR=17, ODLN=15, OINV=13) y Anticipos disponibles (ODPI=203)
                $routes->post('getOpenBaseDocsSAPAjax', 'InvoicesSAPController::getOpenBaseDocsSAPAjax');
                $routes->post('getBaseDocLinesSAPAjax', 'InvoicesSAPController::getBaseDocLinesSAPAjax');
                $routes->post('getAvailableDownPaymentsAjax', 'InvoicesSAPController::getAvailableDownPaymentsAjax');

                // CRUD local, envío a Service Layer y timbrado (validación de permisos con respuesta JSON en el controlador)
                $routes->post('save', 'InvoicesSAPController::save');
                $routes->post('showInvoiceDetails', 'InvoicesSAPController::showInvoiceDetails');
                $routes->post('sendToSAP', 'InvoicesSAPController::sendToSAP');
                $routes->post('refreshTimbradoAjax', 'InvoicesSAPController::refreshTimbradoAjax');
                $routes->delete('delete/(:num)', 'InvoicesSAPController::delete/$1');

                // Log de modificaciones y Mapa de Relaciones
                $routes->post('getInvoiceLogsAjax', 'InvoicesSAPController::getInvoiceLogsAjax');
                $routes->post('getRelationshipMapAjax', 'InvoicesSAPController::getRelationshipMapAjax');

                // Impresión PDF y Envío por Correo Electrónico
                $routes->get('printInvoice/(:num)', 'InvoicesSAPController::printInvoice/$1');
                $routes->post('getClientEmailsAjax', 'InvoicesSAPController::getClientEmailsAjax');
                $routes->post('sendInvoiceEmailAjax', 'InvoicesSAPController::sendInvoiceEmailAjax');

                $routes->post('getBranchesAjax', 'InvoicesSAPController::getBranchesAjax');
            });

    // =========================================================================
    // PAGOS RECIBIDOS SAP (ORCT / RCT2 / COMPLEMENTO DE PAGO REP)
    // =========================================================================
    $routes->group('incomingPaymentsSAP', [
        'namespace' => 'julio101290\boilerplateservicelayer\Controllers',
        'filter' => 'permission:incomingPaymentsSAP-permission',
            ], static function ($routes) {
                $routes->get('', 'IncomingPaymentsSAPController::index');
                $routes->get('newPayment', 'IncomingPaymentsSAPController::newPayment', ['filter' => 'permission:incomingPaymentsSAP-create-permission']);
                $routes->get('edit/(:segment)', 'IncomingPaymentsSAPController::editPayment/$1');
                $routes->get('printPayment/(:num)', 'IncomingPaymentsSAPController::printPayment/$1', ['filter' => 'permission:incomingPaymentsSAP-print']);

                // Contexto, catálogos (series ORCT, cuentas bancarias, formas de pago) y clientes CRD8
                $routes->post('getUserContextAjax', 'IncomingPaymentsSAPController::getUserContextAjax');
                $routes->post('getCatalogsSAPAjax', 'IncomingPaymentsSAPController::getCatalogsSAPAjax');
                $routes->post('getClientsSAPAjax', 'IncomingPaymentsSAPController::getClientsSAPAjax');
                $routes->post('getClientDataSAPAjax', 'IncomingPaymentsSAPController::getClientDataSAPAjax');

                // Documentos abiertos por cobrar (OINV + ODPI con saldo pendiente)
                $routes->post('getOpenDocumentsSAPAjax', 'IncomingPaymentsSAPController::getOpenDocumentsSAPAjax');

                // CRUD local, envío a SAP Service Layer (IncomingPayments) y refresco REP
                $routes->post('save', 'IncomingPaymentsSAPController::save');
                $routes->post('showPaymentDetails', 'IncomingPaymentsSAPController::showPaymentDetails');
                $routes->post('sendToSAP', 'IncomingPaymentsSAPController::sendToSAP');
                $routes->post('refreshTimbradoAjax', 'IncomingPaymentsSAPController::refreshTimbradoAjax');
                $routes->delete('delete/(:num)', 'IncomingPaymentsSAPController::delete/$1');

                // Historial y Mapa de Relaciones
                $routes->post('getPaymentLogsAjax', 'IncomingPaymentsSAPController::getPaymentLogsAjax');
                $routes->post('getRelationshipMapAjax', 'IncomingPaymentsSAPController::getRelationshipMapAjax');

                $routes->post('getBranchesAjax', 'IncomingPaymentsSAPController::getBranchesAjax');
            });

    $routes->post('salesOrdersSAP/authorizeOrder', 'SalesOrdersSAPController::authorizeOrder', [
        'namespace' => 'julio101290\boilerplateservicelayer\Controllers',
    ]);
    $routes->post('salesOrdersSAP/rejectOrder', 'SalesOrdersSAPController::rejectOrder', [
        'namespace' => 'julio101290\boilerplateservicelayer\Controllers',
    ]);

    $routes->group('salesRemissionsSAP', [
        'namespace' => 'julio101290\boilerplateservicelayer\Controllers',
        'filter' => 'permission:salesRemissionsSAP-permission',
    ], function ($routes) {
        $routes->get('/', 'SalesRemissionsSAPController::index');
        $routes->post('getBranchesAjax', 'SalesRemissionsSAPController::getBranchesAjax');
        $routes->get('searchClientsAjax', 'SalesRemissionsSAPController::searchClientsAjax');
        $routes->post('getReportDataAjax', 'SalesRemissionsSAPController::getReportDataAjax');
        $routes->get('report', 'SalesRemissionsSAPController::report');
        $routes->get('exportExcel', 'SalesRemissionsSAPController::exportExcel');
    });

    $routes->group('remisiones-pagadas-sap', [
        'namespace' => 'julio101290\boilerplateservicelayer\Controllers',
    ], function ($routes) {
        $routes->get('/', 'RemisionesPagadasSAPController::index');
        $routes->post('getDataAjax', 'RemisionesPagadasSAPController::getDataAjax');
        $routes->get('exportCsv', 'RemisionesPagadasSAPController::exportCsv');
    });


    // =========================================================================
    // ÓRDENES DE COMPRA PEDIDOS SAP (OPOR)
    // =========================================================================
    $routes->group('purchaseOrdersSAP', [
        'namespace' => 'julio101290\boilerplateservicelayer\Controllers',
        'filter' => 'permission:purchaseOrdersSAP-permission',
            ], static function ($routes) {
                // Listados (principal + consulta en vivo OPOR + borradores web)
                $routes->get('/', 'PurchaseOrdersSAPController::index');
                $routes->post('getSapOrdersAjax', 'PurchaseOrdersSAPController::getSapOrdersAjax');
                $routes->get('newOrder', 'PurchaseOrdersSAPController::newOrder');
                $routes->get('edit/(:segment)', 'PurchaseOrdersSAPController::editOrder/$1');

                // Contexto, catálogos y buscadores SAP (Proveedores, Artículos de Compra, Requisiciones/Ofertas)
                $routes->post('getUserContextAjax', 'PurchaseOrdersSAPController::getUserContextAjax');
                $routes->post('getCatalogsSAPAjax', 'PurchaseOrdersSAPController::getCatalogsSAPAjax');
                $routes->post('getSuppliersSAPAjax', 'PurchaseOrdersSAPController::getSuppliersSAPAjax');
                $routes->post('getSupplierDataSAPAjax', 'PurchaseOrdersSAPController::getSupplierDataSAPAjax');
                $routes->post('getProductsSAPAjax', 'PurchaseOrdersSAPController::getProductsSAPAjax');
                $routes->post('getOpenBaseDocsSAPAjax', 'PurchaseOrdersSAPController::getOpenBaseDocsSAPAjax');
                $routes->post('getBaseDocLinesSAPAjax', 'PurchaseOrdersSAPController::getBaseDocLinesSAPAjax');

                // CRUD borradores, detalle, envío a SAP Service Layer y Autorización (U_Authorized)
                $routes->post('save', 'PurchaseOrdersSAPController::save');
                $routes->post('showOrderDetails', 'PurchaseOrdersSAPController::showOrderDetails');
                $routes->delete('delete/(:num)', 'PurchaseOrdersSAPController::delete/$1');
                $routes->post('sendToSAP', 'PurchaseOrdersSAPController::sendToSAP');
                $routes->post('authorizeOrder', 'PurchaseOrdersSAPController::authorizeOrder');

                // Impresión PDF (SBO_RP_OrdenCompra), Envío por Correo, Logs y Mapa de Relaciones
                $routes->get('printOrder/(:num)', 'PurchaseOrdersSAPController::printOrder/$1');
                $routes->get('printSapOrder/(:num)/(:num)', 'PurchaseOrdersSAPController::printSapOrder/$1/$2');
                $routes->post('getOrderEmailsAjax', 'PurchaseOrdersSAPController::getOrderEmailsAjax');
                $routes->post('sendOrderEmailAjax', 'PurchaseOrdersSAPController::sendOrderEmailAjax');
                $routes->post('getOrderLogsAjax', 'PurchaseOrdersSAPController::getOrderLogsAjax');
                $routes->post('getRelationshipMapAjax', 'PurchaseOrdersSAPController::getRelationshipMapAjax');
            });

    $routes->group('deliveriesSAP', [
        'namespace' => 'julio101290\boilerplateservicelayer\Controllers',
        'filter' => 'permission:deliveriesSAP-permission',
            ], static function ($routes) {
                $routes->get('', 'DeliveriesSAPController::index');

                // Alta, Edición y Consulta de entregas históricas de SAP
                $routes->get('newDelivery', 'DeliveriesSAPController::newDelivery', ['filter' => 'permission:deliveriesSAP-create']);
                $routes->get('edit/(:segment)', 'DeliveriesSAPController::editDelivery/$1');
                $routes->get('viewSAP/(:num)/(:num)', 'DeliveriesSAPController::viewSapDelivery/$1/$2');
                $routes->get('exportExcel', 'DeliveriesSAPController::exportExcel');

                // Contexto, sucursales (empresa + usuario), catálogos (choferes posID=77), bombas por almacén, clientes y artículos
                $routes->post('getBranchesAjax', 'DeliveriesSAPController::getBranchesAjax');
                $routes->post('getUserContextAjax', 'DeliveriesSAPController::getUserContextAjax');
                $routes->post('getClientsSAPAjax', 'DeliveriesSAPController::getClientsSAPAjax');
                $routes->post('getClientDataSAPAjax', 'DeliveriesSAPController::getClientDataSAPAjax');
                $routes->post('getProductsSAPAjax', 'DeliveriesSAPController::getProductsSAPAjax');
                $routes->post('getCatalogsSAPAjax', 'DeliveriesSAPController::getCatalogsSAPAjax');
                $routes->post('getPumpsByWarehouseAjax', 'DeliveriesSAPController::getPumpsByWarehouseAjax');

                // Copiar De (ORDR=17, OINV Reserva=13, OQUT=23)
                $routes->post('getOpenBaseDocsSAPAjax', 'DeliveriesSAPController::getOpenBaseDocsSAPAjax');
                $routes->post('getBaseDocLinesSAPAjax', 'DeliveriesSAPController::getBaseDocLinesSAPAjax');

                // Flujo Concreto: Receta (OITT/ITT1), Generar+Cerrar OF completa, Buscar OF pendientes y Consultar OF enlazada
                $routes->post('getBomForProductionAjax', 'DeliveriesSAPController::getBomForProductionAjax');
                $routes->post('createProductionOrderAjax', 'DeliveriesSAPController::createProductionOrderAjax');
                $routes->post('searchPendingProductionOrdersAjax', 'DeliveriesSAPController::searchPendingProductionOrdersAjax');
                $routes->post('getLinkedProductionOrderAjax', 'DeliveriesSAPController::getLinkedProductionOrderAjax');

                // Flujo Base Triturada: Vales disponibles y Vales usados (@VALESINFO)
                $routes->post('getAvailableVouchersAjax', 'DeliveriesSAPController::getAvailableVouchersAjax');
                $routes->post('getUsedVouchersAjax', 'DeliveriesSAPController::getUsedVouchersAjax');

                // CRUD local, envío a SAP Service Layer, logs y mapa de relaciones
                $routes->post('save', 'DeliveriesSAPController::save');
                $routes->post('showDeliveryDetails', 'DeliveriesSAPController::showDeliveryDetails');
                $routes->post('sendToSAP', 'DeliveriesSAPController::sendToSAP');
                $routes->delete('delete/(:num)', 'DeliveriesSAPController::delete/$1');
                $routes->post('getDeliveryLogsAjax', 'DeliveriesSAPController::getDeliveryLogsAjax');
                $routes->post('getRelationshipMapAjax', 'DeliveriesSAPController::getRelationshipMapAjax');

                // Impresión Media Carta (Web y origen SAP con candado de 1 impresión)
                $routes->get('printDelivery/(:num)', 'DeliveriesSAPController::printDelivery/$1');
                $routes->get('printSAP/(:num)/(:num)', 'DeliveriesSAPController::printSapDelivery/$1/$2');
            });

    $routes->group('servicelayer/customers', [
        'namespace' => 'julio101290\boilerplateservicelayer\Controllers',
        'filter' => 'permission:customersSAP-permission',
            ], function ($routes) {
                $routes->get('', 'CustomerSAPController::index');
                $routes->get('getCustomer', 'CustomerSAPController::getCustomer');
                $routes->post('save', 'CustomerSAPController::save');

                // Catálogos generales
                $routes->get('getSeriesAjax', 'CustomerSAPController::getSeriesAjax');
                $routes->get('getGroupsAjax', 'CustomerSAPController::getGroupsAjax');
                $routes->get('getSalesPersonsAjax', 'CustomerSAPController::getSalesPersonsAjax');
                $routes->get('getPaymentTermsAjax', 'CustomerSAPController::getPaymentTermsAjax');
                $routes->get('getPriceListsAjax', 'CustomerSAPController::getPriceListsAjax');
                $routes->get('getCurrenciesAjax', 'CustomerSAPController::getCurrenciesAjax');
                $routes->get('getBranchesAjax', 'CustomerSAPController::getBranchesAjax');

                // Catálogos fiscales CFDI 4.0 y dirección
                $routes->get('getRegimenFiscalAjax', 'CustomerSAPController::getRegimenFiscalAjax');
                $routes->get('getMainUsageAjax', 'CustomerSAPController::getMainUsageAjax');
                $routes->get('getSubjectToTaxAjax', 'CustomerSAPController::getSubjectToTaxAjax');
                $routes->get('getPaymentMethodsAjax', 'CustomerSAPController::getPaymentMethodsAjax');
                $routes->get('getCountriesAjax', 'CustomerSAPController::getCountriesAjax');
                $routes->get('getStatesAjax', 'CustomerSAPController::getStatesAjax');

                // Sucursales asignadas (Multi-Branch)
                $routes->get('getCustomerBranches', 'CustomerSAPController::getCustomerBranches');
                $routes->post('addCustomerBranch', 'CustomerSAPController::addCustomerBranch');
                $routes->post('removeCustomerBranch', 'CustomerSAPController::removeCustomerBranch');
            });

    // =========================================================================
    // REQUISICIONES / SOLICITUDES DE COMPRA SAP (OPRQ - 1470000113)
    // =========================================================================
    $routes->group('purchaseRequestsSAP', [
        'namespace' => 'julio101290\boilerplateservicelayer\Controllers',
            ], static function ($routes) {
                $routes->get('/', 'PurchaseRequestsSAPController::index');
                $routes->get('newRequest', 'PurchaseRequestsSAPController::newRequest');
                $routes->get('edit/(:segment)', 'PurchaseRequestsSAPController::editRequest/$1');
                $routes->post('save', 'PurchaseRequestsSAPController::save');
                $routes->delete('delete/(:num)', 'PurchaseRequestsSAPController::delete/$1');

                $routes->post('getSapRequestsAjax', 'PurchaseRequestsSAPController::getSapRequestsAjax');
                $routes->post('getUserContextAjax', 'PurchaseRequestsSAPController::getUserContextAjax');
                $routes->post('getCatalogsSAPAjax', 'PurchaseRequestsSAPController::getCatalogsSAPAjax');
                $routes->post('getAuthorizersByWarehouseAjax', 'PurchaseRequestsSAPController::getAuthorizersByWarehouseAjax');
                $routes->post('getRequestersSAPAjax', 'PurchaseRequestsSAPController::getRequestersSAPAjax');
                $routes->post('getProductsSAPAjax', 'PurchaseRequestsSAPController::getProductsSAPAjax');
                $routes->post('getAccountsSAPAjax', 'PurchaseRequestsSAPController::getAccountsSAPAjax');
                $routes->post('getSuppliersSAPAjax', 'PurchaseRequestsSAPController::getSuppliersSAPAjax');

                $routes->post('showRequestDetails', 'PurchaseRequestsSAPController::showRequestDetails');
                $routes->post('sendToSAP', 'PurchaseRequestsSAPController::sendToSAP');
                $routes->post('authorizeRequest', 'PurchaseRequestsSAPController::authorizeRequest');

                $routes->get('printRequest/(:num)', 'PurchaseRequestsSAPController::printRequest/$1');
                $routes->get('printSapRequest/(:num)/(:num)', 'PurchaseRequestsSAPController::printSapRequest/$1/$2');

                $routes->post('getRequestLogsAjax', 'PurchaseRequestsSAPController::getRequestLogsAjax');
                $routes->post('getRelationshipMapAjax', 'PurchaseRequestsSAPController::getRelationshipMapAjax');
            });
});
