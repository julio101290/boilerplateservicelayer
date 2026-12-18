<?php

namespace julio101290\boilerplateservicelayer\Controllers;

use App\Controllers\BaseController;
use CodeIgniter\API\ResponseTrait;
use Exception;
use Throwable;
use julio101290\boilerplate\Models\UserModel;
use julio101290\boilerplatelog\Models\LogModel;
use julio101290\boilerplatecompanies\Models\EmpresasModel;
use julio101290\boilerplatebranchoffice\Models\BranchofficesModel;
use julio101290\boilerplateservicelayer\Models\SapservicelayerModel;
use julio101290\boilerplateservicelayer\Models\User_sap_linkModel;
use julio101290\boilerplateservicelayer\Models\Employee_sap_linkModel;
use julio101290\boilerplateservicelayer\Models\Link_sap_branchofficeModel;
use julio101290\boilerplateservicelayer\Models\User_pricelistModel;
use julio101290\boilerplateservicelayer\Models\SalesOrdersSAPModel;
use julio101290\boilerplateservicelayer\Models\SalesOrdersSAPLogModel;

class SalesOrdersSAPController extends BaseController {

    use ResponseTrait;

    protected $log;
    protected $empresa;
    protected $sucursales;
    protected $serviceLayerModel;
    protected $users;
    protected $userSapLink;
    protected $employeeSapLink;
    protected $linkSapBranchOffice;
    protected $userPricelistModel;
    protected $salesOrdersModel;
    protected $orderLogModel;

    public function __construct() {
        $this->log = new LogModel();
        $this->empresa = new EmpresasModel();
        $this->sucursales = new BranchofficesModel();
        $this->serviceLayerModel = new SapservicelayerModel();
        $this->users = new UserModel();
        $this->userSapLink = new User_sap_linkModel();
        $this->employeeSapLink = new Employee_sap_linkModel();
        $this->linkSapBranchOffice = new Link_sap_branchofficeModel();
        $this->userPricelistModel = new User_pricelistModel();
        $this->salesOrdersModel = new SalesOrdersSAPModel();
        $this->orderLogModel = new SalesOrdersSAPLogModel();

        helper(['menu', 'utilerias', 'auth']);
    }

    private function applyCompanyFilter($target, string $tableName, $companyVal) {
        $db = \Config\Database::connect();
        if (!$db->tableExists($tableName)) {
            return $target;
        }

        $col = null;
        if ($db->fieldExists('idEmpresa', $tableName)) {
            $col = 'idEmpresa';
        } elseif ($db->fieldExists('companie', $tableName)) {
            $col = 'companie';
        } elseif ($db->fieldExists('idCompany', $tableName)) {
            $col = 'idCompany';
        }

        if ($col !== null) {
            if (is_array($companyVal)) {
                $target->whereIn($col, $companyVal);
            } else {
                $target->where($col, $companyVal);
            }
        }

        return $target;
    }

    private function canAuthorizeDiscount(): bool {
        return has_permission('salesOrdersSAP-authorize') || in_groups('super-admin');
    }

