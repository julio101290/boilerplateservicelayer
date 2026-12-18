<?php

namespace julio101290\boilerplateservicelayer\Database\Seeds;

use CodeIgniter\Config\Services;
use CodeIgniter\Database\Seeder;
use Myth\Auth\Models\UserModel;

/**
 * Class BoilerplateServiceLayer.
 */
class BoilerplateServiceLayer extends Seeder {

    /**
     * @var \Myth\Auth\Authorization\FlatAuthorization
     */
    protected $authorize;

    /**
     * @var \CodeIgniter\Database\BaseConnection
     */
    protected $db;

    /**
     * @var UserModel
     */
    protected $users;

    public function __construct() {
        $this->authorize = Services::authorization();
        $this->db = \Config\Database::connect();
        $this->users = new UserModel();
    }

    public function run() {
        // =====================================================================
        // 1. PERMISOS
        // =====================================================================
        $this->authorize->createPermission('servicelayer-permission', 'Permissions for service layer configuration');
        $this->authorize->createPermission('user_sap_link-permission', 'Permiso para la lista de user_sap_link');
        $this->authorize->createPermission('reqauth-permission', 'Permisos para autorizar requisiciones del SAP');
        $this->authorize->createPermission('poauth-permission', 'Permiso Para Autorizar');
        $this->authorize->createPermission('analizadorCFDI-permission', 'Permiso Analizar CFDI');
        $this->authorize->createPermission('refundsauth-permission', 'Permiso para autorizar rembolsos');
        $this->authorize->createPermission('SAPMaterials-permission', 'Permiso para el catalogo de articulos');
        $this->authorize->createPermission('SAPUserAuthWH-permission', 'Permiso para el catalogo de Permisos por almacen');
        $this->authorize->createPermission('SAPUserWH-permission', 'Permiso para entrar a almacenes por usuario en SAP');
        $this->authorize->createPermission('SAPOdometro-permission', 'Permiso para corregir el Odometro');
        $this->authorize->createPermission('vendorinvoice-permission', 'Permiso para corregir el Odometro');
        $this->authorize->createPermission('sapvouchers', 'Permiso para marcar como impresa o no impresa la impresion de vale');
        $this->authorize->createPermission('link_sap_branchoffice-permission', 'Enlace sucursales con sucursales SAP');
        $this->authorize->createPermission('user_pricelist-permission', 'Precio de listas por usuario');
        $this->authorize->createPermission('quotesSAP-permission', 'Cotizaciones Sap');
        $this->authorize->createPermission('quotesSAP-authorize', 'Autorizar Cotizaciones Sap');
        $this->authorize->createPermission('quotesSAP-view-all', 'Ver todas las autorizaciones Cotizaciones Sap');
        $this->authorize->createPermission('employee_sap_link-permission', 'Enlace Empleados SAP');
        $this->authorize->createPermission('sihistorial_eq-permission', 'Historico Saldo Inicial');
        $this->authorize->createPermission('mttoconfig-permission', 'Historico Saldo Inicial');
        $this->authorize->createPermission('clientStatementSAP-permission', 'clientStatementSAP-permission');
        $this->authorize->createPermission('supplierStatementSAP-permission', 'clientStatementSAP-permission');
        $this->authorize->createPermission('inventoryMovementsSAP-permission', 'Permiso para movimientos de inventario');

        // Permisos Órdenes de Venta SAP
        $this->authorize->createPermission('salesOrdersSAP-permission', 'Ordenes de Venta SAP');
        $this->authorize->createPermission('salesOrdersSAP-view-all', 'Ver todas las Ordenes de Venta SAP');

        // =====================================================================
        // 2. ASIGNACIÓN DE PERMISOS AL USUARIO ADMIN (ID 1)
        // =====================================================================
        $this->authorize->addPermissionToUser('servicelayer-permission', 1);
        $this->authorize->addPermissionToUser('user_sap_link-permission', 1);
        $this->authorize->addPermissionToUser('reqauth-permission', 1);
        $this->authorize->addPermissionToUser('poauth-permission', 1);
        $this->authorize->addPermissionToUser('analizadorCFDI-permission', 1);
        $this->authorize->addPermissionToUser('refundsauth-permission', 1);
        $this->authorize->addPermissionToUser('SAPMaterials-permission', 1);
        $this->authorize->addPermissionToUser('SAPUserAuthWH-permission', 1);
        $this->authorize->addPermissionToUser('SAPUserWH-permission', 1);
        $this->authorize->addPermissionToUser('SAPOdometro-permission', 1);
        $this->authorize->addPermissionToUser('sapvouchers', 1);
        $this->authorize->addPermissionToUser('link_sap_branchoffice-permission', 1);
        $this->authorize->addPermissionToUser('user_pricelist-permission', 1);
        $this->authorize->addPermissionToUser('quotesSAP-permission', 1);
        $this->authorize->addPermissionToUser('quotesSAP-authorize', 1);
        $this->authorize->addPermissionToUser('quotesSAP-view-all', 1);
        $this->authorize->addPermissionToUser('employee_sap_link-permission', 1);
        $this->authorize->addPermissionToUser('sihistorial_eq-permission', 1);
        $this->authorize->addPermissionToUser('mttoconfig-permission', 1);
        $this->authorize->addPermissionToUser('clientStatementSAP-permission', 1);
        $this->authorize->addPermissionToUser('supplierStatementSAP-permission', 1);
        $this->authorize->addPermissionToUser('inventoryMovementsSAP-permission', 1);

        // Asignación Órdenes de Venta SAP
        $this->authorize->addPermissionToUser('salesOrdersSAP-permission', 1);
        $this->authorize->addPermissionToUser('salesOrdersSAP-view-all', 1);

        // Permisos Facturación Clientes SAP (Deudores, Reserva, Anticipo, Nota Crédito)
        $this->authorize->createPermission('invoicesSAP-permission', 'Facturacion Clientes SAP');
        $this->authorize->createPermission('invoicesSAP-view-all', 'Ver todas las Facturas Clientes SAP');

        $this->authorize->addPermissionToUser('invoicesSAP-permission', 1);
        $this->authorize->addPermissionToUser('invoicesSAP-view-all', 1);

        // =====================================================================
        // PERMISOS FACTURACIÓN CLIENTES SAP (DEUDORES, RESERVA, ANTICIPO, NC)
        // =====================================================================
        $invoicePermissions = [
            'invoicesSAP-permission' => 'Facturacion Clientes SAP (Acceso al modulo)',
            'invoicesSAP-view-all' => 'Ver todas las Facturas Clientes SAP',
            'invoicesSAP-inv-permission' => 'Crear y editar Factura de Deudores SAP (OINV)',
            'invoicesSAP-res-permission' => 'Crear y editar Factura de Reserva SAP (OINV)',
            'invoicesSAP-dpm-permission' => 'Crear y editar Factura de Anticipo SAP (ODPI)',
            'invoicesSAP-cn-permission' => 'Crear y editar Nota de Credito SAP (ORIN)',
            'invoicesSAP-send-sap' => 'Enviar documentos de Facturacion a SAP Service Layer',
            'invoicesSAP-delete' => 'Eliminar borradores locales de Facturacion SAP',
            // Permisos Pagos Recibidos SAP (ORCT / Complemento de Pago REP)
            'incomingPaymentsSAP-permission' => 'Pagos Recibidos SAP (Acceso al modulo)',
            'incomingPaymentsSAP-view-all' => 'Ver todos los Pagos Recibidos SAP',
            'incomingPaymentsSAP-create-permission' => 'Crear y editar Pagos Recibidos de Clientes SAP',
            'incomingPaymentsSAP-account-permission' => 'Crear Pagos Recibidos a Cuenta Contable SAP',
            'incomingPaymentsSAP-send-sap' => 'Enviar Pagos Recibidos a SAP Service Layer',
            'incomingPaymentsSAP-delete' => 'Eliminar borradores locales de Pagos Recibidos SAP',
            'incomingPaymentsSAP-print' => 'Imprimir Recibo / Complemento de Pago (PDF)',
        ];

        foreach ($invoicePermissions as $permName => $permDesc) {
            $this->ensurePermission($permName, $permDesc, 1);
        }

        // Permiso para autorizar descuentos superiores a OWHS.U_DesMax en Órdenes de Venta SAP
        $permExists = $this->db->table('auth_permissions')
                ->where('name', 'salesOrdersSAP-authorize')
                ->get()
                ->getRowArray();

        if (!$permExists) {
            $this->authorize->createPermission(
                    'salesOrdersSAP-authorize',
                    'Autorizar descuentos que superen el limite U_DesMax en Ordenes de Venta SAP'
            );
            $this->authorize->addPermissionToGroup('salesOrdersSAP-authorize', 'admin');
            $this->authorize->addPermissionToGroup('salesOrdersSAP-authorize', 'super-admin');
        }

        // =====================================================================
        // PERMISOS REEMBOLSOS Y COMPROBACIÓN DE GASTOS SAP
        // =====================================================================
        $refundPermissions = [
            'refundssendsap-permission' => 'Enviar comprobantes de reembolso a SAP Service Layer',
            'refundsnotify-permission' => 'Notificar reembolsos al area (Estatus 2)',
            'refundsauth-permission' => 'Autorizar y rechazar reembolsos (Estatus 4)',
            'refundspay-permission' => 'Generar pagos de reembolsos en SAP (OVPM)',
            'refundscancelsap-permission' => 'Cancelar reembolsos, facturas de proveedor y polizas en SAP Service Layer',
            'refundsaccountcredit-permission' => 'Modificar Cuenta Acreedora / Puente (OACT) en reembolsos y notas',
            'refundsxmlaccount-permission' => 'Modificar Cuenta contable (txtAcc) en captura de facturas XML de reembolsos',
        ];

        foreach ($refundPermissions as $permName => $permDesc) {
            $this->ensurePermission($permName, $permDesc, 1);
        }

        // 1. Permiso Remisiones y Ventas SAP
        $this->authorize->createPermission('salesRemissionsSAP-permission', 'Reporte de Remisiones y Ventas SAP');
        $this->authorize->addPermissionToUser('salesRemissionsSAP-permission', 1);

        // =====================================================================
        // PERMISOS Y MENÚ: REMISIONES PAGADAS - SALDOS INICIALES SAP
        // =====================================================================
        $this->ensurePermission(
                'remisionesPagadasSAP-permission',
                'Remisiones Pagadas - Saldos Iniciales SAP',
                1
        );

        $this->ensureMenuItem([
            'title' => 'Remisiones Pagadas SAP',
            'icon' => 'fas fa-file-invoice',
            'route' => 'remisiones-pagadas-sap',
            'permission' => 'remisionesPagadasSAP-permission',
            'sibling_routes' => ['admin/salesRemissionsSAP', 'admin/clientStatementSAP', 'admin/invoicesSAP', 'admin/salesOrdersSAP', 'admin/quotesSAP'],
        ]);

        // 3. Menús en sidebar
        $this->ensureMenuItem([
            'title' => 'Remisiones y Ventas SAP',
            'icon' => 'fas fa-truck-loading',
            'route' => 'admin/salesRemissionsSAP',
            'permission' => 'salesRemissionsSAP-permission',
            'sibling_routes' => ['admin/clientStatementSAP', 'admin/invoicesSAP', 'admin/salesOrdersSAP', 'admin/quotesSAP'],
        ]);

        $this->ensureMenuItem([
            'title' => 'Pagos Recibidos SAP',
            'icon' => 'fas fa-hand-holding-usd',
            'route' => 'admin/incomingPaymentsSAP',
            'permission' => 'incomingPaymentsSAP-permission',
            'sibling_routes' => ['admin/invoicesSAP', 'admin/salesOrdersSAP', 'admin/quotesSAP'],
        ]);

        $this->ensureMenuItem([
            'title' => 'Facturación Clientes SAP',
            'icon' => 'fas fa-file-invoice-dollar',
            'route' => 'admin/invoicesSAP',
            'permission' => 'invoicesSAP-permission',
            'sibling_routes' => ['admin/salesOrdersSAP', 'admin/quotesSAP'],
        ]);

        $this->ensureMenuItem([
            'title' => 'Órdenes de Venta SAP',
            'icon' => 'fas fa-shopping-cart',
            'route' => 'admin/salesOrdersSAP',
            'permission' => 'salesOrdersSAP-permission',
            'sibling_routes' => ['admin/quotesSAP', 'quotesSAP'],
        ]);

        // =====================================================================
        // PERMISOS Y MENÚ: COMPRAS SAP -> ÓRDENES DE COMPRA PEDIDOS (OPOR)
        // =====================================================================
        $purchaseOrderPermissions = [
            'purchaseOrdersSAP-permission' => 'Ordenes de Compra Pedidos SAP (Acceso al modulo)',
            'purchaseOrdersSAP-view-all' => 'Ver todas las Ordenes de Compra Pedidos SAP',
            'purchaseOrdersSAP-create' => 'Crear y editar Ordenes de Compra Pedidos SAP',
            'purchaseOrdersSAP-send-sap' => 'Enviar Ordenes de Compra a SAP Service Layer',
            'purchaseOrdersSAP-send-email' => 'Enviar Ordenes de Compra SAP por correo electronico',
            'purchaseOrdersSAP-authorize' => 'Autorizar o rechazar Ordenes de Compra SAP (U_Authorized)',
        ];

        foreach ($purchaseOrderPermissions as $permName => $permDesc) {
            $this->ensurePermission($permName, $permDesc, 1);
        }

        // =====================================================================
        // PERMISOS Y MENÚ: COMPRAS SAP -> REQUISICIONES DE COMPRA (OPRQ)
        // =====================================================================
        $purchaseRequestPermissions = [
            'purchaseRequestsSAP-permission' => 'Requisiciones de Compra SAP (Acceso al modulo)',
            'purchaseRequestsSAP-view-all' => 'Ver todas las Requisiciones de Compra SAP',
            'purchaseRequestsSAP-create' => 'Crear y editar Requisiciones de Compra SAP',
            'purchaseRequestsSAP-send-sap' => 'Enviar Requisiciones de Compra a SAP Service Layer',
            'purchaseRequestsSAP-authorize' => 'Autorizar o rechazar Requisiciones de Compra SAP (U_Authorized)',
        ];

        foreach ($purchaseRequestPermissions as $permName => $permDesc) {
            $this->ensurePermission($permName, $permDesc, 1);
        }

        // =====================================================================
        // PERMISOS Y MENÚ: CATÁLOGO DE CLIENTES SAP (SOLO CLIENTES - OCRD)
        // =====================================================================
        $customerPermissions = [
            'customersSAP-permission' => 'Catalogo de Clientes SAP (Acceso al modulo)',
            'customersSAP-create' => 'Crear nuevos Clientes en SAP Service Layer',
            'customersSAP-edit' => 'Editar Clientes, datos fiscales y sucursales en SAP Service Layer',
            'customersSAP-credit-limit' => 'Modificar Limite de Credito en Clientes SAP',
        ];

        foreach ($customerPermissions as $permName => $permDesc) {
            $this->ensurePermission($permName, $permDesc, 1);
        }

        $this->ensureMenuItem([
            'title' => 'Clientes SAP',
            'icon' => 'fas fa-users',
            'route' => 'admin/servicelayer/customers',
            'permission' => 'customersSAP-permission',
            'sibling_routes' => [
                'admin/servicelayer/employees',
                'admin/clientStatementSAP',
                'admin/invoicesSAP',
                'admin/salesOrdersSAP',
                'admin/quotesSAP',
            ],
        ]);

        // =====================================================================
        // PERMISOS Y MENÚ: ENTREGAS DE MERCANCÍA SAP (ODLN - CONCRETO / BASE)
        // =====================================================================
        $deliveryPermissions = [
            'deliveriesSAP-permission' => 'Entregas de Mercancia SAP (Acceso al modulo)',
            'deliveriesSAP-view-all' => 'Ver todas las Entregas de Mercancia SAP',
            'deliveriesSAP-create' => 'Crear y editar Entregas de Mercancia SAP (ODLN)',
            'deliveriesSAP-send-sap' => 'Enviar Entregas de Mercancia a SAP Service Layer',
            'deliveriesSAP-delete' => 'Eliminar borradores locales de Entregas SAP',
            'deliveriesSAP-production' => 'Generar y cerrar Orden de Fabricacion (Concreto) desde Entregas',
            'deliveriesSAP-vouchers' => 'Seleccionar y vincular Vales (Base Triturada) en Entregas',
            'deliveriesSAP-reprint' => 'Reimprimir Remision de Entrega SAP mas de una vez',
        ];

        foreach ($deliveryPermissions as $permName => $permDesc) {
            $this->ensurePermission($permName, $permDesc, 1);
        }

        $this->ensureMenuItem([
            'title' => 'Entregas de Mercancía SAP',
            'icon' => 'fas fa-truck',
            'route' => 'admin/deliveriesSAP',
            'permission' => 'deliveriesSAP-permission',
            'sibling_routes' => ['admin/invoicesSAP', 'admin/salesOrdersSAP', 'admin/quotesSAP'],
        ]);

        // Menú padre: Compras SAP
        $comprasParentId = $this->ensureParentMenuItem([
            'title' => 'Compras SAP',
            'icon' => 'fas fa-shopping-bag',
            'route' => '#',
            'permission' => 'purchaseOrdersSAP-permission',
            'sequence' => 45,
        ]);

        // Submenú: Órdenes de Compra Pedidos
        $this->ensureMenuItem([
            'title' => 'Órdenes de Compra Pedidos',
            'icon' => 'fas fa-file-signature',
            'route' => 'admin/purchaseOrdersSAP',
            'permission' => 'purchaseOrdersSAP-permission',
            'parent_id' => $comprasParentId,
            'sequence' => 1,
        ]);

        // Submenú: Requisiciones de Compra SAP
        $this->ensureMenuItem([
            'title' => 'Requisiciones de Compra SAP',
            'icon' => 'fas fa-clipboard-list',
            'route' => 'admin/purchaseRequestsSAP',
            'permission' => 'purchaseRequestsSAP-permission',
            'parent_id' => $comprasParentId,
            'sequence' => 2,
        ]);
    }