    /**
     * Consulta OWHS."U_DesMax" para una lista de almacenes en SAP HANA.
     * Devuelve ['PCL' => 20.0, 'BCL' => null, ...].
     * Si el campo viene vacío/NULL en SAP, se interpreta como sin límite (null).
     */
    private function getWarehouseMaxDiscounts(int $idEmpresa, array $whsCodes, $existingConn = null): array {
        $cleanCodes = [];
        foreach ($whsCodes as $c) {
            $c = trim((string) $c);
            if ($c !== '') {
                $cleanCodes[$c] = $c;
            }
        }

        if (empty($cleanCodes)) {
            return [];
        }

        $result = [];
        $ownConn = ($existingConn === null);
        $conn = $existingConn ?: $this->connectODBC($idEmpresa);

        try {
            $inSql = implode(',', array_map(
                            fn($c) => "'" . str_replace("'", "''", $c) . "'",
                            array_values($cleanCodes)
                    ));

            $rs = @odbc_exec($conn, "
                SELECT \"WhsCode\", \"U_DesMax\"
                FROM \"OWHS\"
                WHERE \"WhsCode\" IN ({$inSql})
            ");

            if ($rs) {
                while ($row = odbc_fetch_array($rs)) {
                    $code = trim($this->toUtf8($row['WhsCode'] ?? ''));
                    $raw = $row['U_DesMax'] ?? null;
                    $result[$code] = ($raw !== null && trim((string) $raw) !== '' && is_numeric($raw)) ? (float) $raw : null;
                }
                odbc_free_result($rs);
            }
        } finally {
            if ($ownConn && $conn) {
                odbc_close($conn);
            }
        }

        return $result;
    }

    /**
     * Evalúa si el descuento efectivo de alguna partida (combinando % línea + % cabecera)
     * o el descuento de cabecera rebasa OWHS."U_DesMax" de su almacén.
     */
    private function evaluateDiscountAuthorization(
            int $idEmpresa,
            string $headerWhs,
            float $headerDiscPrcnt,
            array $productos,
            $existingConn = null
    ): array {
        $headerWhs = trim($headerWhs);
        $headerDisc = max(0.0, min(100.0, $headerDiscPrcnt));

        $whsList = [];
        if ($headerWhs !== '') {
            $whsList[] = $headerWhs;
        }
        foreach ($productos as $p) {
            $lw = trim((string) ($p['whsCode'] ?? '')) ?: $headerWhs;
            if ($lw !== '') {
                $whsList[] = $lw;
            }
        }

        $limitsMap = $this->getWarehouseMaxDiscounts($idEmpresa, $whsList, $existingConn);

        $required = false;
        $maxAppliedGlobal = $headerDisc;
        $violationWhs = null;
        $violationLimit = null;
        $violationApplied = 0.0;
        $violations = [];

        foreach ($productos as $idx => $p) {
            $lineWhs = trim((string) ($p['whsCode'] ?? '')) ?: $headerWhs;
            $lineDisc = max(0.0, min(100.0, (float) ($p['descuento'] ?? 0)));

            // Descuento efectivo compuesto: 1 - (1 - dLinea) * (1 - dCabecera)
            $effectiveDisc = round((1 - (1 - ($lineDisc / 100)) * (1 - ($headerDisc / 100))) * 100, 4);

            if ($effectiveDisc > $maxAppliedGlobal) {
                $maxAppliedGlobal = $effectiveDisc;
            }

            if ($lineWhs !== '' && array_key_exists($lineWhs, $limitsMap) && $limitsMap[$lineWhs] !== null) {
                $limit = (float) $limitsMap[$lineWhs];
                if ($effectiveDisc > ($limit + 0.0001)) {
                    $required = true;
                    $clave = trim((string) ($p['clave'] ?? ('Renglón ' . ($idx + 1))));
                    $violations[] = "{$clave} (Alm. {$lineWhs}): " . number_format($effectiveDisc, 2) . '% > límite ' . number_format($limit, 2) . '%';

                    if ($violationWhs === null || ($effectiveDisc - $limit) > ($violationApplied - (float) $violationLimit)) {
                        $violationWhs = $lineWhs;
                        $violationLimit = $limit;
                        $violationApplied = $effectiveDisc;
                    }
                }
            }
        }

        if (!$required && $headerWhs !== '' && array_key_exists($headerWhs, $limitsMap) && $limitsMap[$headerWhs] !== null) {
            $limitHdr = (float) $limitsMap[$headerWhs];
            if ($headerDisc > ($limitHdr + 0.0001)) {
                $required = true;
                $violationWhs = $headerWhs;
                $violationLimit = $limitHdr;
                $violationApplied = $headerDisc;
                $violations[] = "Descuento cabecera (Alm. {$headerWhs}): " . number_format($headerDisc, 2) . '% > límite ' . number_format($limitHdr, 2) . '%';
            }
        }

        return [
            'required' => $required,
            'whsCode' => $violationWhs,
            'maxAllowed' => $violationLimit,
            'maxApplied' => round($required ? $violationApplied : $maxAppliedGlobal, 4),
            'violations' => $violations,
            'limitsMap' => $limitsMap,
        ];
    }

    // =========================================================================
    // 1. LISTADO PRINCIPAL DE ÓRDENES DE VENTA (MARIADB + FLUJO VIVO EN SAP)
    // =========================================================================

    public function index() {
        $auth = service('authentication');
        if (!$auth->check()) {
            return redirect()->route('admin');
        }

        $idUser = (int) user()->id;
        $titulos['empresas'] = $this->empresa->mdlEmpresasPorUsuario($idUser);
        $empresasID = count($titulos['empresas']) === 0 ? [0] : array_column($titulos['empresas'], 'id');

        $allowedBranches = $this->getAllowedBranchIdsForUser($idUser, $empresasID);
        $canViewAll = has_permission('salesOrdersSAP-view-all') || $this->canAuthorizeDiscount();

        if ($this->request->isAJAX()) {
            $request = service('request');

            $draw = (int) $request->getGet('draw');
            $start = (int) $request->getGet('start');
            $length = (int) $request->getGet('length');
            $searchValue = trim((string) ($request->getGet('search')['value'] ?? ''));
            $fechaIni = trim((string) ($request->getGet('fechaInicial') ?? ''));
            $fechaFin = trim((string) ($request->getGet('fechaFinal') ?? ''));
            $statusFilter = trim((string) ($request->getGet('status') ?? ''));

            $orderColumnIndex = (int) ($request->getGet('order')[0]['column'] ?? 0);
            $orderDir = strtolower((string) ($request->getGet('order')[0]['dir'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';

            $columns = [
                'id',
                'codigo',
                'sapDocNum',
                'baseDocNum',
                'cardName',
                'nombreVendedor',
                'whsCode',
                'neto',
                'total',
                'fecha',
                'fechaEntrega',
                'status',
                'status',
                'sapSynced',
            ];

            $orderField = $columns[$orderColumnIndex] ?? 'id';

            $builder = $this->salesOrdersModel->builder();
            $this->applyCompanyFilter($builder, 'sales_orders_sap', $empresasID);
            $builder->whereIn('idSucursal', $allowedBranches);
            $builder->where('deleted_at', null);

            if (!$canViewAll) {
                $builder->where('idVendedor', $idUser);
            }

            if ($fechaIni !== '' && $fechaFin !== '') {
                $builder->where('fecha >=', $fechaIni)->where('fecha <=', $fechaFin);
            }

            if ($statusFilter !== '' && $statusFilter !== 'ALL') {
                $builder->where('status', $statusFilter);
            }

            $recordsTotal = $builder->countAllResults(false);

            if ($searchValue !== '') {
                $builder->groupStart()
                        ->like('codigo', $searchValue)
                        ->orLike('cardCode', $searchValue)
                        ->orLike('cardName', $searchValue)
                        ->orLike('nombreVendedor', $searchValue)
                        ->orLike('sapDocNum', $searchValue)
                        ->orLike('baseDocNum', $searchValue)
                        ->orLike('numAtCard', $searchValue)
                        ->groupEnd();
            }

            $recordsFiltered = $builder->countAllResults(false);

            $data = $builder
                    ->orderBy($orderField, $orderDir)
                    ->limit($length, $start)
                    ->get()
                    ->getResultArray();

            $data = $this->enrichOrdersWithSAPFlow($data);

            return $this->response->setJSON([
                        'draw' => $draw,
                        'recordsTotal' => $recordsTotal,
                        'recordsFiltered' => $recordsFiltered,
                        'data' => $data,
            ]);
        }

        $titulos['title'] = 'Administración de Órdenes de Venta SAP';
        $titulos['subtitle'] = 'Órdenes de venta (ORDR), Vales, Copiar de/a y Mapa de Relaciones';
        $titulos['canAuthorizeDiscount'] = $this->canAuthorizeDiscount();

        return view('julio101290\boilerplateservicelayer\Views\salesOrdersSAP', $titulos);
    }

    /**
     * Consulta en lote por ODBC el estado real en SAP de las Órdenes sincronizadas:
     * estatus de ORDR, cancelación en SAP, entregas (ODLN), facturas (OINV) y cantidad de vales (@VALESINFO).
     */
    private function enrichOrdersWithSAPFlow(array $rows): array {
        if (empty($rows)) {
            return $rows;
        }

        $byCompany = [];
        foreach ($rows as $idx => $r) {
            $rows[$idx]['sapDocStatus'] = '';
            $rows[$idx]['sapCanceled'] = (strtoupper((string) ($r['status'] ?? '')) === 'CAN') ? 'Y' : 'N';
            $rows[$idx]['sapDeliveryNum'] = '';
            $rows[$idx]['sapInvoiceNum'] = '';
            $rows[$idx]['valesCount'] = 0;

            if ((int) ($r['sapSynced'] ?? 0) === 1 && (int) ($r['sapDocEntry'] ?? 0) > 0) {
                $idEmp = (int) ($r['idEmpresa'] ?? 1);
                $byCompany[$idEmp][(int) $r['sapDocEntry']][] = $idx;
            }
        }

        if (empty($byCompany)) {
            return $rows;
        }

        foreach ($byCompany as $idEmpresa => $entryMap) {
            $docEntries = array_keys($entryMap);
            if (empty($docEntries)) {
                continue;
            }

            try {
                $conn = $this->connectODBC((int) $idEmpresa);
                $inList = implode(',', array_map('intval', $docEntries));

                $sql = "
                    SELECT
                        O.\"DocEntry\" AS \"OrderEntry\",
                        O.\"DocStatus\" AS \"OrderStatus\",
                        O.\"CANCELED\" AS \"OrderCanceled\",
                        STRING_AGG(DISTINCT CAST(D.\"DocNum\" AS NVARCHAR(30)), ', ') AS \"DeliveryNums\",
                        STRING_AGG(DISTINCT CAST(COALESCE(I1.\"DocNum\", I2.\"DocNum\") AS NVARCHAR(30)), ', ') AS \"InvoiceNums\",
                        (
                            SELECT COUNT(*)
                            FROM \"@VALESINFO\" V
                            WHERE V.\"U_DOCENTRY\" = O.\"DocEntry\"
                              AND V.\"U_OBJTYPE\" = '17'
                              AND IFNULL(V.\"U_CANCEL\", 'N') <> 'Y'
                        ) AS \"ValesCount\"
                    FROM \"ORDR\" O
                    LEFT JOIN \"DLN1\" D1 ON D1.\"BaseEntry\" = O.\"DocEntry\" AND D1.\"BaseType\" = 17
                    LEFT JOIN \"ODLN\" D ON D.\"DocEntry\" = D1.\"DocEntry\" AND D.\"CANCELED\" = 'N'
                    LEFT JOIN \"INV1\" IV1 ON IV1.\"BaseEntry\" = O.\"DocEntry\" AND IV1.\"BaseType\" = 17
                    LEFT JOIN \"OINV\" I1 ON I1.\"DocEntry\" = IV1.\"DocEntry\" AND I1.\"CANCELED\" = 'N'
                    LEFT JOIN \"INV1\" IV2 ON IV2.\"BaseEntry\" = D.\"DocEntry\" AND IV2.\"BaseType\" = 15
                    LEFT JOIN \"OINV\" I2 ON I2.\"DocEntry\" = IV2.\"DocEntry\" AND I2.\"CANCELED\" = 'N'
                    WHERE O.\"DocEntry\" IN ({$inList})
                    GROUP BY O.\"DocEntry\", O.\"DocStatus\", O.\"CANCELED\"
                ";

                $rs = @odbc_exec($conn, $sql);
                if ($rs) {
                    while ($sapRow = odbc_fetch_array($rs)) {
                        $oEntry = (int) ($sapRow['OrderEntry'] ?? 0);
                        $oStatus = trim((string) ($sapRow['OrderStatus'] ?? 'O'));
                        $oCancelRaw = strtoupper(trim((string) ($sapRow['OrderCanceled'] ?? 'N')));
                        $oCancel = in_array($oCancelRaw, ['Y', 'C'], true) ? 'Y' : 'N';
                        $delNums = trim((string) ($sapRow['DeliveryNums'] ?? ''));
                        $invNums = trim((string) ($sapRow['InvoiceNums'] ?? ''));
                        $valCount = (int) ($sapRow['ValesCount'] ?? 0);

                        if (isset($entryMap[$oEntry])) {
                            foreach ($entryMap[$oEntry] as $rowIndex) {
                                $rows[$rowIndex]['sapDocStatus'] = $oStatus;
                                $rows[$rowIndex]['sapCanceled'] = $oCancel;
                                $rows[$rowIndex]['sapDeliveryNum'] = $delNums;
                                $rows[$rowIndex]['sapInvoiceNum'] = $invNums;
                                $rows[$rowIndex]['valesCount'] = $valCount;
                            }
                        }
                    }
                    odbc_free_result($rs);
                }
                odbc_close($conn);
            } catch (Throwable $ignore) {
                
            }
        }

        // Sincronizar estatus local en MariaDB con el flujo real de SAP
        foreach ($rows as &$r) {
            if ((int) ($r['sapSynced'] ?? 0) !== 1) {
                continue;
            }

            $newStatus = 'ABI';
            if (($r['sapCanceled'] ?? 'N') === 'Y') {
                $newStatus = 'CAN';
            } elseif (!empty($r['sapInvoiceNum'])) {
                $newStatus = 'FAC';
            } elseif (!empty($r['sapDeliveryNum'])) {
                $newStatus = 'ENT';
            } elseif (($r['sapDocStatus'] ?? 'O') === 'C') {
                $newStatus = 'CER';
            }

            if ($r['status'] !== $newStatus && (int) ($r['id'] ?? 0) > 0) {
                $this->salesOrdersModel->update((int) $r['id'], ['status' => $newStatus]);
                $r['status'] = $newStatus;
            }
        }
        unset($r);

        return $rows;
    }

    // =========================================================================
    // 2. FORMULARIO NUEVA / EDITAR ORDEN DE VENTA
    // =========================================================================

    public function newOrder() {
        $auth = service('authentication');
        if (!$auth->check()) {
            return redirect()->route('admin');
        }

        $idUser = (int) user()->id;
        $userName = trim(user()->username . ' ' . (user()->firstname ?? '') . ' ' . (user()->lastname ?? ''));

        $titulos = $this->buildOrderFormData($idUser, $userName);
        $titulos['title'] = 'Crear Orden de Venta SAP';
        $titulos['subtitle'] = 'Captura de pedido de cliente (ORDR)';

        return view('julio101290\boilerplateservicelayer\Views\newSalesOrderSAP', $titulos);
    }

    public function editOrder(string $uuid) {
        $auth = service('authentication');
        if (!$auth->check()) {
            return redirect()->route('admin');
        }

        $idUser = (int) user()->id;
        $userName = trim(user()->username . ' ' . (user()->firstname ?? '') . ' ' . (user()->lastname ?? ''));

        $empresas = $this->empresa->mdlEmpresasPorUsuario($idUser);
        $empresasID = count($empresas) === 0 ? [0] : array_column($empresas, 'id');
        $allowedBranches = $this->getAllowedBranchIdsForUser($idUser, $empresasID);
        $canViewAll = has_permission('salesOrdersSAP-view-all') || $this->canAuthorizeDiscount();

        $this->applyCompanyFilter($this->salesOrdersModel, 'sales_orders_sap', $empresasID);
        $this->salesOrdersModel->whereIn('idSucursal', $allowedBranches);

        if (!$canViewAll) {
            $this->salesOrdersModel->where('idVendedor', $idUser);
        }

        $order = $this->salesOrdersModel->where('UUID', $uuid)->first();

        if (!$order) {
            return redirect()->to(base_url('admin/salesOrdersSAP'))->with('error', 'Orden de Venta no encontrada o sin permiso de acceso.');
        }

        $titulos = $this->buildOrderFormData($idUser, $userName, $order);
        $titulos['title'] = 'Orden de Venta #' . $order['codigo'] . (!empty($order['sapDocNum']) ? ' (SAP ' . $order['sapDocNum'] . ')' : '');
        $titulos['subtitle'] = 'Cliente: ' . $order['cardCode'] . ' - ' . $order['cardName'];

        return view('julio101290\boilerplateservicelayer\Views\newSalesOrderSAP', $titulos);
    }

    private function buildOrderFormData(int $idUser, string $userName, ?array $order = null): array {
        $empresas = $this->empresa->mdlEmpresasPorUsuario($idUser);
        $idEmpresa = $order ? (int) ($order['idEmpresa'] ?? 1) : (int) ($empresas[0]['id'] ?? 1);
        $fechaActual = date('Y-m-d');

        // Catálogos validados contra CUFD / UFD1 de ORDR
        $tiposVenta = [
            ['id' => 'C', 'texto' => 'Cliente'],
            ['id' => 'I', 'texto' => 'Interno'],
            ['id' => 'E', 'texto' => 'Externo'],
        ];

        $metodosPago = [
            ['id' => 'PUE', 'texto' => 'PUE - Pago en una sola exhibición'],
            ['id' => 'PPD', 'texto' => 'PPD - Pago en parcialidades o diferido'],
            ['id' => 'NA', 'texto' => 'NA - No Asignada'],
        ];

        $usosCFDI = [
            ['id' => 'G01', 'texto' => 'G01 - Adquisición de mercancías.'],
            ['id' => 'G02', 'texto' => 'G02 - Devoluciones, descuentos o bonificaciones.'],
            ['id' => 'G03', 'texto' => 'G03 - Gastos en general.'],
            ['id' => 'I01', 'texto' => 'I01 - Construcciones.'],
            ['id' => 'I02', 'texto' => 'I02 - Mobiliario y equipo de oficina por inversiones.'],
            ['id' => 'I03', 'texto' => 'I03 - Equipo de transporte.'],
            ['id' => 'I04', 'texto' => 'I04 - Equipo de computo y accesorios.'],
            ['id' => 'I05', 'texto' => 'I05 - Dados, troqueles, moldes, matrices y herramental.'],
            ['id' => 'I06', 'texto' => 'I06 - Comunicaciones telefónicas.'],
            ['id' => 'I07', 'texto' => 'I07 - Comunicaciones satelitales.'],
            ['id' => 'I08', 'texto' => 'I08 - Otra maquinaria y equipo.'],
            ['id' => 'D01', 'texto' => 'D01 - Honorarios médicos, dentales y gastos hospitalarios.'],
            ['id' => 'D03', 'texto' => 'D03 - Gastos funerales.'],
            ['id' => 'D04', 'texto' => 'D04 - Donativos.'],
            ['id' => 'D05', 'texto' => 'D05 - Intereses reales por créditos hipotecarios.'],
            ['id' => 'D06', 'texto' => 'D06 - Aportaciones voluntarias al SAR.'],
            ['id' => 'D07', 'texto' => 'D07 - Primas por seguros de gastos médicos.'],
            ['id' => 'D08', 'texto' => 'D08 - Gastos de transportación escolar obligatoria.'],
            ['id' => 'D09', 'texto' => 'D09 - Depósitos en cuentas para el ahorro.'],
            ['id' => 'D10', 'texto' => 'D10 - Pagos por servicios educativos (colegiaturas).'],
            ['id' => 'S01', 'texto' => 'S01 - Sin efectos fiscales.'],
            ['id' => 'CP01', 'texto' => 'CP01 - Pagos'],
            ['id' => 'CN01', 'texto' => 'CN01 - Nómina'],
        ];

        $regimenesFiscales = [
            ['id' => '601', 'texto' => '601 - General de Ley Personas Morales'],
            ['id' => '603', 'texto' => '603 - Personas Morales con Fines no Lucrativos'],
            ['id' => '605', 'texto' => '605 - Sueldos y Salarios e Ingresos Asimilados'],
            ['id' => '606', 'texto' => '606 - Arrendamiento'],
            ['id' => '608', 'texto' => '608 - Demás ingresos'],
            ['id' => '610', 'texto' => '610 - Residentes en el Extranjero sin Establecimiento Permanente'],
            ['id' => '611', 'texto' => '611 - Ingresos por Dividendos'],
            ['id' => '612', 'texto' => '612 - Personas Físicas con Actividades Empresariales y Profesionales'],
            ['id' => '614', 'texto' => '614 - Ingresos por intereses'],
            ['id' => '616', 'texto' => '616 - Sin obligaciones fiscales'],
            ['id' => '620', 'texto' => '620 - Sociedades Cooperativas de Producción'],
            ['id' => '621', 'texto' => '621 - Incorporación Fiscal'],
            ['id' => '622', 'texto' => '622 - Actividades Agrícolas, Ganaderas, Silvícolas y Pesqueras'],
            ['id' => '623', 'texto' => '623 - Opcional para Grupos de Sociedades'],
            ['id' => '624', 'texto' => '624 - Coordinados'],
            ['id' => '625', 'texto' => '625 - Actividades Empresariales a través de Plataformas Tecnológicas'],
            ['id' => '626', 'texto' => '626 - Régimen Simplificado de Confianza (RESICO)'],
        ];

        $tiposRelacionCFDI = [
            ['id' => '', 'texto' => '-- Sin relación CFDI --'],
            ['id' => '01', 'texto' => '01 - Nota de crédito de los documentos relacionados'],
            ['id' => '02', 'texto' => '02 - Nota de débito de los documentos relacionados'],
            ['id' => '03', 'texto' => '03 - Devolución de mercancía sobre facturas o traslados previos'],
            ['id' => '04', 'texto' => '04 - Sustitución de los CFDI previos'],
            ['id' => '05', 'texto' => '05 - Traslados de mercancías facturados previamente'],
            ['id' => '06', 'texto' => '06 - Factura generada por los traslados previos'],
            ['id' => '07', 'texto' => '07 - CFDI por aplicación de anticipo'],
        ];

        return [
            'empresas' => $empresas,
            'idOrder' => (int) ($order['id'] ?? 0),
            'idEmpresa' => $idEmpresa,
            'idSucursal' => (int) ($order['idSucursal'] ?? 0),
            'bplIdSAP' => (int) ($order['bplIdSAP'] ?? 0),
            'seriesSAP' => $order['seriesSAP'] ?? '',
            'seriesName' => $order['seriesName'] ?? '',
            'codigo' => (int) ($order['codigo'] ?? 1),
            'tipoVenta' => $order['tipoVenta'] ?? 'C',
            'whsCode' => $order['whsCode'] ?? '',
            'idPriceList' => (int) ($order['idPriceList'] ?? 0),
            'namePriceList' => $order['namePriceList'] ?? '',
            'idVendedor' => (int) ($order['idVendedor'] ?? $idUser),
            'nombreVendedor' => $order['nombreVendedor'] ?? $userName,
            'slpCodeSAP' => $order['slpCodeSAP'] ?? '',
            'ownerCodeSAP' => $order['ownerCodeSAP'] ?? '',
            'cardCode' => $order['cardCode'] ?? '',
            'cardName' => $order['cardName'] ?? '',
            'rfc' => $order['rfc'] ?? '',
            'cntctCode' => $order['cntctCode'] ?? '',
            'numAtCard' => $order['numAtCard'] ?? '',
            'moneda' => $order['moneda'] ?? 'MXP',
            'tipoCambio' => $order['tipoCambio'] ?? 1,
            'fecha' => $order['fecha'] ?? $fechaActual,
            'fechaEntrega' => $order['fechaEntrega'] ?? $fechaActual,
            'fechaDocumento' => $order['fechaDocumento'] ?? $fechaActual,
            'groupNum' => $order['groupNum'] ?? '',
            'groupNumName' => $order['groupNumName'] ?? '',
            'paymentMethod' => $order['paymentMethod'] ?? '03',
            'proyecto' => $order['proyecto'] ?? '',
            'regimenFiscal' => $order['regimenFiscal'] ?? '601',
            'timbrar' => $order['timbrar'] ?? 'Y',
            'usoCFDI' => $order['usoCFDI'] ?? 'G01',
            'metodoPago' => $order['metodoPago'] ?? 'PUE',
            'cfdiVersion' => $order['cfdiVersion'] ?? '4.0',
            'cfdiTipoRel' => $order['cfdiTipoRel'] ?? '',
            'cfdiRelUUID' => $order['cfdiRelUUID'] ?? '',
            'reembolso' => $order['reembolso'] ?? 'N',
            'baseType' => $order['baseType'] ?? '',
            'baseEntry' => $order['baseEntry'] ?? '',
            'baseDocNum' => $order['baseDocNum'] ?? '',
            'porcIva' => $order['porcIva'] ?? 16,
            'descuentoPrcnt' => $order['descuentoPrcnt'] ?? 0,
            'descuentoSum' => number_format((float) ($order['descuentoSum'] ?? 0), 2, '.', ''),
            'neto' => number_format((float) ($order['neto'] ?? 0), 2, '.', ''),
            'impuesto' => number_format((float) ($order['impuesto'] ?? 0), 2, '.', ''),
            'total' => number_format((float) ($order['total'] ?? 0), 2, '.', ''),
            'observaciones' => $order['observaciones'] ?? '',
            'productos' => !empty($order['productos']) ? json_decode($order['productos'], true) : [],
            'status' => $order['status'] ?? 'BOR',
            'auth_required' => (int) ($order['auth_required'] ?? 0),
            'auth_whs_code' => $order['auth_whs_code'] ?? '',
            'auth_max_allowed' => $order['auth_max_allowed'] ?? null,
            'auth_max_applied' => $order['auth_max_applied'] ?? null,
            'authorized_by' => $order['authorized_by'] ?? null,
            'authorized_by_name' => $order['authorized_by_name'] ?? '',
            'authorized_at' => $order['authorized_at'] ?? '',
            'auth_notes' => $order['auth_notes'] ?? '',
            'canAuthorizeDiscount' => $this->canAuthorizeDiscount(),
            'sapSynced' => (int) ($order['sapSynced'] ?? 0),
            'sapDocEntry' => (int) ($order['sapDocEntry'] ?? 0),
            'sapDocNum' => (int) ($order['sapDocNum'] ?? 0),
            'uuid' => $order['UUID'] ?? generaUUID(),
            'tiposVenta' => $tiposVenta,
            'metodosPago' => $metodosPago,
            'usosCFDI' => $usosCFDI,
            'regimenesFiscales' => $regimenesFiscales,
            'tiposRelacionCFDI' => $tiposRelacionCFDI,
        ];
    }

    // =========================================================================
    // 3. CONTEXTO DE USUARIO, SUCURSALES, SERIES, ALMACENES Y CATÁLOGOS ODBC
    // =========================================================================

    public function getUserContextAjax() {
        try {
            $idUser = (int) user()->id;
            $idEmpresa = (int) ($this->request->getPost('idEmpresa') ?? 0);
            $idSucursal = (int) ($this->request->getPost('idSucursal') ?? 0);

            $sucursales = $this->getUserBranchesWithSAP($idUser, $idEmpresa);

            if ($idSucursal === 0 && !empty($sucursales)) {
                $idSucursal = (int) $sucursales[0]['idSucursal'];
            }

            $bplIdSAP = 0;
            foreach ($sucursales as $s) {
                if ((int) $s['idSucursal'] === $idSucursal) {
                    $bplIdSAP = (int) $s['bplIdSAP'];
                    break;
                }
            }

            $listasPrecios = $this->getUserPriceLists($idUser, $idEmpresa);
            $almacenes = $this->getUserWarehouses($idUser, $idEmpresa, $idSucursal);
            $series = $this->getOrderSeriesSAP($idEmpresa, $bplIdSAP);
            $empInfo = $this->resolveLinkedEmployeeInfo($idEmpresa, $idUser);
            $nextFolio = $this->salesOrdersModel->getNextFolio($idEmpresa, $idSucursal);

            return $this->response->setJSON([
                        'error' => false,
                        'token' => csrf_hash(),
                        'sucursales' => $sucursales,
                        'bplIdSAP' => $bplIdSAP,
                        'listasPrecios' => $listasPrecios,
                        'almacenes' => $almacenes,
                        'series' => $series,
                        'employeeInfo' => $empInfo,
                        'nextFolio' => $nextFolio,
            ]);
        } catch (Throwable $e) {
            return $this->response->setJSON([
                        'error' => true,
                        'message' => $e->getMessage(),
                        'token' => csrf_hash(),
            ]);
        }
    }

    /**
     * Carga catálogos de SAP HANA necesarios para captura de Orden de Venta:
     * Condiciones de pago (OCTG), Formas de pago (OPYM), Proyectos (OPRJ),
     * Dimensiones 1-3 (OOCR: Equipo AF, Departamento, SubSucursal),
     * Impuestos AR (OSTC), Vendedores (OSLP) y Propietarios (OHEM).
     */
    public function getCatalogsSAPAjax() {
        try {
            $idEmpresa = (int) ($this->request->getPost('idEmpresa') ?? 0);
            $conn = $this->connectODBC($idEmpresa);

            $condiciones = [];
            $rs = @odbc_exec($conn, 'SELECT "GroupNum", "PymntGroup" FROM "OCTG" ORDER BY "GroupNum" ASC');
            if ($rs) {
                while ($r = odbc_fetch_array($rs)) {
                    $condiciones[] = [
                        'id' => (int) $r['GroupNum'],
                        'text' => trim($this->toUtf8($r['PymntGroup'] ?? '')),
                    ];
                }
                odbc_free_result($rs);
            }

            $formasPago = [];
            $rs = @odbc_exec($conn, 'SELECT "PayMethCod", "Descript" FROM "OPYM" WHERE "Type" = \'I\' AND "Active" = \'Y\' ORDER BY "PayMethCod" ASC');
            if ($rs) {
                while ($r = odbc_fetch_array($rs)) {
                    $cod = trim($this->toUtf8($r['PayMethCod'] ?? ''));
                    $des = trim($this->toUtf8($r['Descript'] ?? ''));
                    $formasPago[] = [
                        'id' => $cod,
                        'text' => $cod . ($des !== '' ? ' - ' . $des : ''),
                    ];
                }
                odbc_free_result($rs);
            }

            $proyectos = [];
            $rs = @odbc_exec($conn, 'SELECT "PrjCode", "PrjName" FROM "OPRJ" WHERE "Active" = \'Y\' ORDER BY "PrjCode" ASC');
            if ($rs) {
                while ($r = odbc_fetch_array($rs)) {
                    $cod = trim($this->toUtf8($r['PrjCode'] ?? ''));
                    $nom = trim($this->toUtf8($r['PrjName'] ?? ''));
                    $proyectos[] = [
                        'id' => $cod,
                        'text' => $cod . ($nom !== '' ? ' - ' . $nom : ''),
                    ];
                }
                odbc_free_result($rs);
            }

            // Dimensiones activas en ODIM: 1 = Equipo AF, 2 = Departamento, 3 = SubSucursal
            $dim1 = [];
            $dim2 = [];
            $dim3 = [];
            $rs = @odbc_exec($conn, 'SELECT "OcrCode", "OcrName", "DimCode" FROM "OOCR" WHERE "Active" = \'Y\' AND "DimCode" IN (1, 2, 3) ORDER BY "DimCode" ASC, "OcrCode" ASC');
            if ($rs) {
                while ($r = odbc_fetch_array($rs)) {
                    $item = [
                        'id' => trim($this->toUtf8($r['OcrCode'] ?? '')),
                        'text' => trim($this->toUtf8($r['OcrCode'] ?? '')) . ' - ' . trim($this->toUtf8($r['OcrName'] ?? '')),
                    ];
                    $dc = (int) $r['DimCode'];
                    if ($dc === 1) {
                        $dim1[] = $item;
                    } elseif ($dc === 2) {
                        $dim2[] = $item;
                    } elseif ($dc === 3) {
                        $dim3[] = $item;
                    }
                }
                odbc_free_result($rs);
            }

            $impuestos = [];
            $rs = @odbc_exec($conn, 'SELECT "Code", "Name", "Rate" FROM "OSTC" WHERE "ValidForAR" = \'Y\' AND "Lock" = \'N\' ORDER BY "Code" ASC');
            if ($rs) {
                while ($r = odbc_fetch_array($rs)) {
                    $impuestos[] = [
                        'id' => trim($this->toUtf8($r['Code'] ?? '')),
                        'text' => trim($this->toUtf8($r['Code'] ?? '')) . ' (' . (float) ($r['Rate'] ?? 0) . '%)',
                        'rate' => (float) ($r['Rate'] ?? 0),
                    ];
                }
                odbc_free_result($rs);
            }

            $vendedores = [];
            $rs = @odbc_exec($conn, 'SELECT "SlpCode", "SlpName" FROM "OSLP" WHERE "Active" = \'Y\' ORDER BY "SlpName" ASC');
            if ($rs) {
                while ($r = odbc_fetch_array($rs)) {
                    $vendedores[] = [
                        'id' => (int) $r['SlpCode'],
                        'text' => trim($this->toUtf8($r['SlpName'] ?? '')),
                    ];
                }
                odbc_free_result($rs);
            }

            $propietarios = [];
            $rs = @odbc_exec($conn, 'SELECT "empID", "firstName", "middleName", "lastName" FROM "OHEM" WHERE "Active" = \'Y\' ORDER BY "firstName" ASC');
            if ($rs) {
                while ($r = odbc_fetch_array($rs)) {
                    $full = trim(implode(' ', array_filter([
                        trim($this->toUtf8($r['firstName'] ?? '')),
                        trim($this->toUtf8($r['middleName'] ?? '')),
                        trim($this->toUtf8($r['lastName'] ?? '')),
                    ])));
                    $propietarios[] = [
                        'id' => (int) $r['empID'],
                        'text' => $full ?: ('Empleado #' . $r['empID']),
                    ];
                }
                odbc_free_result($rs);
            }

            odbc_close($conn);

            return $this->response->setJSON([
                        'error' => false,
                        'token' => csrf_hash(),
                        'condiciones' => $condiciones,
                        'formasPago' => $formasPago,
                        'proyectos' => $proyectos,
                        'dimEquipoAF' => $dim1,
                        'dimDepto' => $dim2,
                        'dimSubSuc' => $dim3,
                        'impuestos' => $impuestos,
                        'vendedores' => $vendedores,
                        'propietarios' => $propietarios,
            ]);
        } catch (Throwable $e) {
            return $this->response->setJSON([
                        'error' => true,
                        'message' => $e->getMessage(),
                        'token' => csrf_hash(),
            ]);
        }
    }

    private function getOrderSeriesSAP(int $idEmpresa, int $bplIdSAP, string $objectCode = '17'): array {
        $series = [];
        try {
            $conn = $this->connectODBC($idEmpresa);
            $where = " WHERE \"ObjectCode\" = '{$objectCode}' AND \"Locked\" = 'N' ";
            if ($bplIdSAP > 0) {
                $where .= " AND \"BPLId\" = {$bplIdSAP} ";
            }
            $sql = 'SELECT "Series", "SeriesName", "NextNumber", "BPLId" FROM "NNM1" ' . $where . ' ORDER BY "Series" ASC';
            $rs = @odbc_exec($conn, $sql);
            if ($rs) {
                while ($row = odbc_fetch_array($rs)) {
                    $series[] = [
                        'id' => (int) $row['Series'],
                        'seriesName' => trim($this->toUtf8($row['SeriesName'] ?? '')),
                        'nextNumber' => (int) ($row['NextNumber'] ?? 0),
                        'bplId' => (int) ($row['BPLId'] ?? 0),
                        'text' => trim($this->toUtf8($row['SeriesName'] ?? '')) . ' (Sig: ' . (int) ($row['NextNumber'] ?? 0) . ')',
                    ];
                }
                odbc_free_result($rs);
            }
            odbc_close($conn);
        } catch (Throwable $ignore) {
            
        }

        return $series;
    }

    private function getAllowedBranchIdsForUser(int $idUser, array $empresasID): array {
        $db = \Config\Database::connect();

        if ($db->tableExists('usuarios_sucursal')) {
            $rows = $db->table('usuarios_sucursal')
                    ->select('idSucursal')
                    ->where('idUsuario', $idUser)
                    ->where('status', 'on')
                    ->get()
                    ->getResultArray();

            if (!empty($rows)) {
                return array_column($rows, 'idSucursal');
            }
        }

        $builder = $this->sucursales->builder();
        $this->applyCompanyFilter($builder, 'branchoffices', $empresasID);
        $rows = $builder->where('deleted_at', null)->get()->getResultArray();

        return !empty($rows) ? array_column($rows, 'id') : [0];
    }

    private function getUserBranchesWithSAP(int $idUser, int $idEmpresa): array {
        $db = \Config\Database::connect();
        $allowedIds = $this->getAllowedBranchIdsForUser($idUser, [$idEmpresa]);

        $builder = $this->sucursales->builder();
        $this->applyCompanyFilter($builder, 'branchoffices', $idEmpresa);
        $localBranches = $builder
                ->whereIn('id', $allowedIds)
                ->where('deleted_at', null)
                ->get()
                ->getResultArray();

        if (empty($localBranches)) {
            return [];
        }

        $mapBpl = [];
        if ($db->tableExists('link_sap_branchoffice')) {
            $enlBuilder = $this->linkSapBranchOffice->builder();
            $this->applyCompanyFilter($enlBuilder, 'link_sap_branchoffice', $idEmpresa);
            $enlaces = $enlBuilder->where('deleted_at', null)->get()->getResultArray();

            foreach ($enlaces as $enl) {
                $mapBpl[(int) $enl['idBranchOffice']] = (int) $enl['idBranchOfficeSAP'];
            }
        }

        $sapIvaByBpl = [];
        try {
            $conn = $this->connectODBC($idEmpresa);
            $rs = @odbc_exec($conn, 'SELECT "BPLId", "BPLName", "U_Impuesto" FROM "OBPL" WHERE "Disabled" = \'N\'');
            if ($rs) {
                while ($row = odbc_fetch_array($rs)) {
                    $bplId = (int) $row['BPLId'];
                    $sapIvaByBpl[$bplId] = [
                        'name' => $this->toUtf8($row['BPLName'] ?? ''),
                        'porcIva' => isset($row['U_Impuesto']) ? (float) $row['U_Impuesto'] : 16.0,
                    ];
                }
                odbc_free_result($rs);
            }
            odbc_close($conn);
        } catch (Throwable $ignore) {
            
        }

        $result = [];
        foreach ($localBranches as $br) {
            $idSuc = (int) $br['id'];
            $bplId = $mapBpl[$idSuc] ?? (int) ($br['key'] ?? $idSuc);
            $ivaLocal = isset($br['tax']) && is_numeric($br['tax']) && (float) $br['tax'] > 0 ? (float) $br['tax'] : null;
            $ivaSap = $ivaLocal ?? ($sapIvaByBpl[$bplId]['porcIva'] ?? 16.0);
            $nombre = ($br['key'] ?? $idSuc) . ' - ' . ($br['name'] ?? $sapIvaByBpl[$bplId]['name'] ?? 'Sucursal');

            $result[] = [
                'idSucursal' => $idSuc,
                'bplIdSAP' => $bplId,
                'text' => $nombre,
                'porcIva' => $ivaSap,
            ];
        }

        return $result;
    }

    private function getUserPriceLists(int $idUser, int $idEmpresa): array {
        $db = \Config\Database::connect();
        if (!$db->tableExists('user_pricelist')) {
            return [];
        }

        $builder = $this->userPricelistModel->builder();
        $this->applyCompanyFilter($builder, 'user_pricelist', $idEmpresa);

        if ($db->fieldExists('iduser', 'user_pricelist')) {
            $builder->groupStart()
                    ->where('iduser', $idUser)
                    ->orWhere('iduser', 0)
                    ->groupEnd();
        }

        $rows = $builder
                ->where('deleted_at', null)
                ->orderBy('idPriceList', 'ASC')
                ->get()
                ->getResultArray();

        $lists = [];
        foreach ($rows as $r) {
            $lists[] = [
                'id' => (int) $r['idPriceList'],
                'text' => !empty($r['namePriceList']) ? $r['namePriceList'] : ($r['idPriceList'] . ' - Lista ' . $r['idPriceList']),
            ];
        }

        return $lists;
    }

    private function getUserWarehouses(int $idUser, int $idEmpresa, int $idSucursal): array {
        $bplIdSAP = 0;
        $db = \Config\Database::connect();

        if ($db->tableExists('link_sap_branchoffice')) {
            $enlBuilder = $this->linkSapBranchOffice->builder();
            $this->applyCompanyFilter($enlBuilder, 'link_sap_branchoffice', $idEmpresa);
            $enlace = $enlBuilder
                    ->where('idBranchOffice', $idSucursal)
                    ->where('deleted_at', null)
                    ->get()
                    ->getRowArray();

            if ($enlace && !empty($enlace['idBranchOfficeSAP'])) {
                $bplIdSAP = (int) $enlace['idBranchOfficeSAP'];
            }
        }

        $allowedWhsCodes = [];
        foreach (['user_warehouse', 'usuarios_almacen', 'user_warehouses'] as $whsTable) {
            if ($db->tableExists($whsTable)) {
                $fields = $db->getFieldNames($whsTable);
                $userCol = in_array('iduser', $fields, true) ? 'iduser' : (in_array('idUsuario', $fields, true) ? 'idUsuario' : 'idUser');
                $whsCol = in_array('whsCode', $fields, true) ? 'whsCode' : (in_array('idAlmacen', $fields, true) ? 'idAlmacen' : 'warehouse');

                $q = $db->table($whsTable)->where($userCol, $idUser);
                $this->applyCompanyFilter($q, $whsTable, $idEmpresa);
                if (in_array('deleted_at', $fields, true)) {
                    $q->where('deleted_at', null);
                }
                $rows = $q->get()->getResultArray();
                if (!empty($rows)) {
                    $allowedWhsCodes = array_column($rows, $whsCol);
                }
                break;
            }
        }

        $warehouses = [];
        try {
            $conn = $this->connectODBC($idEmpresa);
            $where = ' WHERE "Locked" = \'N\' ';

            if ($bplIdSAP > 0) {
                $where .= " AND \"BPLid\" = {$bplIdSAP} ";
            }

            if (!empty($allowedWhsCodes)) {
                $escapedCodes = array_map(fn($c) => "'" . str_replace("'", "''", trim((string) $c)) . "'", $allowedWhsCodes);
                $where .= ' AND "WhsCode" IN (' . implode(',', $escapedCodes) . ') ';
            }

            $sql = 'SELECT "WhsCode", "WhsName", "U_DesMax" FROM "OWHS" ' . $where . ' ORDER BY "WhsCode" ASC';
            $rs = @odbc_exec($conn, $sql);
            if (!$rs) {
                $sql = 'SELECT "WhsCode", "WhsName" FROM "OWHS" ' . $where . ' ORDER BY "WhsCode" ASC';
                $rs = odbc_exec($conn, $sql);
            }
            if ($rs) {
                while ($row = odbc_fetch_array($rs)) {
                    $code = trim($this->toUtf8($row['WhsCode']));
                    $name = trim($this->toUtf8($row['WhsName']));
                    $rawMax = $row['U_DesMax'] ?? null;
                    $desMax = ($rawMax !== null && trim((string) $rawMax) !== '' && is_numeric($rawMax)) ? (float) $rawMax : null;

                    $warehouses[] = [
                        'id' => $code,
                        'text' => "{$code} - {$name}",
                        'desMax' => $desMax,
                    ];
                }
                odbc_free_result($rs);
            }
            odbc_close($conn);
        } catch (Throwable $e) {
            log_message('error', 'Error en getUserWarehouses (SalesOrders): ' . $e->getMessage());
        }

        return $warehouses;
    }

    /**
     * Resuelve tanto el SlpCode (Empleado de ventas) como el OwnerCode (empID de OHEM)
     * vinculados al usuario de CodeIgniter en `employee_sap_link`.
     */
    private function resolveLinkedEmployeeInfo(int $idEmpresa, int $idUser): array {
        $info = ['slpCode' => null, 'ownerCode' => null];
        $db = \Config\Database::connect();
        $rawSapEmp = null;

        if ($db->tableExists('employee_sap_link')) {
            $builder = $this->employeeSapLink->builder();
            $this->applyCompanyFilter($builder, 'employee_sap_link', $idEmpresa);
            $linkRow = $builder
                    ->where('iduser', $idUser)
                    ->where('deleted_at', null)
                    ->get()
                    ->getRowArray();

            if ($linkRow && !empty($linkRow['sapemployee']) && (int) $linkRow['sapemployee'] > 0) {
                $rawSapEmp = (int) $linkRow['sapemployee'];
            }
        }

        if ($rawSapEmp === null) {
            return $info;
        }

        try {
            $conn = $this->connectODBC($idEmpresa);

            $rsOhem = @odbc_exec($conn, "SELECT \"empID\", \"salesPrson\" FROM \"OHEM\" WHERE \"empID\" = {$rawSapEmp} LIMIT 1");
            if ($rsOhem && ($rowOhem = odbc_fetch_array($rsOhem))) {
                $info['ownerCode'] = (int) $rowOhem['empID'];
                $salesPrson = (int) ($rowOhem['salesPrson'] ?? -1);
                odbc_free_result($rsOhem);
                if ($salesPrson > 0) {
                    $info['slpCode'] = $salesPrson;
                }
            }

            if ($info['slpCode'] === null) {
                $rsOslp = @odbc_exec($conn, "SELECT \"SlpCode\" FROM \"OSLP\" WHERE \"SlpCode\" = {$rawSapEmp} AND \"SlpCode\" > 0 LIMIT 1");
                if ($rsOslp && ($rowOslp = odbc_fetch_array($rsOslp))) {
                    $info['slpCode'] = (int) $rowOslp['SlpCode'];
                    odbc_free_result($rsOslp);
                }
            }

            odbc_close($conn);
        } catch (Throwable $ignore) {
            $info['slpCode'] = $rawSapEmp;
        }

        return $info;
    }

    // =========================================================================
    // 4. BUSCADORES AJAX SAP: CLIENTES (OCRD + OCPR) Y ARTÍCULOS (OITM + ITM1)
    // =========================================================================

    public function getClientsSAPAjax() {
        try {
            $idEmpresa = (int) ($this->request->getPost('idEmpresa') ?? 0);
            $bplIdSAP = (int) ($this->request->getPost('bplIdSAP') ?? 0);
            $searchTerm = trim((string) ($this->request->getPost('searchTerm') ?? ''));

            $conn = $this->connectODBC($idEmpresa);

            $joinBranch = '';
            if ($bplIdSAP > 0) {
                $joinBranch = " INNER JOIN \"CRD8\" B
                                    ON B.\"CardCode\" = T0.\"CardCode\"
                                   AND B.\"BPLId\" = {$bplIdSAP}
                                   AND IFNULL(B.\"DisabledBP\", 'N') = 'N' ";
            }

            $where = " WHERE T0.\"CardType\" = 'C' AND T0.\"validFor\" = 'Y' AND T0.\"frozenFor\" = 'N' ";

            if ($searchTerm !== '') {
                $escaped = str_replace("'", "''", $searchTerm);
                $where .= " AND (UPPER(T0.\"CardCode\") LIKE UPPER('%{$escaped}%') OR UPPER(T0.\"CardName\") LIKE UPPER('%{$escaped}%') OR UPPER(T0.\"LicTradNum\") LIKE UPPER('%{$escaped}%')) ";
            }

            $sql = "
                SELECT T0.\"CardCode\", T0.\"CardName\", T0.\"LicTradNum\"
                FROM \"OCRD\" T0
                {$joinBranch}
                {$where}
                ORDER BY T0.\"CardName\" ASC
                LIMIT 30
            ";
            $rs = odbc_exec($conn, $sql);

            $results = [];
            if ($rs) {
                while ($row = odbc_fetch_array($rs)) {
                    $code = trim($this->toUtf8($row['CardCode']));
                    $name = trim($this->toUtf8($row['CardName']));
                    $rfc = trim($this->toUtf8($row['LicTradNum'] ?? ''));
                    $results[] = [
                        'id' => $code,
                        'text' => "{$code} - {$name}" . ($rfc ? " ({$rfc})" : ''),
                        'cardName' => $name,
                        'rfc' => $rfc,
                    ];
                }
                odbc_free_result($rs);
            }
            odbc_close($conn);

            return $this->response->setJSON([
                        'token' => csrf_hash(),
                        'results' => $results,
            ]);
        } catch (Throwable $e) {
            return $this->response->setJSON(['token' => csrf_hash(), 'results' => []]);
        }
    }

    public function getClientDataSAPAjax() {
        try {
            $idEmpresa = (int) ($this->request->getPost('idEmpresa') ?? 0);
            $cardCode = trim((string) ($this->request->getPost('cardCode') ?? ''));

            if ($cardCode === '') {
                return $this->response->setJSON(['token' => csrf_hash(), 'contacts' => []]);
            }

            $conn = $this->connectODBC($idEmpresa);
            $codeClean = str_replace("'", "''", $cardCode);

            $sql = "
                SELECT
                    T0.\"CardName\",
                    T0.\"LicTradNum\",
                    T0.\"GroupNum\",
                    COALESCE(
                        NULLIF(TRIM(T0.\"PymCode\"), ''),
                        (SELECT MIN(C2.\"PymCode\") FROM \"CRD2\" C2 WHERE C2.\"CardCode\" = T0.\"CardCode\")
                    ) AS \"PymCode\",
                    T0.\"ListNum\",
                    T0.\"SlpCode\",
                    T0.\"Currency\",
                    T1.\"ListName\",
                    COALESCE(T2.\"ExtraDays\", 0) AS \"ExtraDays\",
                    COALESCE(T2.\"ExtraMonth\", 0) AS \"ExtraMonth\",
                    COALESCE(T2.\"InstNum\", 0) AS \"InstNum\"
                FROM \"OCRD\" T0
                LEFT JOIN \"OPLN\" T1 ON T0.\"ListNum\" = T1.\"ListNum\"
                LEFT JOIN \"OCTG\" T2 ON T0.\"GroupNum\" = T2.\"GroupNum\"
                WHERE T0.\"CardCode\" = '{$codeClean}'
                LIMIT 1
            ";

            $data = [
                'cardName' => '',
                'rfc' => '',
                'groupNum' => '',
                'paymentMethod' => '',
                'metodoPago' => 'PUE',
                'listNum' => '',
                'listName' => '',
                'slpCode' => '',
                'moneda' => 'MXP',
                'regimenFiscal' => '',
                'usoCFDI' => '',
                'contacts' => [],
            ];

            $extraDays = 0;
            $extraMonth = 0;
            $instNum = 0;

            $rs = @odbc_exec($conn, $sql);
            if ($rs && ($row = odbc_fetch_array($rs))) {
                $curr = trim($this->toUtf8($row['Currency'] ?? 'MXP'));
                if ($curr === '##' || $curr === '') {
                    $curr = 'MXP';
                }
                $data['cardName'] = trim($this->toUtf8($row['CardName'] ?? ''));
                $data['rfc'] = trim($this->toUtf8($row['LicTradNum'] ?? ''));
                $data['groupNum'] = (int) ($row['GroupNum'] ?? 0);
                $data['paymentMethod'] = trim($this->toUtf8($row['PymCode'] ?? ''));
                $data['listNum'] = (int) ($row['ListNum'] ?? 0);
                $data['listName'] = trim($this->toUtf8($row['ListName'] ?? ''));
                $data['slpCode'] = (int) ($row['SlpCode'] ?? 0);
                $data['moneda'] = $curr;
                $extraDays = (int) ($row['ExtraDays'] ?? 0);
                $extraMonth = (int) ($row['ExtraMonth'] ?? 0);
                $instNum = (int) ($row['InstNum'] ?? 0);
                odbc_free_result($rs);
            }

            // Régimen Fiscal desde Socio de Negocios (U_RegimenFiscal con respaldo en U_B1SYS_FiscRegime)
            $rsReg = @odbc_exec($conn, "
                SELECT
                    COALESCE(
                        NULLIF(TRIM(\"U_RegimenFiscal\"), ''),
                        NULLIF(TRIM(\"U_B1SYS_FiscRegime\"), '')
                    ) AS \"RegimenFiscal\"
                FROM \"OCRD\"
                WHERE \"CardCode\" = '{$codeClean}'
                LIMIT 1
            ");
            if ($rsReg && ($rf = odbc_fetch_array($rsReg))) {
                $rawReg = trim($this->toUtf8($rf['RegimenFiscal'] ?? ''));
                if (preg_match('/^(\d{3})\b/', $rawReg, $mReg)) {
                    $data['regimenFiscal'] = $mReg[1];
                } else {
                    $data['regimenFiscal'] = $rawReg;
                }
                odbc_free_result($rsReg);
            }

            // Uso CFDI opcional desde B1SYS (en consulta separada para no interferir si el campo no existe)
            $rsUso = @odbc_exec($conn, "SELECT TRIM(\"U_B1SYS_MainUsage\") AS \"UsoCFDI\" FROM \"OCRD\" WHERE \"CardCode\" = '{$codeClean}' LIMIT 1");
            if ($rsUso && ($ru = odbc_fetch_array($rsUso))) {
                $rawUso = trim($this->toUtf8($ru['UsoCFDI'] ?? ''));
                if ($rawUso !== '') {
                    $data['usoCFDI'] = $rawUso;
                }
                odbc_free_result($rsUso);
            }

            // Método de Pago por default conforme a Forma de Pago (OCRD.PymCode) y Condición de Pago (OCTG)
            if ($data['paymentMethod'] === '99') {
                $data['metodoPago'] = 'PPD';
            } elseif ($data['paymentMethod'] !== '') {
                $data['metodoPago'] = 'PUE';
            } elseif ($extraDays > 0 || $extraMonth > 0 || $instNum > 1) {
                $data['metodoPago'] = 'PPD';
            } else {
                $data['metodoPago'] = 'PUE';
            }

            $rsCnt = @odbc_exec($conn, "SELECT \"CntctCode\", \"Name\", \"Position\" FROM \"OCPR\" WHERE \"CardCode\" = '{$codeClean}' AND \"Active\" = 'Y' ORDER BY \"Name\" ASC");
            if ($rsCnt) {
                while ($rc = odbc_fetch_array($rsCnt)) {
                    $pos = trim($this->toUtf8($rc['Position'] ?? ''));
                    $data['contacts'][] = [
                        'id' => (int) $rc['CntctCode'],
                        'text' => trim($this->toUtf8($rc['Name'] ?? '')) . ($pos !== '' ? " ({$pos})" : ''),
                    ];
                }
                odbc_free_result($rsCnt);
            }

            odbc_close($conn);

            $data['token'] = csrf_hash();
            return $this->response->setJSON($data);
        } catch (Throwable $e) {
            return $this->response->setJSON(['token' => csrf_hash(), 'error' => $e->getMessage()]);
        }
    }

    // =========================================================================
    // 10B. IMPRESIÓN PDF ORDEN DE VENTA (TCPDF + PLANTILLA EN WRITABLE)
    // =========================================================================

    public function printOrder(int $idOrder) {
        $auth = service('authentication');
        if (!$auth->check()) {
            return redirect()->route('admin');
        }

        $uid = (int) user()->id;
        $empresas = $this->empresa->mdlEmpresasPorUsuario($uid);
        $empresasID = count($empresas) === 0 ? [0] : array_map('intval', array_column($empresas, 'id'));
        $allowedBranches = $this->getAllowedBranchIdsForUser($uid, $empresasID);
        $canViewAll = has_permission('salesOrdersSAP-view-all') || $this->canAuthorizeDiscount();

        $builder = $this->salesOrdersModel->builder();
        $this->applyCompanyFilter($builder, 'sales_orders_sap', $empresasID);
        $builder->whereIn('idSucursal', $allowedBranches);
        $builder->where('deleted_at', null);
        if (!$canViewAll) {
            $builder->where('idVendedor', $uid);
        }
        $order = $builder->where('id', $idOrder)->get()->getRowArray();

        if (!$order || (int) ($order['sapSynced'] ?? 0) !== 1 || (int) ($order['sapDocEntry'] ?? 0) <= 0) {
            return $this->response
                            ->setStatusCode(404)
                            ->setHeader('Content-Type', 'text/plain; charset=UTF-8')
                            ->setBody('Orden de Venta no encontrada o aún no sincronizada en SAP.');
        }

        $templateHtml = $this->cargarPlantillaOrden('orden_venta.html');
        if ($templateHtml === '') {
            return $this->response
                            ->setStatusCode(500)
                            ->setHeader('Content-Type', 'text/plain; charset=UTF-8')
                            ->setBody('No se encontró writable/templates/sales_orders_sap/orden_venta.html.');
        }

        $idEmpresa = (int) ($order['idEmpresa'] ?? 1);
        $docEntry = (int) $order['sapDocEntry'];

        try {
            $printData = $this->fetchOrderPrintData($idEmpresa, $docEntry);
        } catch (Throwable $e) {
            return $this->response
                            ->setStatusCode(500)
                            ->setHeader('Content-Type', 'text/plain; charset=UTF-8')
                            ->setBody('Error consultando Orden de Venta en SAP: ' . $e->getMessage());
        }

        $hdr = $printData['header'];
        $lines = $printData['lines'];
        $emisor = $printData['emisor'];

        // Logo corporativo compatible con TCPDF
        $datosEmpresa = $this->empresa->find($idEmpresa) ?: $this->empresa->first();
        $rutasLogo = [
            'writable/templates/sales_orders_sap/logoReportes.png',
            'writable/templates/invoices_sap/logoReportes.png',
            'writable/templates/vales/logoReportes.png',
            'writable/templates/quotes/logoReportes.png',
            'public/img/logoReportes.png',
            'public/images/logoReportes.png',
        ];
        if (!empty($datosEmpresa['logo'])) {
            array_unshift($rutasLogo, 'public/images/logo/' . $datosEmpresa['logo']);
        }
        $logoPath = $this->prepararImagenTCPDF($rutasLogo, 'pdf_ord_logo_' . $idEmpresa);
        $logoHtml = $logoPath ? '<img src="' . $logoPath . '" style="width:120px;">' : '';

        // Determinar moneda y montos (local vs extranjera)
        $isForeign = ($hdr['curSource'] === 'C' && strtoupper($hdr['docCur']) !== strtoupper($emisor['mainCurrency']));
        $monedaIso = $hdr['isoCurr'] ?: ($hdr['docCur'] ?: 'MXN');
        $docTotal = $isForeign ? $hdr['docTotalFC'] : $hdr['docTotal'];
        $discSum = $isForeign ? $hdr['discSumFC'] : $hdr['discSum'];

        // Construir filas de partidas y acumular subtotal / IVA
        $filasPartidas = '';
        $subTotalSum = 0.0;
        $ivaSum = 0.0;

        foreach ($lines as $ln) {
            $importeLinea = $isForeign ? $ln['totalFrgn'] : $ln['lineTotal'];
            $ivaLinea = $isForeign ? $ln['vatSumFrgn'] : $ln['vatSum'];
            $subTotalSum += $importeLinea;
            $ivaSum += $ivaLinea;

            $descExtra = $ln['text'] !== '' ? '<br><span style="font-size:6.8pt; color:#444444;">' . nl2br(esc($ln['text'])) . '</span>' : '';

            $filasPartidas .= '<tr>'
                    . '<td width="10%" align="right" style="font-size:7.6pt; border:0.5px solid #444444;">' . number_format($ln['quantity'], 2) . '</td>'
                    . '<td width="10%" align="center" style="font-size:7.6pt; border:0.5px solid #444444;">' . esc($ln['uomCode'] ?: 'PZA') . '</td>'
                    . '<td width="44%" align="left" style="font-size:7.6pt; border:0.5px solid #444444;">' . esc($ln['dscription']) . $descExtra . '</td>'
                    . '<td width="11%" align="right" style="font-size:7.6pt; border:0.5px solid #444444;">$' . number_format($ivaLinea, 2) . '</td>'
                    . '<td width="12%" align="right" style="font-size:7.6pt; border:0.5px solid #444444;">$' . number_format($ln['price'], 2) . '</td>'
                    . '<td width="13%" align="right" style="font-size:7.6pt; border:0.5px solid #444444;">$' . number_format($importeLinea, 2) . '</td>'
                    . '</tr>';
        }

        // Totales con bordes y padding nativos de TCPDF
        $filasTotales = '<tr>'
                . '<td width="42%" align="right" style="font-size:8pt;">SUBTOTAL</td>'
                . '<td width="58%" align="right" style="font-size:8pt; border-top:0.8px solid #222222; border-left:0.8px solid #222222; border-right:0.8px solid #222222;">$' . number_format($subTotalSum, 2) . '</td>'
                . '</tr>';

        if ($discSum > 0) {
            $filasTotales .= '<tr>'
                    . '<td width="42%" align="right" style="font-size:8pt;">DESCUENTO</td>'
                    . '<td width="58%" align="right" style="font-size:8pt; border-left:0.8px solid #222222; border-right:0.8px solid #222222;">-$' . number_format($discSum, 2) . '</td>'
                    . '</tr>';
        }

        $filasTotales .= '<tr>'
                . '<td width="42%" align="right" style="font-size:8pt;">IVA</td>'
                . '<td width="58%" align="right" style="font-size:8pt; border-left:0.8px solid #222222; border-right:0.8px solid #222222;">$' . number_format($ivaSum, 2) . '</td>'
                . '</tr>'
                . '<tr>'
                . '<td width="42%" align="right" style="font-size:8.6pt; font-weight:bold;">TOTAL</td>'
                . '<td width="58%" align="right" style="font-size:8.6pt; font-weight:bold; border-left:0.8px solid #222222; border-right:0.8px solid #222222; border-bottom:0.8px solid #222222; background-color:#f2f2f2;">$' . number_format($docTotal, 2) . '</td>'
                . '</tr>';

        $badgeCancelada = $hdr['canceled'] === 'Y' ? '<table width="100%" cellpadding="2" cellspacing="0" border="0"><tr><td align="center" style="border:1px solid #c00000; color:#c00000; background-color:#fdecea; font-size:7.6pt; font-weight:bold;">CANCELADA EN SAP</td></tr></table>' : '';

        $bloqueObs = trim($hdr['comments']) !== '' ? '<table width="100%" cellpadding="5" cellspacing="0" border="0" style="border:0.7px solid #888888;"><tr><td align="left" style="font-size:7.5pt; line-height:1.35;"><strong>OBSERVACIONES:</strong><br>' . nl2br(esc($hdr['comments'])) . '</td></tr></table>' : '&nbsp;';

        $serieFolio = ($hdr['seriesName'] !== '' ? ($hdr['seriesName'] . '-') : '') . $hdr['docNum'];

        $emisorCiudadLinea = implode(', ', array_filter([
            $emisor['city'] !== '' ? $emisor['city'] : null,
            $emisor['zipCode'] !== '' ? ('C.P: ' . $emisor['zipCode']) : null,
            $emisor['state'] !== '' ? $emisor['state'] : null,
            $emisor['country'] !== '' ? $emisor['country'] : null,
        ]));

        $lugarExpedicion = implode(', ', array_filter([
            $hdr['bplCity'] !== '' ? $hdr['bplCity'] : null,
            $hdr['bplZipCode'] !== '' ? ('C.P: ' . $hdr['bplZipCode']) : null,
        ]));

        $reemplazos = [
            '{{SERIE_FOLIO}}' => esc($serieFolio),
            '{{LOGO_IMG}}' => $logoHtml,
            '{{EMISOR_NOMBRE}}' => esc($emisor['nombre']),
            '{{EMISOR_RFC}}' => esc($emisor['rfc']),
            '{{EMISOR_CALLE}}' => esc(trim($emisor['street'] . ' ' . $emisor['streetNo'])),
            '{{EMISOR_CIUDAD_LINEA}}' => esc($emisorCiudadLinea),
            '{{LUGAR_EXPEDICION}}' => esc($lugarExpedicion),
            '{{BADGE_CANCELADA}}' => $badgeCancelada,
            '{{DOC_NUM}}' => esc((string) $hdr['docNum']),
            '{{SERIES_NAME}}' => esc($hdr['seriesName']),
            '{{DOC_DATE}}' => esc($hdr['docDate']),
            '{{DOC_DUE_DATE}}' => esc($hdr['docDueDate']),
            '{{RECEPTOR_CODIGO}}' => esc($hdr['cardCode']),
            '{{RECEPTOR_NOMBRE}}' => esc($hdr['cardName']),
            '{{RECEPTOR_RFC}}' => esc($hdr['rfcReceptor']),
            '{{RECEPTOR_CALLE}}' => esc(trim($hdr['streetB'] . ' ' . $hdr['streetNoB'])),
            '{{RECEPTOR_COLONIA}}' => esc($hdr['blockB']),
            '{{RECEPTOR_CIUDAD}}' => esc($hdr['cityB']),
            '{{RECEPTOR_CP}}' => esc($hdr['zipCodeB']),
            '{{ENTREGA_CALLE}}' => esc(trim($hdr['streetS'] . ' ' . $hdr['streetNoS'])),
            '{{ENTREGA_COLONIA}}' => esc($hdr['blockS']),
            '{{ENTREGA_CIUDAD}}' => esc($hdr['cityS']),
            '{{ENTREGA_CP}}' => esc($hdr['zipCodeS']),
            '{{FILAS_PARTIDAS}}' => $filasPartidas,
            '{{BLOQUE_OBSERVACIONES}}' => $bloqueObs,
            '{{FILAS_TOTALES}}' => $filasTotales,
            '{{MONEDA_ISO}}' => esc($monedaIso),
        ];

        $htmlFinal = strtr($templateHtml, $reemplazos);

        $pdf = new class('P', 'mm', 'LETTER', true, 'UTF-8', false) extends \TCPDF {

            public function Footer() {
                $this->SetY(-12);
                $this->SetDrawColor(34, 34, 34);
                $this->SetLineWidth(0.3);
                $this->Line(9, $this->GetY(), $this->getPageWidth() - 9, $this->GetY());
                $this->SetY(-11);
                $this->SetFont('helvetica', '', 7.5);
                $this->Cell(0, 6, 'Página ' . $this->getAliasNumPage() . ' de ' . $this->getAliasNbPages(), 0, 0, 'R');
            }
        };

        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(true);
        $pdf->SetMargins(9, 9, 9);
        $pdf->SetFooterMargin(10);
        $pdf->SetAutoPageBreak(true, 16);
        $pdf->SetFont('helvetica', '', 8);
        $pdf->AddPage();
        $pdf->writeHTML($htmlFinal, true, false, true, false, '');

        if (ob_get_length()) {
            ob_end_clean();
        }

        $fileName = preg_replace('/[^A-Za-z0-9_\-]/', '_', 'OV_' . $serieFolio) . '.pdf';
        $pdfBinary = $pdf->Output($fileName, 'S');
        $disposition = $this->request->getGet('download') ? 'attachment' : 'inline';

        return $this->response
                        ->setStatusCode(200)
                        ->setHeader('Content-Type', 'application/pdf')
                        ->setHeader('Content-Disposition', $disposition . '; filename="' . $fileName . '"')
                        ->setHeader('Content-Length', (string) strlen($pdfBinary))
                        ->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
                        ->setBody($pdfBinary);
    }

    private function fetchOrderPrintData(int $idEmpresa, int $docEntry): array {
        $conn = $this->connectODBC($idEmpresa);

        try {
            // 1. Datos de la empresa emisora (OADM + ADM1)
            $emisor = [
                'nombre' => '',
                'rfc' => '',
                'mainCurrency' => 'MXP',
                'phone' => '',
                'street' => '',
                'streetNo' => '',
                'city' => '',
                'zipCode' => '',
                'state' => '',
                'country' => '',
            ];

            $rsEm = @odbc_exec($conn, '
                SELECT
                    T0."CompnyName",
                    T0."TaxIdNum",
                    T0."MainCurncy",
                    T0."Phone1",
                    T1."Street",
                    T1."StreetNo",
                    T1."City",
                    T1."ZipCode",
                    T1."State",
                    T1."Country"
                FROM "OADM" T0
                LEFT JOIN "ADM1" T1 ON 1 = 1
                LIMIT 1
            ');
            if ($rsEm && ($re = odbc_fetch_array($rsEm))) {
                $emisor = [
                    'nombre' => trim($this->toUtf8($re['CompnyName'] ?? '')),
                    'rfc' => trim($this->toUtf8($re['TaxIdNum'] ?? '')),
                    'mainCurrency' => trim($this->toUtf8($re['MainCurncy'] ?? 'MXP')) ?: 'MXP',
                    'phone' => trim($this->toUtf8($re['Phone1'] ?? '')),
                    'street' => trim($this->toUtf8($re['Street'] ?? '')),
                    'streetNo' => trim($this->toUtf8($re['StreetNo'] ?? '')),
                    'city' => trim($this->toUtf8($re['City'] ?? '')),
                    'zipCode' => trim($this->toUtf8($re['ZipCode'] ?? '')),
                    'state' => trim($this->toUtf8($re['State'] ?? '')),
                    'country' => trim($this->toUtf8($re['Country'] ?? '')),
                ];
                odbc_free_result($rsEm);
            }

            // 2. Cabecera de Orden de Venta (ORDR + NNM1 + OBPL + RDR12 + OCRD + OCRN)
            $sqlHdr = "
                SELECT
                    O.\"DocEntry\",
                    O.\"DocNum\",
                    IFNULL(N.\"SeriesName\", '') AS \"SeriesName\",
                    TO_VARCHAR(O.\"DocDate\", 'DD/MM/YYYY') AS \"DocDate\",
                    TO_VARCHAR(O.\"DocDueDate\", 'DD/MM/YYYY') AS \"DocDueDate\",
                    O.\"CardCode\",
                    O.\"CardName\",
                    COALESCE(NULLIF(TRIM(O.\"LicTradNum\"), ''), IFNULL(C.\"LicTradNum\", '')) AS \"LicTradNum\",
                    O.\"DocCur\",
                    O.\"CurSource\",
                    COALESCE(NULLIF(TRIM(CR.\"ISOCurrCod\"), ''), O.\"DocCur\", 'MXN') AS \"ISOCurr\",
                    IFNULL(O.\"DocTotal\", 0) AS \"DocTotal\",
                    IFNULL(O.\"DocTotalFC\", 0) AS \"DocTotalFC\",
                    IFNULL(O.\"DiscSum\", 0) AS \"DiscSum\",
                    IFNULL(O.\"DiscSumFC\", 0) AS \"DiscSumFC\",
                    IFNULL(O.\"Comments\", '') AS \"Comments\",
                    IFNULL(O.\"CANCELED\", 'N') AS \"CANCELED\",
                    IFNULL(B.\"City\", '') AS \"BPLCity\",
                    IFNULL(B.\"ZipCode\", '') AS \"BPLZipCode\",
                    IFNULL(R12.\"StreetB\", '') AS \"StreetB\",
                    IFNULL(R12.\"StreetNoB\", '') AS \"StreetNoB\",
                    IFNULL(R12.\"BlockB\", '') AS \"BlockB\",
                    IFNULL(R12.\"CityB\", '') AS \"CityB\",
                    IFNULL(R12.\"ZipCodeB\", '') AS \"ZipCodeB\",
                    IFNULL(R12.\"StreetS\", '') AS \"StreetS\",
                    IFNULL(R12.\"StreetNoS\", '') AS \"StreetNoS\",
                    IFNULL(R12.\"BlockS\", '') AS \"BlockS\",
                    IFNULL(R12.\"CityS\", '') AS \"CityS\",
                    IFNULL(R12.\"ZipCodeS\", '') AS \"ZipCodeS\"
                FROM \"ORDR\" O
                LEFT JOIN \"NNM1\" N ON N.\"Series\" = O.\"Series\"
                LEFT JOIN \"OBPL\" B ON B.\"BPLId\" = O.\"BPLId\"
                LEFT JOIN \"OCRD\" C ON C.\"CardCode\" = O.\"CardCode\"
                LEFT JOIN \"RDR12\" R12 ON R12.\"DocEntry\" = O.\"DocEntry\"
                LEFT JOIN \"OCRN\" CR ON CR.\"CurrCode\" = O.\"DocCur\"
                WHERE O.\"DocEntry\" = {$docEntry}
                LIMIT 1
            ";

            $rsHdr = odbc_exec($conn, $sqlHdr);
            $rowHdr = $rsHdr ? odbc_fetch_array($rsHdr) : null;
            if ($rsHdr) {
                odbc_free_result($rsHdr);
            }

            if (!$rowHdr) {
                throw new Exception("No se encontró la Orden de Venta DocEntry {$docEntry} en SAP.");
            }

            $cancRaw = strtoupper(trim((string) ($rowHdr['CANCELED'] ?? 'N')));
            $header = [
                'docEntry' => (int) ($rowHdr['DocEntry'] ?? $docEntry),
                'docNum' => (int) ($rowHdr['DocNum'] ?? 0),
                'seriesName' => trim($this->toUtf8($rowHdr['SeriesName'] ?? '')),
                'docDate' => trim((string) ($rowHdr['DocDate'] ?? '')),
                'docDueDate' => trim((string) ($rowHdr['DocDueDate'] ?? '')),
                'cardCode' => trim($this->toUtf8($rowHdr['CardCode'] ?? '')),
                'cardName' => trim($this->toUtf8($rowHdr['CardName'] ?? '')),
                'rfcReceptor' => trim($this->toUtf8($rowHdr['LicTradNum'] ?? '')),
                'docCur' => trim($this->toUtf8($rowHdr['DocCur'] ?? 'MXP')),
                'curSource' => trim((string) ($rowHdr['CurSource'] ?? 'L')),
                'isoCurr' => trim($this->toUtf8($rowHdr['ISOCurr'] ?? 'MXN')),
                'docTotal' => (float) ($rowHdr['DocTotal'] ?? 0),
                'docTotalFC' => (float) ($rowHdr['DocTotalFC'] ?? 0),
                'discSum' => (float) ($rowHdr['DiscSum'] ?? 0),
                'discSumFC' => (float) ($rowHdr['DiscSumFC'] ?? 0),
                'comments' => trim($this->toUtf8($rowHdr['Comments'] ?? '')),
                'canceled' => in_array($cancRaw, ['Y', 'C'], true) ? 'Y' : 'N',
                'bplCity' => trim($this->toUtf8($rowHdr['BPLCity'] ?? '')),
                'bplZipCode' => trim($this->toUtf8($rowHdr['BPLZipCode'] ?? '')),
                'streetB' => trim($this->toUtf8($rowHdr['StreetB'] ?? '')),
                'streetNoB' => trim($this->toUtf8($rowHdr['StreetNoB'] ?? '')),
                'blockB' => trim($this->toUtf8($rowHdr['BlockB'] ?? '')),
                'cityB' => trim($this->toUtf8($rowHdr['CityB'] ?? '')),
                'zipCodeB' => trim($this->toUtf8($rowHdr['ZipCodeB'] ?? '')),
                'streetS' => trim($this->toUtf8($rowHdr['StreetS'] ?? '')),
                'streetNoS' => trim($this->toUtf8($rowHdr['StreetNoS'] ?? '')),
                'blockS' => trim($this->toUtf8($rowHdr['BlockS'] ?? '')),
                'cityS' => trim($this->toUtf8($rowHdr['CityS'] ?? '')),
                'zipCodeS' => trim($this->toUtf8($rowHdr['ZipCodeS'] ?? '')),
            ];

            // 3. Partidas (RDR1 + OITM)
            $sqlLines = "
                SELECT
                    L.\"LineNum\",
                    IFNULL(L.\"ItemCode\", '') AS \"ItemCode\",
                    IFNULL(L.\"Dscription\", '') AS \"Dscription\",
                    IFNULL(L.\"Quantity\", 0) AS \"Quantity\",
                    COALESCE(NULLIF(TRIM(L.\"UomCode\"), ''), NULLIF(TRIM(L.\"unitMsr\"), ''), IFNULL(IT.\"SalUnitMsr\", ''), 'PZA') AS \"UomCode\",
                    IFNULL(L.\"Price\", 0) AS \"Price\",
                    IFNULL(L.\"LineTotal\", 0) AS \"LineTotal\",
                    IFNULL(L.\"TotalFrgn\", 0) AS \"TotalFrgn\",
                    IFNULL(L.\"VatSum\", 0) AS \"VatSum\",
                    IFNULL(L.\"VatSumFrgn\", 0) AS \"VatSumFrgn\",
                    IFNULL(L.\"VatPrcnt\", 0) AS \"VatPrcnt\",
                    IFNULL(L.\"Text\", '') AS \"LineText\"
                FROM \"RDR1\" L
                LEFT JOIN \"OITM\" IT ON IT.\"ItemCode\" = L.\"ItemCode\"
                WHERE L.\"DocEntry\" = {$docEntry}
                ORDER BY L.\"VisOrder\" ASC, L.\"LineNum\" ASC
            ";

            $lines = [];
            $rsLn = odbc_exec($conn, $sqlLines);
            if ($rsLn) {
                while ($r = odbc_fetch_array($rsLn)) {
                    $lines[] = [
                        'lineNum' => (int) ($r['LineNum'] ?? 0),
                        'itemCode' => trim($this->toUtf8($r['ItemCode'] ?? '')),
                        'dscription' => trim($this->toUtf8($r['Dscription'] ?? '')),
                        'quantity' => (float) ($r['Quantity'] ?? 0),
                        'uomCode' => trim($this->toUtf8($r['UomCode'] ?? 'PZA')),
                        'price' => (float) ($r['Price'] ?? 0),
                        'lineTotal' => (float) ($r['LineTotal'] ?? 0),
                        'totalFrgn' => (float) ($r['TotalFrgn'] ?? 0),
                        'vatSum' => (float) ($r['VatSum'] ?? 0),
                        'vatSumFrgn' => (float) ($r['VatSumFrgn'] ?? 0),
                        'vatPrcnt' => (float) ($r['VatPrcnt'] ?? 0),
                        'text' => trim($this->toUtf8($r['LineText'] ?? '')),
                    ];
                }
                odbc_free_result($rsLn);
            }

            return [
                'emisor' => $emisor,
                'header' => $header,
                'lines' => $lines,
            ];
        } finally {
            odbc_close($conn);
        }
    }

    private function cargarPlantillaOrden(string $fileName): string {
        $clean = basename($fileName);
        if (!preg_match('/^[a-zA-Z0-9_\-\.]+\.html$/', $clean)) {
            return '';
        }

        $path = WRITEPATH . 'templates/sales_orders_sap/' . $clean;
        if (!is_file($path)) {
            return '';
        }

        $content = (string) file_get_contents($path);
        if (preg_match('/<\?(php|=)?|<script\b/i', $content)) {
            return '';
        }

        return $content;
    }

    public function getProductsSAPAjax() {
        $idUser = (int) user()->id;
        $idEmpresa = (int) ($this->request->getPost('idEmpresa') ?? 0);
        $idPriceList = (int) ($this->request->getPost('idPriceList') ?? 0);
        $whsCode = trim((string) ($this->request->getPost('whsCode') ?? ''));
        $draw = (int) ($this->request->getPost('draw') ?? 1);
        $start = (int) ($this->request->getPost('start') ?? 0);
        $length = (int) ($this->request->getPost('length') ?? 10);
        $searchValue = trim((string) ($this->request->getPost('search')['value'] ?? ''));

        $plBuilder = $this->userPricelistModel->builder();
        $this->applyCompanyFilter($plBuilder, 'user_pricelist', $idEmpresa);
        $hasAccessList = $plBuilder
                ->groupStart()
                ->where('iduser', $idUser)
                ->orWhere('iduser', 0)
                ->groupEnd()
                ->where('idPriceList', $idPriceList)
                ->where('deleted_at', null)
                ->get()
                ->getRowArray();

        if (!$hasAccessList || $idPriceList <= 0) {
            return $this->response->setJSON([
                        'draw' => $draw,
                        'recordsTotal' => 0,
                        'recordsFiltered' => 0,
                        'data' => [],
                        'token' => csrf_hash(),
            ]);
        }

        try {
            $conn = $this->connectODBC($idEmpresa);
            $whsClean = str_replace("'", "''", $whsCode);

            $joinWhs = $whsClean !== '' ? " LEFT JOIN \"OITW\" T2 ON T0.\"ItemCode\" = T2.\"ItemCode\" AND T2.\"WhsCode\" = '{$whsClean}' " : '';
            $selectWhs = $whsClean !== '' ? ' COALESCE(T2."OnHand", 0) AS "Stock" ' : ' COALESCE(T0."OnHand", 0) AS "Stock" ';

            $where = " WHERE T0.\"SellItem\" = 'Y' AND T0.\"validFor\" = 'Y' AND T0.\"frozenFor\" = 'N' AND T1.\"PriceList\" = {$idPriceList} AND T1.\"Price\" > 0 ";

            if ($searchValue !== '') {
                $escaped = str_replace("'", "''", $searchValue);
                $where .= " AND (UPPER(T0.\"ItemCode\") LIKE UPPER('%{$escaped}%') OR UPPER(T0.\"ItemName\") LIKE UPPER('%{$escaped}%')) ";
            }

            $sqlCount = "SELECT COUNT(*) AS \"Total\" FROM \"OITM\" T0 INNER JOIN \"ITM1\" T1 ON T0.\"ItemCode\" = T1.\"ItemCode\" {$where}";
            $rsCount = odbc_exec($conn, $sqlCount);
            $rowCount = $rsCount ? odbc_fetch_array($rsCount) : ['Total' => 0];
            $recordsTotal = (int) ($rowCount['Total'] ?? 0);
            if ($rsCount) {
                odbc_free_result($rsCount);
            }

            $sqlPaged = "
                SELECT * FROM (
                    SELECT
                        T0.\"ItemCode\",
                        T0.\"ItemName\",
                        T0.\"SalUnitMsr\",
                        T0.\"InvntryUom\",
                        T0.\"QryGroup4\",
                        COALESCE(T1.\"Price\", 0) AS \"Price\",
                        {$selectWhs},
                        ROW_NUMBER() OVER (ORDER BY T0.\"ItemCode\" ASC) AS rn
                    FROM \"OITM\" T0
                    INNER JOIN \"ITM1\" T1 ON T0.\"ItemCode\" = T1.\"ItemCode\"
                    {$joinWhs}
                    {$where}
                ) AS q
                WHERE rn > {$start} AND rn <= " . ($start + $length) . "
                ORDER BY rn
            ";

            $rsData = odbc_exec($conn, $sqlPaged);
            $data = [];

            if ($rsData) {
                while ($row = odbc_fetch_array($rsData)) {
                    $data[] = [
                        'ItemCode' => trim($this->toUtf8($row['ItemCode'])),
                        'ItemName' => trim($this->toUtf8($row['ItemName'])),
                        'Unidad' => trim($this->toUtf8($row['SalUnitMsr'] ?: ($row['InvntryUom'] ?? 'PZA'))) ?: 'PZA',
                        'Price' => round((float) ($row['Price'] ?? 0), 4),
                        'Stock' => round((float) ($row['Stock'] ?? 0), 2),
                        'UsaVale' => trim((string) ($row['QryGroup4'] ?? 'N')) === 'Y',
                    ];
                }
                odbc_free_result($rsData);
            }
            odbc_close($conn);

            return $this->response->setJSON([
                        'draw' => $draw,
                        'recordsTotal' => $recordsTotal,
                        'recordsFiltered' => $recordsTotal,
                        'data' => $data,
                        'token' => csrf_hash(),
            ]);
        } catch (Throwable $e) {
            return $this->response->setJSON([
                        'draw' => $draw,
                        'recordsTotal' => 0,
                        'recordsFiltered' => 0,
                        'data' => [],
                        'error' => $e->getMessage(),
                        'token' => csrf_hash(),
            ]);
        }
    }

    // =========================================================================
    // 5. COPIAR DE: OFERTAS DE VENTA ABIERTAS EN SAP (OQUT / OBJTYPE 23)
    // =========================================================================

    public function getOpenQuotesSAPAjax() {
        try {
            $idEmpresa = (int) ($this->request->getPost('idEmpresa') ?? 0);
            $cardCode = trim((string) ($this->request->getPost('cardCode') ?? ''));
            $bplIdSAP = (int) ($this->request->getPost('bplIdSAP') ?? 0);

            if ($cardCode === '') {
                throw new Exception('Seleccione primero un Cliente SAP para buscar Ofertas abiertas.');
            }

            $conn = $this->connectODBC($idEmpresa);
            $codeClean = str_replace("'", "''", $cardCode);
            $whereBpl = $bplIdSAP > 0 ? " AND Q.\"BPLId\" = {$bplIdSAP} " : '';

            $sql = "
                SELECT
                    Q.\"DocEntry\",
                    Q.\"DocNum\",
                    TO_VARCHAR(Q.\"DocDate\", 'YYYY-MM-DD') AS \"DocDate\",
                    TO_VARCHAR(Q.\"DocDueDate\", 'YYYY-MM-DD') AS \"DocDueDate\",
                    Q.\"CardCode\",
                    Q.\"CardName\",
                    Q.\"NumAtCard\",
                    Q.\"DocTotal\",
                    Q.\"Comments\",
                    COUNT(L.\"LineNum\") AS \"OpenLines\",
                    (
                        SELECT COUNT(DISTINCT R1.\"DocEntry\")
                        FROM \"RDR1\" R1
                        INNER JOIN \"ORDR\" O ON O.\"DocEntry\" = R1.\"DocEntry\" AND O.\"CANCELED\" = 'N'
                        WHERE R1.\"BaseType\" = 23 AND R1.\"BaseEntry\" = Q.\"DocEntry\"
                    ) AS \"LinkedOrders\"
                FROM \"OQUT\" Q
                INNER JOIN \"QUT1\" L
                    ON L.\"DocEntry\" = Q.\"DocEntry\"
                   AND L.\"LineStatus\" = 'O'
                   AND L.\"OpenQty\" > 0
                WHERE Q.\"CardCode\" = '{$codeClean}'
                  AND Q.\"DocStatus\" = 'O'
                  AND Q.\"CANCELED\" = 'N'
                  {$whereBpl}
                GROUP BY
                    Q.\"DocEntry\", Q.\"DocNum\", Q.\"DocDate\", Q.\"DocDueDate\",
                    Q.\"CardCode\", Q.\"CardName\", Q.\"NumAtCard\", Q.\"DocTotal\", Q.\"Comments\"
                ORDER BY Q.\"DocEntry\" DESC
                LIMIT 50
            ";

            $rs = odbc_exec($conn, $sql);
            $rows = [];
            if ($rs) {
                while ($r = odbc_fetch_array($rs)) {
                    $rows[] = [
                        'DocEntry' => (int) $r['DocEntry'],
                        'DocNum' => (int) $r['DocNum'],
                        'DocDate' => trim((string) ($r['DocDate'] ?? '')),
                        'DocDueDate' => trim((string) ($r['DocDueDate'] ?? '')),
                        'CardCode' => trim($this->toUtf8($r['CardCode'] ?? '')),
                        'CardName' => trim($this->toUtf8($r['CardName'] ?? '')),
                        'NumAtCard' => trim($this->toUtf8($r['NumAtCard'] ?? '')),
                        'DocTotal' => round((float) ($r['DocTotal'] ?? 0), 2),
                        'Comments' => trim($this->toUtf8($r['Comments'] ?? '')),
                        'OpenLines' => (int) ($r['OpenLines'] ?? 0),
                        'LinkedOrders' => (int) ($r['LinkedOrders'] ?? 0),
                    ];
                }
                odbc_free_result($rs);
            }
            odbc_close($conn);

            return $this->response->setJSON([
                        'error' => false,
                        'data' => $rows,
                        'token' => csrf_hash(),
            ]);
        } catch (Throwable $e) {
            return $this->response->setJSON([
                        'error' => true,
                        'message' => $e->getMessage(),
                        'data' => [],
                        'token' => csrf_hash(),
            ]);
        }
    }

    public function getQuoteLinesSAPAjax() {
        try {
            $idEmpresa = (int) ($this->request->getPost('idEmpresa') ?? 0);
            $docEntry = (int) ($this->request->getPost('docEntry') ?? 0);

            if ($docEntry <= 0) {
                throw new Exception('DocEntry de oferta inválido.');
            }

            $conn = $this->connectODBC($idEmpresa);

            $sqlHead = "
                SELECT
                    Q.\"DocEntry\",
                    Q.\"DocNum\",
                    Q.\"DocStatus\",
                    Q.\"CANCELED\",
                    Q.\"CardCode\",
                    Q.\"CardName\",
                    Q.\"NumAtCard\",
                    Q.\"GroupNum\",
                    Q.\"PeyMethod\",
                    Q.\"SlpCode\",
                    Q.\"OwnerCode\",
                    Q.\"Project\",
                    Q.\"BPLId\",
                    Q.\"DiscPrcnt\",
                    Q.\"Comments\",
                    Q.\"U_WhsCode\",
                    Q.\"U_TipoVenta\",
                    Q.\"U_UsoCFDI\",
                    Q.\"U_RegimenFiscal\",
                    Q.\"U_MetodoPago\",
                    Q.\"U_Timbrar\"
                FROM \"OQUT\" Q
                WHERE Q.\"DocEntry\" = {$docEntry}
                LIMIT 1
            ";

            $rsHead = odbc_exec($conn, $sqlHead);
            $head = $rsHead ? odbc_fetch_array($rsHead) : null;
            if ($rsHead) {
                odbc_free_result($rsHead);
            }

            if (!$head) {
                odbc_close($conn);
                throw new Exception("No se encontró la Oferta de Venta (DocEntry {$docEntry}) en SAP.");
            }

            if (($head['CANCELED'] ?? 'N') === 'Y' || ($head['DocStatus'] ?? 'C') !== 'O') {
                odbc_close($conn);
                throw new Exception("La Oferta #{$head['DocNum']} ya está cerrada o cancelada en SAP.");
            }

            $linked = $this->findActiveTargetDocsForBase($conn, 23, $docEntry);
            if (!empty($linked)) {
                odbc_close($conn);
                throw new Exception(
                                "La Oferta #{$head['DocNum']} ya fue ligada en SAP a: " . implode(', ', $linked) . '.'
                        );
            }

            $sqlLines = "
                SELECT
                    L.\"LineNum\",
                    L.\"ItemCode\",
                    L.\"Dscription\",
                    L.\"WhsCode\",
                    L.\"unitMsr\",
                    L.\"Quantity\",
                    L.\"OpenQty\",
                    L.\"Price\",
                    L.\"DiscPrcnt\",
                    L.\"TaxCode\",
                    L.\"VatPrcnt\",
                    L.\"Project\",
                    L.\"OcrCode\",
                    L.\"OcrCode2\",
                    L.\"OcrCode3\",
                    COALESCE(W.\"OnHand\", 0) AS \"Stock\"
                FROM \"QUT1\" L
                LEFT JOIN \"OITW\" W ON W.\"ItemCode\" = L.\"ItemCode\" AND W.\"WhsCode\" = L.\"WhsCode\"
                WHERE L.\"DocEntry\" = {$docEntry}
                  AND L.\"LineStatus\" = 'O'
                  AND L.\"OpenQty\" > 0
                ORDER BY L.\"VisOrder\" ASC, L.\"LineNum\" ASC
            ";

            $rsLines = odbc_exec($conn, $sqlLines);
            $lines = [];
            if ($rsLines) {
                while ($l = odbc_fetch_array($rsLines)) {
                    $qty = (float) ($l['OpenQty'] ?? $l['Quantity'] ?? 0);
                    $price = (float) ($l['Price'] ?? 0);
                    $disc = (float) ($l['DiscPrcnt'] ?? 0);
                    $total = $qty * $price * (1 - ($disc / 100));

                    $lines[] = [
                        'baseType' => 23,
                        'baseEntry' => (int) $head['DocEntry'],
                        'baseLine' => (int) $l['LineNum'],
                        'clave' => trim($this->toUtf8($l['ItemCode'] ?? '')),
                        'descripcion' => trim($this->toUtf8($l['Dscription'] ?? '')),
                        'whsCode' => trim($this->toUtf8($l['WhsCode'] ?? '')),
                        'unidad' => trim($this->toUtf8($l['unitMsr'] ?? 'PZA')) ?: 'PZA',
                        'cantidad' => round($qty, 4),
                        'openQty' => round($qty, 4),
                        'precio' => round($price, 4),
                        'descuento' => round($disc, 4),
                        'taxCode' => trim($this->toUtf8($l['TaxCode'] ?? 'IVA16')),
                        'vatPrcnt' => (float) ($l['VatPrcnt'] ?? 16),
                        'total' => round($total, 2),
                        'stock' => round((float) ($l['Stock'] ?? 0), 2),
                        'proyecto' => trim($this->toUtf8($l['Project'] ?? '')),
                        'ocrCode' => trim($this->toUtf8($l['OcrCode'] ?? '')),
                        'ocrCode2' => trim($this->toUtf8($l['OcrCode2'] ?? '')),
                        'ocrCode3' => trim($this->toUtf8($l['OcrCode3'] ?? '')),
                    ];
                }
                odbc_free_result($rsLines);
            }

            odbc_close($conn);

            if (empty($lines)) {
                throw new Exception("La Oferta #{$head['DocNum']} ya no tiene partidas con cantidad pendiente.");
            }

            return $this->response->setJSON([
                        'error' => false,
                        'header' => [
                            'baseType' => 23,
                            'baseEntry' => (int) $head['DocEntry'],
                            'baseDocNum' => (int) $head['DocNum'],
                            'cardCode' => trim($this->toUtf8($head['CardCode'] ?? '')),
                            'cardName' => trim($this->toUtf8($head['CardName'] ?? '')),
                            'numAtCard' => trim($this->toUtf8($head['NumAtCard'] ?? '')),
                            'groupNum' => (int) ($head['GroupNum'] ?? 0),
                            'paymentMethod' => trim($this->toUtf8($head['PeyMethod'] ?? '')),
                            'slpCode' => (int) ($head['SlpCode'] ?? 0),
                            'ownerCode' => (int) ($head['OwnerCode'] ?? 0),
                            'proyecto' => trim($this->toUtf8($head['Project'] ?? '')),
                            'bplIdSAP' => (int) ($head['BPLId'] ?? 0),
                            'discPrcnt' => (float) ($head['DiscPrcnt'] ?? 0),
                            'comments' => trim($this->toUtf8($head['Comments'] ?? '')),
                            'whsCode' => trim($this->toUtf8($head['U_WhsCode'] ?? '')),
                            'tipoVenta' => trim($this->toUtf8($head['U_TipoVenta'] ?? 'C')) ?: 'C',
                            'usoCFDI' => trim($this->toUtf8($head['U_UsoCFDI'] ?? '')),
                            'regimenFiscal' => trim($this->toUtf8($head['U_RegimenFiscal'] ?? '')),
                            'metodoPago' => trim($this->toUtf8($head['U_MetodoPago'] ?? '')),
                            'timbrar' => trim($this->toUtf8($head['U_Timbrar'] ?? 'Y')) ?: 'Y',
                        ],
                        'lines' => $lines,
                        'token' => csrf_hash(),
            ]);
        } catch (Throwable $e) {
            return $this->response->setJSON([
                        'error' => true,
                        'message' => $e->getMessage(),
                        'token' => csrf_hash(),
            ]);
        }
    }

    private function findActiveTargetDocsForBase($conn, int $baseType, int $baseEntry, ?array $baseLines = null): array {
        $targets = [];
        $lineFilter = '';
        if (!empty($baseLines)) {
            $cleanLines = implode(',', array_map('intval', array_unique($baseLines)));
            $lineFilter = " AND L.\"BaseLine\" IN ({$cleanLines}) ";
        }

        $tables = [
            ['head' => 'ORDR', 'line' => 'RDR1', 'label' => 'Orden de Venta'],
            ['head' => 'ODLN', 'line' => 'DLN1', 'label' => 'Entrega'],
            ['head' => 'OINV', 'line' => 'INV1', 'label' => 'Factura'],
        ];

        foreach ($tables as $t) {
            $sql = "
                SELECT DISTINCT H.\"DocNum\", H.\"DocEntry\"
                FROM \"{$t['line']}\" L
                INNER JOIN \"{$t['head']}\" H ON H.\"DocEntry\" = L.\"DocEntry\"
                WHERE L.\"BaseType\" = {$baseType}
                  AND L.\"BaseEntry\" = {$baseEntry}
                  AND H.\"CANCELED\" = 'N'
                  {$lineFilter}
            ";
            $rs = @odbc_exec($conn, $sql);
            if ($rs) {
                while ($r = odbc_fetch_array($rs)) {
                    $targets[] = "{$t['label']} #{$r['DocNum']} (DocEntry {$r['DocEntry']})";
                }
                odbc_free_result($rs);
            }
        }

        return $targets;
    }

    // =========================================================================
    // 6. GUARDAR BORRADOR EN MARIADB + VALIDACIÓN U_DesMax + LOG (DIFF)
    // =========================================================================

    public function save() {
        $auth = service('authentication');
        if (!$auth->check()) {
            return $this->response->setJSON(['error' => true, 'message' => 'Sesión expirada.', 'token' => csrf_hash()]);
        }

        $idUser = (int) user()->id;
        $userName = (string) user()->username;
        $fullName = trim(user()->username . ' ' . (user()->firstname ?? '') . ' ' . (user()->lastname ?? ''));
        $canAuthorize = $this->canAuthorizeDiscount();
        $datos = $this->request->getPost();

        try {
            $idOrder = (int) ($datos['idOrder'] ?? 0);
            $idEmpresa = (int) ($datos['idEmpresa'] ?? 0);
            $idSucursal = (int) ($datos['idSucursal'] ?? 0);
            $idPriceList = (int) ($datos['idPriceList'] ?? 0);
            $whsCode = trim((string) ($datos['whsCode'] ?? ''));
            $cardCode = trim((string) ($datos['cardCode'] ?? ''));
            $cardName = trim((string) ($datos['cardName'] ?? ''));
            $uuid = trim((string) ($datos['UUID'] ?? generaUUID()));
            $productos = json_decode((string) ($datos['listaProductos'] ?? '[]'), true);

            if ($idEmpresa <= 0 || $idSucursal <= 0) {
                throw new Exception('Seleccione una Empresa y Sucursal válidas.');
            }
            if ($cardCode === '' || $cardCode === '0') {
                throw new Exception('Seleccione un Cliente de SAP.');
            }
            if ($cardName === '') {
                throw new Exception('Capture el Nombre del Cliente (CardName).');
            }
            if (empty($productos) || !is_array($productos)) {
                throw new Exception('La orden de venta no se puede guardar sin partidas.');
            }

            $existing = $idOrder > 0 ? $this->salesOrdersModel->find($idOrder) : $this->salesOrdersModel->where('UUID', $uuid)->first();

            if ($existing && (int) ($existing['sapSynced'] ?? 0) === 1) {
                throw new Exception("Esta orden ya fue sincronizada con SAP (DocNum: {$existing['sapDocNum']}) y no puede editarse.");
            }

            $db = \Config\Database::connect();
            $bplIdSAP = (int) ($datos['bplIdSAP'] ?? 0);
            if ($bplIdSAP <= 0 && $db->tableExists('link_sap_branchoffice')) {
                $enlBuilder = $this->linkSapBranchOffice->builder();
                $this->applyCompanyFilter($enlBuilder, 'link_sap_branchoffice', $idEmpresa);
                $enlace = $enlBuilder
                        ->where('idBranchOffice', $idSucursal)
                        ->where('deleted_at', null)
                        ->get()
                        ->getRowArray();
                if ($enlace && !empty($enlace['idBranchOfficeSAP'])) {
                    $bplIdSAP = (int) $enlace['idBranchOfficeSAP'];
                }
            }
            if ($bplIdSAP <= 0) {
                $bplIdSAP = $idSucursal;
            }

            $namePriceList = trim((string) ($datos['namePriceList'] ?? ''));
            if ($namePriceList === '' && $idPriceList > 0 && $db->tableExists('user_pricelist')) {
                $plBuilder = $this->userPricelistModel->builder();
                $this->applyCompanyFilter($plBuilder, 'user_pricelist', $idEmpresa);
                $plRow = $plBuilder->where('idPriceList', $idPriceList)->where('deleted_at', null)->get()->getRowArray();
                if ($plRow && !empty($plRow['namePriceList'])) {
                    $namePriceList = (string) $plRow['namePriceList'];
                }
            }

            $codigo = $existing ? (int) $existing['codigo'] : $this->salesOrdersModel->getNextFolio($idEmpresa, $idSucursal);
            $fechaDoc = !empty($datos['fecha']) ? date('Y-m-d', strtotime((string) $datos['fecha'])) : date('Y-m-d');
            $fechaEnt = !empty($datos['fechaEntrega']) ? date('Y-m-d', strtotime((string) $datos['fechaEntrega'])) : $fechaDoc;
            $fechaTax = !empty($datos['fechaDocumento']) ? date('Y-m-d', strtotime((string) $datos['fechaDocumento'])) : $fechaDoc;
            $descHeader = (float) ($datos['descuentoPrcnt'] ?? 0);

            // Evaluar límite de descuento por almacén (OWHS.U_DesMax)
            $authEval = $this->evaluateDiscountAuthorization($idEmpresa, $whsCode, $descHeader, $productos);
            $authMessage = '';

            if (!$authEval['required']) {
                $nextStatus = 'BOR';
                $authFields = [
                    'auth_required' => 0,
                    'auth_whs_code' => null,
                    'auth_max_allowed' => null,
                    'auth_max_applied' => $authEval['maxApplied'],
                    'authorized_by' => null,
                    'authorized_by_name' => null,
                    'authorized_at' => null,
                    'auth_notes' => null,
                ];
            } elseif ($canAuthorize) {
                $nextStatus = 'APR';
                $authFields = [
                    'auth_required' => 1,
                    'auth_whs_code' => $authEval['whsCode'],
                    'auth_max_allowed' => $authEval['maxAllowed'],
                    'auth_max_applied' => $authEval['maxApplied'],
                    'authorized_by' => $idUser,
                    'authorized_by_name' => $fullName,
                    'authorized_at' => date('Y-m-d H:i:s'),
                    'auth_notes' => 'Autorizado directamente al guardar por ' . $fullName . '. ' . implode(' | ', $authEval['violations']),
                ];
            } else {
                $nextStatus = 'AUT';
                $authMessage = 'La Orden #' . $codigo . ' se guardó en estatus PENDIENTE DE AUTORIZACIÓN (AUT) porque el descuento supera el límite permitido en SAP: '
                        . implode('; ', $authEval['violations']) . '.';
                $authFields = [
                    'auth_required' => 1,
                    'auth_whs_code' => $authEval['whsCode'],
                    'auth_max_allowed' => $authEval['maxAllowed'],
                    'auth_max_applied' => $authEval['maxApplied'],
                    'authorized_by' => null,
                    'authorized_by_name' => null,
                    'authorized_at' => null,
                    'auth_notes' => 'Requiere autorización de descuento: ' . implode(' | ', $authEval['violations']),
                ];
            }

            $saveData = array_merge([
                'idEmpresa' => $idEmpresa,
                'idSucursal' => $idSucursal,
                'bplIdSAP' => $bplIdSAP,
                'seriesSAP' => !empty($datos['seriesSAP']) ? (int) $datos['seriesSAP'] : null,
                'seriesName' => trim((string) ($datos['seriesName'] ?? '')),
                'codigo' => $codigo,
                'tipoVenta' => in_array($datos['tipoVenta'] ?? 'C', ['C', 'I', 'E'], true) ? $datos['tipoVenta'] : 'C',
                'whsCode' => $whsCode,
                'idPriceList' => $idPriceList,
                'namePriceList' => $namePriceList,
                'idVendedor' => $existing['idVendedor'] ?? $idUser,
                'nombreVendedor' => $existing['nombreVendedor'] ?? $fullName,
                'slpCodeSAP' => !empty($datos['slpCodeSAP']) ? (int) $datos['slpCodeSAP'] : null,
                'ownerCodeSAP' => !empty($datos['ownerCodeSAP']) ? (int) $datos['ownerCodeSAP'] : null,
                'cardCode' => $cardCode,
                'cardName' => mb_substr($cardName, 0, 100),
                'rfc' => trim((string) ($datos['rfc'] ?? '')),
                'cntctCode' => !empty($datos['cntctCode']) ? (int) $datos['cntctCode'] : null,
                'numAtCard' => trim((string) ($datos['numAtCard'] ?? '')),
                'moneda' => trim((string) ($datos['moneda'] ?? 'MXP')) ?: 'MXP',
                'tipoCambio' => (float) ($datos['tipoCambio'] ?? 1) ?: 1.0,
                'fecha' => $fechaDoc,
                'fechaEntrega' => $fechaEnt,
                'fechaDocumento' => $fechaTax,
                'groupNum' => isset($datos['groupNum']) && $datos['groupNum'] !== '' ? (int) $datos['groupNum'] : null,
                'groupNumName' => trim((string) ($datos['groupNumName'] ?? '')),
                'paymentMethod' => trim((string) ($datos['paymentMethod'] ?? '03')),
                'proyecto' => trim((string) ($datos['proyecto'] ?? '')),
                'regimenFiscal' => trim((string) ($datos['regimenFiscal'] ?? '601')),
                'timbrar' => (($datos['timbrar'] ?? 'Y') === 'N') ? 'N' : 'Y',
                'usoCFDI' => trim((string) ($datos['usoCFDI'] ?? 'G01')),
                'metodoPago' => trim((string) ($datos['metodoPago'] ?? 'PUE')),
                'cfdiVersion' => trim((string) ($datos['cfdiVersion'] ?? '4.0')) ?: '4.0',
                'cfdiTipoRel' => trim((string) ($datos['cfdiTipoRel'] ?? '')),
                'cfdiRelUUID' => trim((string) ($datos['cfdiRelUUID'] ?? '')),
                'reembolso' => (($datos['reembolso'] ?? 'N') === 'Y') ? 'Y' : 'N',
                'baseType' => !empty($datos['baseType']) ? (int) $datos['baseType'] : null,
                'baseEntry' => !empty($datos['baseEntry']) ? (int) $datos['baseEntry'] : null,
                'baseDocNum' => trim((string) ($datos['baseDocNum'] ?? '')),
                'porcIva' => (float) ($datos['porcIva'] ?? 16),
                'descuentoPrcnt' => $descHeader,
                'descuentoSum' => (float) ($datos['descuentoSum'] ?? 0),
                'neto' => (float) ($datos['neto'] ?? 0),
                'impuesto' => (float) ($datos['impuesto'] ?? 0),
                'total' => (float) ($datos['total'] ?? 0),
                'observaciones' => trim((string) ($datos['observaciones'] ?? '')),
                'productos' => json_encode($productos, JSON_UNESCAPED_UNICODE),
                'UUID' => $uuid,
                'status' => $nextStatus,
                'updated_by' => $idUser,
                    ], $authFields);

            if (!$existing) {
                $saveData['created_by'] = $idUser;
                $this->salesOrdersModel->insert($saveData);
                $idOrder = (int) $this->salesOrdersModel->getInsertID();

                $msgLog = "Se creó Orden de Venta borrador #{$codigo} (Cliente: {$cardCode}, Estatus: {$nextStatus}"
                        . (!empty($saveData['baseDocNum']) ? ", Copiada de Oferta #{$saveData['baseDocNum']}" : '') . ')';

                $this->orderLogModel->record([
                    'idOrder' => $idOrder,
                    'uuidOrder' => $uuid,
                    'action' => $nextStatus === 'AUT' ? 'AUTH_REQUIRED' : 'CREATE',
                    'description' => $msgLog,
                    'changes' => [
                        'cliente' => $cardCode . ' - ' . $saveData['cardName'],
                        'total' => $saveData['total'],
                        'partidas' => count($productos),
                        'status' => $nextStatus,
                        'descuentoMaxAplicado' => $authEval['maxApplied'],
                        'limiteAlmacen' => $authEval['maxAllowed'],
                    ],
                ]);
            } else {
                $idOrder = (int) $existing['id'];
                $diff = $this->computeOrderDiff($existing, $saveData);
                if (($existing['status'] ?? '') !== $nextStatus) {
                    $diff['Estatus'] = ['antes' => (string) ($existing['status'] ?? ''), 'despues' => $nextStatus];
                }

                $this->salesOrdersModel->update($idOrder, $saveData);
                $msgLog = "Se modificó Orden de Venta #{$codigo} (" . count($diff) . " cambios, Estatus: {$nextStatus})";

                $this->orderLogModel->record([
                    'idOrder' => $idOrder,
                    'uuidOrder' => $uuid,
                    'action' => $nextStatus === 'AUT' ? 'AUTH_REQUIRED' : 'UPDATE',
                    'description' => $msgLog,
                    'changes' => $diff,
                ]);
            }

            $this->log->save([
                'description' => $msgLog,
                'user' => $userName,
            ]);

            return $this->response->setJSON([
                        'error' => false,
                        'message' => $authMessage !== '' ? $authMessage : "Orden de Venta #{$codigo} guardada correctamente.",
                        'idOrder' => $idOrder,
                        'uuid' => $uuid,
                        'status' => $nextStatus,
                        'authRequired' => ($nextStatus === 'AUT'),
                        'violations' => $authEval['violations'],
                        'token' => csrf_hash(),
            ]);
        } catch (Throwable $e) {
            return $this->response->setJSON([
                        'error' => true,
                        'message' => $e->getMessage(),
                        'token' => csrf_hash(),
            ]);
        }
    }

    private function computeOrderDiff(array $old, array $new): array {
        $tracked = [
            'idSucursal' => 'Sucursal',
            'seriesSAP' => 'Serie SAP',
            'tipoVenta' => 'Tipo Venta',
            'whsCode' => 'Almacén Cabecera',
            'idPriceList' => 'Lista Precios',
            'slpCodeSAP' => 'Empleado Ventas',
            'ownerCodeSAP' => 'Propietario',
            'cardCode' => 'Cliente',
            'cardName' => 'Nombre Cliente (CardName)',
            'numAtCard' => 'No. Referencia',
            'fecha' => 'Fecha Contab.',
            'fechaEntrega' => 'Fecha Entrega',
            'groupNum' => 'Condición Pago',
            'paymentMethod' => 'Forma Pago',
            'proyecto' => 'Proyecto',
            'regimenFiscal' => 'Régimen Fiscal',
            'timbrar' => 'Timbrar',
            'usoCFDI' => 'Uso CFDI',
            'metodoPago' => 'Método Pago',
            'cfdiTipoRel' => 'CFDI Tipo Relación',
            'cfdiRelUUID' => 'CFDI UUID Relacionado',
            'descuentoPrcnt' => '% Descuento',
            'neto' => 'Subtotal',
            'impuesto' => 'IVA',
            'total' => 'Total',
            'observaciones' => 'Comentarios',
            'baseDocNum' => 'Oferta Base',
        ];

        $changes = [];
        foreach ($tracked as $field => $label) {
            $vOld = (string) ($old[$field] ?? '');
            $vNew = (string) ($new[$field] ?? '');
            if ($vOld !== $vNew) {
                $changes[$label] = ['antes' => $vOld, 'despues' => $vNew];
            }
        }

        if (($old['productos'] ?? '') !== ($new['productos'] ?? '')) {
            $oldItems = json_decode((string) ($old['productos'] ?? '[]'), true) ?: [];
            $newItems = json_decode((string) ($new['productos'] ?? '[]'), true) ?: [];
            $changes['Partidas'] = [
                'antes' => count($oldItems) . ' renglones',
                'despues' => count($newItems) . ' renglones',
            ];
        }

        return $changes;
    }

    public function showOrderDetails() {
        $idOrder = (int) ($this->request->getPost('idOrder') ?? 0);
        $order = $this->salesOrdersModel->find($idOrder);

        $items = ($order && !empty($order['productos'])) ? json_decode($order['productos'], true) : [];
        $out = [];

        foreach ($items as $idx => $it) {
            $out[] = [
                'renglon' => $idx + 1,
                'clave' => $it['clave'] ?? '',
                'descripcion' => $it['descripcion'] ?? '',
                'almacen' => $it['whsCode'] ?? ($order['whsCode'] ?? ''),
                'unidad' => $it['unidad'] ?? 'PZA',
                'cantidad' => number_format((float) ($it['cantidad'] ?? 0), 2),
                'precio' => '$' . number_format((float) ($it['precio'] ?? 0), 2),
                'descuento' => number_format((float) ($it['descuento'] ?? 0), 2) . '%',
                'impuesto' => $it['taxCode'] ?? 'IVA16',
                'total' => '$' . number_format((float) ($it['total'] ?? 0), 2),
                'dimensiones' => implode(' / ', array_filter([
                    $it['proyecto'] ?? '',
                    $it['ocrCode'] ?? '',
                    $it['ocrCode2'] ?? '',
                    $it['ocrCode3'] ?? '',
                ])) ?: '-',
            ];
        }

        return $this->response->setJSON([
                    'data' => $out,
                    'token' => csrf_hash(),
        ]);
    }

    public function delete($id) {
        $order = $this->salesOrdersModel->find($id);
        if (!$order) {
            return $this->failNotFound('Orden de Venta no encontrada.');
        }

        if ((int) ($order['sapSynced'] ?? 0) === 1) {
            return $this->failValidationErrors('La Orden de Venta ya fue sincronizada con SAP y no puede eliminarse.');
        }

        $this->orderLogModel->record([
            'idOrder' => (int) $order['id'],
            'uuidOrder' => $order['UUID'] ?? null,
            'action' => 'DELETE',
            'description' => "Se eliminó borrador Orden de Venta #{$order['codigo']}",
            'payload' => $order,
        ]);

        $this->salesOrdersModel->delete($id);

        $this->log->save([
            'description' => "Se eliminó Orden de Venta borrador #{$order['codigo']}",
            'user' => user()->username,
        ]);

        return $this->respondDeleted($order, 'Orden de Venta eliminada correctamente.');
    }

    // =========================================================================
    // 7. ENVIAR ORDEN DE VENTA A SAP SERVICE LAYER (POST /Orders)
    //    CON VALIDACIÓN DE U_DesMax, U_ListName Y ANTI-ROBO DE OFERTA (OQUT)
    // =========================================================================

    public function sendToSAP() {
        try {
            $idOrder = (int) ($this->request->getPost('idOrder') ?? 0);
            $order = $this->salesOrdersModel->find($idOrder);

            if (!$order) {
                throw new Exception('No se encontró la Orden de Venta.');
            }
            if ((int) ($order['sapSynced'] ?? 0) === 1) {
                throw new Exception("Esta Orden de Venta ya fue enviada a SAP (DocNum: {$order['sapDocNum']}).");
            }

            $productos = json_decode((string) $order['productos'], true);
            if (empty($productos) || !is_array($productos)) {
                throw new Exception('La Orden de Venta no tiene partidas para enviar a SAP.');
            }

            $idEmpresa = (int) ($order['idEmpresa'] ?? 1);
            $idSucursal = (int) ($order['idSucursal'] ?? 1);
            $idVendedor = (int) ($order['idVendedor'] ?? user()->id);
            $bplIdSAP = (int) ($order['bplIdSAP'] ?: $idSucursal);
            $whsCode = trim((string) ($order['whsCode'] ?? ''));
            $seriesSAP = (int) ($order['seriesSAP'] ?? 0);
            $idPriceList = (int) ($order['idPriceList'] ?? 0);
            $listNameSAP = trim((string) ($order['namePriceList'] ?? ''));
            $porcIva = (float) ($order['porcIva'] ?? 16);
            $defaultTax = $porcIva == 8 ? 'IVA8' : ($porcIva == 0 ? 'IVA0' : 'IVA16');

            $empInfo = $this->resolveLinkedEmployeeInfo($idEmpresa, $idVendedor);
            $slpCode = !empty($order['slpCodeSAP']) ? (int) $order['slpCodeSAP'] : ($empInfo['slpCode'] ?? null);
            $ownerCode = !empty($order['ownerCodeSAP']) ? (int) $order['ownerCodeSAP'] : ($empInfo['ownerCode'] ?? null);

            if ($slpCode === null || $slpCode <= 0) {
                throw new Exception('No hay Empleado de Ventas (SlpCode) seleccionado o enlazado para el usuario.');
            }

            $conn = $this->connectODBC($idEmpresa);
            try {
                // 0) Validar que el cliente esté asignado a la sucursal (CRD8)
                $cardEsc = str_replace("'", "''", (string) $order['cardCode']);
                $rsCrd8 = @odbc_exec($conn, "
                    SELECT COUNT(*) AS \"Asignado\"
                    FROM \"CRD8\"
                    WHERE \"CardCode\" = '{$cardEsc}'
                      AND \"BPLId\" = {$bplIdSAP}
                      AND IFNULL(\"DisabledBP\", 'N') = 'N'
                ");
                $rowCrd8 = $rsCrd8 ? odbc_fetch_array($rsCrd8) : null;
                if ($rsCrd8) {
                    odbc_free_result($rsCrd8);
                }
                if ($rowCrd8 !== null && (int) ($rowCrd8['Asignado'] ?? 0) === 0) {
                    throw new Exception("El cliente {$order['cardCode']} no está asignado en SAP a la sucursal seleccionada (BPLId: {$bplIdSAP}). Asígnalo en Socio de Negocios -> Asignación de sucursales o selecciona otro cliente.");
                }

                // 0.5) Resolver el ListName exacto desde OPLN para U_ListName (evita rechazo -10017)
                if ($idPriceList <= 0 && $listNameSAP !== '') {
                    $cleanName = trim((string) preg_replace('/^\d+\s*-\s*/', '', $listNameSAP));
                    $nameEsc = str_replace("'", "''", $cleanName);
                    $rsPlByName = @odbc_exec($conn, "
                        SELECT \"ListNum\", \"ListName\"
                        FROM \"OPLN\"
                        WHERE \"ListName\" = '{$nameEsc}'
                        LIMIT 1
                    ");
                    if ($rsPlByName && ($rowPlByName = odbc_fetch_array($rsPlByName))) {
                        $idPriceList = (int) ($rowPlByName['ListNum'] ?? 0);
                        $listNameSAP = trim($this->toUtf8($rowPlByName['ListName'] ?? ''));
                    }
                    if ($rsPlByName) {
                        odbc_free_result($rsPlByName);
                    }
                }

                if ($idPriceList <= 0) {
                    $rsOcrdPl = @odbc_exec($conn, "
                        SELECT \"ListNum\"
                        FROM \"OCRD\"
                        WHERE \"CardCode\" = '{$cardEsc}'
                        LIMIT 1
                    ");
                    if ($rsOcrdPl && ($rowOcrdPl = odbc_fetch_array($rsOcrdPl))) {
                        $idPriceList = (int) ($rowOcrdPl['ListNum'] ?? 0);
                    }
                    if ($rsOcrdPl) {
                        odbc_free_result($rsOcrdPl);
                    }
                }

                if ($idPriceList > 0) {
                    $rsPl = @odbc_exec($conn, "
                        SELECT \"ListName\"
                        FROM \"OPLN\"
                        WHERE \"ListNum\" = {$idPriceList}
                        LIMIT 1
                    ");
                    if ($rsPl && ($rowPl = odbc_fetch_array($rsPl))) {
                        $listNameSAP = trim($this->toUtf8($rowPl['ListName'] ?? ''));
                    }
                    if ($rsPl) {
                        odbc_free_result($rsPl);
                    }
                } else {
                    $listNameSAP = trim((string) preg_replace('/^\d+\s*-\s*/', '', $listNameSAP));
                }

                if ($listNameSAP === '') {
                    throw new Exception('No se pudo determinar el nombre exacto de la Lista de Precios en SAP (OPLN) para enviar en U_ListName. Selecciona una lista de precios válida.');
                }

                if ($seriesSAP <= 0) {
                    $rsSer = @odbc_exec($conn, "SELECT \"Series\" FROM \"NNM1\" WHERE \"ObjectCode\" = '17' AND \"BPLId\" = {$bplIdSAP} AND \"Locked\" = 'N' ORDER BY \"Series\" ASC LIMIT 1");
                    if ($rsSer && ($rSer = odbc_fetch_array($rsSer))) {
                        $seriesSAP = (int) $rSer['Series'];
                        odbc_free_result($rsSer);
                    }
                }

                if ($whsCode === '' && $bplIdSAP > 0) {
                    $rsWhs = @odbc_exec($conn, "SELECT \"WhsCode\" FROM \"OWHS\" WHERE \"Locked\" = 'N' AND \"BPLid\" = {$bplIdSAP} ORDER BY \"WhsCode\" ASC LIMIT 1");
                    if ($rsWhs && ($rowWhs = odbc_fetch_array($rsWhs))) {
                        $whsCode = trim($this->toUtf8($rowWhs['WhsCode'] ?? ''));
                        odbc_free_result($rsWhs);
                    }
                }

                // 0.8) Validar límite de descuento contra OWHS.U_DesMax antes de enviar a Service Layer
                $authEval = $this->evaluateDiscountAuthorization(
                        $idEmpresa,
                        $whsCode,
                        (float) ($order['descuentoPrcnt'] ?? 0),
                        $productos,
                        $conn
                );

                if ($authEval['required']) {
                    $isAlreadyApproved = (
                            ($order['status'] ?? '') === 'APR' && (int) ($order['authorized_by'] ?? 0) > 0 && $authEval['maxApplied'] <= ((float) ($order['auth_max_applied'] ?? 0) + 0.0001)
                    );

                    if (!$isAlreadyApproved) {
                        if ($this->canAuthorizeDiscount()) {
                            $approverName = trim(user()->username . ' ' . (user()->firstname ?? '') . ' ' . (user()->lastname ?? ''));
                            $this->salesOrdersModel->update($idOrder, [
                                'status' => 'APR',
                                'auth_required' => 1,
                                'auth_whs_code' => $authEval['whsCode'],
                                'auth_max_allowed' => $authEval['maxAllowed'],
                                'auth_max_applied' => $authEval['maxApplied'],
                                'authorized_by' => (int) user()->id,
                                'authorized_by_name' => $approverName,
                                'authorized_at' => date('Y-m-d H:i:s'),
                                'auth_notes' => 'Auto-autorizado al enviar a SAP por ' . $approverName,
                                'updated_by' => (int) user()->id,
                            ]);

                            $this->orderLogModel->record([
                                'idOrder' => $idOrder,
                                'uuidOrder' => $order['UUID'] ?? null,
                                'action' => 'AUTHORIZE',
                                'description' => "Descuento autorizado al enviar a SAP por {$approverName} (" . implode('; ', $authEval['violations']) . ')',
                            ]);
                        } else {
                            $this->salesOrdersModel->update($idOrder, [
                                'status' => 'AUT',
                                'auth_required' => 1,
                                'auth_whs_code' => $authEval['whsCode'],
                                'auth_max_allowed' => $authEval['maxAllowed'],
                                'auth_max_applied' => $authEval['maxApplied'],
                                'authorized_by' => null,
                                'authorized_by_name' => null,
                                'authorized_at' => null,
                                'auth_notes' => 'Bloqueo de envío: ' . implode(' | ', $authEval['violations']),
                                'updated_by' => (int) user()->id,
                            ]);

                            throw new Exception(
                                            'Envío bloqueado: esta Orden requiere autorización de descuento antes de enviarse a SAP ('
                                            . implode('; ', $authEval['violations'])
                                            . '). Solicita autorización a un usuario con permiso salesOrdersSAP-authorize.'
                                    );
                        }
                    }
                }

                $rsTax = @odbc_exec($conn, "SELECT \"Code\" FROM \"OSTC\" WHERE \"Code\" = '{$defaultTax}' LIMIT 1");
                if (!$rsTax || !odbc_fetch_array($rsTax)) {
                    $rsTaxRate = @odbc_exec($conn, "SELECT \"Code\" FROM \"OSTC\" WHERE \"Rate\" = {$porcIva} AND \"ValidForAR\" = 'Y' ORDER BY \"Code\" ASC LIMIT 1");
                    if ($rsTaxRate && ($rowTax = odbc_fetch_array($rsTaxRate))) {
                        $defaultTax = trim($this->toUtf8($rowTax['Code']));
                        odbc_free_result($rsTaxRate);
                    }
                } else {
                    odbc_free_result($rsTax);
                }

                // Validación anti-robo si viene copiada de Oferta (OQUT / BaseType 23)
                $quotesToValidate = [];
                if ((int) ($order['baseType'] ?? 0) === 23 && (int) ($order['baseEntry'] ?? 0) > 0) {
                    $quotesToValidate[(int) $order['baseEntry']] = [];
                }
                foreach ($productos as $prod) {
                    if ((int) ($prod['baseType'] ?? 0) === 23 && (int) ($prod['baseEntry'] ?? 0) > 0) {
                        $bEntry = (int) $prod['baseEntry'];
                        $bLine = isset($prod['baseLine']) && $prod['baseLine'] !== '' ? (int) $prod['baseLine'] : null;
                        if (!isset($quotesToValidate[$bEntry])) {
                            $quotesToValidate[$bEntry] = [];
                        }
                        if ($bLine !== null) {
                            $quotesToValidate[$bEntry][$bLine] = (float) ($prod['cantidad'] ?? 0);
                        }
                    }
                }

                foreach ($quotesToValidate as $qEntry => $requestedLines) {
                    $rsQ = @odbc_exec($conn, "SELECT \"DocNum\", \"DocStatus\", \"CANCELED\" FROM \"OQUT\" WHERE \"DocEntry\" = {$qEntry} LIMIT 1");
                    $qRow = $rsQ ? odbc_fetch_array($rsQ) : null;
                    if ($rsQ) {
                        odbc_free_result($rsQ);
                    }

                    if (!$qRow) {
                        throw new Exception("La Oferta base (DocEntry {$qEntry}) ya no existe en SAP.");
                    }
                    if (($qRow['CANCELED'] ?? 'N') === 'Y') {
                        throw new Exception("No se puede enviar: la Oferta base #{$qRow['DocNum']} fue CANCELADA en SAP.");
                    }
                    if (($qRow['DocStatus'] ?? 'C') !== 'O') {
                        throw new Exception("No se puede enviar: la Oferta base #{$qRow['DocNum']} ya está CERRADA en SAP.");
                    }

                    $lineNums = !empty($requestedLines) ? array_keys($requestedLines) : null;
                    $activeTargets = $this->findActiveTargetDocsForBase($conn, 23, $qEntry, $lineNums);
                    if (!empty($activeTargets)) {
                        throw new Exception(
                                        "¡Operación bloqueada! La Oferta base #{$qRow['DocNum']} ya fue ligada en SAP a: "
                                        . implode(', ', $activeTargets) . '.'
                                );
                    }

                    if (!empty($requestedLines)) {
                        $inLines = implode(',', array_map('intval', array_keys($requestedLines)));
                        $rsQL = @odbc_exec($conn, "SELECT \"LineNum\", \"ItemCode\", \"LineStatus\", \"OpenQty\" FROM \"QUT1\" WHERE \"DocEntry\" = {$qEntry} AND \"LineNum\" IN ({$inLines})");
                        $openMap = [];
                        if ($rsQL) {
                            while ($ql = odbc_fetch_array($rsQL)) {
                                $openMap[(int) $ql['LineNum']] = [
                                    'item' => trim($this->toUtf8($ql['ItemCode'] ?? '')),
                                    'status' => trim((string) ($ql['LineStatus'] ?? 'C')),
                                    'open' => (float) ($ql['OpenQty'] ?? 0),
                                ];
                            }
                            odbc_free_result($rsQL);
                        }

                        foreach ($requestedLines as $ln => $reqQty) {
                            if (!isset($openMap[$ln])) {
                                throw new Exception("La línea {$ln} de la Oferta #{$qRow['DocNum']} no existe en SAP.");
                            }
                            if ($openMap[$ln]['status'] !== 'O' || $openMap[$ln]['open'] <= 0) {
                                throw new Exception("La partida {$openMap[$ln]['item']} de la Oferta #{$qRow['DocNum']} ya fue cerrada o ganada en SAP.");
                            }
                            if ($reqQty > ($openMap[$ln]['open'] + 0.0001)) {
                                throw new Exception("Cantidad ({$reqQty}) supera el saldo abierto ({$openMap[$ln]['open']}) de {$openMap[$ln]['item']} en Oferta #{$qRow['DocNum']}.");
                            }
                        }
                    }
                }
            } finally {
                odbc_close($conn);
            }

            $docLines = [];
            foreach ($productos as $prod) {
                $lineWhs = trim((string) ($prod['whsCode'] ?? '')) ?: $whsCode;
                $lineTax = trim((string) ($prod['taxCode'] ?? '')) ?: $defaultTax;

                $line = [
                    'ItemCode' => (string) $prod['clave'],
                    'ItemDescription' => mb_substr((string) ($prod['descripcion'] ?? ''), 0, 100),
                    'Quantity' => (float) ($prod['cantidad'] ?? 0),
                    'UnitPrice' => (float) ($prod['precio'] ?? 0),
                    'DiscountPercent' => (float) ($prod['descuento'] ?? 0),
                    'TaxCode' => $lineTax,
                    'SalesPersonCode' => $slpCode,
                ];

                if ($lineWhs !== '') {
                    $line['WarehouseCode'] = $lineWhs;
                }
                if (!empty($prod['proyecto'])) {
                    $line['ProjectCode'] = trim((string) $prod['proyecto']);
                }
                if (!empty($prod['ocrCode'])) {
                    $line['CostingCode'] = trim((string) $prod['ocrCode']);
                }
                if (!empty($prod['ocrCode2'])) {
                    $line['CostingCode2'] = trim((string) $prod['ocrCode2']);
                }
                if (!empty($prod['ocrCode3'])) {
                    $line['CostingCode3'] = trim((string) $prod['ocrCode3']);
                }
                if ((int) ($prod['baseType'] ?? 0) === 23 && (int) ($prod['baseEntry'] ?? 0) > 0 && isset($prod['baseLine']) && $prod['baseLine'] !== '') {
                    $line['BaseType'] = 23;
                    $line['BaseEntry'] = (int) $prod['baseEntry'];
                    $line['BaseLine'] = (int) $prod['baseLine'];
                }

                $docLines[] = $line;
            }

            $usoCFDI = trim((string) ($order['usoCFDI'] ?? 'G01'));

            $payload = [
                'CardCode' => (string) $order['cardCode'],
                'DocDate' => substr((string) $order['fecha'], 0, 10),
                'DocDueDate' => substr((string) $order['fechaEntrega'], 0, 10),
                'TaxDate' => substr((string) $order['fechaDocumento'], 0, 10),
                'BPL_IDAssignedToInvoice' => $bplIdSAP,
                'SalesPersonCode' => $slpCode,
                'Comments' => mb_substr((string) ($order['observaciones'] ?: "Orden Web #{$order['codigo']}"), 0, 254),
                'U_TipoVenta' => (string) ($order['tipoVenta'] ?: 'C'),
                'U_WhsCode' => $whsCode,
                'U_ListName' => mb_substr($listNameSAP, 0, 30),
                'U_RegimenFiscal' => (string) ($order['regimenFiscal'] ?? ''),
                'U_Timbrar' => (($order['timbrar'] ?? 'Y') === 'N') ? 'N' : 'Y',
                'U_UsoCFDI' => $usoCFDI,
                'U_B1SYS_MainUsage' => $usoCFDI,
                'U_CFDIVersion' => (string) ($order['cfdiVersion'] ?: '4.0'),
                'U_MetodoPago' => (string) ($order['metodoPago'] ?: 'PUE'),
                'U_Refund' => (($order['reembolso'] ?? 'N') === 'Y') ? 'Y' : 'N',
                'U_userName' => mb_substr((string) user()->username, 0, 50),
                'DocumentLines' => $docLines,
            ];

            // Enviar CardName editable (ORDR.CardName) igual que en cliente nativo SAP
            if (!empty($order['cardName'])) {
                $payload['CardName'] = mb_substr(trim((string) $order['cardName']), 0, 100);
            }
            if ($seriesSAP > 0) {
                $payload['Series'] = $seriesSAP;
            }
            if ($ownerCode !== null && $ownerCode > 0) {
                $payload['DocumentsOwner'] = $ownerCode;
            }
            if (!empty($order['cntctCode'])) {
                $payload['ContactPersonCode'] = (int) $order['cntctCode'];
            }
            if (!empty($order['numAtCard'])) {
                $payload['NumAtCard'] = mb_substr((string) $order['numAtCard'], 0, 100);
            }
            if (!empty($order['moneda'])) {
                $payload['DocCurrency'] = (string) $order['moneda'];
            }
            if ($order['groupNum'] !== null && $order['groupNum'] !== '') {
                $payload['PaymentGroupCode'] = (int) $order['groupNum'];
            }
            if (!empty($order['paymentMethod'])) {
                $payload['PaymentMethod'] = (string) $order['paymentMethod'];
            }
            if (!empty($order['proyecto'])) {
                $payload['Project'] = (string) $order['proyecto'];
            }
            if ((float) ($order['descuentoPrcnt'] ?? 0) > 0) {
                $payload['DiscountPercent'] = (float) $order['descuentoPrcnt'];
            }
            if (!empty($order['cfdiTipoRel'])) {
                $payload['U_CFDI_TipoRel'] = (string) $order['cfdiTipoRel'];
            }
            if (!empty($order['cfdiRelUUID'])) {
                $payload['U_CFDI_RelUUID'] = (string) $order['cfdiRelUUID'];
            }

            $sapRes = $this->requestServiceLayer($idEmpresa, 'POST', 'Orders', $payload);
            $docEntry = (int) ($sapRes['DocEntry'] ?? 0);
            $docNum = (int) ($sapRes['DocNum'] ?? $docEntry);

            $updateData = [
                'seriesSAP' => $seriesSAP ?: ($order['seriesSAP'] ?? null),
                'whsCode' => $whsCode,
                'slpCodeSAP' => $slpCode,
                'ownerCodeSAP' => $ownerCode,
                'namePriceList' => $listNameSAP,
                'sapDocEntry' => $docEntry,
                'sapDocNum' => $docNum,
                'sapSynced' => 1,
                'status' => 'ABI',
                'updated_by' => (int) user()->id,
            ];
            if (array_key_exists('idPriceList', $order) && $idPriceList > 0) {
                $updateData['idPriceList'] = $idPriceList;
            }

            $this->salesOrdersModel->update($idOrder, $updateData);

            $this->orderLogModel->record([
                'idOrder' => $idOrder,
                'uuidOrder' => $order['UUID'] ?? null,
                'sapDocEntry' => $docEntry,
                'sapDocNum' => $docNum,
                'action' => 'SEND_SAP',
                'description' => "Orden de Venta creada en SAP (DocNum: {$docNum}, DocEntry: {$docEntry})",
                'payload' => $payload,
            ]);

            $this->log->save([
                'description' => "Orden de Venta #{$order['codigo']} enviada a SAP -> DocNum {$docNum}",
                'user' => user()->username,
            ]);

            return $this->response->setJSON([
                        'error' => false,
                        'message' => "Orden de Venta creada en SAP exitosamente (DocNum: {$docNum}).",
                        'docEntry' => $docEntry,
                        'docNum' => $docNum,
                        'token' => csrf_hash(),
            ]);
        } catch (Throwable $e) {
            return $this->response->setJSON([
                        'error' => true,
                        'message' => $e->getMessage(),
                        'token' => csrf_hash(),
            ]);
        }
    }

    // =========================================================================
    // 7B. AUTORIZAR O RECHAZAR DESCUENTO SUPERIOR A OWHS.U_DesMax
    // =========================================================================

    public function authorizeOrder() {
        try {
            if (!$this->canAuthorizeDiscount()) {
                throw new Exception('No tienes permiso (salesOrdersSAP-authorize) para autorizar descuentos en Órdenes de Venta.');
            }

            $idOrder = (int) ($this->request->getPost('idOrder') ?? 0);
            $notes = trim((string) ($this->request->getPost('notes') ?? ''));
            $order = $this->salesOrdersModel->find($idOrder);

            if (!$order) {
                throw new Exception('Orden de Venta no encontrada.');
            }
            if ((int) ($order['sapSynced'] ?? 0) === 1) {
                throw new Exception("Esta orden ya fue enviada a SAP (DocNum: {$order['sapDocNum']}).");
            }

            $productos = json_decode((string) ($order['productos'] ?? '[]'), true) ?: [];
            $idEmpresa = (int) ($order['idEmpresa'] ?? 1);
            $whsCode = trim((string) ($order['whsCode'] ?? ''));

            $authEval = $this->evaluateDiscountAuthorization(
                    $idEmpresa,
                    $whsCode,
                    (float) ($order['descuentoPrcnt'] ?? 0),
                    $productos
            );

            $approverId = (int) user()->id;
            $approverName = trim(user()->username . ' ' . (user()->firstname ?? '') . ' ' . (user()->lastname ?? ''));
            $detailNotes = $notes !== '' ? $notes : ('Autorizado por ' . $approverName . (!empty($authEval['violations']) ? (' (' . implode('; ', $authEval['violations']) . ')') : ''));

            $this->salesOrdersModel->update($idOrder, [
                'status' => 'APR',
                'auth_required' => $authEval['required'] ? 1 : (int) ($order['auth_required'] ?? 1),
                'auth_whs_code' => $authEval['whsCode'] ?? ($order['auth_whs_code'] ?? $whsCode),
                'auth_max_allowed' => $authEval['maxAllowed'] ?? ($order['auth_max_allowed'] ?? null),
                'auth_max_applied' => $authEval['maxApplied'],
                'authorized_by' => $approverId,
                'authorized_by_name' => $approverName,
                'authorized_at' => date('Y-m-d H:i:s'),
                'auth_notes' => $detailNotes,
                'updated_by' => $approverId,
            ]);

            $this->orderLogModel->record([
                'idOrder' => $idOrder,
                'uuidOrder' => $order['UUID'] ?? null,
                'action' => 'AUTHORIZE',
                'description' => "Orden #{$order['codigo']} autorizada por {$approverName}. {$detailNotes}",
                'changes' => [
                    'Estatus' => ['antes' => (string) ($order['status'] ?? ''), 'despues' => 'APR'],
                    'Autorizó' => $approverName,
                    'Aplicado %' => $authEval['maxApplied'],
                    'Límite %' => $authEval['maxAllowed'],
                    'Notas' => $detailNotes,
                ],
            ]);

            $this->log->save([
                'description' => "Orden de Venta #{$order['codigo']} autorizada (descuento) por " . user()->username,
                'user' => user()->username,
            ]);

            return $this->response->setJSON([
                        'error' => false,
                        'message' => "Orden de Venta #{$order['codigo']} autorizada correctamente. Ya puede enviarse a SAP.",
                        'status' => 'APR',
                        'token' => csrf_hash(),
            ]);
        } catch (Throwable $e) {
            return $this->response->setJSON([
                        'error' => true,
                        'message' => $e->getMessage(),
                        'token' => csrf_hash(),
            ]);
        }
    }

    public function rejectOrder() {
        try {
            if (!$this->canAuthorizeDiscount()) {
                throw new Exception('No tienes permiso (salesOrdersSAP-authorize) para rechazar solicitudes de descuento.');
            }

            $idOrder = (int) ($this->request->getPost('idOrder') ?? 0);
            $notes = trim((string) ($this->request->getPost('notes') ?? ''));
            $order = $this->salesOrdersModel->find($idOrder);

            if (!$order) {
                throw new Exception('Orden de Venta no encontrada.');
            }
            if ((int) ($order['sapSynced'] ?? 0) === 1) {
                throw new Exception("Esta orden ya fue enviada a SAP (DocNum: {$order['sapDocNum']}).");
            }
            if ($notes === '') {
                throw new Exception('Indica el motivo del rechazo para que el vendedor pueda corregir el descuento.');
            }

            $approverId = (int) user()->id;
            $approverName = trim(user()->username . ' ' . (user()->firstname ?? '') . ' ' . (user()->lastname ?? ''));
            $fullNote = "Rechazado por {$approverName}: {$notes}";

            $this->salesOrdersModel->update($idOrder, [
                'status' => 'REJ',
                'authorized_by' => null,
                'authorized_by_name' => null,
                'authorized_at' => null,
                'auth_notes' => $fullNote,
                'updated_by' => $approverId,
            ]);

            $this->orderLogModel->record([
                'idOrder' => $idOrder,
                'uuidOrder' => $order['UUID'] ?? null,
                'action' => 'REJECT_AUTH',
                'description' => "Descuento de Orden #{$order['codigo']} rechazado por {$approverName}: {$notes}",
                'changes' => [
                    'Estatus' => ['antes' => (string) ($order['status'] ?? ''), 'despues' => 'REJ'],
                    'Motivo' => $notes,
                ],
            ]);

            $this->log->save([
                'description' => "Descuento de Orden #{$order['codigo']} rechazado por " . user()->username,
                'user' => user()->username,
            ]);

            return $this->response->setJSON([
                        'error' => false,
                        'message' => "Solicitud de descuento rechazada en la Orden #{$order['codigo']}.",
                        'status' => 'REJ',
                        'token' => csrf_hash(),
            ]);
        } catch (Throwable $e) {
            return $this->response->setJSON([
                        'error' => true,
                        'message' => $e->getMessage(),
                        'token' => csrf_hash(),
            ]);
        }
    }

    // =========================================================================
    // 8. LOG DE MODIFICACIONES (MARIADB + ADOC DE SAP) Y MAPA DE RELACIONES
    // =========================================================================

    public function getOrderLogsAjax() {
        try {
            $idOrder = (int) ($this->request->getPost('idOrder') ?? 0);
            $order = $this->salesOrdersModel->find($idOrder);

            if (!$order) {
                throw new Exception('Orden de Venta no encontrada.');
            }

            $localLogs = $this->orderLogModel
                    ->where('idOrder', $idOrder)
                    ->orderBy('id', 'DESC')
                    ->findAll();

            foreach ($localLogs as &$l) {
                $l['changes'] = !empty($l['changes_json']) ? json_decode($l['changes_json'], true) : null;
            }
            unset($l);

            $sapHistory = [];
            if ((int) ($order['sapSynced'] ?? 0) === 1 && (int) ($order['sapDocEntry'] ?? 0) > 0) {
                try {
                    $conn = $this->connectODBC((int) ($order['idEmpresa'] ?? 1));
                    $docEntry = (int) $order['sapDocEntry'];

                    $sqlHist = "
                        SELECT
                            A.\"LogInstanc\",
                            TO_VARCHAR(A.\"UpdateDate\", 'YYYY-MM-DD') AS \"UpdateDate\",
                            A.\"UpdateTS\",
                            A.\"DocStatus\",
                            A.\"DocTotal\",
                            A.\"Comments\",
                            COALESCE(U.\"U_NAME\", CAST(A.\"UserSign2\" AS NVARCHAR(30))) AS \"UsuarioSAP\"
                        FROM \"ADOC\" A
                        LEFT JOIN \"OUSR\" U ON U.\"USERID\" = A.\"UserSign2\"
                        WHERE A.\"ObjType\" = '17'
                          AND A.\"DocEntry\" = {$docEntry}
                        ORDER BY A.\"LogInstanc\" DESC
                    ";

                    $rs = @odbc_exec($conn, $sqlHist);
                    if ($rs) {
                        while ($row = odbc_fetch_array($rs)) {
                            $ts = str_pad((string) ($row['UpdateTS'] ?? '0'), 6, '0', STR_PAD_LEFT);
                            $hms = substr($ts, 0, 2) . ':' . substr($ts, 2, 2) . ':' . substr($ts, 4, 2);
                            $sapHistory[] = [
                                'instancia' => (int) ($row['LogInstanc'] ?? 0),
                                'fecha' => trim((string) ($row['UpdateDate'] ?? '')) . ' ' . $hms,
                                'usuario' => trim($this->toUtf8($row['UsuarioSAP'] ?? '')),
                                'estatus' => trim((string) ($row['DocStatus'] ?? '')),
                                'total' => round((float) ($row['DocTotal'] ?? 0), 2),
                                'comentarios' => trim($this->toUtf8($row['Comments'] ?? '')),
                            ];
                        }
                        odbc_free_result($rs);
                    }
                    odbc_close($conn);
                } catch (Throwable $ignore) {
                    
                }
            }

            return $this->response->setJSON([
                        'error' => false,
                        'localLogs' => $localLogs,
                        'sapHistory' => $sapHistory,
                        'token' => csrf_hash(),
            ]);
        } catch (Throwable $e) {
            return $this->response->setJSON([
                        'error' => true,
                        'message' => $e->getMessage(),
                        'token' => csrf_hash(),
            ]);
        }
    }

    public function getRelationshipMapAjax() {
        try {
            $idOrder = (int) ($this->request->getPost('idOrder') ?? 0);
            $order = $this->salesOrdersModel->find($idOrder);

            if (!$order) {
                throw new Exception('Orden de Venta no encontrada.');
            }

            $nodes = [];
            $edges = [];

            if ((int) ($order['sapSynced'] ?? 0) !== 1 || (int) ($order['sapDocEntry'] ?? 0) <= 0) {
                $localId = 'LOCAL_ORDR_' . $order['id'];
                if (!empty($order['baseEntry'])) {
                    $qId = 'OQUT_' . $order['baseEntry'];
                    $nodes[$qId] = [
                        'id' => $qId,
                        'group' => 'Oferta de Venta',
                        'objType' => 23,
                        'docEntry' => (int) $order['baseEntry'],
                        'docNum' => (string) ($order['baseDocNum'] ?: $order['baseEntry']),
                        'fecha' => '',
                        'total' => 0,
                        'status' => 'Base',
                        'color' => '#17a2b8',
                    ];
                    $edges[] = ['from' => $qId, 'to' => $localId, 'label' => 'Copiar de'];
                }

                $nodes[$localId] = [
                    'id' => $localId,
                    'group' => 'Orden de Venta (Borrador)',
                    'objType' => 17,
                    'docEntry' => (int) $order['id'],
                    'docNum' => 'BOR-' . $order['codigo'],
                    'fecha' => (string) $order['fecha'],
                    'total' => (float) $order['total'],
                    'status' => (string) ($order['status'] ?? 'Local'),
                    'color' => '#6c757d',
                    'current' => true,
                ];

                return $this->response->setJSON([
                            'error' => false,
                            'nodes' => array_values($nodes),
                            'edges' => $edges,
                            'token' => csrf_hash(),
                ]);
            }

            $conn = $this->connectODBC((int) ($order['idEmpresa'] ?? 1));
            $docEntry = (int) $order['sapDocEntry'];

            try {
                // 1. Orden de Venta (ORDR)
                $rsOrd = odbc_exec($conn, "
                    SELECT \"DocEntry\", \"DocNum\", TO_VARCHAR(\"DocDate\", 'YYYY-MM-DD') AS \"DocDate\",
                           \"DocTotal\", \"DocStatus\", \"CANCELED\", \"BPLName\"
                    FROM \"ORDR\" WHERE \"DocEntry\" = {$docEntry} LIMIT 1
                ");
                $ordRow = $rsOrd ? odbc_fetch_array($rsOrd) : null;
                if ($rsOrd) {
                    odbc_free_result($rsOrd);
                }

                $ordNodeId = 'ORDR_' . $docEntry;
                $nodes[$ordNodeId] = [
                    'id' => $ordNodeId,
                    'group' => 'Orden de Venta',
                    'objType' => 17,
                    'docEntry' => $docEntry,
                    'docNum' => (string) ($ordRow['DocNum'] ?? $order['sapDocNum']),
                    'fecha' => trim((string) ($ordRow['DocDate'] ?? $order['fecha'])),
                    'total' => round((float) ($ordRow['DocTotal'] ?? $order['total']), 2),
                    'status' => ($ordRow['CANCELED'] ?? 'N') === 'Y' ? 'Cancelado' : (($ordRow['DocStatus'] ?? 'O') === 'C' ? 'Cerrado' : 'Abierto'),
                    'branch' => trim($this->toUtf8($ordRow['BPLName'] ?? '')),
                    'color' => '#a82020',
                    'current' => true,
                ];

                // 2. Oferta base (OQUT)
                $rsQ = @odbc_exec($conn, "
                    SELECT DISTINCT Q.\"DocEntry\", Q.\"DocNum\", TO_VARCHAR(Q.\"DocDate\", 'YYYY-MM-DD') AS \"DocDate\",
                           Q.\"DocTotal\", Q.\"DocStatus\", Q.\"CANCELED\"
                    FROM \"RDR1\" R1
                    INNER JOIN \"OQUT\" Q ON Q.\"DocEntry\" = R1.\"BaseEntry\"
                    WHERE R1.\"DocEntry\" = {$docEntry} AND R1.\"BaseType\" = 23
                ");
                if ($rsQ) {
                    while ($q = odbc_fetch_array($rsQ)) {
                        $qId = 'OQUT_' . $q['DocEntry'];
                        $nodes[$qId] = [
                            'id' => $qId,
                            'group' => 'Oferta de Venta',
                            'objType' => 23,
                            'docEntry' => (int) $q['DocEntry'],
                            'docNum' => (string) $q['DocNum'],
                            'fecha' => trim((string) $q['DocDate']),
                            'total' => round((float) $q['DocTotal'], 2),
                            'status' => ($q['CANCELED'] === 'Y') ? 'Cancelado' : ($q['DocStatus'] === 'C' ? 'Cerrado' : 'Abierto'),
                            'color' => '#17a2b8',
                        ];
                        $edges[] = ['from' => $qId, 'to' => $ordNodeId, 'label' => 'Oferta -> Pedido'];
                    }
                    odbc_free_result($rsQ);
                }

                // 3. Entregas directas desde la Orden (ODLN con BaseType = 17)
                $deliveryEntries = [];
                $rsDln = @odbc_exec($conn, "
                    SELECT DISTINCT D.\"DocEntry\", D.\"DocNum\", TO_VARCHAR(D.\"DocDate\", 'YYYY-MM-DD') AS \"DocDate\",
                           D.\"DocTotal\", D.\"DocStatus\", D.\"CANCELED\",
                           IFNULL(CAST(D.\"U_FolioInterno\" AS NVARCHAR(100)), '') AS \"FolioInterno\"
                    FROM \"DLN1\" D1
                    INNER JOIN \"ODLN\" D ON D.\"DocEntry\" = D1.\"DocEntry\"
                    WHERE D1.\"BaseEntry\" = {$docEntry} AND D1.\"BaseType\" = 17
                ");
                if ($rsDln) {
                    while ($d = odbc_fetch_array($rsDln)) {
                        $dEntry = (int) $d['DocEntry'];
                        $deliveryEntries[$dEntry] = $dEntry;
                        $dId = 'ODLN_' . $dEntry;
                        $nodes[$dId] = [
                            'id' => $dId,
                            'group' => 'Entrega',
                            'objType' => 15,
                            'docEntry' => $dEntry,
                            'docNum' => (string) $d['DocNum'],
                            'folioInterno' => trim($this->toUtf8($d['FolioInterno'] ?? '')),
                            'fecha' => trim((string) $d['DocDate']),
                            'total' => round((float) $d['DocTotal'], 2),
                            'status' => ($d['CANCELED'] === 'Y') ? 'Cancelado' : ($d['DocStatus'] === 'C' ? 'Cerrado' : 'Abierto'),
                            'color' => '#007bff',
                        ];
                        $edges[] = ['from' => $ordNodeId, 'to' => $dId, 'label' => 'Entrega'];
                    }
                    odbc_free_result($rsDln);
                }

                // 4. Vales (@VALESINFO), Traslados (OWTR) y Entregas ligadas por Vale (ODLN)
                $rsVal = @odbc_exec($conn, "
                    SELECT
                        COUNT(*) AS \"TotalVales\",
                        SUM(CASE WHEN IFNULL(\"U_DOCENTRYUSO\", 0) > 0 THEN 1 ELSE 0 END) AS \"Usados\",
                        SUM(\"U_CANT\") AS \"CantTotal\"
                    FROM \"@VALESINFO\"
                    WHERE \"U_DOCENTRY\" = {$docEntry}
                      AND \"U_OBJTYPE\" = '17'
                      AND IFNULL(\"U_CANCEL\", 'N') <> 'Y'
                ");
                if ($rsVal && ($v = odbc_fetch_array($rsVal))) {
                    $totVales = (int) ($v['TotalVales'] ?? 0);
                    odbc_free_result($rsVal);
                    if ($totVales > 0) {
                        $vId = 'VALES_' . $docEntry;
                        $nodes[$vId] = [
                            'id' => $vId,
                            'group' => 'Vales (@VALESINFO)',
                            'objType' => 0,
                            'docEntry' => $docEntry,
                            'docNum' => "{$totVales} vales ({$v['Usados']} usados)",
                            'fecha' => 'Cant: ' . round((float) ($v['CantTotal'] ?? 0), 2),
                            'total' => 0,
                            'status' => 'Activo',
                            'color' => '#6f42c1',
                        ];
                        $edges[] = ['from' => $ordNodeId, 'to' => $vId, 'label' => 'Vales'];

                        // Traslados generados con vales
                        $rsWtr = @odbc_exec($conn, "
                            SELECT DISTINCT W.\"DocEntry\", W.\"DocNum\", TO_VARCHAR(W.\"DocDate\", 'YYYY-MM-DD') AS \"DocDate\", W.\"DocStatus\"
                            FROM \"@VALESINFO\" V
                            INNER JOIN \"OWTR\" W ON W.\"DocEntry\" = V.\"U_DOCENTRYUSO\"
                            WHERE V.\"U_DOCENTRY\" = {$docEntry} AND V.\"U_OBJTYPEUSO\" = 67 AND IFNULL(V.\"U_CANCEL\", 'N') <> 'Y'
                        ");
                        if ($rsWtr) {
                            while ($w = odbc_fetch_array($rsWtr)) {
                                $wId = 'OWTR_' . $w['DocEntry'];
                                $nodes[$wId] = [
                                    'id' => $wId,
                                    'group' => 'Traslado Stock',
                                    'objType' => 67,
                                    'docEntry' => (int) $w['DocEntry'],
                                    'docNum' => (string) $w['DocNum'],
                                    'fecha' => trim((string) $w['DocDate']),
                                    'total' => 0,
                                    'status' => $w['DocStatus'] === 'C' ? 'Cerrado' : 'Abierto',
                                    'color' => '#fd7e14',
                                ];
                                $edges[] = ['from' => $vId, 'to' => $wId, 'label' => 'Vale usado'];
                            }
                            odbc_free_result($rsWtr);
                        }

                        // Entregas que consumieron vales de esta orden
                        $rsValDln = @odbc_exec($conn, "
                            SELECT DISTINCT D.\"DocEntry\", D.\"DocNum\", TO_VARCHAR(D.\"DocDate\", 'YYYY-MM-DD') AS \"DocDate\",
                                   D.\"DocTotal\", D.\"DocStatus\", D.\"CANCELED\",
                                   IFNULL(CAST(D.\"U_FolioInterno\" AS NVARCHAR(100)), '') AS \"FolioInterno\"
                            FROM \"@VALESINFO\" V
                            INNER JOIN \"ODLN\" D ON D.\"DocEntry\" = V.\"U_DOCENTRYUSO\"
                            WHERE V.\"U_DOCENTRY\" = {$docEntry}
                              AND IFNULL(V.\"U_DOCENTRYUSO\", 0) > 0
                              AND IFNULL(V.\"U_OBJTYPEUSO\", 15) = 15
                              AND IFNULL(V.\"U_CANCEL\", 'N') <> 'Y'
                        ");
                        if ($rsValDln) {
                            while ($vd = odbc_fetch_array($rsValDln)) {
                                $dEntry = (int) $vd['DocEntry'];
                                $deliveryEntries[$dEntry] = $dEntry;
                                $dId = 'ODLN_' . $dEntry;
                                if (!isset($nodes[$dId])) {
                                    $nodes[$dId] = [
                                        'id' => $dId,
                                        'group' => 'Entrega',
                                        'objType' => 15,
                                        'docEntry' => $dEntry,
                                        'docNum' => (string) $vd['DocNum'],
                                        'folioInterno' => trim($this->toUtf8($vd['FolioInterno'] ?? '')),
                                        'fecha' => trim((string) $vd['DocDate']),
                                        'total' => round((float) $vd['DocTotal'], 2),
                                        'status' => ($vd['CANCELED'] === 'Y') ? 'Cancelado' : ($vd['DocStatus'] === 'C' ? 'Cerrado' : 'Abierto'),
                                        'color' => '#007bff',
                                    ];
                                }
                                $edges[] = ['from' => $vId, 'to' => $dId, 'label' => 'Vale usado'];
                            }
                            odbc_free_result($rsValDln);
                        }
                    }
                }

                // 5. Facturas (OINV) basadas en la Orden (17) o en Entregas (15)
                $invoiceEntries = [];
                $condInv = "(I1.\"BaseType\" = 17 AND I1.\"BaseEntry\" = {$docEntry})";
                if (!empty($deliveryEntries)) {
                    $condInv .= ' OR (I1."BaseType" = 15 AND I1."BaseEntry" IN (' . implode(',', $deliveryEntries) . '))';
                }

                $rsInv = @odbc_exec($conn, "
                    SELECT DISTINCT I.\"DocEntry\", I.\"DocNum\", TO_VARCHAR(I.\"DocDate\", 'YYYY-MM-DD') AS \"DocDate\",
                           I.\"DocTotal\", I.\"DocStatus\", I.\"CANCELED\", I.\"isIns\", I.\"U_FolioFiscal\",
                           I1.\"BaseType\", I1.\"BaseEntry\"
                    FROM \"INV1\" I1
                    INNER JOIN \"OINV\" I ON I.\"DocEntry\" = I1.\"DocEntry\"
                    WHERE {$condInv}
                ");
                if ($rsInv) {
                    while ($inv = odbc_fetch_array($rsInv)) {
                        $iEntry = (int) $inv['DocEntry'];
                        $invoiceEntries[$iEntry] = $iEntry;
                        $iId = 'OINV_' . $iEntry;
                        $uuidSat = trim($this->toUtf8($inv['U_FolioFiscal'] ?? ''));
                        $isReserve = strtoupper(trim((string) ($inv['isIns'] ?? 'N'))) === 'Y';

                        $nodes[$iId] = [
                            'id' => $iId,
                            'group' => $isReserve ? 'Factura de Reserva' : 'Factura Deudores',
                            'objType' => 13,
                            'docEntry' => $iEntry,
                            'docNum' => (string) $inv['DocNum'],
                            'fecha' => trim((string) $inv['DocDate']),
                            'total' => round((float) $inv['DocTotal'], 2),
                            'status' => ($inv['CANCELED'] === 'Y') ? 'Cancelado' : ($uuidSat !== '' ? 'Timbrada' : ($inv['DocStatus'] === 'C' ? 'Pagada/Cerrada' : 'Abierta')),
                            'uuid' => $uuidSat,
                            'color' => '#28a745',
                        ];

                        $fromId = ((int) $inv['BaseType'] === 15) ? ('ODLN_' . $inv['BaseEntry']) : $ordNodeId;
                        $edges[] = ['from' => $fromId, 'to' => $iId, 'label' => $isReserve ? 'Fact. Reserva' : 'Factura'];
                    }
                    odbc_free_result($rsInv);
                }

                // 6. Entregas generadas desde Factura de Reserva (DLN1.BaseType = 13)
                if (!empty($invoiceEntries)) {
                    $inInv = implode(',', $invoiceEntries);
                    $rsDlnRes = @odbc_exec($conn, "
                        SELECT DISTINCT D.\"DocEntry\", D.\"DocNum\", TO_VARCHAR(D.\"DocDate\", 'YYYY-MM-DD') AS \"DocDate\",
                               D.\"DocTotal\", D.\"DocStatus\", D.\"CANCELED\", D1.\"BaseEntry\",
                               IFNULL(CAST(D.\"U_FolioInterno\" AS NVARCHAR(100)), '') AS \"FolioInterno\"
                        FROM \"DLN1\" D1
                        INNER JOIN \"ODLN\" D ON D.\"DocEntry\" = D1.\"DocEntry\"
                        WHERE D1.\"BaseType\" = 13 AND D1.\"BaseEntry\" IN ({$inInv})
                    ");
                    if ($rsDlnRes) {
                        while ($d = odbc_fetch_array($rsDlnRes)) {
                            $dEntry = (int) $d['DocEntry'];
                            $deliveryEntries[$dEntry] = $dEntry;
                            $dId = 'ODLN_' . $dEntry;
                            if (!isset($nodes[$dId])) {
                                $nodes[$dId] = [
                                    'id' => $dId,
                                    'group' => 'Entrega',
                                    'objType' => 15,
                                    'docEntry' => $dEntry,
                                    'docNum' => (string) $d['DocNum'],
                                    'folioInterno' => trim($this->toUtf8($d['FolioInterno'] ?? '')),
                                    'fecha' => trim((string) $d['DocDate']),
                                    'total' => round((float) $d['DocTotal'], 2),
                                    'status' => ($d['CANCELED'] === 'Y') ? 'Cancelado' : ($d['DocStatus'] === 'C' ? 'Cerrado' : 'Abierto'),
                                    'color' => '#007bff',
                                ];
                            }
                            $edges[] = ['from' => 'OINV_' . $d['BaseEntry'], 'to' => $dId, 'label' => 'Entrega'];
                        }
                        odbc_free_result($rsDlnRes);
                    }
                }

                // 7. Devoluciones (ORDN) de todas las Entregas encontradas
                if (!empty($deliveryEntries)) {
                    $inDel = implode(',', $deliveryEntries);
                    $rsRdn = @odbc_exec($conn, "
                        SELECT DISTINCT R.\"DocEntry\", R.\"DocNum\", TO_VARCHAR(R.\"DocDate\", 'YYYY-MM-DD') AS \"DocDate\",
                               R.\"DocTotal\", R.\"DocStatus\", R.\"CANCELED\", R1.\"BaseEntry\"
                        FROM \"RDN1\" R1
                        INNER JOIN \"ORDN\" R ON R.\"DocEntry\" = R1.\"DocEntry\"
                        WHERE R1.\"BaseEntry\" IN ({$inDel}) AND R1.\"BaseType\" = 15
                    ");
                    if ($rsRdn) {
                        while ($r = odbc_fetch_array($rsRdn)) {
                            $rId = 'ORDN_' . $r['DocEntry'];
                            $nodes[$rId] = [
                                'id' => $rId,
                                'group' => 'Devolución',
                                'objType' => 16,
                                'docEntry' => (int) $r['DocEntry'],
                                'docNum' => (string) $r['DocNum'],
                                'fecha' => trim((string) $r['DocDate']),
                                'total' => round((float) $r['DocTotal'], 2),
                                'status' => ($r['CANCELED'] === 'Y') ? 'Cancelado' : 'Cerrado',
                                'color' => '#dc3545',
                            ];
                            $edges[] = ['from' => 'ODLN_' . $r['BaseEntry'], 'to' => $rId, 'label' => 'Devolución'];
                        }
                        odbc_free_result($rsRdn);
                    }
                }

                // 8. Notas de Crédito (ORIN) y Pagos (ORCT)
                if (!empty($invoiceEntries)) {
                    $inInv = implode(',', $invoiceEntries);

                    $rsNc = @odbc_exec($conn, "
                        SELECT DISTINCT C.\"DocEntry\", C.\"DocNum\", TO_VARCHAR(C.\"DocDate\", 'YYYY-MM-DD') AS \"DocDate\",
                               C.\"DocTotal\", C.\"DocStatus\", C.\"CANCELED\", C1.\"BaseEntry\"
                        FROM \"RIN1\" C1
                        INNER JOIN \"ORIN\" C ON C.\"DocEntry\" = C1.\"DocEntry\"
                        WHERE C1.\"BaseType\" = 13 AND C1.\"BaseEntry\" IN ({$inInv})
                    ");
                    if ($rsNc) {
                        while ($nc = odbc_fetch_array($rsNc)) {
                            $ncId = 'ORIN_' . $nc['DocEntry'];
                            $nodes[$ncId] = [
                                'id' => $ncId,
                                'group' => 'Nota de Crédito',
                                'objType' => 14,
                                'docEntry' => (int) $nc['DocEntry'],
                                'docNum' => (string) $nc['DocNum'],
                                'fecha' => trim((string) $nc['DocDate']),
                                'total' => round((float) $nc['DocTotal'], 2),
                                'status' => ($nc['CANCELED'] === 'Y') ? 'Cancelado' : 'Aplicada',
                                'color' => '#e83e8c',
                            ];
                            $edges[] = ['from' => 'OINV_' . $nc['BaseEntry'], 'to' => $ncId, 'label' => 'Nota Crédito'];
                        }
                        odbc_free_result($rsNc);
                    }

                    $rsPay = @odbc_exec($conn, "
                        SELECT DISTINCT P.\"DocEntry\", P.\"DocNum\", TO_VARCHAR(P.\"DocDate\", 'YYYY-MM-DD') AS \"DocDate\",
                               R.\"SumApplied\", P.\"Canceled\", R.\"DocEntry\" AS \"InvEntry\"
                        FROM \"RCT2\" R
                        INNER JOIN \"ORCT\" P ON P.\"DocEntry\" = R.\"DocNum\"
                        WHERE R.\"InvType\" = 13 AND R.\"DocEntry\" IN ({$inInv})
                    ");
                    if ($rsPay) {
                        while ($p = odbc_fetch_array($rsPay)) {
                            $pId = 'ORCT_' . $p['DocEntry'];
                            $nodes[$pId] = [
                                'id' => $pId,
                                'group' => 'Pago Recibido',
                                'objType' => 24,
                                'docEntry' => (int) $p['DocEntry'],
                                'docNum' => (string) $p['DocNum'],
                                'fecha' => trim((string) $p['DocDate']),
                                'total' => round((float) $p['SumApplied'], 2),
                                'status' => ($p['Canceled'] === 'Y') ? 'Cancelado' : 'Pagado',
                                'color' => '#20c997',
                            ];
                            $edges[] = ['from' => 'OINV_' . $p['InvEntry'], 'to' => $pId, 'label' => 'Pago'];
                        }
                        odbc_free_result($rsPay);
                    }
                }
            } finally {
                odbc_close($conn);
            }

            $uniqueEdges = [];
            foreach ($edges as $e) {
                $uniqueEdges[$e['from'] . '->' . $e['to']] = $e;
            }

            return $this->response->setJSON([
                        'error' => false,
                        'nodes' => array_values($nodes),
                        'edges' => array_values($uniqueEdges),
                        'token' => csrf_hash(),
            ]);
        } catch (Throwable $e) {
            return $this->response->setJSON([
                        'error' => true,
                        'message' => $e->getMessage(),
                        'token' => csrf_hash(),
            ]);
        }
    }

    // =========================================================================
    // 9. COPIAR A: ENTREGA (ODLN / 15) O FACTURA DE DEUDORES (OINV / 13)
    // =========================================================================

    public function getCopyToPreviewAjax() {
        try {
            $idOrder = (int) ($this->request->getPost('idOrder') ?? 0);
            $targetType = (int) ($this->request->getPost('targetType') ?? 15);

            if (!in_array($targetType, [15, 13], true)) {
                throw new Exception('Documento destino no soportado.');
            }

            $order = $this->salesOrdersModel->find($idOrder);
            if (!$order || (int) ($order['sapSynced'] ?? 0) !== 1 || (int) ($order['sapDocEntry'] ?? 0) <= 0) {
                throw new Exception('La Orden de Venta debe estar sincronizada en SAP para poder copiarla.');
            }

            $idEmpresa = (int) ($order['idEmpresa'] ?? 1);
            $docEntry = (int) $order['sapDocEntry'];
            $docNum = (int) $order['sapDocNum'];
            $bplIdSAP = (int) ($order['bplIdSAP'] ?? 0);

            $conn = $this->connectODBC($idEmpresa);
            try {
                $rsHead = odbc_exec($conn, "SELECT \"DocStatus\", \"CANCELED\", \"BPLId\" FROM \"ORDR\" WHERE \"DocEntry\" = {$docEntry} LIMIT 1");
                $head = $rsHead ? odbc_fetch_array($rsHead) : null;
                if ($rsHead) {
                    odbc_free_result($rsHead);
                }

                if (!$head || $head['CANCELED'] === 'Y' || $head['DocStatus'] !== 'O') {
                    throw new Exception("La Orden de Venta SAP #{$docNum} está cerrada o cancelada y no puede copiarse.");
                }

                $bplIdSAP = (int) ($head['BPLId'] ?? $bplIdSAP);

                $rsLines = odbc_exec($conn, "
                    SELECT
                        L.\"LineNum\", L.\"ItemCode\", L.\"Dscription\", L.\"WhsCode\",
                        L.\"Quantity\", L.\"OpenQty\", L.\"Price\", L.\"TaxCode\",
                        COALESCE(W.\"OnHand\", 0) AS \"Stock\"
                    FROM \"RDR1\" L
                    LEFT JOIN \"OITW\" W ON W.\"ItemCode\" = L.\"ItemCode\" AND W.\"WhsCode\" = L.\"WhsCode\"
                    WHERE L.\"DocEntry\" = {$docEntry}
                      AND L.\"LineStatus\" = 'O'
                      AND L.\"OpenQty\" > 0
                    ORDER BY L.\"VisOrder\" ASC, L.\"LineNum\" ASC
                ");

                $lines = [];
                if ($rsLines) {
                    while ($r = odbc_fetch_array($rsLines)) {
                        $lines[] = [
                            'LineNum' => (int) $r['LineNum'],
                            'ItemCode' => trim($this->toUtf8($r['ItemCode'] ?? '')),
                            'Dscription' => trim($this->toUtf8($r['Dscription'] ?? '')),
                            'WhsCode' => trim($this->toUtf8($r['WhsCode'] ?? '')),
                            'Quantity' => round((float) $r['Quantity'], 4),
                            'OpenQty' => round((float) $r['OpenQty'], 4),
                            'Price' => round((float) $r['Price'], 4),
                            'TaxCode' => trim($this->toUtf8($r['TaxCode'] ?? '')),
                            'Stock' => round((float) $r['Stock'], 2),
                        ];
                    }
                    odbc_free_result($rsLines);
                }

                if (empty($lines)) {
                    throw new Exception("La Orden de Venta SAP #{$docNum} ya no tiene partidas pendientes.");
                }

                $series = $this->getOrderSeriesSAP($idEmpresa, $bplIdSAP, (string) $targetType);

                $valesDisponibles = [];
                if ($targetType === 15) {
                    $rsVal = @odbc_exec($conn, "
                        SELECT v.\"Code\", v.\"U_ITEMCODE\", o.\"ItemName\",
                               v.\"U_WHSCODE\" || '-' || v.\"U_VALE\" AS \"ValeFolio\",
                               v.\"U_CANT\"
                        FROM \"@VALESINFO\" v
                        INNER JOIN \"OITM\" o ON v.\"U_ITEMCODE\" = o.\"ItemCode\"
                        WHERE IFNULL(v.\"U_DOCENTRYUSO\", 0) = 0
                          AND v.\"U_DOCNUM\" = '{$docNum}'
                          AND v.\"U_IMP\" = 'Y'
                          AND IFNULL(v.\"U_CANCEL\", 'N') = 'N'
                        ORDER BY v.\"U_ITEMCODE\" ASC, TO_INT(v.\"U_VALE\") ASC
                    ");
                    if ($rsVal) {
                        while ($v = odbc_fetch_array($rsVal)) {
                            $valesDisponibles[] = [
                                'Code' => trim($this->toUtf8($v['Code'] ?? '')),
                                'ItemCode' => trim($this->toUtf8($v['U_ITEMCODE'] ?? '')),
                                'ItemName' => trim($this->toUtf8($v['ItemName'] ?? '')),
                                'ValeFolio' => trim($this->toUtf8($v['ValeFolio'] ?? '')),
                                'Cant' => round((float) ($v['U_CANT'] ?? 0), 4),
                            ];
                        }
                        odbc_free_result($rsVal);
                    }
                }
            } finally {
                odbc_close($conn);
            }

            return $this->response->setJSON([
                        'error' => false,
                        'targetType' => $targetType,
                        'docNum' => $docNum,
                        'cardCode' => $order['cardCode'],
                        'cardName' => $order['cardName'],
                        'series' => $series,
                        'lines' => $lines,
                        'valesDisponibles' => $valesDisponibles,
                        'fiscal' => [
                            'timbrar' => $order['timbrar'] ?? 'Y',
                            'usoCFDI' => $order['usoCFDI'] ?? 'G01',
                            'regimenFiscal' => $order['regimenFiscal'] ?? '601',
                            'metodoPago' => $order['metodoPago'] ?? 'PUE',
                            'paymentMethod' => $order['paymentMethod'] ?? '03',
                            'cfdiTipoRel' => $order['cfdiTipoRel'] ?? '',
                            'cfdiRelUUID' => $order['cfdiRelUUID'] ?? '',
                        ],
                        'token' => csrf_hash(),
            ]);
        } catch (Throwable $e) {
            return $this->response->setJSON([
                        'error' => true,
                        'message' => $e->getMessage(),
                        'token' => csrf_hash(),
            ]);
        }
    }

    public function copyToSAPDocument() {
        try {
            $idOrder = (int) ($this->request->getPost('idOrder') ?? 0);
            $targetType = (int) ($this->request->getPost('targetType') ?? 15);
            $seriesSAP = (int) ($this->request->getPost('seriesSAP') ?? 0);
            $docDate = trim((string) ($this->request->getPost('docDate') ?? date('Y-m-d')));
            $comments = trim((string) ($this->request->getPost('comments') ?? ''));
            $linesReq = json_decode((string) ($this->request->getPost('lines') ?? '[]'), true);
            $valesIds = json_decode((string) ($this->request->getPost('valesIds') ?? '[]'), true);

            if (!in_array($targetType, [15, 13], true)) {
                throw new Exception('Tipo de documento destino inválido.');
            }
            if (empty($linesReq) || !is_array($linesReq)) {
                throw new Exception('Seleccione al menos una partida con cantidad mayor a cero.');
            }

            $order = $this->salesOrdersModel->find($idOrder);
            if (!$order || (int) ($order['sapSynced'] ?? 0) !== 1 || (int) ($order['sapDocEntry'] ?? 0) <= 0) {
                throw new Exception('La Orden de Venta no está sincronizada en SAP.');
            }

            $idEmpresa = (int) ($order['idEmpresa'] ?? 1);
            $baseEntry = (int) $order['sapDocEntry'];
            $baseNum = (int) $order['sapDocNum'];
            $bplIdSAP = (int) ($order['bplIdSAP'] ?? 0);

            $conn = $this->connectODBC($idEmpresa);
            try {
                $rsOpen = odbc_exec($conn, "SELECT \"LineNum\", \"ItemCode\", \"OpenQty\", \"LineStatus\" FROM \"RDR1\" WHERE \"DocEntry\" = {$baseEntry}");
                $openByLine = [];
                if ($rsOpen) {
                    while ($r = odbc_fetch_array($rsOpen)) {
                        $openByLine[(int) $r['LineNum']] = [
                            'item' => trim($this->toUtf8($r['ItemCode'] ?? '')),
                            'open' => (float) ($r['OpenQty'] ?? 0),
                            'status' => trim((string) ($r['LineStatus'] ?? 'C')),
                        ];
                    }
                    odbc_free_result($rsOpen);
                }

                $docLines = [];
                foreach ($linesReq as $lr) {
                    $ln = (int) ($lr['LineNum'] ?? -1);
                    $qty = (float) ($lr['Quantity'] ?? 0);
                    if ($qty <= 0) {
                        continue;
                    }
                    if (!isset($openByLine[$ln]) || $openByLine[$ln]['status'] !== 'O') {
                        throw new Exception("La línea {$ln} de la Orden #{$baseNum} ya está cerrada en SAP.");
                    }
                    if ($qty > ($openByLine[$ln]['open'] + 0.0001)) {
                        throw new Exception("Cantidad ({$qty}) de {$openByLine[$ln]['item']} excede el pendiente ({$openByLine[$ln]['open']}).");
                    }

                    $lineItem = [
                        'BaseType' => 17,
                        'BaseEntry' => $baseEntry,
                        'BaseLine' => $ln,
                        'Quantity' => $qty,
                    ];
                    if (!empty($lr['WhsCode'])) {
                        $lineItem['WarehouseCode'] = trim((string) $lr['WhsCode']);
                    }
                    $docLines[] = $lineItem;
                }
            } finally {
                odbc_close($conn);
            }

            if (empty($docLines)) {
                throw new Exception('No hay cantidades válidas mayores a cero para copiar.');
            }

            $payload = [
                'CardCode' => (string) $order['cardCode'],
                'DocDate' => substr($docDate, 0, 10),
                'DocDueDate' => substr($docDate, 0, 10),
                'TaxDate' => substr($docDate, 0, 10),
                'BPL_IDAssignedToInvoice' => $bplIdSAP,
                'Comments' => mb_substr($comments ?: "Basado en Orden de Venta #{$baseNum}", 0, 254),
                'U_WhsCode' => (string) ($order['whsCode'] ?? ''),
                'U_userName' => mb_substr((string) user()->username, 0, 50),
                'DocumentLines' => $docLines,
            ];

            if (!empty($order['cardName'])) {
                $payload['CardName'] = mb_substr(trim((string) $order['cardName']), 0, 100);
            }
            if ($seriesSAP > 0) {
                $payload['Series'] = $seriesSAP;
            }

            if ($targetType === 15) {
                $endpoint = 'DeliveryNotes';
                $targetName = 'Entrega de Mercancías';
                $actionLog = 'COPY_TO_DELIVERY';
                $newStatus = 'ENT';

                if (!empty($valesIds) && is_array($valesIds)) {
                    $cleanIds = array_values(array_map('strval', $valesIds));
                    $payload['U_JsonVales'] = json_encode($cleanIds, JSON_UNESCAPED_UNICODE);
                }
            } else {
                $endpoint = 'Invoices';
                $targetName = 'Factura de Deudores';
                $actionLog = 'COPY_TO_INVOICE';
                $newStatus = 'FAC';

                $timbrar = trim((string) ($this->request->getPost('timbrar') ?? $order['timbrar'] ?? 'Y'));
                $usoCFDI = trim((string) ($this->request->getPost('usoCFDI') ?? $order['usoCFDI'] ?? 'G01'));
                $regimen = trim((string) ($this->request->getPost('regimenFiscal') ?? $order['regimenFiscal'] ?? '601'));
                $metPago = trim((string) ($this->request->getPost('metodoPago') ?? $order['metodoPago'] ?? 'PUE'));
                $formaPago = trim((string) ($this->request->getPost('paymentMethod') ?? $order['paymentMethod'] ?? '03'));
                $tipoRel = trim((string) ($this->request->getPost('cfdiTipoRel') ?? $order['cfdiTipoRel'] ?? ''));
                $relUuid = trim((string) ($this->request->getPost('cfdiRelUUID') ?? $order['cfdiRelUUID'] ?? ''));

                $payload['U_TipoVenta'] = (string) ($order['tipoVenta'] ?: 'C');
                $payload['U_Timbrar'] = $timbrar === 'N' ? 'N' : 'Y';
                $payload['U_UsoCFDI'] = $usoCFDI;
                $payload['U_B1SYS_MainUsage'] = $usoCFDI;
                $payload['U_RegimenFiscal'] = $regimen;
                $payload['U_MetodoPago'] = $metPago;
                $payload['U_CFDIVersion'] = (string) ($order['cfdiVersion'] ?: '4.0');
                $payload['U_Refund'] = (string) ($order['reembolso'] ?: 'N');

                if ($formaPago !== '') {
                    $payload['PaymentMethod'] = $formaPago;
                }
                if ($order['groupNum'] !== null && $order['groupNum'] !== '') {
                    $payload['PaymentGroupCode'] = (int) $order['groupNum'];
                }
                if ($tipoRel !== '') {
                    $payload['U_CFDI_TipoRel'] = $tipoRel;
                }
                if ($relUuid !== '') {
                    $payload['U_CFDI_RelUUID'] = $relUuid;
                }
            }

            $sapRes = $this->requestServiceLayer($idEmpresa, 'POST', $endpoint, $payload);
            $newEntry = (int) ($sapRes['DocEntry'] ?? 0);
            $newDocNum = (int) ($sapRes['DocNum'] ?? $newEntry);

            $this->salesOrdersModel->update($idOrder, ['status' => $newStatus]);

            $this->orderLogModel->record([
                'idOrder' => $idOrder,
                'uuidOrder' => $order['UUID'] ?? null,
                'sapDocEntry' => $baseEntry,
                'sapDocNum' => $baseNum,
                'action' => $actionLog,
                'description' => "Orden SAP #{$baseNum} copiada a {$targetName} #{$newDocNum} (DocEntry: {$newEntry})",
                'payload' => $payload,
            ]);

            $this->log->save([
                'description' => "Orden SAP #{$baseNum} copiada a {$targetName} #{$newDocNum}",
                'user' => user()->username,
            ]);

            return $this->response->setJSON([
                        'error' => false,
                        'message' => "{$targetName} #{$newDocNum} creada en SAP correctamente.",
                        'docEntry' => $newEntry,
                        'docNum' => $newDocNum,
                        'token' => csrf_hash(),
            ]);
        } catch (Throwable $e) {
            return $this->response->setJSON([
                        'error' => true,
                        'message' => $e->getMessage(),
                        'token' => csrf_hash(),
            ]);
        }
    }

    // =========================================================================
    // 10. MÓDULO DE VALES (@VALESINFO + OWHS.U_folioVale)
    // =========================================================================

    public function getValesItemsAjax() {
        try {
            $idOrder = (int) ($this->request->getPost('idOrder') ?? 0);
            $order = $this->salesOrdersModel->find($idOrder);

            if (!$order || (int) ($order['sapSynced'] ?? 0) !== 1 || (int) ($order['sapDocEntry'] ?? 0) <= 0) {
                throw new Exception('La Orden de Venta debe existir en SAP antes de generar vales.');
            }

            $idEmpresa = (int) ($order['idEmpresa'] ?? 1);
            $docEntry = (int) $order['sapDocEntry'];
            $docNum = (int) $order['sapDocNum'];

            $conn = $this->connectODBC($idEmpresa);
            try {
                $rsAlm = odbc_exec($conn, "
                    SELECT
                        COALESCE(
                            NULLIF(O.\"U_WhsCode\", ''),
                            (SELECT MIN(\"WhsCode\") FROM \"RDR1\" WHERE \"DocEntry\" = {$docEntry})
                        ) AS \"WhsCode\",
                        O.\"DocNum\"
                    FROM \"ORDR\" O
                    WHERE O.\"DocEntry\" = {$docEntry}
                    LIMIT 1
                ");
                $rowAlm = $rsAlm ? odbc_fetch_array($rsAlm) : null;
                if ($rsAlm) {
                    odbc_free_result($rsAlm);
                }

                $almacen = trim($this->toUtf8($rowAlm['WhsCode'] ?? ($order['whsCode'] ?? '')));
                $docNum = (int) ($rowAlm['DocNum'] ?? $docNum);

                $baseFolio = 0;
                if ($almacen !== '') {
                    $almEsc = str_replace("'", "''", $almacen);
                    $rsFol = @odbc_exec($conn, "SELECT IFNULL(TO_INT(\"U_folioVale\"), 0) AS \"ActualVale\" FROM \"OWHS\" WHERE \"WhsCode\" = '{$almEsc}' LIMIT 1");
                    if ($rsFol && ($rf = odbc_fetch_array($rsFol))) {
                        $baseFolio = (int) ($rf['ActualVale'] ?? 0);
                        odbc_free_result($rsFol);
                    }
                }

                $sql = "
                    SELECT
                        t1.\"ItemCode\",
                        t4.\"ItemName\",
                        t1.\"Quantity\" - IFNULL(t5.\"CANT\", 0) AS \"FALTANTE\",
                        t1.\"Quantity\"
                    FROM \"ORDR\" t0
                    INNER JOIN (
                        SELECT \"ItemCode\", SUM(\"Quantity\") AS \"Quantity\", \"DocEntry\"
                        FROM \"RDR1\"
                        GROUP BY \"ItemCode\", \"DocEntry\"
                    ) t1 ON t0.\"DocEntry\" = t1.\"DocEntry\"
                    INNER JOIN \"OITM\" t4
                        ON t4.\"ItemCode\" = t1.\"ItemCode\"
                       AND t4.\"QryGroup4\" = 'Y'
                    LEFT JOIN \"QUA_ValesCant\" t5
                        ON t5.\"ITEMCODE\" = t1.\"ItemCode\"
                       AND t5.\"DOCENTRY\" = t0.\"DocEntry\"
                       AND t5.\"OBJTYPE\" = t0.\"ObjType\"
                    WHERE t0.\"DocEntry\" = {$docEntry}
                    ORDER BY t1.\"ItemCode\" ASC
                ";

                $rs = odbc_exec($conn, $sql);
                $items = [];
                if ($rs) {
                    while ($r = odbc_fetch_array($rs)) {
                        $code = trim($this->toUtf8($r['ItemCode'] ?? ''));
                        $name = trim($this->toUtf8($r['ItemName'] ?? ''));
                        $faltante = round((float) ($r['FALTANTE'] ?? 0), 4);
                        $qtyTotal = round((float) ($r['Quantity'] ?? 0), 4);

                        $items[] = [
                            'ItemCode' => $code,
                            'ItemName' => $name,
                            'Faltante' => $faltante,
                            'Quantity' => $qtyTotal,
                            'text' => "{$code} - {$name} ({$faltante}) [{$qtyTotal}]",
                        ];
                    }
                    odbc_free_result($rs);
                }
            } finally {
                odbc_close($conn);
            }

            return $this->response->setJSON([
                        'error' => false,
                        'docEntry' => $docEntry,
                        'docNum' => $docNum,
                        'objType' => '17',
                        'almacen' => $almacen,
                        'baseFolio' => $baseFolio,
                        'items' => $items,
                        'token' => csrf_hash(),
            ]);
        } catch (Throwable $e) {
            return $this->response->setJSON([
                        'error' => true,
                        'message' => $e->getMessage(),
                        'token' => csrf_hash(),
            ]);
        }
    }

    public function getValesListAjax() {
        try {
            $idOrder = (int) ($this->request->getPost('idOrder') ?? 0);
            $itemCode = trim((string) ($this->request->getPost('itemCode') ?? ''));

            $order = $this->salesOrdersModel->find($idOrder);
            if (!$order || (int) ($order['sapSynced'] ?? 0) !== 1) {
                throw new Exception('Orden de Venta no sincronizada en SAP.');
            }
            if ($itemCode === '') {
                return $this->response->setJSON([
                            'error' => false,
                            'vales' => [],
                            'total' => 0,
                            'token' => csrf_hash(),
                ]);
            }

            $idEmpresa = (int) ($order['idEmpresa'] ?? 1);
            $docNum = (int) $order['sapDocNum'];
            $itemEsc = str_replace("'", "''", $itemCode);

            $conn = $this->connectODBC($idEmpresa);
            try {
                $sql = "
                    SELECT
                        T0.\"Code\",
                        T0.\"U_ITEMCODE\" AS \"ItemCode\",
                        T1.\"ItemName\",
                        T0.\"U_WHSCODE\" AS \"WhsCode\",
                        T0.\"U_VALE\" AS \"Vale\",
                        T0.\"U_CANT\" AS \"Cant\",
                        IFNULL(T0.\"U_IMP\", 'N') AS \"Impreso\",
                        IFNULL(T0.\"U_CANCEL\", 'N') AS \"Cancelado\",
                        IFNULL(T0.\"U_DOCENTRYUSO\", 0) AS \"DocEntryUso\",
                        COALESCE(
                            (
                                SELECT MAX(D.\"WhsCode\" || '-' || CAST(O.\"DocNum\" AS NVARCHAR(30)))
                                FROM \"ODLN\" O
                                INNER JOIN \"DLN1\" D ON O.\"DocEntry\" = D.\"DocEntry\"
                                WHERE O.\"DocEntry\" = T0.\"U_DOCENTRYUSO\"
                                  AND D.\"ItemCode\" = T0.\"U_ITEMCODE\"
                            ),
                            (
                                SELECT MAX('TR-' || CAST(W.\"DocNum\" AS NVARCHAR(30)))
                                FROM \"OWTR\" W
                                WHERE W.\"DocEntry\" = T0.\"U_DOCENTRYUSO\"
                                  AND T0.\"U_OBJTYPEUSO\" = 67
                            ),
                            ''
                        ) AS \"Usado\"
                    FROM \"@VALESINFO\" T0
                    INNER JOIN \"OITM\" T1 ON T0.\"U_ITEMCODE\" = T1.\"ItemCode\"
                    WHERE T0.\"U_DOCNUM\" = '{$docNum}'
                      AND T0.\"U_ITEMCODE\" = '{$itemEsc}'
                    ORDER BY TO_INT(T0.\"U_VALE\") ASC
                ";

                $rs = odbc_exec($conn, $sql);
                $vales = [];
                $total = 0.0;

                if ($rs) {
                    while ($r = odbc_fetch_array($rs)) {
                        $canc = strtoupper(trim((string) ($r['Cancelado'] ?? 'N')));
                        $cant = (float) ($r['Cant'] ?? 0);
                        if ($canc !== 'Y') {
                            $total += $cant;
                        }

                        $vales[] = [
                            'Code' => trim($this->toUtf8($r['Code'] ?? '')),
                            'ItemCode' => trim($this->toUtf8($r['ItemCode'] ?? '')),
                            'ItemName' => trim($this->toUtf8($r['ItemName'] ?? '')),
                            'WhsCode' => trim($this->toUtf8($r['WhsCode'] ?? '')),
                            'Vale' => trim($this->toUtf8($r['Vale'] ?? '')),
                            'Cant' => round($cant, 4),
                            'Impreso' => strtoupper(trim((string) ($r['Impreso'] ?? 'N'))),
                            'Cancelado' => $canc,
                            'DocEntryUso' => (int) ($r['DocEntryUso'] ?? 0),
                            'Usado' => trim($this->toUtf8($r['Usado'] ?? '')),
                        ];
                    }
                    odbc_free_result($rs);
                }
            } finally {
                odbc_close($conn);
            }

            return $this->response->setJSON([
                        'error' => false,
                        'vales' => $vales,
                        'total' => round($total, 4),
                        'token' => csrf_hash(),
            ]);
        } catch (Throwable $e) {
            return $this->response->setJSON([
                        'error' => true,
                        'message' => $e->getMessage(),
                        'token' => csrf_hash(),
            ]);
        }
    }

    public function createValesAjax() {
        try {
            $idOrder = (int) ($this->request->getPost('idOrder') ?? 0);
            $itemCode = trim((string) ($this->request->getPost('itemCode') ?? ''));
            $almacen = trim((string) ($this->request->getPost('almacen') ?? ''));
            $nuevosVales = json_decode((string) ($this->request->getPost('nuevosVales') ?? '[]'), true);

            if ($itemCode === '' || $almacen === '') {
                throw new Exception('Artículo y almacén son obligatorios para generar vales.');
            }
            if (empty($nuevosVales) || !is_array($nuevosVales)) {
                throw new Exception('No hay vales nuevos por crear.');
            }

            $order = $this->salesOrdersModel->find($idOrder);
            if (!$order || (int) ($order['sapSynced'] ?? 0) !== 1 || (int) ($order['sapDocEntry'] ?? 0) <= 0) {
                throw new Exception('La Orden de Venta debe estar sincronizada en SAP.');
            }

            $idEmpresa = (int) ($order['idEmpresa'] ?? 1);
            $docEntry = (int) $order['sapDocEntry'];
            $docNum = (string) $order['sapDocNum'];
            $itemEsc = str_replace("'", "''", $itemCode);
            $almEsc = str_replace("'", "''", $almacen);

            $cantNuevaTotal = 0.0;
            foreach ($nuevosVales as $nv) {
                $c = (float) ($nv['cant'] ?? 0);
                if ($c <= 0) {
                    throw new Exception('Todos los vales deben tener cantidad mayor a cero.');
                }
                $cantNuevaTotal += $c;
            }

            $conn = $this->connectODBC($idEmpresa);
            try {
                $rsLim = odbc_exec($conn, "
                    SELECT
                        (SELECT COALESCE(SUM(\"Quantity\"), 0) FROM \"RDR1\" WHERE \"DocEntry\" = {$docEntry} AND \"ItemCode\" = '{$itemEsc}') AS \"MaxPermitido\",
                        (SELECT COALESCE(SUM(\"U_CANT\"), 0) FROM \"@VALESINFO\" WHERE \"U_DOCNUM\" = '{$docNum}' AND \"U_ITEMCODE\" = '{$itemEsc}' AND IFNULL(\"U_CANCEL\", 'N') <> 'Y') AS \"AcumuladoActual\"
                    FROM DUMMY
                ");
                $lim = $rsLim ? odbc_fetch_array($rsLim) : null;
                if ($rsLim) {
                    odbc_free_result($rsLim);
                }

                $maxPermitido = (float) ($lim['MaxPermitido'] ?? 0);
                $acumuladoActual = (float) ($lim['AcumuladoActual'] ?? 0);

                if ($maxPermitido <= 0) {
                    throw new Exception("El artículo {$itemCode} no se encontró en la Orden #{$docNum}.");
                }
                if (($acumuladoActual + $cantNuevaTotal) > ($maxPermitido + 0.0001)) {
                    throw new Exception(
                                    '¡Validación denegada! El acumulado (' . round($acumuladoActual + $cantNuevaTotal, 2)
                                    . ') excede el límite permitido [' . round($maxPermitido, 2) . '].'
                            );
                }

                $rsFol = odbc_exec($conn, "SELECT IFNULL(TO_INT(\"U_folioVale\"), 0) AS \"ActualVale\" FROM \"OWHS\" WHERE \"WhsCode\" = '{$almEsc}' LIMIT 1");
                $rowFol = $rsFol ? odbc_fetch_array($rsFol) : null;
                if ($rsFol) {
                    odbc_free_result($rsFol);
                }
                if (!$rowFol) {
                    throw new Exception("No se encontró el almacén '{$almacen}' en SAP.");
                }

                $numVale = (int) ($rowFol['ActualVale'] ?? 0);
                $folioInicial = $numVale;

                $folioValeType = 'N';
                $rsType = @odbc_exec($conn, "SELECT \"TypeID\" FROM \"CUFD\" WHERE \"TableID\" = 'OWHS' AND \"AliasID\" = 'folioVale' LIMIT 1");
                if ($rsType && ($rt = odbc_fetch_array($rsType))) {
                    $folioValeType = strtoupper(trim((string) ($rt['TypeID'] ?? 'N')));
                    odbc_free_result($rsType);
                }

                $isAutoInc = false;
                $rsOutb = @odbc_exec($conn, "SELECT \"ObjectType\" FROM \"OUTB\" WHERE \"TableName\" = 'VALESINFO' LIMIT 1");
                if ($rsOutb && ($rOutb = odbc_fetch_array($rsOutb))) {
                    $isAutoInc = trim((string) ($rOutb['ObjectType'] ?? '')) === '5';
                    odbc_free_result($rsOutb);
                }

                $nextCode = 0;
                if (!$isAutoInc) {
                    $rsCode = @odbc_exec($conn, "SELECT IFNULL(MAX(CASE WHEN \"Code\" LIKE_REGEXPR '^[0-9]+$' THEN TO_INT(\"Code\") ELSE 0 END), 0) AS \"MaxCode\" FROM \"@VALESINFO\"");
                    $nextCode = ($rsCode && ($rc = odbc_fetch_array($rsCode))) ? (int) $rc['MaxCode'] : 0;
                    if ($rsCode) {
                        odbc_free_result($rsCode);
                    }
                }

                $fechaHoy = date('Y-m-d');
                $registrosSL = [];

                foreach ($nuevosVales as $nv) {
                    $cant = (float) $nv['cant'];

                    $numVale++;
                    while (true) {
                        $rsDup = odbc_exec($conn, "SELECT COUNT(*) AS \"Existe\" FROM \"@VALESINFO\" WHERE \"U_VALE\" = '{$numVale}' AND \"U_WHSCODE\" = '{$almEsc}'");
                        $rDup = $rsDup ? odbc_fetch_array($rsDup) : ['Existe' => 0];
                        if ($rsDup) {
                            odbc_free_result($rsDup);
                        }
                        if ((int) ($rDup['Existe'] ?? 0) > 0) {
                            $numVale++;
                        } else {
                            break;
                        }
                    }

                    $reg = [
                        'U_OBJTYPE' => '17',
                        'U_DOCNUM' => $docNum,
                        'U_ITEMCODE' => $itemCode,
                        'U_VALE' => (string) $numVale,
                        'U_CANT' => $cant,
                        'U_IMP' => 'N',
                        'U_CANCEL' => 'N',
                        'U_DOCENTRYUSO' => 0,
                        'U_WHSCODE' => $almacen,
                        'U_DOCDATE' => $fechaHoy,
                        'U_DOCENTRY' => $docEntry,
                    ];

                    if (!$isAutoInc) {
                        $nextCode++;
                        while (true) {
                            $rsCDup = odbc_exec($conn, "SELECT COUNT(*) AS \"Existe\" FROM \"@VALESINFO\" WHERE \"Code\" = '{$nextCode}'");
                            $rCDup = $rsCDup ? odbc_fetch_array($rsCDup) : ['Existe' => 0];
                            if ($rsCDup) {
                                odbc_free_result($rsCDup);
                            }
                            if ((int) ($rCDup['Existe'] ?? 0) > 0) {
                                $nextCode++;
                            } else {
                                break;
                            }
                        }
                        $reg['Code'] = (string) $nextCode;
                        $reg['Name'] = (string) $nextCode;
                    }

                    $registrosSL[] = $reg;
                }
            } finally {
                odbc_close($conn);
            }

            $session = $this->openServiceLayerSession($idEmpresa);
            $creados = [];
            try {
                foreach ($registrosSL as $reg) {
                    $this->callServiceLayerWithSession($session, 'POST', 'U_VALESINFO', $reg);
                    $creados[] = $reg['U_VALE'];
                }

                if ($numVale > $folioInicial) {
                    $valFolio = ($folioValeType === 'N') ? $numVale : (string) $numVale;
                    $whsKey = rawurlencode($almacen);
                    $this->callServiceLayerWithSession($session, 'PATCH', "Warehouses('{$whsKey}')", [
                        'U_folioVale' => $valFolio,
                    ]);
                }
            } finally {
                $this->closeServiceLayerSession($session);
            }

            $this->orderLogModel->record([
                'idOrder' => $idOrder,
                'uuidOrder' => $order['UUID'] ?? null,
                'sapDocEntry' => $docEntry,
                'sapDocNum' => (int) $docNum,
                'action' => 'VALES_CREATE',
                'description' => 'Se generaron ' . count($creados) . " vales para {$itemCode} (Almacén {$almacen}, Folios: " . implode(', ', $creados) . ')',
                'changes' => [
                    'itemCode' => $itemCode,
                    'almacen' => $almacen,
                    'folios' => $creados,
                    'cantTotal' => $cantNuevaTotal,
                    'nuevoConsec' => $numVale,
                ],
            ]);

            return $this->response->setJSON([
                        'error' => false,
                        'message' => '¡Vales guardados en @VALESINFO y consecutivo actualizado en OWHS!',
                        'folios' => $creados,
                        'nuevoFolio' => $numVale,
                        'token' => csrf_hash(),
            ]);
        } catch (Throwable $e) {
            return $this->response->setJSON([
                        'error' => true,
                        'message' => $e->getMessage(),
                        'token' => csrf_hash(),
            ]);
        }
    }

    public function cancelValesAjax() {
        try {
            $idOrder = (int) ($this->request->getPost('idOrder') ?? 0);
            $codes = json_decode((string) ($this->request->getPost('codes') ?? '[]'), true);

            if (empty($codes) || !is_array($codes)) {
                throw new Exception('Seleccione al menos un vale para cancelar.');
            }

            $order = $this->salesOrdersModel->find($idOrder);
            if (!$order || (int) ($order['sapSynced'] ?? 0) !== 1) {
                throw new Exception('Orden de Venta no sincronizada en SAP.');
            }

            $idEmpresa = (int) ($order['idEmpresa'] ?? 1);
            $validCodes = [];
            $warnings = [];

            $conn = $this->connectODBC($idEmpresa);
            try {
                foreach ($codes as $code) {
                    $cClean = str_replace("'", "''", trim((string) $code));
                    if ($cClean === '') {
                        continue;
                    }

                    $rs = odbc_exec($conn, "SELECT \"Code\", \"U_VALE\", IFNULL(\"U_CANCEL\", 'N') AS \"Canc\", IFNULL(\"U_DOCENTRYUSO\", 0) AS \"Uso\" FROM \"@VALESINFO\" WHERE \"Code\" = '{$cClean}' LIMIT 1");
                    $row = $rs ? odbc_fetch_array($rs) : null;
                    if ($rs) {
                        odbc_free_result($rs);
                    }

                    if (!$row) {
                        $warnings[] = "Vale Code {$code} no encontrado.";
                        continue;
                    }
                    if (strtoupper(trim((string) $row['Canc'])) === 'Y') {
                        $warnings[] = "El vale #{$row['U_VALE']} ya está cancelado.";
                        continue;
                    }
                    if ((int) ($row['Uso'] ?? 0) > 0) {
                        $warnings[] = "El vale #{$row['U_VALE']} ya fue usado en doc {$row['Uso']}.";
                        continue;
                    }

                    $validCodes[] = ['code' => trim((string) $row['Code']), 'vale' => trim((string) $row['U_VALE'])];
                }
            } finally {
                odbc_close($conn);
            }

            if (empty($validCodes)) {
                throw new Exception(!empty($warnings) ? implode(' ', $warnings) : 'No hay vales elegibles para cancelar.');
            }

            $session = $this->openServiceLayerSession($idEmpresa);
            try {
                foreach ($validCodes as $vc) {
                    $this->patchValeInfoSL($session, $vc['code'], [
                        'U_CANCEL' => 'Y',
                    ]);
                }
            } finally {
                $this->closeServiceLayerSession($session);
            }

            $foliosCanc = array_column($validCodes, 'vale');
            $this->orderLogModel->record([
                'idOrder' => $idOrder,
                'uuidOrder' => $order['UUID'] ?? null,
                'sapDocEntry' => (int) $order['sapDocEntry'],
                'sapDocNum' => (int) $order['sapDocNum'],
                'action' => 'VALES_CANCEL',
                'description' => 'Se cancelaron los vales: ' . implode(', ', $foliosCanc),
                'changes' => ['cancelados' => $foliosCanc, 'avisos' => $warnings],
            ]);

            $msg = 'Se cancelaron ' . count($foliosCanc) . ' vale(s) correctamente.';
            if (!empty($warnings)) {
                $msg .= ' Avisos: ' . implode(' ', $warnings);
            }

            return $this->response->setJSON([
                        'error' => false,
                        'message' => $msg,
                        'token' => csrf_hash(),
            ]);
        } catch (Throwable $e) {
            return $this->response->setJSON([
                        'error' => true,
                        'message' => $e->getMessage(),
                        'token' => csrf_hash(),
            ]);
        }
    }

    public function reprintValesAjax() {
        try {
            $idOrder = (int) ($this->request->getPost('idOrder') ?? 0);
            $codes = json_decode((string) ($this->request->getPost('codes') ?? '[]'), true);

            if (empty($codes) || !is_array($codes)) {
                throw new Exception('Seleccione al menos un vale para habilitar reimpresión.');
            }

            $order = $this->salesOrdersModel->find($idOrder);
            if (!$order || (int) ($order['sapSynced'] ?? 0) !== 1) {
                throw new Exception('Orden de Venta no sincronizada en SAP.');
            }

            $idEmpresa = (int) ($order['idEmpresa'] ?? 1);
            $validCodes = [];
            $warnings = [];

            $conn = $this->connectODBC($idEmpresa);
            try {
                foreach ($codes as $code) {
                    $cClean = str_replace("'", "''", trim((string) $code));
                    if ($cClean === '') {
                        continue;
                    }

                    $rs = odbc_exec($conn, "SELECT \"Code\", \"U_VALE\", IFNULL(\"U_IMP\", 'N') AS \"Imp\", IFNULL(\"U_CANCEL\", 'N') AS \"Canc\", IFNULL(\"U_DOCENTRYUSO\", 0) AS \"Uso\" FROM \"@VALESINFO\" WHERE \"Code\" = '{$cClean}' LIMIT 1");
                    $row = $rs ? odbc_fetch_array($rs) : null;
                    if ($rs) {
                        odbc_free_result($rs);
                    }

                    if (!$row) {
                        continue;
                    }
                    if (strtoupper(trim((string) $row['Canc'])) === 'Y') {
                        $warnings[] = "El vale #{$row['U_VALE']} está cancelado.";
                        continue;
                    }
                    if (strtoupper(trim((string) $row['Imp'])) !== 'Y') {
                        $warnings[] = "El vale #{$row['U_VALE']} no está marcado como impreso.";
                        continue;
                    }
                    if ((int) ($row['Uso'] ?? 0) > 0) {
                        $warnings[] = "El vale #{$row['U_VALE']} ya fue usado en doc {$row['Uso']}.";
                        continue;
                    }

                    $validCodes[] = ['code' => trim((string) $row['Code']), 'vale' => trim((string) $row['U_VALE'])];
                }
            } finally {
                odbc_close($conn);
            }

            if (empty($validCodes)) {
                throw new Exception(!empty($warnings) ? implode(' ', $warnings) : 'No hay vales elegibles para reimprimir.');
            }

            $session = $this->openServiceLayerSession($idEmpresa);
            try {
                foreach ($validCodes as $vc) {
                    $this->patchValeInfoSL($session, $vc['code'], [
                        'U_IMP' => 'N',
                    ]);
                }
            } finally {
                $this->closeServiceLayerSession($session);
            }

            $foliosReimp = array_column($validCodes, 'vale');
            $this->orderLogModel->record([
                'idOrder' => $idOrder,
                'uuidOrder' => $order['UUID'] ?? null,
                'sapDocEntry' => (int) $order['sapDocEntry'],
                'sapDocNum' => (int) $order['sapDocNum'],
                'action' => 'VALES_REPRINT',
                'description' => 'Se restableció U_IMP=N para reimpresión en vales: ' . implode(', ', $foliosReimp),
            ]);

            return $this->response->setJSON([
                        'error' => false,
                        'message' => 'Se habilitó la reimpresión para ' . count($foliosReimp) . ' vale(s).',
                        'token' => csrf_hash(),
            ]);
        } catch (Throwable $e) {
            return $this->response->setJSON([
                        'error' => true,
                        'message' => $e->getMessage(),
                        'token' => csrf_hash(),
            ]);
        }
    }

    public function printVales(int $idOrder) {
        $auth = service('authentication');
        if (!$auth->check()) {
            return redirect()->route('admin');
        }

        $order = $this->salesOrdersModel->find($idOrder);
        if (!$order || (int) ($order['sapSynced'] ?? 0) !== 1 || (int) ($order['sapDocEntry'] ?? 0) <= 0) {
            return $this->response
                            ->setStatusCode(404)
                            ->setHeader('Content-Type', 'text/plain; charset=UTF-8')
                            ->setBody('Orden de Venta no encontrada o no sincronizada en SAP.');
        }

        $idEmpresa = (int) ($order['idEmpresa'] ?? 1);
        $docEntry = (int) $order['sapDocEntry'];
        $docNum = (string) $order['sapDocNum'];
        $codesParam = trim((string) ($this->request->getGet('codes') ?? ''));
        $itemCode = trim((string) ($this->request->getGet('itemCode') ?? ''));
        $markPrinted = ((string) ($this->request->getGet('markPrinted') ?? '1')) !== '0';

        $codesFilter = [];
        if ($codesParam !== '') {
            foreach (explode(',', $codesParam) as $c) {
                $c = trim($c);
                if ($c !== '') {
                    $codesFilter[] = $c;
                }
            }
        }

        $templateCard = $this->cargarPlantillaVale('vale_card_template.html');
        if ($templateCard === '') {
            return $this->response
                            ->setStatusCode(500)
                            ->setHeader('Content-Type', 'text/plain; charset=UTF-8')
                            ->setBody('No se encontró la plantilla writable/templates/vales/vale_card_template.html o contiene código no permitido.');
        }

        $datosEmpresa = $this->empresa->find($idEmpresa) ?: $this->empresa->first();

        $vales = [];
        try {
            $conn = $this->connectODBC($idEmpresa);
            try {
                $whereExtra = '';
                if (!empty($codesFilter)) {
                    $inCodes = implode(',', array_map(fn($c) => "'" . str_replace("'", "''", $c) . "'", $codesFilter));
                    $whereExtra .= " AND t0.\"Code\" IN ({$inCodes}) ";
                } else {
                    $whereExtra .= " AND IFNULL(t0.\"U_IMP\", 'N') <> 'Y' ";
                }

                if ($itemCode !== '') {
                    $itemEsc = str_replace("'", "''", $itemCode);
                    $whereExtra .= " AND t0.\"U_ITEMCODE\" = '{$itemEsc}' ";
                }

                $sql = "
                    SELECT
                        t0.\"Code\",
                        IFNULL(t0.\"U_VALE\", '') AS \"NumVale\",
                        COALESCE(NULLIF(t1.\"U_WhsCode\", ''), IFNULL(t0.\"U_WHSCODE\", '')) AS \"Almacen\",
                        t1.\"DocNum\",
                        TO_VARCHAR(t1.\"DocDate\", 'DD/MM/YYYY') AS \"DocDate\",
                        IFNULL(t1.\"CardCode\", '') AS \"Cliente\",
                        IFNULL(t1.\"CardName\", '') AS \"CardName\",
                        IFNULL(t3.\"ItemCode\", '') AS \"ItemCode\",
                        IFNULL(t3.\"ItemName\", '') AS \"ItemName\",
                        IFNULL(t3.\"InvntryUom\", '') AS \"UomCode\",
                        TO_DECIMAL(IFNULL(t0.\"U_CANT\", 0), 19, 6) AS \"Cant\",
                        IFNULL(t2.\"FedTaxID\", '') AS \"Telefono\",
                        IFNULL(t0.\"U_IMP\", 'N') AS \"Impreso\",
                        '' AS \"Consignatario\",
                        '30 DIAS' AS \"Vence\",
                        'RECOGE EN PLANTA' AS \"Destino\",
                        'NOTA: EN CASO DE EXTRAVIO LA EMPRESA NO SE HACE RESPONSABLE PARA SU REPOSICION' AS \"Nota\"
                    FROM \"@VALESINFO\" t0
                    INNER JOIN \"ORDR\" t1
                        ON t1.\"DocEntry\" = t0.\"U_DOCENTRY\"
                       AND t1.\"ObjType\" = t0.\"U_OBJTYPE\"
                    LEFT JOIN \"OWHS\" t2
                        ON t2.\"WhsCode\" = COALESCE(NULLIF(t1.\"U_WhsCode\", ''), t0.\"U_WHSCODE\")
                    INNER JOIN \"OITM\" t3
                        ON t3.\"ItemCode\" = t0.\"U_ITEMCODE\"
                    WHERE t1.\"DocEntry\" = {$docEntry}
                      AND t1.\"ObjType\" = '17'
                      AND IFNULL(t0.\"U_CANCEL\", 'N') <> 'Y'
                      {$whereExtra}
                    ORDER BY t0.\"Code\" ASC
                ";

                $rs = odbc_exec($conn, $sql);
                if ($rs) {
                    while ($r = odbc_fetch_array($rs)) {
                        $vales[] = [
                            'Code' => trim($this->toUtf8($r['Code'] ?? '')),
                            'Almacen' => trim($this->toUtf8($r['Almacen'] ?? '')),
                            'NumVale' => trim($this->toUtf8($r['NumVale'] ?? '')),
                            'DocNum' => trim($this->toUtf8($r['DocNum'] ?? $docNum)),
                            'Cliente' => trim($this->toUtf8($r['Cliente'] ?? '')),
                            'CardName' => trim($this->toUtf8($r['CardName'] ?? '')),
                            'Consignatario' => trim($this->toUtf8($r['Consignatario'] ?? '')),
                            'ItemName' => trim($this->toUtf8($r['ItemName'] ?? '')),
                            'Cant' => (float) ($r['Cant'] ?? 0),
                            'UomCode' => trim($this->toUtf8($r['UomCode'] ?? '')),
                            'DocDate' => trim((string) ($r['DocDate'] ?? date('d/m/Y'))),
                            'Destino' => trim($this->toUtf8($r['Destino'] ?? 'RECOGE EN PLANTA')),
                            'Vence' => trim($this->toUtf8($r['Vence'] ?? '30 DIAS')),
                            'Nota' => trim($this->toUtf8($r['Nota'] ?? '')),
                            'Telefono' => trim($this->toUtf8($r['Telefono'] ?? '')),
                            'Impreso' => strtoupper(trim((string) ($r['Impreso'] ?? 'N'))),
                        ];
                    }
                    odbc_free_result($rs);
                }
            } finally {
                odbc_close($conn);
            }
        } catch (Throwable $e) {
            return $this->response
                            ->setStatusCode(500)
                            ->setHeader('Content-Type', 'text/plain; charset=UTF-8')
                            ->setBody('Error consultando vales en SAP: ' . $e->getMessage());
        }

        if (empty($vales)) {
            return $this->response
                            ->setStatusCode(404)
                            ->setHeader('Content-Type', 'text/plain; charset=UTF-8')
                            ->setBody('No hay vales pendientes por imprimir para esta Orden de Venta.');
        }

        $yaImpresos = array_values(array_filter($vales, fn($v) => $v['Impreso'] === 'Y'));
        if ($markPrinted && !empty($yaImpresos) && !has_permission('sapvouchers') && !in_groups('super-admin')) {
            $foliosImp = implode(', ', array_column($yaImpresos, 'NumVale'));
            return $this->response
                            ->setStatusCode(403)
                            ->setHeader('Content-Type', 'text/plain; charset=UTF-8')
                            ->setBody("Los vales ({$foliosImp}) ya fueron impresos anteriormente. Habilita reimpresión primero.");
        }

        $rutasLogo = [
            'writable/templates/vales/logoReportes.png',
            'writable/templates/quotes/logoReportes.png',
            'public/img/logoReportes.png',
            'public/images/logoReportes.png',
        ];
        if (!empty($datosEmpresa['logo'])) {
            array_unshift($rutasLogo, 'public/images/logo/' . $datosEmpresa['logo']);
        }
        $logoPath = $this->prepararImagenTCPDF($rutasLogo, 'pdf_vale_logo_' . $idEmpresa);
        $logoHtml = $logoPath ? '<img src="' . $logoPath . '" style="width:90px;">' : '';

        $cardsHtml = [];
        foreach ($vales as $v) {
            $reemplazos = [
                '{{LOGO_HEADER_HTML}}' => $logoHtml,
                '{{TELEFONO}}' => esc($v['Telefono']),
                '{{ALMACEN}}' => esc($v['Almacen']),
                '{{NUM_VALE}}' => esc($v['NumVale']),
                '{{DOCNUM}}' => esc($v['DocNum']),
                '{{CARDCODE}}' => esc($v['Cliente']),
                '{{CARDNAME}}' => esc($v['CardName']),
                '{{CONSIGNATARIO}}' => esc($v['Consignatario']),
                '{{ITEMNAME}}' => esc($v['ItemName']),
                '{{CANTIDAD}}' => number_format($v['Cant'], 2, '.', ''),
                '{{UOM}}' => esc($v['UomCode']),
                '{{FECHA}}' => esc($v['DocDate']),
                '{{DESTINO}}' => esc($v['Destino']),
                '{{VIGENCIA}}' => esc($v['Vence']),
                '{{NOTA}}' => esc($v['Nota']),
            ];

            $cardsHtml[] = strtr($templateCard, $reemplazos);
        }

        if ($markPrinted) {
            $pendientesMarcar = array_values(array_filter($vales, fn($v) => $v['Impreso'] !== 'Y'));
            if (!empty($pendientesMarcar)) {
                try {
                    $session = $this->openServiceLayerSession($idEmpresa);
                    $fechaIso = date('Y-m-d');
                    $fechaCompacta = date('Ymd');

                    try {
                        foreach ($pendientesMarcar as $vp) {
                            try {
                                $this->patchValeInfoSL($session, $vp['Code'], [
                                    'U_IMP' => 'Y',
                                    'U_DOCDATEIMP' => $fechaIso,
                                ]);
                            } catch (Throwable $eDate) {
                                $this->patchValeInfoSL($session, $vp['Code'], [
                                    'U_IMP' => 'Y',
                                    'U_DOCDATEIMP' => $fechaCompacta,
                                ]);
                            }
                        }
                    } finally {
                        $this->closeServiceLayerSession($session);
                    }

                    $this->orderLogModel->record([
                        'idOrder' => $idOrder,
                        'uuidOrder' => $order['UUID'] ?? null,
                        'sapDocEntry' => $docEntry,
                        'sapDocNum' => (int) $docNum,
                        'action' => 'VALES_PRINT',
                        'description' => 'Se imprimieron ' . count($pendientesMarcar) . ' vale(s): ' . implode(', ', array_column($pendientesMarcar, 'NumVale')),
                    ]);
                } catch (Throwable $e) {
                    log_message('error', 'Error marcando U_IMP=Y en vales: ' . $e->getMessage());
                    return $this->response
                                    ->setStatusCode(500)
                                    ->setHeader('Content-Type', 'text/plain; charset=UTF-8')
                                    ->setBody('No se pudieron marcar los vales como impresos en SAP: ' . $e->getMessage());
                }
            }
        }

        $pdf = new \TCPDF('P', 'mm', 'LETTER', true, 'UTF-8', false);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(6, 7, 6);
        $pdf->SetAutoPageBreak(false, 7);

        $paginas = array_chunk($cardsHtml, 6);
        foreach ($paginas as $cardsPagina) {
            $pdf->AddPage();
            $pares = array_chunk($cardsPagina, 2);

            foreach ($pares as $par) {
                $izq = $par[0];
                $der = $par[1] ?? null;

                $celdaDer = ($der !== null) ? '<td style="width:49%; border:1px solid #000000; padding:5px; vertical-align:top;">' . $der . '</td>' : '<td style="width:49%; border:none; padding:5px;">&nbsp;</td>';

                $filaHtml = '
                    <table cellpadding="0" cellspacing="0" border="0" style="width:100%;">
                        <tr>
                            <td style="width:49%; border:1px solid #000000; padding:5px; vertical-align:top;">' . $izq . '</td>
                            <td style="width:2%; border:none;">&nbsp;</td>
                            ' . $celdaDer . '
                        </tr>
                    </table>
                    <div style="height:5mm; font-size:2pt;">&nbsp;</div>
                ';

                $pdf->writeHTML($filaHtml, true, false, false, false, '');
            }
        }

        if (ob_get_length()) {
            ob_end_clean();
        }

        $fileName = "VALES_OV_{$docNum}.pdf";
        $pdfBinary = $pdf->Output($fileName, 'S');
        $disposition = $this->request->getGet('download') ? 'attachment' : 'inline';

        return $this->response
                        ->setStatusCode(200)
                        ->setHeader('Content-Type', 'application/pdf')
                        ->setHeader('Content-Disposition', $disposition . '; filename="' . $fileName . '"')
                        ->setHeader('Content-Length', (string) strlen($pdfBinary))
                        ->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
                        ->setHeader('Pragma', 'no-cache')
                        ->setHeader('Expires', '0')
                        ->setBody($pdfBinary);
    }

    private function cargarPlantillaVale(string $fileName): string {
        $clean = basename($fileName);
        if (!preg_match('/^[a-zA-Z0-9_\-\.]+\.html$/', $clean)) {
            return '';
        }

        $path = WRITEPATH . 'templates/vales/' . $clean;
        if (!is_file($path)) {
            return '';
        }

        $content = (string) file_get_contents($path);
        if (preg_match('/<\?(php|=)?|<script\b/i', $content)) {
            return '';
        }

        return $content;
    }

    private function prepararImagenTCPDF(array $rutasRelativas, string $cachePrefix): string {
        $archivoOrigen = '';
        foreach ($rutasRelativas as $rel) {
            $candidatoRoot = ROOTPATH . ltrim($rel, '/\\');
            $candidatoFc = FCPATH . ltrim(preg_replace('#^public/#', '', $rel), '/\\');

            if (is_file($candidatoRoot)) {
                $archivoOrigen = $candidatoRoot;
                break;
            }
            if (is_file($candidatoFc)) {
                $archivoOrigen = $candidatoFc;
                break;
            }
        }

        if ($archivoOrigen === '') {
            return '';
        }

        $publicCacheDir = rtrim(FCPATH, '/\\') . '/images/logo/';
        if (!is_dir($publicCacheDir)) {
            @mkdir($publicCacheDir, 0775, true);
        }

        $destinoJpg = $publicCacheDir . $cachePrefix . '.jpg';

        if (!is_file($destinoJpg) || filemtime($archivoOrigen) > filemtime($destinoJpg)) {
            if (function_exists('imagecreatefromstring')) {
                $raw = @file_get_contents($archivoOrigen);
                $srcImg = $raw ? @imagecreatefromstring($raw) : false;
                if ($srcImg !== false) {
                    $w = imagesx($srcImg);
                    $h = imagesy($srcImg);
                    $canvas = imagecreatetruecolor($w, $h);
                    $white = imagecolorallocate($canvas, 255, 255, 255);
                    imagefilledrectangle($canvas, 0, 0, $w, $h, $white);
                    imagecopy($canvas, $srcImg, 0, 0, 0, 0, $w, $h);
                    @imagejpeg($canvas, $destinoJpg, 95);
                    imagedestroy($srcImg);
                    imagedestroy($canvas);
                }
            }

            if (!is_file($destinoJpg)) {
                $ext = pathinfo($archivoOrigen, PATHINFO_EXTENSION) ?: 'png';
                $destinoCopia = $publicCacheDir . $cachePrefix . '.' . $ext;
                @copy($archivoOrigen, $destinoCopia);
                return is_file($destinoCopia) ? $destinoCopia : $archivoOrigen;
            }
        }

        return $destinoJpg;
    }

    private function patchValeInfoSL(array $session, string $code, array $payload): void {
        $codeTrim = trim($code);
        $isIntKey = (bool) preg_match('/^\d+$/', $codeTrim);

        $primaryEndpoint = $isIntKey ? "U_VALESINFO({$codeTrim})" : "U_VALESINFO('" . rawurlencode($codeTrim) . "')";
        $fallbackEndpoint = $isIntKey ? "U_VALESINFO('" . rawurlencode($codeTrim) . "')" : null;

        try {
            $this->callServiceLayerWithSession($session, 'PATCH', $primaryEndpoint, $payload);
        } catch (Throwable $e) {
            if ($fallbackEndpoint !== null && stripos($e->getMessage(), 'query syntax') !== false) {
                $this->callServiceLayerWithSession($session, 'PATCH', $fallbackEndpoint, $payload);
                return;
            }
            throw $e;
        }
    }

    // =========================================================================
    // 11. CONEXIONES ODBC Y SERVICE LAYER (SESIÓN REUTILIZABLE + PATCH/204)
    // =========================================================================

    private function connectODBC(int $idEmpresa = 0) {
        $tableSL = $this->serviceLayerModel->table ?? 'sapservicelayer';
        $builder = $this->serviceLayerModel->builder();
        if ($idEmpresa > 0) {
            $this->applyCompanyFilter($builder, $tableSL, $idEmpresa);
        }
        $dataConect = $builder->where('deleted_at', null)->get()->getRowArray() ?: $this->serviceLayerModel->where('deleted_at', null)->first();

        if (!$dataConect) {
            throw new Exception('No se encontró configuración de conexión SAP.');
        }

        $conn = odbc_connect(
                $dataConect['nameODBC'],
                $dataConect['userODBC'],
                $dataConect['passwordODBC']
        );

        if (!$conn) {
            throw new Exception('Error conexión ODBC: ' . odbc_errormsg());
        }

        if (!odbc_exec($conn, 'SET SCHEMA "' . $dataConect['companyDB'] . '"')) {
            throw new Exception('Error SET SCHEMA: ' . odbc_errormsg($conn));
        }

        return $conn;
    }

    private function openServiceLayerSession(int $idEmpresa): array {
        $tableSL = $this->serviceLayerModel->table ?? 'sapservicelayer';
        $builder = $this->serviceLayerModel->builder();
        if ($idEmpresa > 0) {
            $this->applyCompanyFilter($builder, $tableSL, $idEmpresa);
        }
        $dataConect = $builder->where('deleted_at', null)->get()->getRowArray() ?: $this->serviceLayerModel->where('deleted_at', null)->first();

        if (!$dataConect) {
            throw new Exception('No se encontró configuración de Service Layer.');
        }

        $baseUrl = trim((string) ($dataConect['urlServiceLayer'] ?? $dataConect['url'] ?? ''), " \t\n\r\0\x0B/");
        $port = trim((string) ($dataConect['port'] ?? $dataConect['portServiceLayer'] ?? ''));
        $companyDB = trim((string) ($dataConect['companyDB'] ?? $dataConect['CompanyDB'] ?? ''));
        $userSAP = trim((string) ($dataConect['username'] ?? $dataConect['userSAP'] ?? $dataConect['user'] ?? ''));
        $passwordSAP = (string) ($dataConect['password'] ?? $dataConect['passwordSAP'] ?? '');

        if ($companyDB === '' || $userSAP === '' || $passwordSAP === '') {
            throw new Exception('Credenciales de Service Layer incompletas (companyDB, username o password).');
        }

        if ($port !== '' && strpos($baseUrl, ':' . $port) === false) {
            if (preg_match('#^(https?://[^/]+)(/.*)?$#i', $baseUrl, $m)) {
                $baseUrl = $m[1] . ':' . $port . ($m[2] ?? '');
            }
        }
        if (strpos($baseUrl, '/b1s/v') === false) {
            $baseUrl .= '/b1s/v1';
        }

        $loginPayload = json_encode([
            'CompanyDB' => $companyDB,
            'UserName' => $userSAP,
            'Password' => $passwordSAP,
                ], JSON_UNESCAPED_UNICODE);

        $chLogin = curl_init("{$baseUrl}/Login");
        curl_setopt_array($chLogin, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $loginPayload,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Content-Length: ' . strlen($loginPayload),
            ],
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
            CURLOPT_HEADER => true,
            CURLOPT_TIMEOUT => 30,
        ]);

        $loginResult = curl_exec($chLogin);
        $curlErrLogin = curl_error($chLogin);
        $httpCodeLogin = curl_getinfo($chLogin, CURLINFO_HTTP_CODE);
        $headerSize = curl_getinfo($chLogin, CURLINFO_HEADER_SIZE);
        $headersLogin = substr((string) $loginResult, 0, $headerSize);
        $bodyLogin = substr((string) $loginResult, $headerSize);
        curl_close($chLogin);

        if ($loginResult === false) {
            throw new Exception("No se pudo conectar al Service Layer ({$baseUrl}): {$curlErrLogin}");
        }

        if ($httpCodeLogin < 200 || $httpCodeLogin >= 300) {
            $err = json_decode($bodyLogin, true)['error']['message']['value'] ?? $bodyLogin;
            throw new Exception("Error Login Service Layer ({$userSAP} / {$companyDB}): {$err}");
        }

        preg_match_all('/^Set-Cookie:\s*([^;]*)/mi', $headersLogin, $matches);
        $cookies = implode('; ', $matches[1] ?? []);

        return [
            'baseUrl' => $baseUrl,
            'cookies' => $cookies,
        ];
    }

    private function callServiceLayerWithSession(array $session, string $method, string $endpoint, array $payload = []): array {
        $verb = strtoupper($method);
        $headers = ["Cookie: {$session['cookies']}"];
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $verb,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
            CURLOPT_TIMEOUT => 60,
        ];

        if ($verb !== 'GET' && $verb !== 'DELETE') {
            $jsonBody = json_encode($payload, JSON_UNESCAPED_UNICODE);
            $headers[] = 'Content-Type: application/json';
            $headers[] = 'Content-Length: ' . strlen($jsonBody);
            $opts[CURLOPT_POSTFIELDS] = $jsonBody;
        }
        $opts[CURLOPT_HTTPHEADER] = $headers;

        $ch = curl_init($session['baseUrl'] . '/' . ltrim($endpoint, '/'));
        curl_setopt_array($ch, $opts);
        $result = curl_exec($ch);
        $curlErr = curl_error($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($result === false) {
            throw new Exception("Error de red en Service Layer ({$endpoint}): {$curlErr}");
        }

        if ($httpCode === 204) {
            return [];
        }

        $decoded = json_decode((string) $result, true);
        if ($httpCode < 200 || $httpCode >= 300) {
            $msg = $decoded['error']['message']['value'] ?? $result;
            throw new Exception("SAP rechazó {$endpoint} ({$httpCode}): {$msg}");
        }

        return is_array($decoded) ? $decoded : [];
    }

    private function closeServiceLayerSession(array $session): void {
        if (empty($session['baseUrl']) || empty($session['cookies'])) {
            return;
        }
        $chLogout = curl_init("{$session['baseUrl']}/Logout");
        curl_setopt_array($chLogout, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ["Cookie: {$session['cookies']}"],
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
            CURLOPT_TIMEOUT => 5,
        ]);
        @curl_exec($chLogout);
        curl_close($chLogout);
    }

    private function requestServiceLayer(int $idEmpresa, string $method, string $endpoint, array $payload = []): array {
        $session = $this->openServiceLayerSession($idEmpresa);
        try {
            return $this->callServiceLayerWithSession($session, $method, $endpoint, $payload);
        } finally {
            $this->closeServiceLayerSession($session);
        }
    }

    private function toUtf8($value): string {
        if (is_null($value)) {
            return '';
        }
        if (mb_check_encoding((string) $value, 'UTF-8')) {
            return (string) $value;
        }
        return mb_convert_encoding((string) $value, 'UTF-8', 'ISO-8859-1');
    }
}