    /**
     * Crea el permiso si no existe y lo asigna al usuario indicado sin duplicar registros.
     */
    private function ensurePermission(string $name, string $description, int $userId = 1): void {
        $perm = $this->db->table('auth_permissions')
                ->where('name', $name)
                ->get()
                ->getRowArray();

        if (!$perm) {
            $this->authorize->createPermission($name, $description);
            $perm = $this->db->table('auth_permissions')
                    ->where('name', $name)
                    ->get()
                    ->getRowArray();
        }

        if ($perm && $userId > 0) {
            $exists = $this->db->table('auth_users_permissions')
                    ->where('user_id', $userId)
                    ->where('permission_id', (int) $perm['id'])
                    ->countAllResults();

            if ($exists === 0) {
                $this->authorize->addPermissionToUser($name, $userId);
            }
        }
    }

    /**
     * Crea o recupera un menú padre por título (ej. "Compras SAP") y lo asocia a los grupos.
     */
    private function ensureParentMenuItem(array $config): int {
        if (!$this->db->tableExists('menu')) {
            return 0;
        }

        $fields = $this->db->getFieldNames('menu');
        $existing = $this->db->table('menu')
                ->where('title', $config['title'])
                ->where('parent_id', 0)
                ->get()
                ->getRowArray();

        if ($existing && !empty($existing['id'])) {
            return (int) $existing['id'];
        }

        $now = date('Y-m-d H:i:s');
        $data = [];

        if (in_array('parent_id', $fields, true)) {
            $data['parent_id'] = 0;
        }
        if (in_array('active', $fields, true)) {
            $data['active'] = 1;
        }
        if (in_array('title', $fields, true)) {
            $data['title'] = $config['title'];
        }
        if (in_array('icon', $fields, true)) {
            $data['icon'] = $config['icon'] ?? 'fas fa-folder';
        }
        if (in_array('route', $fields, true)) {
            $data['route'] = $config['route'] ?? '#';
        }
        if (in_array('sequence', $fields, true)) {
            $data['sequence'] = (int) ($config['sequence'] ?? 50);
        }
        if (in_array('permission', $fields, true)) {
            $data['permission'] = $config['permission'] ?? '';
        }
        if (in_array('created_at', $fields, true)) {
            $data['created_at'] = $now;
        }
        if (in_array('updated_at', $fields, true)) {
            $data['updated_at'] = $now;
        }

        $this->db->table('menu')->insert($data);
        $parentId = (int) $this->db->insertID();

        if ($parentId > 0 && $this->db->tableExists('groups_menu')) {
            $groups = $this->db->table('auth_groups')->select('id')->get()->getResultArray();
            $groupIds = !empty($groups) ? array_column($groups, 'id') : [1];

            foreach (array_unique($groupIds) as $gId) {
                $existsRel = $this->db->table('groups_menu')
                        ->where('group_id', (int) $gId)
                        ->where('menu_id', $parentId)
                        ->countAllResults();
                if ($existsRel === 0) {
                    $this->db->table('groups_menu')->insert([
                        'group_id' => (int) $gId,
                        'menu_id' => $parentId,
                    ]);
                }
            }
        }

        return $parentId;
    }

    /**
     * Inserta el elemento de menú si no existe aún, detectando automáticamente
     * las columnas reales de `menu` y copiando padre/grupos del menú hermano o padre.
     */
    private function ensureMenuItem(array $config): void {
        if (!$this->db->tableExists('menu')) {
            return;
        }

        $fields = $this->db->getFieldNames('menu');
        $route = $config['route'];

        // Evitar duplicados si el seeder se vuelve a ejecutar
        $exists = $this->db->table('menu')
                ->where('route', $route)
                ->get()
                ->getRowArray();

        if ($exists) {
            return;
        }

        $sibling = null;
        $parentId = isset($config['parent_id']) ? (int) $config['parent_id'] : 0;
        $sequence = isset($config['sequence']) ? (int) $config['sequence'] : 99;

        if ($parentId === 0) {
            foreach ($config['sibling_routes'] ?? [] as $sibRoute) {
                $row = $this->db->table('menu')
                        ->where('route', $sibRoute)
                        ->get()
                        ->getRowArray();
                if ($row) {
                    $sibling = $row;
                    $parentId = (int) ($row['parent_id'] ?? 0);
                    $sequence = ((int) ($row['sequence'] ?? 10)) + 1;
                    break;
                }
            }
        }

        $now = date('Y-m-d H:i:s');
        $data = [];

        if (in_array('parent_id', $fields, true)) {
            $data['parent_id'] = $parentId;
        }
        if (in_array('active', $fields, true)) {
            $data['active'] = 1;
        }
        if (in_array('title', $fields, true)) {
            $data['title'] = $config['title'];
        }
        if (in_array('icon', $fields, true)) {
            $data['icon'] = $config['icon'];
        }
        if (in_array('route', $fields, true)) {
            $data['route'] = $route;
        }
        if (in_array('sequence', $fields, true)) {
            $data['sequence'] = $sequence;
        }
        if (in_array('permission', $fields, true)) {
            $data['permission'] = $config['permission'];
        }
        if (in_array('created_at', $fields, true)) {
            $data['created_at'] = $now;
        }
        if (in_array('updated_at', $fields, true)) {
            $data['updated_at'] = $now;
        }

        $this->db->table('menu')->insert($data);
        $newMenuId = (int) $this->db->insertID();

        // Asociar en groups_menu (copiando del menú hermano, del padre o asignando grupo 1)
        if ($newMenuId > 0 && $this->db->tableExists('groups_menu')) {
            $groupIds = [];
            $refMenuId = ($sibling && !empty($sibling['id'])) ? (int) $sibling['id'] : $parentId;

            if ($refMenuId > 0) {
                $refGroups = $this->db->table('groups_menu')
                        ->select('group_id')
                        ->where('menu_id', $refMenuId)
                        ->get()
                        ->getResultArray();
                $groupIds = array_column($refGroups, 'group_id');
            }

            if (empty($groupIds)) {
                $groupIds = [1];
            }

            foreach (array_unique($groupIds) as $gId) {
                $this->db->table('groups_menu')->insert([
                    'group_id' => (int) $gId,
                    'menu_id' => $newMenuId,
                ]);
            }
        }
    }

    public function down() {
        //
    }
}
