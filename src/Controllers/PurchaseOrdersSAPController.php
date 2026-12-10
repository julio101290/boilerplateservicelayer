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
use julio101290\boilerplateservicelayer\Models\PurchaseOrdersSAPModel;
use julio101290\boilerplateservicelayer\Models\PurchaseOrdersSAPLogModel;

class PurchaseOrdersSAPController extends BaseController {

    use ResponseTrait;

    protected $log;
    protected $empresa;
    protected $sucursales;
    protected $serviceLayerModel;
    protected $users;
    protected $userSapLink;
    protected $employeeSapLink;
    protected $linkSapBranchOffice;
    protected $purchaseOrdersModel;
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
        $this->purchaseOrdersModel = new PurchaseOrdersSAPModel();
        $this->orderLogModel = new PurchaseOrdersSAPLogModel();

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

    private function canViewAll(): bool {
        return has_permission('purchaseOrdersSAP-view-all') || has_permission('purchaseOrdersSAP-authorize') || has_permission('poauth-permission') || in_groups('super-admin');
    }

    private function canCreateOrder(): bool {
        return has_permission('purchaseOrdersSAP-create') || in_groups('super-admin');
    }

    private function canSendToSAP(): bool {
        return has_permission('purchaseOrdersSAP-send-sap') || in_groups('super-admin');
    }

    private function canSendEmail(): bool {
        return has_permission('purchaseOrdersSAP-send-email') || has_permission('purchaseOrdersSAP-permission') || in_groups('super-admin');
    }

    private function canAuthorizeOrder(): bool {
        return has_permission('purchaseOrdersSAP-authorize') || has_permission('poauth-permission') || in_groups('super-admin');
    }

    // =========================================================================
    // 1. VISTA PRINCIPAL + LISTADO BORRADORES WEB (MARIADB)
    // =========================================================================

    public function index() {
        $auth = service('authentication');
        if (!$auth->check()) {
            return redirect()->route('admin');
        }

        $idUser = (int) user()->id;
        $titulos['empresas'] = $this->empresa->mdlEmpresasPorUsuario($idUser);
        $empresasID = count($titulos['empresas']) === 0 ? [0] : array_map('intval', array_column($titulos['empresas'], 'id'));
        $allowedBranches = $this->getAllowedBranchIdsForUser($idUser, $empresasID);
        $canViewAll = $this->canViewAll();

        // DataTable de Borradores / Órdenes Web (MariaDB)
        if ($this->request->isAJAX()) {
            $request = service('request');

            $draw = (int) $request->getGet('draw');
            $start = (int) $request->getGet('start');
            $length = (int) $request->getGet('length');
            $searchValue = trim((string) ($request->getGet('search')['value'] ?? ''));
            $fechaIni = trim((string) ($request->getGet('fechaInicial') ?? ''));
            $fechaFin = trim((string) ($request->getGet('fechaFinal') ?? ''));
            $statusFilter = trim((string) ($request->getGet('status') ?? ''));
            $idEmpresaFilter = (int) ($request->getGet('idEmpresa') ?? 0);

            $orderColumnIndex = (int) ($request->getGet('order')[0]['column'] ?? 0);
            $orderDir = strtolower((string) ($request->getGet('order')[0]['dir'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';

            $columns = [
                'id',
                'codigo',
                'sapDocNum',
                'baseDocNum',
                'cardName',
                'nombreComprador',
                'whsCode',
                'neto',
                'total',
                'fecha',
                'fechaEntrega',
                'authorizedStatus',
                'status',
                'sapSynced',
            ];

            $orderField = $columns[$orderColumnIndex] ?? 'id';

            $builder = $this->purchaseOrdersModel->builder();
            $this->applyCompanyFilter($builder, 'purchase_orders_sap', $idEmpresaFilter > 0 && in_array($idEmpresaFilter, $empresasID, true) ? [$idEmpresaFilter] : $empresasID);
            $builder->whereIn('idSucursal', $allowedBranches);
            $builder->where('deleted_at', null);

            if (!$canViewAll) {
                $builder->where('idComprador', $idUser);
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
                        ->orLike('nombreComprador', $searchValue)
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

            $data = $this->enrichLocalOrdersWithSAPFlow($data);

            return $this->response->setJSON([
                        'draw' => $draw,
                        'recordsTotal' => $recordsTotal,
                        'recordsFiltered' => $recordsFiltered,
                        'data' => $data,
            ]);
        }

        $idEmpresaDefault = (int) ($titulos['empresas'][0]['id'] ?? 1);
        $titulos['idEmpresaDefault'] = $idEmpresaDefault;
        $titulos['sucursalesSAP'] = $this->getUserBranchesWithSAP($idUser, $idEmpresaDefault);
        $titulos['title'] = 'Órdenes de Compra Pedidos SAP';
        $titulos['subtitle'] = 'Consulta OPOR, PDF con firma de autorizador, Envío por Correo y Captura Web';
        $titulos['canCreate'] = $this->canCreateOrder();
        $titulos['canSendToSAP'] = $this->canSendToSAP();
        $titulos['canSendEmail'] = $this->canSendEmail();
        $titulos['canAuthorize'] = $this->canAuthorizeOrder();

        return view('julio101290\boilerplateservicelayer\Views\purchaseOrdersSAP', $titulos);
    }

    /**
     * DataTable server-side EN VIVO directamente contra SAP HANA (OPOR).
     * Permite ver, imprimir PDF (con firma si U_Authorized='Y'), enviar por correo,
     * autorizar y consultar mapa de relaciones de cualquier OC existente en SAP.
     */

    /**
     * DataTable server-side EN VIVO directamente contra SAP HANA (OPOR).
     * Soporta consultas históricas (fechas opcionales), filtro por Origen (Web vs SAP Nativo),
     * impresión PDF con firma/marca de agua, envío por correo, autorización y mapa de relaciones.
     */
    public function getSapOrdersAjax() {
        try {
            $idUser = (int) user()->id;
            $empresas = $this->empresa->mdlEmpresasPorUsuario($idUser);
            $empresasID = count($empresas) === 0 ? [0] : array_map('intval', array_column($empresas, 'id'));

            $idEmpresa = (int) ($this->request->getPost('idEmpresa') ?? ($empresasID[0] ?? 1));
            if (!in_array($idEmpresa, $empresasID, true)) {
                throw new Exception('Sin acceso a la empresa seleccionada.');
            }

            $draw = (int) ($this->request->getPost('draw') ?? 1);
            $start = max(0, (int) ($this->request->getPost('start') ?? 0));
            $length = (int) ($this->request->getPost('length') ?? 25);
            if ($length <= 0 || $length > 200) {
                $length = 25;
            }

            $searchValue = trim((string) ($this->request->getPost('search')['value'] ?? ''));
            $fechaIni = trim((string) ($this->request->getPost('fechaInicial') ?? ''));
            $fechaFin = trim((string) ($this->request->getPost('fechaFinal') ?? ''));
            $bplFilter = (int) ($this->request->getPost('bplIdSAP') ?? 0);
            $statusFilter = strtoupper(trim((string) ($this->request->getPost('status') ?? 'ALL')));
            $authFilter = strtoupper(trim((string) ($this->request->getPost('authStatus') ?? 'ALL')));
            $originFilter = strtoupper(trim((string) ($this->request->getPost('origin') ?? 'ALL')));

            $allowedBranches = $this->getUserBranchesWithSAP($idUser, $idEmpresa);
            $allowedBplIds = array_values(array_unique(array_filter(array_map(fn($b) => (int) ($b['bplIdSAP'] ?? 0), $allowedBranches))));

            // Mapa de Órdenes de Compra sincronizadas desde Web en MariaDB para esta empresa
            $db = \Config\Database::connect();
            $webOrdersByEntry = [];
            if ($db->tableExists('purchase_orders_sap')) {
                $webRows = $db->table('purchase_orders_sap')
                        ->select('id, codigo, UUID, sapDocEntry')
                        ->where('idEmpresa', $idEmpresa)
                        ->where('sapSynced', 1)
                        ->where('sapDocEntry >', 0)
                        ->where('deleted_at', null)
                        ->get()
                        ->getResultArray();

                foreach ($webRows as $wr) {
                    $de = (int) ($wr['sapDocEntry'] ?? 0);
                    if ($de > 0) {
                        $webOrdersByEntry[$de] = [
                            'id' => (int) ($wr['id'] ?? 0),
                            'codigo' => (int) ($wr['codigo'] ?? 0),
                            'uuid' => (string) ($wr['UUID'] ?? ''),
                        ];
                    }
                }
            }
            $webDocEntries = array_keys($webOrdersByEntry);

            $where = ' WHERE 1 = 1 ';

            if (!empty($allowedBplIds)) {
                if ($bplFilter > 0 && in_array($bplFilter, $allowedBplIds, true)) {
                    $where .= " AND O.\"BPLId\" = {$bplFilter} ";
                } else {
                    $where .= ' AND O."BPLId" IN (' . implode(',', $allowedBplIds) . ') ';
                }
            } elseif ($bplFilter > 0) {
                $where .= " AND O.\"BPLId\" = {$bplFilter} ";
            }

            if ($fechaIni !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaIni)) {
                $where .= " AND O.\"DocDate\" >= '{$fechaIni}' ";
            }
            if ($fechaFin !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaFin)) {
                $where .= " AND O.\"DocDate\" <= '{$fechaFin}' ";
            }

            if ($statusFilter === 'O') {
                $where .= " AND O.\"DocStatus\" = 'O' AND IFNULL(O.\"CANCELED\", 'N') = 'N' ";
            } elseif ($statusFilter === 'C') {
                $where .= " AND O.\"DocStatus\" = 'C' AND IFNULL(O.\"CANCELED\", 'N') = 'N' ";
            } elseif ($statusFilter === 'CAN') {
                $where .= " AND IFNULL(O.\"CANCELED\", 'N') IN ('Y', 'C') ";
            }

            if ($authFilter === 'Y') {
                $where .= " AND IFNULL(O.\"U_Authorized\", 'U') = 'Y' ";
            } elseif ($authFilter === 'N') {
                $where .= " AND IFNULL(O.\"U_Authorized\", 'U') = 'N' ";
            } elseif ($authFilter === 'U') {
                $where .= " AND IFNULL(O.\"U_Authorized\", 'U') NOT IN ('Y', 'N') ";
            }

            // Filtro por Origen: WEB (creadas desde sistema web) vs SAP (creadas directo en SAP)
            if ($originFilter === 'WEB') {
                if (empty($webDocEntries)) {
                    $where .= ' AND 1 = 0 ';
                } else {
                    $where .= ' AND (' . $this->buildDocEntryInClause('O."DocEntry"', $webDocEntries, false) . ') ';
                }
            } elseif ($originFilter === 'SAP') {
                if (!empty($webDocEntries)) {
                    $where .= ' AND (' . $this->buildDocEntryInClause('O."DocEntry"', $webDocEntries, true) . ') ';
                }
            }

            // Si no puede ver todas, limitar a las que el usuario creó o posee en OHEM
            if (!$this->canViewAll()) {
                $empInfo = $this->resolveLinkedEmployeeInfo($idEmpresa, $idUser);
                $userSap = $this->resolveLinkedSapUserId($idEmpresa, $idUser);
                $ownerConds = [];
                if (!empty($empInfo['ownerCode'])) {
                    $ownerConds[] = 'O."OwnerCode" = ' . (int) $empInfo['ownerCode'];
                }
                if ($userSap > 0) {
                    $ownerConds[] = 'O."UserSign" = ' . $userSap;
                    $ownerConds[] = 'O."U_Autorizador" = ' . $userSap;
                }
                $uNameEsc = str_replace("'", "''", (string) user()->username);
                $ownerConds[] = "UPPER(IFNULL(O.\"U_userName\", '')) = UPPER('{$uNameEsc}')";
                $where .= ' AND (' . implode(' OR ', $ownerConds) . ') ';
            }

            $whereSearch = $where;
            if ($searchValue !== '') {
                $esc = str_replace("'", "''", $searchValue);
                $whereSearch .= " AND (
                    CAST(O.\"DocNum\" AS NVARCHAR(30)) LIKE '%{$esc}%'
                    OR CAST(O.\"DocEntry\" AS NVARCHAR(30)) LIKE '%{$esc}%'
                    OR UPPER(IFNULL(N.\"SeriesName\", '')) LIKE UPPER('%{$esc}%')
                    OR UPPER(IFNULL(O.\"CardCode\", '')) LIKE UPPER('%{$esc}%')
                    OR UPPER(IFNULL(O.\"CardName\", '')) LIKE UPPER('%{$esc}%')
                    OR UPPER(IFNULL(O.\"NumAtCard\", '')) LIKE UPPER('%{$esc}%')
                    OR UPPER(IFNULL(O.\"Comments\", '')) LIKE UPPER('%{$esc}%')
                    OR UPPER(IFNULL(B.\"BPLName\", '')) LIKE UPPER('%{$esc}%')
                    OR UPPER(IFNULL(T9.\"lastName\", '')) LIKE UPPER('%{$esc}%')
                    OR UPPER(IFNULL(T8.\"lastName\", '')) LIKE UPPER('%{$esc}%')
                ) ";
            }

            $orderColIdx = (int) ($this->request->getPost('order')[0]['column'] ?? 0);
            $orderDir = strtolower((string) ($this->request->getPost('order')[0]['dir'] ?? 'desc')) === 'asc' ? 'ASC' : 'DESC';
            $orderCols = [
                0 => 'O."DocEntry"',
                1 => 'O."DocNum"',
                2 => 'O."DocEntry"',
                3 => 'B."BPLName"',
                4 => 'O."CardName"',
                5 => 'O."DocDate"',
                6 => 'O."DocDueDate"',
                7 => 'T9."lastName"',
                8 => 'O."DocTotal"',
                9 => 'O."U_Authorized"',
                10 => 'O."DocStatus"',
            ];
            $orderExpr = $orderCols[$orderColIdx] ?? 'O."DocEntry"';

            $conn = $this->connectODBC($idEmpresa);
            try {
                $baseFrom = "
                    FROM \"OPOR\" O
                    LEFT JOIN \"NNM1\" N ON N.\"Series\" = O.\"Series\"
                    LEFT JOIN \"OBPL\" B ON B.\"BPLId\" = O.\"BPLId\"
                    LEFT JOIN \"OUSR\" T81 ON O.\"U_Autorizador\" = T81.\"USERID\"
                    LEFT JOIN \"OHEM\" T8 ON T81.\"USERID\" = T8.\"userId\"
                    LEFT JOIN \"OHEM\" T9 ON O.\"OwnerCode\" = T9.\"empID\"
                ";

                $rsTot = odbc_exec($conn, "SELECT COUNT(*) AS \"Total\" {$baseFrom} {$where}");
                $recordsTotal = ($rsTot && ($rt = odbc_fetch_array($rsTot))) ? (int) ($rt['Total'] ?? 0) : 0;
                if ($rsTot) {
                    odbc_free_result($rsTot);
                }

                $recordsFiltered = $recordsTotal;
                if ($whereSearch !== $where) {
                    $rsFilt = odbc_exec($conn, "SELECT COUNT(*) AS \"Total\" {$baseFrom} {$whereSearch}");
                    $recordsFiltered = ($rsFilt && ($rf = odbc_fetch_array($rsFilt))) ? (int) ($rf['Total'] ?? 0) : 0;
                    if ($rsFilt) {
                        odbc_free_result($rsFilt);
                    }
                }

                $sqlPaged = "
                    SELECT * FROM (
                        SELECT
                            O.\"DocEntry\",
                            O.\"DocNum\",
                            IFNULL(N.\"SeriesName\", '') AS \"SeriesName\",
                            O.\"BPLId\",
                            IFNULL(B.\"BPLName\", '') AS \"BPLName\",
                            IFNULL(O.\"CardCode\", '') AS \"CardCode\",
                            IFNULL(O.\"CardName\", '') AS \"CardName\",
                            IFNULL(O.\"NumAtCard\", '') AS \"NumAtCard\",
                            TO_VARCHAR(O.\"DocDate\", 'YYYY-MM-DD') AS \"DocDate\",
                            TO_VARCHAR(O.\"DocDueDate\", 'YYYY-MM-DD') AS \"DocDueDate\",
                            IFNULL(O.\"DocCur\", 'MXP') AS \"DocCur\",
                            IFNULL(O.\"DocRate\", 1) AS \"DocRate\",
                            CASE WHEN IFNULL(O.\"DocCur\", 'MXP') = 'MXP' THEN IFNULL(O.\"DocTotal\", 0) ELSE IFNULL(O.\"DocTotalFC\", 0) END AS \"DocTotalDisplay\",
                            IFNULL(O.\"DocTotal\", 0) AS \"DocTotalMXP\",
                            IFNULL(O.\"DocStatus\", 'O') AS \"DocStatus\",
                            IFNULL(O.\"CANCELED\", 'N') AS \"CANCELED\",
                            IFNULL(O.\"U_Authorized\", 'U') AS \"U_Authorized\",
                            IFNULL(O.\"U_AuthrzdCmmnt\", '') AS \"U_AuthrzdCmmnt\",
                            IFNULL(O.\"U_MailSend\", 'N') AS \"U_MailSend\",
                            COALESCE(
                                NULLIF(TRIM(IFNULL(T9.\"lastName\", '')), ''),
                                NULLIF(TRIM(IFNULL(T9.\"firstName\", '') || ' ' || IFNULL(T9.\"lastName\", '')), ''),
                                ''
                            ) AS \"Comprador\",
                            COALESCE(
                                NULLIF(TRIM(IFNULL(T8.\"lastName\", '')), ''),
                                NULLIF(TRIM(IFNULL(O.\"U_NombreEmpleado\", '')), ''),
                                ''
                            ) AS \"AutorizadorOC\",
                            IFNULL(O.\"Comments\", '') AS \"Comments\",
                            ROW_NUMBER() OVER (ORDER BY {$orderExpr} {$orderDir}, O.\"DocEntry\" DESC) AS rn
                        {$baseFrom}
                        {$whereSearch}
                    ) AS q
                    WHERE rn > {$start} AND rn <= " . ($start + $length) . "
                    ORDER BY rn
                ";

                $rows = [];
                $docEntries = [];
                $rsData = odbc_exec($conn, $sqlPaged);
                if ($rsData) {
                    while ($r = odbc_fetch_array($rsData)) {
                        $de = (int) ($r['DocEntry'] ?? 0);
                        $docEntries[] = $de;
                        $cancRaw = strtoupper(trim((string) ($r['CANCELED'] ?? 'N')));
                        $webMeta = $webOrdersByEntry[$de] ?? null;

                        $rows[] = [
                            'idEmpresa' => $idEmpresa,
                            'DocEntry' => $de,
                            'DocNum' => (int) ($r['DocNum'] ?? 0),
                            'SeriesName' => trim($this->toUtf8($r['SeriesName'] ?? '')),
                            'origin' => $webMeta !== null ? 'WEB' : 'SAP',
                            'webOrderId' => $webMeta['id'] ?? 0,
                            'webCodigo' => $webMeta['codigo'] ?? 0,
                            'webUuid' => $webMeta['uuid'] ?? '',
                            'BPLId' => (int) ($r['BPLId'] ?? 0),
                            'BPLName' => trim($this->toUtf8($r['BPLName'] ?? '')),
                            'CardCode' => trim($this->toUtf8($r['CardCode'] ?? '')),
                            'CardName' => trim($this->toUtf8($r['CardName'] ?? '')),
                            'NumAtCard' => trim($this->toUtf8($r['NumAtCard'] ?? '')),
                            'DocDate' => trim((string) ($r['DocDate'] ?? '')),
                            'DocDueDate' => trim((string) ($r['DocDueDate'] ?? '')),
                            'DocCur' => trim($this->toUtf8($r['DocCur'] ?? 'MXP')),
                            'DocRate' => round((float) ($r['DocRate'] ?? 1), 4),
                            'DocTotal' => round((float) ($r['DocTotalDisplay'] ?? 0), 2),
                            'DocTotalMXP' => round((float) ($r['DocTotalMXP'] ?? 0), 2),
                            'DocStatus' => strtoupper(trim((string) ($r['DocStatus'] ?? 'O'))),
                            'CANCELED' => in_array($cancRaw, ['Y', 'C'], true) ? 'Y' : 'N',
                            'U_Authorized' => strtoupper(trim((string) ($r['U_Authorized'] ?? 'U'))) ?: 'U',
                            'U_AuthrzdCmmnt' => trim($this->toUtf8($r['U_AuthrzdCmmnt'] ?? '')),
                            'U_MailSend' => strtoupper(trim((string) ($r['U_MailSend'] ?? 'N'))),
                            'Comprador' => trim($this->toUtf8($r['Comprador'] ?? '')),
                            'AutorizadorOC' => trim($this->toUtf8($r['AutorizadorOC'] ?? '')),
                            'Comments' => trim($this->toUtf8($r['Comments'] ?? '')),
                            'grpoNums' => '',
                            'invoiceNums' => '',
                            'mailCount' => 0,
                            'lastMailAt' => '',
                        ];
                    }
                    odbc_free_result($rsData);
                }

                // Enriquecer con Entradas de Mercancía (OPDN) y Facturas Proveedor (OPCH)
                if (!empty($docEntries)) {
                    $inList = implode(',', array_map('intval', $docEntries));
                    $flowMap = [];
                    $sqlFlow = "
                        SELECT
                            O.\"DocEntry\" AS \"OrderEntry\",
                            STRING_AGG(DISTINCT CAST(G.\"DocNum\" AS NVARCHAR(30)), ', ') AS \"GrpoNums\",
                            STRING_AGG(DISTINCT CAST(COALESCE(P1.\"DocNum\", P2.\"DocNum\") AS NVARCHAR(30)), ', ') AS \"InvNums\"
                        FROM \"OPOR\" O
                        LEFT JOIN \"PDN1\" G1 ON G1.\"BaseEntry\" = O.\"DocEntry\" AND G1.\"BaseType\" = 22
                        LEFT JOIN \"OPDN\" G ON G.\"DocEntry\" = G1.\"DocEntry\" AND G.\"CANCELED\" = 'N'
                        LEFT JOIN \"PCH1\" PV1 ON PV1.\"BaseEntry\" = O.\"DocEntry\" AND PV1.\"BaseType\" = 22
                        LEFT JOIN \"OPCH\" P1 ON P1.\"DocEntry\" = PV1.\"DocEntry\" AND P1.\"CANCELED\" = 'N'
                        LEFT JOIN \"PCH1\" PV2 ON PV2.\"BaseEntry\" = G.\"DocEntry\" AND PV2.\"BaseType\" = 20
                        LEFT JOIN \"OPCH\" P2 ON P2.\"DocEntry\" = PV2.\"DocEntry\" AND P2.\"CANCELED\" = 'N'
                        WHERE O.\"DocEntry\" IN ({$inList})
                        GROUP BY O.\"DocEntry\"
                    ";
                    $rsFlow = @odbc_exec($conn, $sqlFlow);
                    if ($rsFlow) {
                        while ($fl = odbc_fetch_array($rsFlow)) {
                            $flowMap[(int) $fl['OrderEntry']] = [
                                'grpo' => trim($this->toUtf8($fl['GrpoNums'] ?? '')),
                                'inv' => trim($this->toUtf8($fl['InvNums'] ?? '')),
                            ];
                        }
                        odbc_free_result($rsFlow);
                    }

                    // Conteo de correos enviados desde MariaDB
                    $mailMap = [];
                    if ($db->tableExists('purchase_orders_sap_logs')) {
                        $mailRows = $db->table('purchase_orders_sap_logs')
                                ->select('sapDocEntry, COUNT(*) AS cnt, MAX(created_at) AS lastAt')
                                ->where('idEmpresa', $idEmpresa)
                                ->where('action', 'SEND_EMAIL')
                                ->whereIn('sapDocEntry', $docEntries)
                                ->groupBy('sapDocEntry')
                                ->get()
                                ->getResultArray();
                        foreach ($mailRows as $mr) {
                            $mailMap[(int) $mr['sapDocEntry']] = [
                                'cnt' => (int) ($mr['cnt'] ?? 0),
                                'lastAt' => (string) ($mr['lastAt'] ?? ''),
                            ];
                        }
                    }

                    foreach ($rows as &$row) {
                        $de = (int) $row['DocEntry'];
                        if (isset($flowMap[$de])) {
                            $row['grpoNums'] = $flowMap[$de]['grpo'];
                            $row['invoiceNums'] = $flowMap[$de]['inv'];
                        }
                        if (isset($mailMap[$de])) {
                            $row['mailCount'] = $mailMap[$de]['cnt'];
                            $row['lastMailAt'] = $mailMap[$de]['lastAt'];
                        }
                    }
                    unset($row);
                }
            } finally {
                odbc_close($conn);
            }

            return $this->response->setJSON([
                        'draw' => $draw,
                        'recordsTotal' => $recordsTotal,
                        'recordsFiltered' => $recordsFiltered,
                        'data' => $rows,
                        'token' => csrf_hash(),
            ]);
        } catch (Throwable $e) {
            return $this->response->setJSON([
                        'draw' => (int) ($this->request->getPost('draw') ?? 1),
                        'recordsTotal' => 0,
                        'recordsFiltered' => 0,
                        'data' => [],
                        'error' => $e->getMessage(),
                        'token' => csrf_hash(),
            ]);
        }
    }

    /**
     * Divide listas grandes de DocEntry en bloques de 900 elementos para IN / NOT IN en SAP HANA.
     */
    private function buildDocEntryInClause(string $columnSql, array $docEntries, bool $negate = false): string {
        $chunks = array_chunk(array_map('intval', array_unique($docEntries)), 900);
        $op = $negate ? 'NOT IN' : 'IN';
        $glue = $negate ? ' AND ' : ' OR ';
        $parts = [];

        foreach ($chunks as $chunk) {
            if (!empty($chunk)) {
                $parts[] = "{$columnSql} {$op} (" . implode(',', $chunk) . ')';
            }
        }

        return !empty($parts) ? implode($glue, $parts) : '1 = 1';
    }

    /**
     * Sincroniza en lote el estado real en SAP (OPOR / OPDN / OPCH) de las OC creadas desde Web.
     */
    private function enrichLocalOrdersWithSAPFlow(array $rows): array {
        if (empty($rows)) {
            return $rows;
        }

        $byCompany = [];
        foreach ($rows as $idx => $r) {
            $rows[$idx]['sapDocStatus'] = '';
            $rows[$idx]['sapCanceled'] = (strtoupper((string) ($r['status'] ?? '')) === 'CAN') ? 'Y' : 'N';
            $rows[$idx]['sapGrpoNum'] = '';
            $rows[$idx]['sapInvoiceNum'] = '';

            if ((int) ($r['sapSynced'] ?? 0) === 1 && (int) ($r['sapDocEntry'] ?? 0) > 0) {
                $idEmp = (int) ($r['idEmpresa'] ?? 1);
                $byCompany[$idEmp][(int) $r['sapDocEntry']][] = $idx;
            }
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
                        IFNULL(O.\"U_Authorized\", 'U') AS \"AuthStatus\",
                        STRING_AGG(DISTINCT CAST(G.\"DocNum\" AS NVARCHAR(30)), ', ') AS \"GrpoNums\",
                        STRING_AGG(DISTINCT CAST(COALESCE(P1.\"DocNum\", P2.\"DocNum\") AS NVARCHAR(30)), ', ') AS \"InvNums\"
                    FROM \"OPOR\" O
                    LEFT JOIN \"PDN1\" G1 ON G1.\"BaseEntry\" = O.\"DocEntry\" AND G1.\"BaseType\" = 22
                    LEFT JOIN \"OPDN\" G ON G.\"DocEntry\" = G1.\"DocEntry\" AND G.\"CANCELED\" = 'N'
                    LEFT JOIN \"PCH1\" PV1 ON PV1.\"BaseEntry\" = O.\"DocEntry\" AND PV1.\"BaseType\" = 22
                    LEFT JOIN \"OPCH\" P1 ON P1.\"DocEntry\" = PV1.\"DocEntry\" AND P1.\"CANCELED\" = 'N'
                    LEFT JOIN \"PCH1\" PV2 ON PV2.\"BaseEntry\" = G.\"DocEntry\" AND PV2.\"BaseType\" = 20
                    LEFT JOIN \"OPCH\" P2 ON P2.\"DocEntry\" = PV2.\"DocEntry\" AND P2.\"CANCELED\" = 'N'
                    WHERE O.\"DocEntry\" IN ({$inList})
                    GROUP BY O.\"DocEntry\", O.\"DocStatus\", O.\"CANCELED\", O.\"U_Authorized\"
                ";
                $rs = @odbc_exec($conn, $sql);
                if ($rs) {
                    while ($sr = odbc_fetch_array($rs)) {
                        $oEntry = (int) ($sr['OrderEntry'] ?? 0);
                        $oStatus = trim((string) ($sr['OrderStatus'] ?? 'O'));
                        $oCanc = in_array(strtoupper(trim((string) ($sr['OrderCanceled'] ?? 'N'))), ['Y', 'C'], true) ? 'Y' : 'N';
                        $oAuth = strtoupper(trim((string) ($sr['AuthStatus'] ?? 'U'))) ?: 'U';
                        $grpo = trim($this->toUtf8($sr['GrpoNums'] ?? ''));
                        $inv = trim($this->toUtf8($sr['InvNums'] ?? ''));

                        if (isset($entryMap[$oEntry])) {
                            foreach ($entryMap[$oEntry] as $rowIndex) {
                                $rows[$rowIndex]['sapDocStatus'] = $oStatus;
                                $rows[$rowIndex]['sapCanceled'] = $oCanc;
                                $rows[$rowIndex]['authorizedStatus'] = $oAuth;
                                $rows[$rowIndex]['sapGrpoNum'] = $grpo;
                                $rows[$rowIndex]['sapInvoiceNum'] = $inv;
                            }
                        }
                    }
                    odbc_free_result($rs);
                }
                odbc_close($conn);
            } catch (Throwable $ignore) {
                
            }
        }

        foreach ($rows as &$r) {
            if ((int) ($r['sapSynced'] ?? 0) !== 1) {
                continue;
            }
            $newStatus = 'ABI';
            if (($r['sapCanceled'] ?? 'N') === 'Y') {
                $newStatus = 'CAN';
            } elseif (!empty($r['sapInvoiceNum'])) {
                $newStatus = 'FAC';
            } elseif (!empty($r['sapGrpoNum'])) {
                $newStatus = 'ENT';
            } elseif (($r['sapDocStatus'] ?? 'O') === 'C') {
                $newStatus = 'CER';
            }

            if ((int) ($r['id'] ?? 0) > 0 && ($r['status'] !== $newStatus || !empty($r['authorizedStatus']))) {
                $this->purchaseOrdersModel->update((int) $r['id'], [
                    'status' => $newStatus,
                    'authorizedStatus' => $r['authorizedStatus'] ?? 'U',
                ]);
                $r['status'] = $newStatus;
            }
        }
        unset($r);

        return $rows;
    }

    // =========================================================================
    // 2. FORMULARIO NUEVA / EDITAR ORDEN DE COMPRA (CAPTURA WEB)
    // =========================================================================

    public function newOrder() {
        $auth = service('authentication');
        if (!$auth->check()) {
            return redirect()->route('admin');
        }
        if (!$this->canCreateOrder()) {
            return redirect()->to(base_url('admin/purchaseOrdersSAP'))->with('error', 'No tienes permiso para crear Órdenes de Compra.');
        }

        $idUser = (int) user()->id;
        $userName = trim(user()->username . ' ' . (user()->firstname ?? '') . ' ' . (user()->lastname ?? ''));

        $titulos = $this->buildOrderFormData($idUser, $userName);
        $titulos['title'] = 'Nueva Orden de Compra SAP (Pedido)';
        $titulos['subtitle'] = 'Captura de Orden de Compra (OPOR) y enlace con Requisiciones/Ofertas';

        return view('julio101290\boilerplateservicelayer\Views\newPurchaseOrderSAP', $titulos);
    }

    public function editOrder(string $uuid) {
        $auth = service('authentication');
        if (!$auth->check()) {
            return redirect()->route('admin');
        }

        $idUser = (int) user()->id;
        $userName = trim(user()->username . ' ' . (user()->firstname ?? '') . ' ' . (user()->lastname ?? ''));

        $empresas = $this->empresa->mdlEmpresasPorUsuario($idUser);
        $empresasID = count($empresas) === 0 ? [0] : array_map('intval', array_column($empresas, 'id'));
        $allowedBranches = $this->getAllowedBranchIdsForUser($idUser, $empresasID);

        $this->applyCompanyFilter($this->purchaseOrdersModel, 'purchase_orders_sap', $empresasID);
        $this->purchaseOrdersModel->whereIn('idSucursal', $allowedBranches);
        if (!$this->canViewAll()) {
            $this->purchaseOrdersModel->where('idComprador', $idUser);
        }

        $order = $this->purchaseOrdersModel->where('UUID', $uuid)->first();
        if (!$order) {
            return redirect()->to(base_url('admin/purchaseOrdersSAP'))->with('error', 'Orden de Compra no encontrada o sin permiso.');
        }

        $titulos = $this->buildOrderFormData($idUser, $userName, $order);
        $titulos['title'] = 'Orden de Compra #' . $order['codigo'] . (!empty($order['sapDocNum']) ? ' (SAP ' . $order['sapDocNum'] . ')' : '');
        $titulos['subtitle'] = 'Proveedor: ' . $order['cardCode'] . ' - ' . $order['cardName'];

        return view('julio101290\boilerplateservicelayer\Views\newPurchaseOrderSAP', $titulos);
    }

    private function buildOrderFormData(int $idUser, string $userName, ?array $order = null): array {
        $empresas = $this->empresa->mdlEmpresasPorUsuario($idUser);
        $idEmpresa = $order ? (int) ($order['idEmpresa'] ?? 1) : (int) ($empresas[0]['id'] ?? 1);
        $fechaActual = date('Y-m-d');

        $usosCFDI = [
            ['id' => 'G01', 'texto' => 'G01 - Adquisición de mercancías'],
            ['id' => 'G03', 'texto' => 'G03 - Gastos en general'],
            ['id' => 'I01', 'texto' => 'I01 - Construcciones'],
            ['id' => 'I02', 'texto' => 'I02 - Mobiliario y equipo de oficina'],
            ['id' => 'I03', 'texto' => 'I03 - Equipo de transporte'],
            ['id' => 'I04', 'texto' => 'I04 - Equipo de cómputo y accesorios'],
            ['id' => 'I05', 'texto' => 'I05 - Dados, troqueles, moldes y herramental'],
            ['id' => 'I06', 'texto' => 'I06 - Comunicaciones telefónicas'],
            ['id' => 'I08', 'texto' => 'I08 - Otra maquinaria y equipo'],
            ['id' => 'S01', 'texto' => 'S01 - Sin efectos fiscales'],
        ];

        $prioridades = [
            ['id' => 'Normal', 'texto' => 'Normal'],
            ['id' => 'Alta', 'texto' => 'Alta'],
            ['id' => 'Urgente', 'texto' => 'Urgente'],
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
            'tipoCompra' => $order['tipoCompra'] ?? '',
            'whsCode' => $order['whsCode'] ?? '',
            'prioridad' => $order['prioridad'] ?? 'Normal',
            'idComprador' => (int) ($order['idComprador'] ?? $idUser),
            'nombreComprador' => $order['nombreComprador'] ?? $userName,
            'ownerCodeSAP' => $order['ownerCodeSAP'] ?? '',
            'autorizadorUserId' => $order['autorizadorUserId'] ?? '',
            'nombreAutorizador' => $order['nombreAutorizador'] ?? '',
            'authorizedStatus' => $order['authorizedStatus'] ?? 'U',
            'authorizedComment' => $order['authorizedComment'] ?? '',
            'cardCode' => $order['cardCode'] ?? '',
            'cardName' => $order['cardName'] ?? '',
            'rfc' => $order['rfc'] ?? '',
            'cntctCode' => $order['cntctCode'] ?? '',
            'numAtCard' => $order['numAtCard'] ?? '',
            'emailProveedor' => $order['emailProveedor'] ?? '',
            'moneda' => $order['moneda'] ?? 'MXP',
            'tipoCambio' => $order['tipoCambio'] ?? 1,
            'fecha' => $order['fecha'] ?? $fechaActual,
            'fechaEntrega' => $order['fechaEntrega'] ?? $fechaActual,
            'fechaDocumento' => $order['fechaDocumento'] ?? $fechaActual,
            'groupNum' => $order['groupNum'] ?? '',
            'groupNumName' => $order['groupNumName'] ?? '',
            'paymentMethod' => $order['paymentMethod'] ?? '',
            'proyecto' => $order['proyecto'] ?? '',
            'usoCFDI' => $order['usoCFDI'] ?? 'G03',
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
            'sapSynced' => (int) ($order['sapSynced'] ?? 0),
            'sapDocEntry' => (int) ($order['sapDocEntry'] ?? 0),
            'sapDocNum' => (int) ($order['sapDocNum'] ?? 0),
            'uuid' => $order['UUID'] ?? generaUUID(),
            'usosCFDI' => $usosCFDI,
            'prioridades' => $prioridades,
            'canSendToSAP' => $this->canSendToSAP(),
            'canAuthorize' => $this->canAuthorizeOrder(),
        ];
    }

    // =========================================================================
    // 3. CONTEXTO DE USUARIO, SUCURSALES, SERIES OPOR (22), ALMACENES Y CATÁLOGOS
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

            $almacenes = $this->getUserWarehouses($idUser, $idEmpresa, $idSucursal);
            $series = $this->getOrderSeriesSAP($idEmpresa, $bplIdSAP, '22');
            $empInfo = $this->resolveLinkedEmployeeInfo($idEmpresa, $idUser);
            $nextFolio = $this->purchaseOrdersModel->getNextFolio($idEmpresa, $idSucursal);

            return $this->response->setJSON([
                        'error' => false,
                        'token' => csrf_hash(),
                        'sucursales' => $sucursales,
                        'bplIdSAP' => $bplIdSAP,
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

    public function getCatalogsSAPAjax() {
        try {
            $idEmpresa = (int) ($this->request->getPost('idEmpresa') ?? 0);
            $conn = $this->connectODBC($idEmpresa);

            try {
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
                $rs = @odbc_exec($conn, 'SELECT "PayMethCod", "Descript" FROM "OPYM" WHERE "Type" = \'O\' AND "Active" = \'Y\' ORDER BY "PayMethCod" ASC');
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

                // Dimensiones: 1 = Equipo AF, 2 = Departamento, 3 = SubSucursal
                $dim1 = [];
                $dim2 = [];
                $dim3 = [];
                $rs = @odbc_exec($conn, 'SELECT "OcrCode", "OcrName", "DimCode" FROM "OOCR" WHERE "Active" = \'Y\' AND "DimCode" IN (1, 2, 3) ORDER BY "DimCode" ASC, "OcrCode" ASC');
                if ($rs) {
                    while ($r = odbc_fetch_array($rs)) {
                        $cod = trim($this->toUtf8($r['OcrCode'] ?? ''));
                        $item = [
                            'id' => $cod,
                            'text' => $cod . ' - ' . trim($this->toUtf8($r['OcrName'] ?? '')),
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

                // Impuestos Compras (ValidForAP = 'Y')
                $impuestos = [];
                $rs = @odbc_exec($conn, 'SELECT "Code", "Name", "Rate" FROM "OSTC" WHERE "ValidForAP" = \'Y\' AND "Lock" = \'N\' ORDER BY "Code" ASC');
                if ($rs) {
                    while ($r = odbc_fetch_array($rs)) {
                        $code = trim($this->toUtf8($r['Code'] ?? ''));
                        $impuestos[] = [
                            'id' => $code,
                            'text' => $code . ' (' . (float) ($r['Rate'] ?? 0) . '%)',
                            'rate' => (float) ($r['Rate'] ?? 0),
                        ];
                    }
                    odbc_free_result($rs);
                }

                // Propietarios / Compradores (OHEM)
                $propietarios = [];
                $rs = @odbc_exec($conn, 'SELECT "empID", "firstName", "middleName", "lastName" FROM "OHEM" WHERE "Active" = \'Y\' ORDER BY "lastName" ASC, "firstName" ASC');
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

                // Autorizadores SAP (OUSR vinculado a OHEM)
                $autorizadores = [];
                $rs = @odbc_exec($conn, '
                    SELECT U."USERID", U."USER_CODE", U."U_NAME", H."lastName"
                    FROM "OUSR" U
                    LEFT JOIN "OHEM" H ON H."userId" = U."USERID"
                    WHERE IFNULL(U."Locked", \'N\') = \'N\'
                    ORDER BY U."U_NAME" ASC
                ');
                if ($rs) {
                    while ($r = odbc_fetch_array($rs)) {
                        $uName = trim($this->toUtf8($r['U_NAME'] ?? ''));
                        $uCode = trim($this->toUtf8($r['USER_CODE'] ?? ''));
                        $lastN = trim($this->toUtf8($r['lastName'] ?? ''));
                        $label = $uName ?: ($lastN ?: $uCode);
                        $autorizadores[] = [
                            'id' => (int) $r['USERID'],
                            'name' => $label,
                            'text' => ((int) $r['USERID']) . ' - ' . $label . ($uCode !== '' ? " ({$uCode})" : ''),
                        ];
                    }
                    odbc_free_result($rs);
                }

                // Monedas
                $monedas = [];
                $rs = @odbc_exec($conn, 'SELECT "CurrCode", "CurrName" FROM "OCRN" ORDER BY "CurrCode" ASC');
                if ($rs) {
                    while ($r = odbc_fetch_array($rs)) {
                        $cc = trim($this->toUtf8($r['CurrCode'] ?? ''));
                        $monedas[] = [
                            'id' => $cc,
                            'text' => $cc . ' - ' . trim($this->toUtf8($r['CurrName'] ?? '')),
                        ];
                    }
                    odbc_free_result($rs);
                }
            } finally {
                odbc_close($conn);
            }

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
                        'propietarios' => $propietarios,
                        'autorizadores' => $autorizadores,
                        'monedas' => $monedas,
            ]);
        } catch (Throwable $e) {
            return $this->response->setJSON([
                        'error' => true,
                        'message' => $e->getMessage(),
                        'token' => csrf_hash(),
            ]);
        }
    }

    private function getOrderSeriesSAP(int $idEmpresa, int $bplIdSAP, string $objectCode = '22'): array {
        $series = [];
        try {
            $conn = $this->connectODBC($idEmpresa);
            $where = " WHERE \"ObjectCode\" = '{$objectCode}' AND \"Locked\" = 'N' ";
            if ($bplIdSAP > 0) {
                $where .= " AND \"BPLId\" = {$bplIdSAP} ";
            }
            $rs = @odbc_exec($conn, 'SELECT "Series", "SeriesName", "NextNumber", "BPLId" FROM "NNM1" ' . $where . ' ORDER BY "Series" ASC');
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
                return array_map('intval', array_column($rows, 'idSucursal'));
            }
        }

        $builder = $this->sucursales->builder();
        $this->applyCompanyFilter($builder, 'branchoffices', $empresasID);
        $rows = $builder->where('deleted_at', null)->get()->getResultArray();
        return !empty($rows) ? array_map('intval', array_column($rows, 'id')) : [0];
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

        $sapBplInfo = [];
        try {
            $conn = $this->connectODBC($idEmpresa);
            $rs = @odbc_exec($conn, 'SELECT "BPLId", "BPLName", "U_Impuesto" FROM "OBPL" WHERE "Disabled" = \'N\'');
            if ($rs) {
                while ($row = odbc_fetch_array($rs)) {
                    $sapBplInfo[(int) $row['BPLId']] = [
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
            $ivaSap = $ivaLocal ?? ($sapBplInfo[$bplId]['porcIva'] ?? 16.0);
            $nombre = ($br['key'] ?? $idSuc) . ' - ' . ($br['name'] ?? $sapBplInfo[$bplId]['name'] ?? 'Sucursal');

            $result[] = [
                'idSucursal' => $idSuc,
                'bplIdSAP' => $bplId,
                'text' => $nombre,
                'porcIva' => $ivaSap,
            ];
        }

        return $result;
    }

    private function getUserWarehouses(int $idUser, int $idEmpresa, int $idSucursal): array {
        $bplIdSAP = 0;
        $db = \Config\Database::connect();

        if ($db->tableExists('link_sap_branchoffice')) {
            $enlBuilder = $this->linkSapBranchOffice->builder();
            $this->applyCompanyFilter($enlBuilder, 'link_sap_branchoffice', $idEmpresa);
            $enlace = $enlBuilder->where('idBranchOffice', $idSucursal)->where('deleted_at', null)->get()->getRowArray();
            if ($enlace && !empty($enlace['idBranchOfficeSAP'])) {
                $bplIdSAP = (int) $enlace['idBranchOfficeSAP'];
            }
        }

        $warehouses = [];
        try {
            $conn = $this->connectODBC($idEmpresa);
            $where = ' WHERE "Locked" = \'N\' ';
            if ($bplIdSAP > 0) {
                $where .= " AND \"BPLid\" = {$bplIdSAP} ";
            }
            $rs = @odbc_exec($conn, 'SELECT "WhsCode", "WhsName" FROM "OWHS" ' . $where . ' ORDER BY "WhsCode" ASC');
            if ($rs) {
                while ($row = odbc_fetch_array($rs)) {
                    $code = trim($this->toUtf8($row['WhsCode'] ?? ''));
                    $name = trim($this->toUtf8($row['WhsName'] ?? ''));
                    $warehouses[] = [
                        'id' => $code,
                        'text' => "{$code} - {$name}",
                    ];
                }
                odbc_free_result($rs);
            }
            odbc_close($conn);
        } catch (Throwable $ignore) {
            
        }

        return $warehouses;
    }

    private function resolveLinkedEmployeeInfo(int $idEmpresa, int $idUser): array {
        $info = ['slpCode' => null, 'ownerCode' => null];
        $db = \Config\Database::connect();
        $rawSapEmp = null;

        if ($db->tableExists('employee_sap_link')) {
            $builder = $this->employeeSapLink->builder();
            $this->applyCompanyFilter($builder, 'employee_sap_link', $idEmpresa);
            $linkRow = $builder->where('iduser', $idUser)->where('deleted_at', null)->get()->getRowArray();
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
                $sp = (int) ($rowOhem['salesPrson'] ?? -1);
                if ($sp > 0) {
                    $info['slpCode'] = $sp;
                }
                odbc_free_result($rsOhem);
            }
            odbc_close($conn);
        } catch (Throwable $ignore) {
            $info['ownerCode'] = $rawSapEmp;
        }

        return $info;
    }

    private function resolveLinkedSapUserId(int $idEmpresa, int $idUser): int {
        $db = \Config\Database::connect();
        if (!$db->tableExists('user_sap_link')) {
            return 0;
        }
        $builder = $this->userSapLink->builder();
        $this->applyCompanyFilter($builder, 'user_sap_link', $idEmpresa);
        $row = $builder->where('iduser', $idUser)->where('deleted_at', null)->get()->getRowArray();
        if (!$row) {
            return 0;
        }
        return (int) ($row['sapuser'] ?? $row['idUserSAP'] ?? $row['sap_user_id'] ?? 0);
    }

    // =========================================================================
    // 4. BUSCADORES AJAX SAP: PROVEEDORES (OCRD 'S') Y ARTÍCULOS COMPRA (OITM)
    // =========================================================================

    public function getSuppliersSAPAjax() {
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

            $where = " WHERE T0.\"CardType\" = 'S' AND T0.\"validFor\" = 'Y' AND T0.\"frozenFor\" = 'N' ";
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

            $results = [];
            $rs = odbc_exec($conn, $sql);
            if ($rs) {
                while ($row = odbc_fetch_array($rs)) {
                    $code = trim($this->toUtf8($row['CardCode'] ?? ''));
                    $name = trim($this->toUtf8($row['CardName'] ?? ''));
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

    public function getSupplierDataSAPAjax() {
        try {
            $idEmpresa = (int) ($this->request->getPost('idEmpresa') ?? 0);
            $cardCode = trim((string) ($this->request->getPost('cardCode') ?? ''));

            if ($cardCode === '') {
                return $this->response->setJSON(['token' => csrf_hash(), 'contacts' => []]);
            }

            $conn = $this->connectODBC($idEmpresa);
            $codeClean = str_replace("'", "''", $cardCode);

            $data = [
                'cardName' => '',
                'rfc' => '',
                'groupNum' => '',
                'paymentMethod' => '',
                'moneda' => 'MXP',
                'email' => '',
                'contacts' => [],
            ];

            try {
                $sql = "
                    SELECT
                        T0.\"CardName\",
                        T0.\"LicTradNum\",
                        T0.\"GroupNum\",
                        COALESCE(
                            NULLIF(TRIM(T0.\"PymCode\"), ''),
                            (SELECT MIN(C2.\"PymCode\") FROM \"CRD2\" C2 WHERE C2.\"CardCode\" = T0.\"CardCode\")
                        ) AS \"PymCode\",
                        T0.\"Currency\",
                        IFNULL(T0.\"E_Mail\", '') AS \"Email\"
                    FROM \"OCRD\" T0
                    WHERE T0.\"CardCode\" = '{$codeClean}'
                    LIMIT 1
                ";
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
                    $data['moneda'] = $curr;
                    $data['email'] = trim($this->toUtf8($row['Email'] ?? ''));
                    odbc_free_result($rs);
                }

                $rsCnt = @odbc_exec($conn, "SELECT \"CntctCode\", \"Name\", \"Position\", \"E_MailL\" FROM \"OCPR\" WHERE \"CardCode\" = '{$codeClean}' AND \"Active\" = 'Y' ORDER BY \"Name\" ASC");
                if ($rsCnt) {
                    while ($rc = odbc_fetch_array($rsCnt)) {
                        $pos = trim($this->toUtf8($rc['Position'] ?? ''));
                        $mail = trim($this->toUtf8($rc['E_MailL'] ?? ''));
                        $data['contacts'][] = [
                            'id' => (int) $rc['CntctCode'],
                            'text' => trim($this->toUtf8($rc['Name'] ?? '')) . ($pos !== '' ? " ({$pos})" : ''),
                            'email' => $mail,
                        ];
                    }
                    odbc_free_result($rsCnt);
                }
            } finally {
                odbc_close($conn);
            }

            $data['token'] = csrf_hash();
            return $this->response->setJSON($data);
        } catch (Throwable $e) {
            return $this->response->setJSON(['token' => csrf_hash(), 'error' => $e->getMessage()]);
        }
    }

    public function getProductsSAPAjax() {
        $idEmpresa = (int) ($this->request->getPost('idEmpresa') ?? 0);
        $whsCode = trim((string) ($this->request->getPost('whsCode') ?? ''));
        $draw = (int) ($this->request->getPost('draw') ?? 1);
        $start = (int) ($this->request->getPost('start') ?? 0);
        $length = (int) ($this->request->getPost('length') ?? 10);
        $searchValue = trim((string) ($this->request->getPost('search')['value'] ?? ''));

        try {
            $conn = $this->connectODBC($idEmpresa);
            $whsClean = str_replace("'", "''", $whsCode);

            $joinWhs = $whsClean !== '' ? " LEFT JOIN \"OITW\" T2 ON T0.\"ItemCode\" = T2.\"ItemCode\" AND T2.\"WhsCode\" = '{$whsClean}' " : '';
            $selectWhs = $whsClean !== '' ? ' COALESCE(T2."OnHand", 0) AS "Stock" ' : ' COALESCE(T0."OnHand", 0) AS "Stock" ';

            $where = " WHERE T0.\"PrchseItem\" = 'Y' AND T0.\"validFor\" = 'Y' AND T0.\"frozenFor\" = 'N' ";
            if ($searchValue !== '') {
                $escaped = str_replace("'", "''", $searchValue);
                $where .= " AND (UPPER(T0.\"ItemCode\") LIKE UPPER('%{$escaped}%') OR UPPER(T0.\"ItemName\") LIKE UPPER('%{$escaped}%')) ";
            }

            $rsCount = odbc_exec($conn, "SELECT COUNT(*) AS \"Total\" FROM \"OITM\" T0 {$where}");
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
                        COALESCE(NULLIF(TRIM(T0.\"BuyUnitMsr\"), ''), NULLIF(TRIM(T0.\"InvntryUom\"), ''), 'PIEZA') AS \"Unidad\",
                        COALESCE(NULLIF(T0.\"LastPurPrc\", 0), T0.\"AvgPrice\", 0) AS \"Price\",
                        IFNULL(T0.\"TaxCodeAP\", '') AS \"TaxCodeAP\",
                        {$selectWhs},
                        ROW_NUMBER() OVER (ORDER BY T0.\"ItemCode\" ASC) AS rn
                    FROM \"OITM\" T0
                    {$joinWhs}
                    {$where}
                ) AS q
                WHERE rn > {$start} AND rn <= " . ($start + $length) . "
                ORDER BY rn
            ";

            $data = [];
            $rsData = odbc_exec($conn, $sqlPaged);
            if ($rsData) {
                while ($row = odbc_fetch_array($rsData)) {
                    $data[] = [
                        'ItemCode' => trim($this->toUtf8($row['ItemCode'] ?? '')),
                        'ItemName' => trim($this->toUtf8($row['ItemName'] ?? '')),
                        'Unidad' => trim($this->toUtf8($row['Unidad'] ?? 'PIEZA')) ?: 'PIEZA',
                        'Price' => round((float) ($row['Price'] ?? 0), 4),
                        'TaxCodeAP' => trim($this->toUtf8($row['TaxCodeAP'] ?? '')),
                        'Stock' => round((float) ($row['Stock'] ?? 0), 2),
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
    // 5. COPIAR DE: REQUISICIONES (OPRQ / 1470000113) U OFERTAS COMPRA (OPQT / 540000006)
    // =========================================================================

    public function getOpenBaseDocsSAPAjax() {
        try {
            $idEmpresa = (int) ($this->request->getPost('idEmpresa') ?? 0);
            $baseType = (int) ($this->request->getPost('baseType') ?? 1470000113);
            $bplIdSAP = (int) ($this->request->getPost('bplIdSAP') ?? 0);
            $cardCode = trim((string) ($this->request->getPost('cardCode') ?? ''));

            if (!in_array($baseType, [1470000113, 540000006], true)) {
                throw new Exception('Tipo de documento base no soportado.');
            }

            $conn = $this->connectODBC($idEmpresa);
            $whereBpl = $bplIdSAP > 0 ? " AND H.\"BPLId\" = {$bplIdSAP} " : '';
            $rows = [];

            try {
                if ($baseType === 1470000113) {
                    $sql = "
                        SELECT
                            H.\"DocEntry\",
                            H.\"DocNum\",
                            TO_VARCHAR(H.\"DocDate\", 'YYYY-MM-DD') AS \"DocDate\",
                            TO_VARCHAR(H.\"ReqDate\", 'YYYY-MM-DD') AS \"ReqDate\",
                            IFNULL(H.\"ReqName\", '') AS \"Solicitante\",
                            IFNULL(H.\"Comments\", '') AS \"Comments\",
                            IFNULL(H.\"DocTotal\", 0) AS \"DocTotal\",
                            COUNT(L.\"LineNum\") AS \"OpenLines\"
                        FROM \"OPRQ\" H
                        INNER JOIN \"PRQ1\" L ON L.\"DocEntry\" = H.\"DocEntry\" AND L.\"LineStatus\" = 'O' AND L.\"OpenQty\" > 0
                        WHERE H.\"DocStatus\" = 'O'
                          AND IFNULL(H.\"CANCELED\", 'N') = 'N'
                          {$whereBpl}
                        GROUP BY H.\"DocEntry\", H.\"DocNum\", H.\"DocDate\", H.\"ReqDate\", H.\"ReqName\", H.\"Comments\", H.\"DocTotal\"
                        ORDER BY H.\"DocEntry\" DESC
                        LIMIT 60
                    ";
                } else {
                    $whereCard = $cardCode !== '' ? " AND H.\"CardCode\" = '" . str_replace("'", "''", $cardCode) . "' " : '';
                    $sql = "
                        SELECT
                            H.\"DocEntry\",
                            H.\"DocNum\",
                            TO_VARCHAR(H.\"DocDate\", 'YYYY-MM-DD') AS \"DocDate\",
                            TO_VARCHAR(H.\"DocDueDate\", 'YYYY-MM-DD') AS \"ReqDate\",
                            IFNULL(H.\"CardCode\", '') || ' - ' || IFNULL(H.\"CardName\", '') AS \"Solicitante\",
                            IFNULL(H.\"Comments\", '') AS \"Comments\",
                            IFNULL(H.\"DocTotal\", 0) AS \"DocTotal\",
                            COUNT(L.\"LineNum\") AS \"OpenLines\"
                        FROM \"OPQT\" H
                        INNER JOIN \"PQT1\" L ON L.\"DocEntry\" = H.\"DocEntry\" AND L.\"LineStatus\" = 'O' AND L.\"OpenQty\" > 0
                        WHERE H.\"DocStatus\" = 'O'
                          AND IFNULL(H.\"CANCELED\", 'N') = 'N'
                          {$whereBpl}
                          {$whereCard}
                        GROUP BY H.\"DocEntry\", H.\"DocNum\", H.\"DocDate\", H.\"DocDueDate\", H.\"CardCode\", H.\"CardName\", H.\"Comments\", H.\"DocTotal\"
                        ORDER BY H.\"DocEntry\" DESC
                        LIMIT 60
                    ";
                }

                $rs = odbc_exec($conn, $sql);
                if ($rs) {
                    while ($r = odbc_fetch_array($rs)) {
                        $rows[] = [
                            'DocEntry' => (int) $r['DocEntry'],
                            'DocNum' => (int) $r['DocNum'],
                            'DocDate' => trim((string) ($r['DocDate'] ?? '')),
                            'ReqDate' => trim((string) ($r['ReqDate'] ?? '')),
                            'Solicitante' => trim($this->toUtf8($r['Solicitante'] ?? '')),
                            'Comments' => trim($this->toUtf8($r['Comments'] ?? '')),
                            'DocTotal' => round((float) ($r['DocTotal'] ?? 0), 2),
                            'OpenLines' => (int) ($r['OpenLines'] ?? 0),
                        ];
                    }
                    odbc_free_result($rs);
                }
            } finally {
                odbc_close($conn);
            }

            return $this->response->setJSON([
                        'error' => false,
                        'baseType' => $baseType,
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

    public function getBaseDocLinesSAPAjax() {
        try {
            $idEmpresa = (int) ($this->request->getPost('idEmpresa') ?? 0);
            $baseType = (int) ($this->request->getPost('baseType') ?? 1470000113);
            $docEntry = (int) ($this->request->getPost('docEntry') ?? 0);

            if ($docEntry <= 0 || !in_array($baseType, [1470000113, 540000006], true)) {
                throw new Exception('Documento base inválido.');
            }

            $headTable = ($baseType === 1470000113) ? 'OPRQ' : 'OPQT';
            $lineTable = ($baseType === 1470000113) ? 'PRQ1' : 'PQT1';

            $conn = $this->connectODBC($idEmpresa);
            try {
                $extraHead = ($baseType === 540000006) ? 'H."CardCode", H."CardName", H."GroupNum", H."PeyMethod",' : "'' AS \"CardCode\", '' AS \"CardName\", NULL AS \"GroupNum\", '' AS \"PeyMethod\",";

                $rsHead = odbc_exec($conn, "
                    SELECT
                        H.\"DocEntry\", H.\"DocNum\", H.\"DocStatus\", IFNULL(H.\"CANCELED\", 'N') AS \"CANCELED\",
                        {$extraHead}
                        H.\"BPLId\", H.\"Project\", IFNULL(H.\"Comments\", '') AS \"Comments\"
                    FROM \"{$headTable}\" H
                    WHERE H.\"DocEntry\" = {$docEntry}
                    LIMIT 1
                ");
                $head = $rsHead ? odbc_fetch_array($rsHead) : null;
                if ($rsHead) {
                    odbc_free_result($rsHead);
                }

                if (!$head || $head['CANCELED'] === 'Y' || $head['DocStatus'] !== 'O') {
                    throw new Exception('El documento base está cerrado, cancelado o no existe en SAP.');
                }

                $rsLines = odbc_exec($conn, "
                    SELECT
                        L.\"LineNum\",
                        L.\"ItemCode\",
                        L.\"Dscription\",
                        IFNULL(L.\"WhsCode\", '') AS \"WhsCode\",
                        COALESCE(NULLIF(TRIM(L.\"UomCode\"), ''), NULLIF(TRIM(L.\"unitMsr\"), ''), 'PIEZA') AS \"Unidad\",
                        L.\"OpenQty\",
                        IFNULL(L.\"Price\", 0) AS \"Price\",
                        IFNULL(L.\"DiscPrcnt\", 0) AS \"DiscPrcnt\",
                        IFNULL(L.\"TaxCode\", 'C16') AS \"TaxCode\",
                        IFNULL(L.\"VatPrcnt\", 16) AS \"VatPrcnt\",
                        IFNULL(L.\"Project\", '') AS \"Project\",
                        IFNULL(L.\"OcrCode\", '') AS \"OcrCode\",
                        IFNULL(L.\"OcrCode2\", '') AS \"OcrCode2\",
                        IFNULL(L.\"OcrCode3\", '') AS \"OcrCode3\",
                        IFNULL(L.\"Text\", '') AS \"LineText\"
                    FROM \"{$lineTable}\" L
                    WHERE L.\"DocEntry\" = {$docEntry}
                      AND L.\"LineStatus\" = 'O'
                      AND L.\"OpenQty\" > 0
                    ORDER BY L.\"VisOrder\" ASC, L.\"LineNum\" ASC
                ");

                $lines = [];
                if ($rsLines) {
                    while ($l = odbc_fetch_array($rsLines)) {
                        $qty = (float) ($l['OpenQty'] ?? 0);
                        $price = (float) ($l['Price'] ?? 0);
                        $disc = (float) ($l['DiscPrcnt'] ?? 0);
                        $total = $qty * $price * (1 - ($disc / 100));

                        $lines[] = [
                            'baseType' => $baseType,
                            'baseEntry' => (int) $head['DocEntry'],
                            'baseLine' => (int) $l['LineNum'],
                            'clave' => trim($this->toUtf8($l['ItemCode'] ?? '')),
                            'descripcion' => trim($this->toUtf8($l['Dscription'] ?? '')),
                            'textoLibre' => trim($this->toUtf8($l['LineText'] ?? '')),
                            'whsCode' => trim($this->toUtf8($l['WhsCode'] ?? '')),
                            'unidad' => trim($this->toUtf8($l['Unidad'] ?? 'PIEZA')) ?: 'PIEZA',
                            'cantidad' => round($qty, 4),
                            'precio' => round($price, 4),
                            'descuento' => round($disc, 4),
                            'taxCode' => trim($this->toUtf8($l['TaxCode'] ?? 'C16')) ?: 'C16',
                            'vatPrcnt' => (float) ($l['VatPrcnt'] ?? 16),
                            'total' => round($total, 2),
                            'proyecto' => trim($this->toUtf8($l['Project'] ?? '')),
                            'ocrCode' => trim($this->toUtf8($l['OcrCode'] ?? '')),
                            'ocrCode2' => trim($this->toUtf8($l['OcrCode2'] ?? '')),
                            'ocrCode3' => trim($this->toUtf8($l['OcrCode3'] ?? '')),
                        ];
                    }
                    odbc_free_result($rsLines);
                }
            } finally {
                odbc_close($conn);
            }

            if (empty($lines)) {
                throw new Exception('El documento base no tiene partidas abiertas pendientes.');
            }

            return $this->response->setJSON([
                        'error' => false,
                        'header' => [
                            'baseType' => $baseType,
                            'baseEntry' => (int) $head['DocEntry'],
                            'baseDocNum' => (int) $head['DocNum'],
                            'cardCode' => trim($this->toUtf8($head['CardCode'] ?? '')),
                            'cardName' => trim($this->toUtf8($head['CardName'] ?? '')),
                            'groupNum' => $head['GroupNum'] !== null ? (int) $head['GroupNum'] : '',
                            'paymentMethod' => trim($this->toUtf8($head['PeyMethod'] ?? '')),
                            'proyecto' => trim($this->toUtf8($head['Project'] ?? '')),
                            'comments' => trim($this->toUtf8($head['Comments'] ?? '')),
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

    // =========================================================================
    // 6. GUARDAR BORRADOR (MARIADB), VER PARTIDAS (WEB O SAP) Y ELIMINAR
    // =========================================================================

    public function save() {
        $auth = service('authentication');
        if (!$auth->check()) {
            return $this->response->setJSON(['error' => true, 'message' => 'Sesión expirada.', 'token' => csrf_hash()]);
        }
        if (!$this->canCreateOrder()) {
            return $this->response->setJSON(['error' => true, 'message' => 'Sin permiso para guardar Órdenes de Compra.', 'token' => csrf_hash()]);
        }

        $idUser = (int) user()->id;
        $userName = (string) user()->username;
        $fullName = trim(user()->username . ' ' . (user()->firstname ?? '') . ' ' . (user()->lastname ?? ''));
        $datos = $this->request->getPost();

        try {
            $idOrder = (int) ($datos['idOrder'] ?? 0);
            $idEmpresa = (int) ($datos['idEmpresa'] ?? 0);
            $idSucursal = (int) ($datos['idSucursal'] ?? 0);
            $whsCode = trim((string) ($datos['whsCode'] ?? ''));
            $cardCode = trim((string) ($datos['cardCode'] ?? ''));
            $cardName = trim((string) ($datos['cardName'] ?? ''));
            $uuid = trim((string) ($datos['UUID'] ?? generaUUID()));
            $productos = json_decode((string) ($datos['listaProductos'] ?? '[]'), true);

            if ($idEmpresa <= 0 || $idSucursal <= 0) {
                throw new Exception('Seleccione una Empresa y Sucursal válidas.');
            }
            if ($cardCode === '' || $cardCode === '0') {
                throw new Exception('Seleccione un Proveedor de SAP.');
            }
            if ($cardName === '') {
                throw new Exception('Capture el Nombre del Proveedor.');
            }
            if (empty($productos) || !is_array($productos)) {
                throw new Exception('La Orden de Compra debe incluir al menos una partida.');
            }

            $existing = $idOrder > 0 ? $this->purchaseOrdersModel->find($idOrder) : $this->purchaseOrdersModel->where('UUID', $uuid)->first();
            if ($existing && (int) ($existing['sapSynced'] ?? 0) === 1) {
                throw new Exception("Esta orden ya fue enviada a SAP (DocNum: {$existing['sapDocNum']}) y no puede editarse aquí.");
            }

            $db = \Config\Database::connect();
            $bplIdSAP = (int) ($datos['bplIdSAP'] ?? 0);
            if ($bplIdSAP <= 0 && $db->tableExists('link_sap_branchoffice')) {
                $enlBuilder = $this->linkSapBranchOffice->builder();
                $this->applyCompanyFilter($enlBuilder, 'link_sap_branchoffice', $idEmpresa);
                $enlace = $enlBuilder->where('idBranchOffice', $idSucursal)->where('deleted_at', null)->get()->getRowArray();
                if ($enlace && !empty($enlace['idBranchOfficeSAP'])) {
                    $bplIdSAP = (int) $enlace['idBranchOfficeSAP'];
                }
            }
            if ($bplIdSAP <= 0) {
                $bplIdSAP = $idSucursal;
            }

            $codigo = $existing ? (int) $existing['codigo'] : $this->purchaseOrdersModel->getNextFolio($idEmpresa, $idSucursal);
            $fechaDoc = !empty($datos['fecha']) ? date('Y-m-d', strtotime((string) $datos['fecha'])) : date('Y-m-d');
            $fechaEnt = !empty($datos['fechaEntrega']) ? date('Y-m-d', strtotime((string) $datos['fechaEntrega'])) : $fechaDoc;
            $fechaTax = !empty($datos['fechaDocumento']) ? date('Y-m-d', strtotime((string) $datos['fechaDocumento'])) : $fechaDoc;

            $saveData = [
                'idEmpresa' => $idEmpresa,
                'idSucursal' => $idSucursal,
                'bplIdSAP' => $bplIdSAP,
                'seriesSAP' => !empty($datos['seriesSAP']) ? (int) $datos['seriesSAP'] : null,
                'seriesName' => trim((string) ($datos['seriesName'] ?? '')),
                'codigo' => $codigo,
                'tipoCompra' => trim((string) ($datos['tipoCompra'] ?? '')),
                'whsCode' => $whsCode,
                'prioridad' => trim((string) ($datos['prioridad'] ?? 'Normal')) ?: 'Normal',
                'idComprador' => $existing['idComprador'] ?? $idUser,
                'nombreComprador' => $existing['nombreComprador'] ?? $fullName,
                'ownerCodeSAP' => !empty($datos['ownerCodeSAP']) ? (int) $datos['ownerCodeSAP'] : null,
                'autorizadorUserId' => !empty($datos['autorizadorUserId']) ? (int) $datos['autorizadorUserId'] : null,
                'nombreAutorizador' => trim((string) ($datos['nombreAutorizador'] ?? '')),
                'authorizedStatus' => $existing['authorizedStatus'] ?? 'U',
                'cardCode' => $cardCode,
                'cardName' => mb_substr($cardName, 0, 150),
                'rfc' => trim((string) ($datos['rfc'] ?? '')),
                'cntctCode' => !empty($datos['cntctCode']) ? (int) $datos['cntctCode'] : null,
                'numAtCard' => trim((string) ($datos['numAtCard'] ?? '')),
                'emailProveedor' => trim((string) ($datos['emailProveedor'] ?? '')),
                'moneda' => trim((string) ($datos['moneda'] ?? 'MXP')) ?: 'MXP',
                'tipoCambio' => (float) ($datos['tipoCambio'] ?? 1) ?: 1.0,
                'fecha' => $fechaDoc,
                'fechaEntrega' => $fechaEnt,
                'fechaDocumento' => $fechaTax,
                'groupNum' => isset($datos['groupNum']) && $datos['groupNum'] !== '' ? (int) $datos['groupNum'] : null,
                'groupNumName' => trim((string) ($datos['groupNumName'] ?? '')),
                'paymentMethod' => trim((string) ($datos['paymentMethod'] ?? '')),
                'proyecto' => trim((string) ($datos['proyecto'] ?? '')),
                'usoCFDI' => trim((string) ($datos['usoCFDI'] ?? 'G03')),
                'baseType' => !empty($datos['baseType']) ? (int) $datos['baseType'] : null,
                'baseEntry' => !empty($datos['baseEntry']) ? (int) $datos['baseEntry'] : null,
                'baseDocNum' => trim((string) ($datos['baseDocNum'] ?? '')),
                'porcIva' => (float) ($datos['porcIva'] ?? 16),
                'descuentoPrcnt' => (float) ($datos['descuentoPrcnt'] ?? 0),
                'descuentoSum' => (float) ($datos['descuentoSum'] ?? 0),
                'neto' => (float) ($datos['neto'] ?? 0),
                'impuesto' => (float) ($datos['impuesto'] ?? 0),
                'total' => (float) ($datos['total'] ?? 0),
                'observaciones' => trim((string) ($datos['observaciones'] ?? '')),
                'productos' => json_encode($productos, JSON_UNESCAPED_UNICODE),
                'UUID' => $uuid,
                'status' => 'BOR',
                'updated_by' => $idUser,
            ];

            if (!$existing) {
                $saveData['created_by'] = $idUser;
                $this->purchaseOrdersModel->insert($saveData);
                $idOrder = (int) $this->purchaseOrdersModel->getInsertID();

                $msgLog = "Se creó borrador Orden de Compra #{$codigo} (Proveedor: {$cardCode})";
                $this->orderLogModel->record([
                    'idOrder' => $idOrder,
                    'uuidOrder' => $uuid,
                    'idEmpresa' => $idEmpresa,
                    'action' => 'CREATE',
                    'description' => $msgLog,
                    'changes' => [
                        'proveedor' => $cardCode . ' - ' . $saveData['cardName'],
                        'total' => $saveData['total'],
                        'partidas' => count($productos),
                    ],
                ]);
            } else {
                $idOrder = (int) $existing['id'];
                $this->purchaseOrdersModel->update($idOrder, $saveData);
                $msgLog = "Se actualizó borrador Orden de Compra #{$codigo}";
                $this->orderLogModel->record([
                    'idOrder' => $idOrder,
                    'uuidOrder' => $uuid,
                    'idEmpresa' => $idEmpresa,
                    'action' => 'UPDATE',
                    'description' => $msgLog,
                ]);
            }

            $this->log->save(['description' => $msgLog, 'user' => $userName]);

            return $this->response->setJSON([
                        'error' => false,
                        'message' => "Orden de Compra #{$codigo} guardada correctamente.",
                        'idOrder' => $idOrder,
                        'uuid' => $uuid,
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

    /**
     * Devuelve partidas tanto de un borrador local (idOrder) como de una OC en vivo de SAP (sapDocEntry + idEmpresa).
     */
    public function showOrderDetails() {
        try {
            $idOrder = (int) ($this->request->getPost('idOrder') ?? 0);
            $sapDocEntry = (int) ($this->request->getPost('sapDocEntry') ?? 0);
            $idEmpresa = (int) ($this->request->getPost('idEmpresa') ?? 0);

            $out = [];

            if ($sapDocEntry > 0 && $idEmpresa > 0) {
                $conn = $this->connectODBC($idEmpresa);
                try {
                    $rs = odbc_exec($conn, "
                        SELECT
                            L.\"LineNum\",
                            IFNULL(L.\"ItemCode\", '') AS \"ItemCode\",
                            CASE WHEN CAST(IFNULL(L.\"Text\", '') AS NVARCHAR(500)) = '' THEN IFNULL(L.\"Dscription\", '') ELSE CAST(IFNULL(L.\"Text\", '') AS NVARCHAR(500)) END AS \"Dscription\",
                            IFNULL(L.\"WhsCode\", '') AS \"WhsCode\",
                            COALESCE(NULLIF(TRIM(L.\"UomCode\"), ''), NULLIF(TRIM(L.\"unitMsr\"), ''), 'PIEZA') AS \"Unidad\",
                            IFNULL(L.\"Quantity\", 0) AS \"Quantity\",
                            IFNULL(L.\"Price\", 0) AS \"Price\",
                            IFNULL(L.\"DiscPrcnt\", 0) AS \"DiscPrcnt\",
                            IFNULL(L.\"TaxCode\", '') AS \"TaxCode\",
                            CASE WHEN IFNULL(H.\"DocCur\", 'MXP') = 'MXP' THEN IFNULL(L.\"LineTotal\", 0) ELSE IFNULL(L.\"TotalFrgn\", 0) END AS \"LineTotal\",
                            IFNULL(L.\"Project\", '') AS \"Project\",
                            IFNULL(L.\"OcrCode\", '') AS \"OcrCode\",
                            IFNULL(L.\"OcrCode2\", '') AS \"OcrCode2\",
                            IFNULL(L.\"OcrCode3\", '') AS \"OcrCode3\"
                        FROM \"POR1\" L
                        INNER JOIN \"OPOR\" H ON H.\"DocEntry\" = L.\"DocEntry\"
                        WHERE L.\"DocEntry\" = {$sapDocEntry}
                        ORDER BY L.\"VisOrder\" ASC, L.\"LineNum\" ASC
                    ");
                    $idx = 1;
                    if ($rs) {
                        while ($it = odbc_fetch_array($rs)) {
                            $dims = implode(' / ', array_filter([
                                        trim($this->toUtf8($it['Project'] ?? '')),
                                        trim($this->toUtf8($it['OcrCode'] ?? '')),
                                        trim($this->toUtf8($it['OcrCode2'] ?? '')),
                                        trim($this->toUtf8($it['OcrCode3'] ?? '')),
                                    ])) ?: '-';

                            $out[] = [
                                'renglon' => $idx++,
                                'clave' => trim($this->toUtf8($it['ItemCode'] ?? '')),
                                'descripcion' => trim($this->toUtf8($it['Dscription'] ?? '')),
                                'almacen' => trim($this->toUtf8($it['WhsCode'] ?? '')),
                                'unidad' => trim($this->toUtf8($it['Unidad'] ?? 'PIEZA')),
                                'cantidad' => number_format((float) ($it['Quantity'] ?? 0), 2),
                                'precio' => '$' . number_format((float) ($it['Price'] ?? 0), 2),
                                'descuento' => number_format((float) ($it['DiscPrcnt'] ?? 0), 2) . '%',
                                'impuesto' => trim($this->toUtf8($it['TaxCode'] ?? '')),
                                'dimensiones' => $dims,
                                'total' => '$' . number_format((float) ($it['LineTotal'] ?? 0), 2),
                            ];
                        }
                        odbc_free_result($rs);
                    }
                } finally {
                    odbc_close($conn);
                }
            } elseif ($idOrder > 0) {
                $order = $this->purchaseOrdersModel->find($idOrder);
                $items = ($order && !empty($order['productos'])) ? json_decode($order['productos'], true) : [];
                foreach ($items as $idx => $it) {
                    $out[] = [
                        'renglon' => $idx + 1,
                        'clave' => $it['clave'] ?? '',
                        'descripcion' => ($it['textoLibre'] ?? '') !== '' ? $it['textoLibre'] : ($it['descripcion'] ?? ''),
                        'almacen' => $it['whsCode'] ?? ($order['whsCode'] ?? ''),
                        'unidad' => $it['unidad'] ?? 'PIEZA',
                        'cantidad' => number_format((float) ($it['cantidad'] ?? 0), 2),
                        'precio' => '$' . number_format((float) ($it['precio'] ?? 0), 2),
                        'descuento' => number_format((float) ($it['descuento'] ?? 0), 2) . '%',
                        'impuesto' => $it['taxCode'] ?? 'C16',
                        'dimensiones' => implode(' / ', array_filter([
                            $it['proyecto'] ?? '',
                            $it['ocrCode'] ?? '',
                            $it['ocrCode2'] ?? '',
                            $it['ocrCode3'] ?? '',
                        ])) ?: '-',
                        'total' => '$' . number_format((float) ($it['total'] ?? 0), 2),
                    ];
                }
            }

            return $this->response->setJSON([
                        'error' => false,
                        'data' => $out,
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

    public function delete($id) {
        $order = $this->purchaseOrdersModel->find($id);
        if (!$order) {
            return $this->failNotFound('Orden de Compra no encontrada.');
        }
        if ((int) ($order['sapSynced'] ?? 0) === 1) {
            return $this->failValidationErrors('La Orden de Compra ya está sincronizada en SAP y no puede eliminarse.');
        }

        $this->orderLogModel->record([
            'idOrder' => (int) $order['id'],
            'uuidOrder' => $order['UUID'] ?? null,
            'idEmpresa' => (int) ($order['idEmpresa'] ?? 1),
            'action' => 'DELETE',
            'description' => "Se eliminó borrador Orden de Compra #{$order['codigo']}",
            'payload' => $order,
        ]);

        $this->purchaseOrdersModel->delete($id);
        $this->log->save([
            'description' => "Se eliminó borrador Orden de Compra #{$order['codigo']}",
            'user' => user()->username,
        ]);

        return $this->respondDeleted($order, 'Borrador de Orden de Compra eliminado.');
    }

    // =========================================================================
    // 7. ENVIAR A SAP SERVICE LAYER (POST /PurchaseOrders) Y AUTORIZAR (PATCH)
    // =========================================================================

    public function sendToSAP() {
        try {
            if (!$this->canSendToSAP()) {
                throw new Exception('No tienes permiso (purchaseOrdersSAP-send-sap) para enviar Órdenes de Compra a SAP.');
            }

            $idOrder = (int) ($this->request->getPost('idOrder') ?? 0);
            $order = $this->purchaseOrdersModel->find($idOrder);

            if (!$order) {
                throw new Exception('No se encontró la Orden de Compra.');
            }
            if ((int) ($order['sapSynced'] ?? 0) === 1) {
                throw new Exception("Esta orden ya fue enviada a SAP (DocNum: {$order['sapDocNum']}).");
            }

            $productos = json_decode((string) $order['productos'], true);
            if (empty($productos) || !is_array($productos)) {
                throw new Exception('La Orden de Compra no tiene partidas.');
            }

            $idEmpresa = (int) ($order['idEmpresa'] ?? 1);
            $bplIdSAP = (int) ($order['bplIdSAP'] ?: ($order['idSucursal'] ?? 1));
            $whsCode = trim((string) ($order['whsCode'] ?? ''));
            $seriesSAP = (int) ($order['seriesSAP'] ?? 0);
            $porcIva = (float) ($order['porcIva'] ?? 16);
            $defaultTax = $porcIva == 8 ? 'C8' : ($porcIva == 0 ? 'C0' : 'C16');

            $empInfo = $this->resolveLinkedEmployeeInfo($idEmpresa, (int) ($order['idComprador'] ?? user()->id));
            $ownerCode = !empty($order['ownerCodeSAP']) ? (int) $order['ownerCodeSAP'] : ($empInfo['ownerCode'] ?? null);

            $conn = $this->connectODBC($idEmpresa);
            try {
                // Validar proveedor asignado a la sucursal (CRD8)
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
                    throw new Exception("El proveedor {$order['cardCode']} no está asignado en SAP a la sucursal BPLId {$bplIdSAP}.");
                }

                if ($seriesSAP <= 0) {
                    $rsSer = @odbc_exec($conn, "SELECT \"Series\" FROM \"NNM1\" WHERE \"ObjectCode\" = '22' AND \"BPLId\" = {$bplIdSAP} AND \"Locked\" = 'N' ORDER BY \"Series\" ASC LIMIT 1");
                    if ($rsSer && ($rSer = odbc_fetch_array($rsSer))) {
                        $seriesSAP = (int) $rSer['Series'];
                        odbc_free_result($rsSer);
                    }
                }

                $rsTax = @odbc_exec($conn, "SELECT \"Code\" FROM \"OSTC\" WHERE \"Code\" = '{$defaultTax}' AND \"ValidForAP\" = 'Y' LIMIT 1");
                if (!$rsTax || !odbc_fetch_array($rsTax)) {
                    $rsTaxRate = @odbc_exec($conn, "SELECT \"Code\" FROM \"OSTC\" WHERE \"Rate\" = {$porcIva} AND \"ValidForAP\" = 'Y' AND \"Lock\" = 'N' ORDER BY \"Code\" ASC LIMIT 1");
                    if ($rsTaxRate && ($rowTax = odbc_fetch_array($rsTaxRate))) {
                        $defaultTax = trim($this->toUtf8($rowTax['Code']));
                        odbc_free_result($rsTaxRate);
                    }
                } else {
                    odbc_free_result($rsTax);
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
                ];

                if ($lineWhs !== '') {
                    $line['WarehouseCode'] = $lineWhs;
                }
                if (!empty($prod['textoLibre'])) {
                    $line['FreeText'] = mb_substr((string) $prod['textoLibre'], 0, 500);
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
                if (in_array((int) ($prod['baseType'] ?? 0), [1470000113, 540000006], true) && (int) ($prod['baseEntry'] ?? 0) > 0 && isset($prod['baseLine']) && $prod['baseLine'] !== '') {
                    $line['BaseType'] = (int) $prod['baseType'];
                    $line['BaseEntry'] = (int) $prod['baseEntry'];
                    $line['BaseLine'] = (int) $prod['baseLine'];
                }

                $docLines[] = $line;
            }

            $payload = [
                'CardCode' => (string) $order['cardCode'],
                'DocDate' => substr((string) $order['fecha'], 0, 10),
                'DocDueDate' => substr((string) $order['fechaEntrega'], 0, 10),
                'TaxDate' => substr((string) $order['fechaDocumento'], 0, 10),
                'BPL_IDAssignedToInvoice' => $bplIdSAP,
                'Comments' => mb_substr((string) ($order['observaciones'] ?: "Orden de Compra Web #{$order['codigo']}"), 0, 254),
                'U_Authorized' => 'U',
                'U_Prioridad' => (string) ($order['prioridad'] ?: 'Normal'),
                'U_userName' => mb_substr((string) user()->username, 0, 50),
                'U_userpurchase' => mb_substr((string) user()->username, 0, 40),
                'DocumentLines' => $docLines,
            ];

            if (!empty($order['cardName'])) {
                $payload['CardName'] = mb_substr(trim((string) $order['cardName']), 0, 100);
            }
            if ($seriesSAP > 0) {
                $payload['Series'] = $seriesSAP;
            }
            if ($whsCode !== '') {
                $payload['U_WhsCode'] = $whsCode;
            }
            if ($ownerCode !== null && $ownerCode > 0) {
                $payload['DocumentsOwner'] = $ownerCode;
            }
            if (!empty($order['autorizadorUserId'])) {
                $payload['U_Autorizador'] = (int) $order['autorizadorUserId'];
            }
            if (!empty($order['nombreAutorizador'])) {
                $payload['U_NombreEmpleado'] = mb_substr((string) $order['nombreAutorizador'], 0, 40);
            }
            if (!empty($order['cntctCode'])) {
                $payload['ContactPersonCode'] = (int) $order['cntctCode'];
            }
            if (!empty($order['numAtCard'])) {
                $payload['NumAtCard'] = mb_substr((string) $order['numAtCard'], 0, 100);
            }
            if (!empty($order['moneda'])) {
                $payload['DocCurrency'] = (string) $order['moneda'];
                if (strtoupper((string) $order['moneda']) !== 'MXP' && (float) ($order['tipoCambio'] ?? 0) > 0) {
                    $payload['DocRate'] = (float) $order['tipoCambio'];
                }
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
            if (!empty($order['usoCFDI'])) {
                $payload['U_UsoCFDI'] = (string) $order['usoCFDI'];
            }
            if (!empty($order['tipoCompra'])) {
                $payload['U_TipoCompra'] = (string) $order['tipoCompra'];
            }
            if (!empty($order['emailProveedor'])) {
                $payload['U_Email'] = mb_substr((string) $order['emailProveedor'], 0, 100);
            }
            if ((float) ($order['descuentoPrcnt'] ?? 0) > 0) {
                $payload['DiscountPercent'] = (float) $order['descuentoPrcnt'];
            }

            $sapRes = $this->requestServiceLayer($idEmpresa, 'POST', 'PurchaseOrders', $payload);
            $docEntry = (int) ($sapRes['DocEntry'] ?? 0);
            $docNum = (int) ($sapRes['DocNum'] ?? $docEntry);

            $this->purchaseOrdersModel->update($idOrder, [
                'seriesSAP' => $seriesSAP ?: ($order['seriesSAP'] ?? null),
                'ownerCodeSAP' => $ownerCode,
                'sapDocEntry' => $docEntry,
                'sapDocNum' => $docNum,
                'sapSynced' => 1,
                'status' => 'ABI',
                'updated_by' => (int) user()->id,
            ]);

            $this->orderLogModel->record([
                'idOrder' => $idOrder,
                'uuidOrder' => $order['UUID'] ?? null,
                'idEmpresa' => $idEmpresa,
                'sapDocEntry' => $docEntry,
                'sapDocNum' => $docNum,
                'action' => 'SEND_SAP',
                'description' => "Orden de Compra creada en SAP (DocNum: {$docNum}, DocEntry: {$docEntry})",
                'payload' => $payload,
            ]);

            $this->log->save([
                'description' => "Orden de Compra #{$order['codigo']} enviada a SAP -> DocNum {$docNum}",
                'user' => user()->username,
            ]);

            return $this->response->setJSON([
                        'error' => false,
                        'message' => "Orden de Compra creada en SAP exitosamente (DocNum: {$docNum}).",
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

    /**
     * Autorizar o rechazar una Orden de Compra en SAP vía Service Layer (PATCH /PurchaseOrders(DocEntry)).
     * Actualiza U_Authorized ('Y' o 'N'), U_AuthrzdCmmnt y opcionalmente U_Autorizador / U_NombreEmpleado.
     */
    public function authorizeOrder() {
        try {
            if (!$this->canAuthorizeOrder()) {
                throw new Exception('No tienes permiso (purchaseOrdersSAP-authorize) para autorizar Órdenes de Compra.');
            }

            $idEmpresa = (int) ($this->request->getPost('idEmpresa') ?? 0);
            $sapDocEntry = (int) ($this->request->getPost('sapDocEntry') ?? 0);
            $idOrder = (int) ($this->request->getPost('idOrder') ?? 0);
            $decision = strtoupper(trim((string) ($this->request->getPost('decision') ?? 'Y')));
            $comment = trim((string) ($this->request->getPost('comment') ?? ''));

            if (!in_array($decision, ['Y', 'N', 'U'], true)) {
                throw new Exception('Valor de autorización inválido.');
            }

            $localOrder = null;
            if ($idOrder > 0) {
                $localOrder = $this->purchaseOrdersModel->find($idOrder);
                if ($localOrder) {
                    $idEmpresa = (int) ($localOrder['idEmpresa'] ?? $idEmpresa);
                    $sapDocEntry = (int) ($localOrder['sapDocEntry'] ?? $sapDocEntry);
                }
            } elseif ($sapDocEntry > 0 && $idEmpresa > 0) {
                $localOrder = $this->purchaseOrdersModel
                        ->where('idEmpresa', $idEmpresa)
                        ->where('sapDocEntry', $sapDocEntry)
                        ->first();
            }

            if ($idEmpresa <= 0 || $sapDocEntry <= 0) {
                throw new Exception('Faltan datos de Empresa o DocEntry de SAP para autorizar.');
            }

            $uid = (int) user()->id;
            $approverName = trim((user()->firstname ?? '') . ' ' . (user()->lastname ?? '')) ?: (string) user()->username;
            $sapUserId = $this->resolveLinkedSapUserId($idEmpresa, $uid);

            $patchPayload = [
                'U_Authorized' => $decision,
                'U_AuthrzdCmmnt' => mb_substr($comment !== '' ? $comment : ("Actualizado por {$approverName}"), 0, 100),
            ];
            if ($sapUserId > 0) {
                $patchPayload['U_Autorizador'] = $sapUserId;
                $patchPayload['U_NombreEmpleado'] = mb_substr($approverName, 0, 40);
            }

            $this->requestServiceLayer($idEmpresa, 'PATCH', "PurchaseOrders({$sapDocEntry})", $patchPayload);

            if ($localOrder) {
                $this->purchaseOrdersModel->update((int) $localOrder['id'], [
                    'authorizedStatus' => $decision,
                    'authorizedComment' => $patchPayload['U_AuthrzdCmmnt'],
                    'authorized_by' => $uid,
                    'authorized_at' => date('Y-m-d H:i:s'),
                    'updated_by' => $uid,
                ]);
            }

            $labelDec = $decision === 'Y' ? 'AUTORIZADA' : ($decision === 'N' ? 'NO AUTORIZADA' : 'SIN DEFINIR');
            $this->orderLogModel->record([
                'idOrder' => (int) ($localOrder['id'] ?? 0),
                'uuidOrder' => $localOrder['UUID'] ?? null,
                'idEmpresa' => $idEmpresa,
                'sapDocEntry' => $sapDocEntry,
                'sapDocNum' => (int) ($localOrder['sapDocNum'] ?? 0),
                'action' => $decision === 'Y' ? 'AUTHORIZE' : 'REJECT_AUTH',
                'description' => "Orden de Compra DocEntry {$sapDocEntry} marcada como {$labelDec} por {$approverName}. {$comment}",
                'changes' => $patchPayload,
            ]);

            $this->log->save([
                'description' => "OC SAP DocEntry {$sapDocEntry} -> {$labelDec} por " . user()->username,
                'user' => user()->username,
            ]);

            return $this->response->setJSON([
                        'error' => false,
                        'message' => "Orden de Compra marcada como {$labelDec} en SAP correctamente.",
                        'decision' => $decision,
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
    // 8. IMPRESIÓN PDF ORDEN DE COMPRA (SBO_RP_OrdenCompra + FIRMAS + TCPDF)
    // =========================================================================

    /**
     * Imprime PDF a partir de un registro local sincronizado (id de purchase_orders_sap).
     */
    public function printOrder(int $idOrder) {
        $auth = service('authentication');
        if (!$auth->check()) {
            return redirect()->route('admin');
        }

        $uid = (int) user()->id;
        $empresas = $this->empresa->mdlEmpresasPorUsuario($uid);
        $empresasID = count($empresas) === 0 ? [0] : array_map('intval', array_column($empresas, 'id'));
        $allowedBranches = $this->getAllowedBranchIdsForUser($uid, $empresasID);

        $builder = $this->purchaseOrdersModel->builder();
        $this->applyCompanyFilter($builder, 'purchase_orders_sap', $empresasID);
        $builder->whereIn('idSucursal', $allowedBranches);
        $builder->where('deleted_at', null);
        if (!$this->canViewAll()) {
            $builder->where('idComprador', $uid);
        }
        $order = $builder->where('id', $idOrder)->get()->getRowArray();

        if (!$order || (int) ($order['sapSynced'] ?? 0) !== 1 || (int) ($order['sapDocEntry'] ?? 0) <= 0) {
            return $this->response
                            ->setStatusCode(404)
                            ->setHeader('Content-Type', 'text/plain; charset=UTF-8')
                            ->setBody('Orden de Compra no encontrada o aún no sincronizada en SAP.');
        }

        return $this->streamPurchaseOrderPdf((int) ($order['idEmpresa'] ?? 1), (int) $order['sapDocEntry']);
    }

    /**
     * Imprime PDF directamente desde SAP HANA usando idEmpresa y DocEntry de OPOR.
     */
    public function printSapOrder(int $idEmpresa, int $docEntry) {
        $auth = service('authentication');
        if (!$auth->check()) {
            return redirect()->route('admin');
        }

        $uid = (int) user()->id;
        $empresas = $this->empresa->mdlEmpresasPorUsuario($uid);
        $empresasID = count($empresas) === 0 ? [0] : array_map('intval', array_column($empresas, 'id'));

        if (!in_array($idEmpresa, $empresasID, true) || $docEntry <= 0) {
            return $this->response
                            ->setStatusCode(403)
                            ->setHeader('Content-Type', 'text/plain; charset=UTF-8')
                            ->setBody('Sin acceso a la empresa o documento solicitado.');
        }

        return $this->streamPurchaseOrderPdf($idEmpresa, $docEntry);
    }

    private function streamPurchaseOrderPdf(int $idEmpresa, int $docEntry) {
        try {
            $built = $this->buildPurchaseOrderPdfBinary($idEmpresa, $docEntry);
        } catch (Throwable $e) {
            return $this->response
                            ->setStatusCode(500)
                            ->setHeader('Content-Type', 'text/plain; charset=UTF-8')
                            ->setBody('Error generando PDF de Orden de Compra: ' . $e->getMessage());
        }

        $disposition = $this->request->getGet('download') ? 'attachment' : 'inline';

        return $this->response
                        ->setStatusCode(200)
                        ->setHeader('Content-Type', 'application/pdf')
                        ->setHeader('Content-Disposition', $disposition . '; filename="' . $built['fileName'] . '"')
                        ->setHeader('Content-Length', (string) strlen($built['pdfBinary']))
                        ->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
                        ->setBody($built['pdfBinary']);
    }

    /**
     * Genera el binario PDF de la Orden de Compra ejecutando CALL "SBO_RP_OrdenCompra"(DocEntry)
     * y lo devuelve junto con metadatos para impresión directa o adjunto por correo.
     */
    private function buildPurchaseOrderPdfBinary(int $idEmpresa, int $docEntry): array {
        $templateHtml = $this->cargarPlantillaOrdenCompra('orden_compra.html');
        if ($templateHtml === '') {
            throw new Exception('No se encontró writable/templates/purchase_orders_sap/orden_compra.html.');
        }

        $spData = $this->fetchPurchaseOrderSPData($idEmpresa, $docEntry);
        $hdr = $spData['header'];
        $lines = $spData['lines'];

        // Logo corporativo compatible con TCPDF
        $datosEmpresa = $this->empresa->find($idEmpresa) ?: $this->empresa->first();
        $rutasLogo = [
            'writable/templates/purchase_orders_sap/logoReportes.png',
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
        $logoPath = $this->prepararImagenTCPDF($rutasLogo, 'pdf_oc_logo_' . $idEmpresa);
        $logoHtml = $logoPath ? '<img src="' . $logoPath . '" style="width:125px;">' : '';

        // Autorización y firmas
        $isAuthorized = (strtoupper(trim($hdr['uAuthorized'])) === 'Y');

        // Firma del Comprador (si existe archivo válido en /mnt/sapfiles/Imagenes/...)
        $firmaCompradorHtml = '&nbsp;';
        $firmaCompRaw = trim((string) ($hdr['firmaComprador'] ?? ''));
        if ($firmaCompRaw !== '') {
            $firmaCompAbs = $this->resolveSapShareFilePath($idEmpresa, $firmaCompRaw);
            if ($firmaCompAbs !== '') {
                $firmaCompTcpdf = $this->prepararFirmaTCPDF($firmaCompAbs, 'sig_comp_' . md5($firmaCompAbs));
                if ($firmaCompTcpdf !== '') {
                    $firmaCompradorHtml = '<img src="' . $firmaCompTcpdf . '" style="height:36px;">';
                }
            }
        }

        // Firma del Autorizador (SOLO si U_Authorized = 'Y' y existe archivo válido)
        $firmaAutorizadorHtml = '&nbsp;';
        if ($isAuthorized) {
            $firmaAutRaw = trim((string) ($hdr['firmaAutorizador'] ?? ''));
            if ($firmaAutRaw !== '') {
                $firmaAutAbs = $this->resolveSapShareFilePath($idEmpresa, $firmaAutRaw);
                if ($firmaAutAbs !== '') {
                    $firmaAutTcpdf = $this->prepararFirmaTCPDF($firmaAutAbs, 'sig_aut_' . md5($firmaAutAbs));
                    if ($firmaAutTcpdf !== '') {
                        $firmaAutorizadorHtml = '<img src="' . $firmaAutTcpdf . '" style="height:36px;">';
                    }
                }
            }
        }

        // Construir filas de partidas y acumular Subtotal e IVA
        $filasPartidas = '';
        $sumSubTotal = 0.0;
        $sumIva = 0.0;

        foreach ($lines as $ln) {
            $sumSubTotal += (float) $ln['lineTotal'];
            $sumIva += (float) $ln['vatSum'];

            $cantFmt = (floor((float) $ln['quantity']) == (float) $ln['quantity']) ? number_format((float) $ln['quantity'], 2) : rtrim(rtrim(number_format((float) $ln['quantity'], 4), '0'), '.');

            $filasPartidas .= '<tr>'
                    . '<td width="11%" align="right" style="font-size:7.6pt; border-left:0.5px solid #444444; border-right:0.5px solid #444444; border-bottom:0.3px solid #cccccc;">' . $cantFmt . '</td>'
                    . '<td width="11%" align="center" style="font-size:7.6pt; border-right:0.5px solid #444444; border-bottom:0.3px solid #cccccc;">' . esc($ln['uomCode'] ?: 'PIEZA') . '</td>'
                    . '<td width="42%" align="left" style="font-size:7.6pt; border-right:0.5px solid #444444; border-bottom:0.3px solid #cccccc;">' . nl2br(esc($ln['dscription'])) . '</td>'
                    . '<td width="11%" align="right" style="font-size:7.6pt; border-right:0.5px solid #444444; border-bottom:0.3px solid #cccccc;">$' . number_format((float) $ln['vatSum'], 2) . '</td>'
                    . '<td width="12%" align="right" style="font-size:7.6pt; border-right:0.5px solid #444444; border-bottom:0.3px solid #cccccc;">$' . number_format((float) $ln['price'], 2) . '</td>'
                    . '<td width="13%" align="right" style="font-size:7.6pt; border-right:0.5px solid #444444; border-bottom:0.3px solid #cccccc;">$' . number_format((float) $ln['lineTotal'], 2) . '</td>'
                    . '</tr>';
        }

        // Badge cancelada
        $badgeCancelada = ($hdr['canceled'] === 'Y') ? '<table width="100%" cellpadding="2" cellspacing="0" border="0"><tr><td align="center" style="border:1px solid #c00000; color:#c00000; background-color:#fdecea; font-size:7.5pt; font-weight:bold;">CANCELADA EN SAP</td></tr></table>' : '';

        $serieFolio = ($hdr['seriesName'] !== '' ? ($hdr['seriesName'] . '-') : '') . $hdr['docNum'];

        $emisorCiudadLinea = implode(', ', array_filter([
            $hdr['compnyCity'] !== '' ? $hdr['compnyCity'] : null,
            $hdr['compnyZipCode'] !== '' ? ('C.P: ' . $hdr['compnyZipCode']) : null,
            $hdr['compnyState'] !== '' ? $hdr['compnyState'] : null,
            $hdr['compnyCountry'] !== '' ? $hdr['compnyCountry'] : null,
        ]));

        $lugarExpedicion = implode(', ', array_filter([
            $hdr['bplCity'] !== '' ? $hdr['bplCity'] : null,
            $hdr['bplZipCode'] !== '' ? ('C.P: ' . $hdr['bplZipCode']) : null,
        ]));

        $usoCfdiLabel = $this->formatUsoCfdiLabel($hdr['usoCFDI']);
        $folioRequiStr = ((int) $hdr['folioRequi'] > 0) ? (string) $hdr['folioRequi'] : '';

        $reemplazos = [
            '{{LOGO_IMG}}' => $logoHtml,
            '{{EMISOR_NOMBRE}}' => esc($hdr['compnyName']),
            '{{EMISOR_RFC}}' => esc($hdr['compnyTaxIdNum']),
            '{{EMISOR_CALLE}}' => esc(trim($hdr['compnyStreet'] . ' ' . $hdr['compnyStreetNo'])),
            '{{EMISOR_CIUDAD_LINEA}}' => esc($emisorCiudadLinea),
            '{{LUGAR_EXPEDICION}}' => esc($lugarExpedicion),
            '{{BADGE_CANCELADA}}' => $badgeCancelada,
            '{{DOC_NUM}}' => esc((string) $hdr['docNum']),
            '{{SERIES_NAME}}' => esc($hdr['seriesName']),
            '{{DOC_DATE}}' => esc($hdr['docDate']),
            '{{DOC_DUE_DATE}}' => esc($hdr['docDueDate']),
            '{{PROVEEDOR_CODIGO}}' => esc($hdr['cardCode']),
            '{{PROVEEDOR_NOMBRE}}' => esc($hdr['cardName']),
            '{{PROVEEDOR_RFC}}' => esc($hdr['licTradNum']),
            '{{PROVEEDOR_CALLE}}' => esc($hdr['streetB']),
            '{{PROVEEDOR_COLONIA}}' => esc($hdr['blockB']),
            '{{PROVEEDOR_CIUDAD}}' => esc($hdr['cityB']),
            '{{PROVEEDOR_CP}}' => esc($hdr['zipCodeB']),
            '{{ENTREGA_CALLE}}' => esc($hdr['streetS']),
            '{{ENTREGA_COLONIA}}' => esc($hdr['blockS']),
            '{{ENTREGA_CIUDAD}}' => esc($hdr['cityS']),
            '{{ENTREGA_CP}}' => esc($hdr['zipCodeS']),
            '{{USO_CFDI}}' => esc($usoCfdiLabel),
            '{{FOLIO_REQUI}}' => esc($folioRequiStr),
            '{{SOLICITANTE}}' => esc($hdr['solicitante']),
            '{{AUTORIZADOR_REQUI}}' => esc($hdr['autorizadorRequi']),
            '{{FILAS_PARTIDAS}}' => $filasPartidas,
            '{{COMENTARIOS}}' => nl2br(esc($hdr['comments'])),
            '{{SUBTOTAL}}' => '$' . number_format($sumSubTotal, 2),
            '{{IVA}}' => '$' . number_format($sumIva, 2),
            '{{TOTAL}}' => '$' . number_format((float) $hdr['docTotal'], 2),
            '{{MONEDA}}' => esc($hdr['docCur'] ?: 'MXP'),
            '{{FIRMA_COMPRADOR_IMG}}' => $firmaCompradorHtml,
            '{{COMPRADOR_NOMBRE}}' => esc($hdr['comprador']),
            '{{FIRMA_AUTORIZADOR_IMG}}' => $firmaAutorizadorHtml,
            '{{AUTORIZADOR_OC_NOMBRE}}' => esc($hdr['autorizadorOC']),
        ];

        $htmlFinal = strtr($templateHtml, $reemplazos);

        $showWatermark = !$isAuthorized;

        $pdf = new class('P', 'mm', 'LETTER', true, 'UTF-8', false) extends \TCPDF {

            public bool $showUnauthorizedWatermark = false;

            public function Header() {
                if (!$this->showUnauthorizedWatermark) {
                    return;
                }
                $this->SetAlpha(0.28);
                $this->SetTextColor(115, 115, 115);
                $this->SetFont('helvetica', 'I', 44);
                $this->SetXY(12, 145);
                $this->Cell(0, 22, 'NO AUTORIZADO', 0, 0, 'C');
                $this->SetAlpha(1);
                $this->SetTextColor(0, 0, 0);
            }

            public function Footer() {
                $this->SetY(-12);
                $this->SetDrawColor(34, 34, 34);
                $this->SetLineWidth(0.3);
                $this->Line(9, $this->GetY(), $this->getPageWidth() - 9, $this->GetY());
                $this->SetY(-11);
                $this->SetFont('helvetica', '', 7.5);
                $this->Cell(0, 6, 'Page ' . $this->getAliasNumPage() . ' of ' . $this->getAliasNbPages(), 0, 0, 'R');
            }
        };

        $pdf->showUnauthorizedWatermark = $showWatermark;
        $pdf->setPrintHeader(true);
        $pdf->setPrintFooter(true);
        $pdf->SetMargins(9, 9, 9);
        $pdf->SetHeaderMargin(0);
        $pdf->SetFooterMargin(10);
        $pdf->SetAutoPageBreak(true, 16);
        $pdf->SetFont('helvetica', '', 8);
        $pdf->AddPage();
        $pdf->writeHTML($htmlFinal, true, false, true, false, '');

        if (ob_get_length()) {
            ob_end_clean();
        }

        $fileName = preg_replace('/[^A-Za-z0-9_\-]/', '_', 'OC_' . $serieFolio) . '.pdf';
        $pdfBinary = $pdf->Output($fileName, 'S');

        return [
            'pdfBinary' => $pdfBinary,
            'fileName' => $fileName,
            'serieFolio' => $serieFolio,
            'header' => $hdr,
            'lines' => $lines,
            'sumSubTotal' => $sumSubTotal,
            'sumIva' => $sumIva,
            'isAuthorized' => $isAuthorized,
        ];
    }

    /**
     * Ejecuta el Stored Procedure SBO_RP_OrdenCompra en SAP HANA vía ODBC
     * y consulta CANCELED / DocStatus en OPOR como complemento.
     */
    private function fetchPurchaseOrderSPData(int $idEmpresa, int $docEntry): array {
        $conn = $this->connectODBC($idEmpresa);

        try {
            $rs = @odbc_exec($conn, "CALL \"SBO_RP_ORDENCOMPRA\"({$docEntry})");
            if (!$rs) {
                throw new Exception('Error ejecutando SBO_RP_OrdenCompra: ' . odbc_errormsg($conn));
            }

            $rows = [];
            while ($r = odbc_fetch_array($rs)) {
                $rows[] = $r;
            }
            odbc_free_result($rs);

            if (empty($rows)) {
                throw new Exception("SBO_RP_OrdenCompra no devolvió registros para DocEntry {$docEntry}.");
            }

            // Estatus adicional de cancelación desde OPOR
            $canceled = 'N';
            $docStatus = 'O';
            $rsSt = @odbc_exec($conn, "SELECT IFNULL(\"CANCELED\", 'N') AS \"CANCELED\", IFNULL(\"DocStatus\", 'O') AS \"DocStatus\" FROM \"OPOR\" WHERE \"DocEntry\" = {$docEntry} LIMIT 1");
            if ($rsSt && ($rst = odbc_fetch_array($rsSt))) {
                $cancRaw = strtoupper(trim((string) ($rst['CANCELED'] ?? 'N')));
                $canceled = in_array($cancRaw, ['Y', 'C'], true) ? 'Y' : 'N';
                $docStatus = strtoupper(trim((string) ($rst['DocStatus'] ?? 'O')));
                odbc_free_result($rsSt);
            }

            $first = $rows[0];
            $fmtDate = static function ($raw): string {
                $s = trim((string) ($raw ?? ''));
                if ($s === '') {
                    return '';
                }
                $ts = strtotime($s);
                return $ts !== false ? date('d/m/Y', $ts) : $s;
            };

            $header = [
                'docEntry' => (int) ($first['DocEntry'] ?? $docEntry),
                'docNum' => (int) ($first['DocNum'] ?? 0),
                'docDate' => $fmtDate($first['DocDate'] ?? ''),
                'docDueDate' => $fmtDate($first['DocDueDate'] ?? ''),
                'cardCode' => trim($this->toUtf8($first['CardCode'] ?? '')),
                'cardName' => trim($this->toUtf8($first['CardName'] ?? '')),
                'licTradNum' => trim($this->toUtf8($first['LicTradNum'] ?? '')),
                'uAuthorized' => strtoupper(trim((string) ($first['U_Authorized'] ?? 'U'))) ?: 'U',
                'seriesName' => trim($this->toUtf8($first['SeriesName'] ?? '')),
                'bplName' => trim($this->toUtf8($first['BPLName'] ?? '')),
                'bplStreet' => trim($this->toUtf8($first['BPLStreet'] ?? '')),
                'bplStreetNo' => trim($this->toUtf8($first['BPLStreetNo'] ?? '')),
                'bplBuilding' => trim($this->toUtf8($first['BPLBuilding'] ?? '')),
                'bplZipCode' => trim($this->toUtf8($first['BPLZipCode'] ?? '')),
                'bplBlock' => trim($this->toUtf8($first['BPLBlock'] ?? '')),
                'bplCity' => trim($this->toUtf8($first['BPLCity'] ?? '')),
                'bplState' => trim($this->toUtf8($first['BPLState'] ?? '')),
                'streetS' => trim($this->toUtf8($first['StreetS'] ?? '')),
                'blockS' => trim($this->toUtf8($first['BlockS'] ?? '')),
                'buildingS' => trim($this->toUtf8($first['BuildingS'] ?? '')),
                'cityS' => trim($this->toUtf8($first['CityS'] ?? '')),
                'zipCodeS' => trim($this->toUtf8($first['ZipCodeS'] ?? '')),
                'countyS' => trim($this->toUtf8($first['CountyS'] ?? '')),
                'stateS' => trim($this->toUtf8($first['StateS'] ?? '')),
                'countryS' => trim($this->toUtf8($first['CountryS'] ?? '')),
                'streetB' => trim($this->toUtf8($first['StreetB'] ?? '')),
                'blockB' => trim($this->toUtf8($first['BlockB'] ?? '')),
                'buildingB' => trim($this->toUtf8($first['BuildingB'] ?? '')),
                'cityB' => trim($this->toUtf8($first['CityB'] ?? '')),
                'zipCodeB' => trim($this->toUtf8($first['ZipCodeB'] ?? '')),
                'countyB' => trim($this->toUtf8($first['CountyB'] ?? '')),
                'stateB' => trim($this->toUtf8($first['StateB'] ?? '')),
                'countryB' => trim($this->toUtf8($first['CountryB'] ?? '')),
                'compnyName' => trim($this->toUtf8($first['CompnyName'] ?? '')),
                'compnyTaxIdNum' => trim($this->toUtf8($first['CompnyTaxIdNum'] ?? '')),
                'compnyStreet' => trim($this->toUtf8($first['CompnyStreet'] ?? '')),
                'compnyStreetNo' => trim($this->toUtf8($first['CompnyStreetNo'] ?? '')),
                'compnyCity' => trim($this->toUtf8($first['CompnyCity'] ?? '')),
                'compnyZipCode' => trim($this->toUtf8($first['CompnyZipCode'] ?? '')),
                'compnyState' => trim($this->toUtf8($first['CompnyState'] ?? '')),
                'compnyCountry' => trim($this->toUtf8($first['CompnyCountry'] ?? '')),
                'docCur' => trim($this->toUtf8($first['DocCur'] ?? 'MXP')) ?: 'MXP',
                'docTotal' => (float) ($first['DocTotal'] ?? 0),
                'comments' => trim($this->toUtf8($first['Comments'] ?? '')),
                'autorizadorOC' => trim($this->toUtf8($first['AutorizadorOC'] ?? '')),
                'firmaAutorizador' => trim($this->toUtf8($first['FirmaAutorizador'] ?? '')),
                'comprador' => trim($this->toUtf8($first['Comprador'] ?? '')),
                'firmaComprador' => trim($this->toUtf8($first['FirmaComprador'] ?? '')),
                'folioRequi' => (int) ($first['FolioRequi'] ?? 0),
                'solicitante' => trim($this->toUtf8($first['Solicitante'] ?? '')),
                'autorizadorRequi' => trim($this->toUtf8($first['AutorizadorRequi'] ?? '')),
                'usoCFDI' => trim($this->toUtf8($first['UsoCFDI'] ?? '')),
                'canceled' => $canceled,
                'docStatus' => $docStatus,
            ];

            $lines = [];
            foreach ($rows as $row) {
                $lines[] = [
                    'itemCode' => trim($this->toUtf8($row['ItemCode'] ?? '')),
                    'dscription' => trim($this->toUtf8($row['Dscription'] ?? '')),
                    'quantity' => (float) ($row['Quantity'] ?? 0),
                    'price' => (float) ($row['Price'] ?? 0),
                    'lineTotal' => (float) ($row['LineTotal'] ?? 0),
                    'vatSum' => (float) ($row['VatSum'] ?? 0),
                    'uomCode' => trim($this->toUtf8($row['UomCode'] ?? 'PIEZA')),
                ];
            }

            return [
                'header' => $header,
                'lines' => $lines,
            ];
        } finally {
            odbc_close($conn);
        }
    }

    private function formatUsoCfdiLabel(string $code): string {
        $code = strtoupper(trim($code));
        if ($code === '') {
            return '';
        }
        $map = [
            'G01' => 'G01 - Adquisición de mercancías',
            'G02' => 'G02 - Devoluciones, descuentos o bonificaciones',
            'G03' => 'G03 - Gastos en general',
            'I01' => 'I01 - Construcciones',
            'I02' => 'I02 - Mobiliario y equipo de oficina por inversiones',
            'I03' => 'I03 - Equipo de transporte',
            'I04' => 'I04 - Equipo de cómputo y accesorios',
            'I05' => 'I05 - Dados, troqueles, moldes, matrices y herramental',
            'I06' => 'I06 - Comunicaciones telefónicas',
            'I07' => 'I07 - Comunicaciones satelitales',
            'I08' => 'I08 - Otra maquinaria y equipo',
            'S01' => 'S01 - Sin efectos fiscales',
        ];
        return $map[$code] ?? $code;
    }

    private function cargarPlantillaOrdenCompra(string $fileName): string {
        $clean = basename($fileName);
        if (!preg_match('/^[a-zA-Z0-9_\-\.]+\.html$/', $clean)) {
            return '';
        }

        $path = WRITEPATH . 'templates/purchase_orders_sap/' . $clean;
        if (!is_file($path)) {
            return '';
        }

        $content = (string) file_get_contents($path);
        if (preg_match('/<\?(php|=)?|<script\b/i', $content)) {
            return '';
        }

        return $content;
    }

    // =========================================================================
    // 9. ENVÍO POR CORREO ELECTRÓNICO (MISMO FUNCIONAMIENTO QUE FACTURAS SAP)
    // =========================================================================

    /**
     * Precarga los correos del proveedor (OPOR.U_Email, OCRD.E_Mail y contactos OCPR)
     * y metadatos de la Orden de Compra para el modal "Envío Correo".
     */
    public function getOrderEmailsAjax() {
        try {
            $idUser = (int) user()->id;
            $empresas = $this->empresa->mdlEmpresasPorUsuario($idUser);
            $empresasID = count($empresas) === 0 ? [0] : array_map('intval', array_column($empresas, 'id'));

            $idOrder = (int) ($this->request->getPost('idOrder') ?? 0);
            $idEmpresa = (int) ($this->request->getPost('idEmpresa') ?? 0);
            $sapDocEntry = (int) ($this->request->getPost('sapDocEntry') ?? 0);

            if ($idOrder > 0) {
                $local = $this->purchaseOrdersModel->find($idOrder);
                if (!$local) {
                    throw new Exception('Orden de Compra local no encontrada.');
                }
                $idEmpresa = (int) ($local['idEmpresa'] ?? $idEmpresa);
                $sapDocEntry = (int) ($local['sapDocEntry'] ?? $sapDocEntry);
            }

            if ($idEmpresa <= 0 || !in_array($idEmpresa, $empresasID, true) || $sapDocEntry <= 0) {
                throw new Exception('Documento inválido o sin acceso a la empresa.');
            }

            $conn = $this->connectODBC($idEmpresa);
            $emails = [];
            $info = [];

            try {
                $rs = odbc_exec($conn, "
                    SELECT
                        O.\"DocEntry\",
                        O.\"DocNum\",
                        IFNULL(N.\"SeriesName\", '') AS \"SeriesName\",
                        IFNULL(O.\"CardCode\", '') AS \"CardCode\",
                        IFNULL(O.\"CardName\", '') AS \"CardName\",
                        IFNULL(O.\"U_Authorized\", 'U') AS \"U_Authorized\",
                        IFNULL(O.\"U_Email\", '') AS \"OrderEmail\",
                        IFNULL(C.\"E_Mail\", '') AS \"VendorEmail\",
                        IFNULL(O.\"DocCur\", 'MXP') AS \"DocCur\",
                        CASE WHEN IFNULL(O.\"DocCur\", 'MXP') = 'MXP' THEN IFNULL(O.\"DocTotal\", 0) ELSE IFNULL(O.\"DocTotalFC\", 0) END AS \"DocTotal\",
                        TO_VARCHAR(O.\"DocDate\", 'DD/MM/YYYY') AS \"DocDate\"
                    FROM \"OPOR\" O
                    LEFT JOIN \"NNM1\" N ON N.\"Series\" = O.\"Series\"
                    LEFT JOIN \"OCRD\" C ON C.\"CardCode\" = O.\"CardCode\"
                    WHERE O.\"DocEntry\" = {$sapDocEntry}
                    LIMIT 1
                ");
                $row = $rs ? odbc_fetch_array($rs) : null;
                if ($rs) {
                    odbc_free_result($rs);
                }

                if (!$row) {
                    throw new Exception("No se encontró la Orden de Compra DocEntry {$sapDocEntry} en SAP.");
                }

                $cardCode = trim($this->toUtf8($row['CardCode'] ?? ''));
                $seriesName = trim($this->toUtf8($row['SeriesName'] ?? ''));
                $docNum = (int) ($row['DocNum'] ?? 0);
                $serieFolio = ($seriesName !== '' ? ($seriesName . '-') : '') . $docNum;

                $info = [
                    'idEmpresa' => $idEmpresa,
                    'sapDocEntry' => $sapDocEntry,
                    'docNum' => $docNum,
                    'serieFolio' => $serieFolio,
                    'cardCode' => $cardCode,
                    'cardName' => trim($this->toUtf8($row['CardName'] ?? '')),
                    'uAuthorized' => strtoupper(trim((string) ($row['U_Authorized'] ?? 'U'))) ?: 'U',
                    'docCur' => trim($this->toUtf8($row['DocCur'] ?? 'MXP')),
                    'docTotal' => round((float) ($row['DocTotal'] ?? 0), 2),
                    'docDate' => trim((string) ($row['DocDate'] ?? '')),
                ];

                // Recolectar correos: OPOR.U_Email -> OCRD.E_Mail -> OCPR.E_MailL
                $rawCandidates = [
                    trim($this->toUtf8($row['OrderEmail'] ?? '')),
                    trim($this->toUtf8($row['VendorEmail'] ?? '')),
                ];

                if ($cardCode !== '') {
                    $codeEsc = str_replace("'", "''", $cardCode);
                    $rsCnt = @odbc_exec($conn, "
                        SELECT IFNULL(\"E_MailL\", '') AS \"Mail\"
                        FROM \"OCPR\"
                        WHERE \"CardCode\" = '{$codeEsc}'
                          AND \"Active\" = 'Y'
                          AND IFNULL(TRIM(\"E_MailL\"), '') <> ''
                    ");
                    if ($rsCnt) {
                        while ($rc = odbc_fetch_array($rsCnt)) {
                            $rawCandidates[] = trim($this->toUtf8($rc['Mail'] ?? ''));
                        }
                        odbc_free_result($rsCnt);
                    }
                }

                $emails = $this->extractValidEmails($rawCandidates);
            } finally {
                odbc_close($conn);
            }

            return $this->response->setJSON([
                        'error' => false,
                        'info' => $info,
                        'emails' => $emails,
                        'token' => csrf_hash(),
            ]);
        } catch (Throwable $e) {
            return $this->response->setJSON([
                        'error' => true,
                        'message' => $e->getMessage(),
                        'emails' => [],
                        'token' => csrf_hash(),
            ]);
        }
    }

    /**
     * Genera el PDF de la Orden de Compra (con firma si U_Authorized='Y' o marca NO AUTORIZADO)
     * y lo envía por correo usando la configuración de la empresa emisora.
     */
    public function sendOrderEmailAjax() {
        $tmpPdfPath = '';

        try {
            if (!$this->canSendEmail()) {
                throw new Exception('No tienes permiso para enviar Órdenes de Compra por correo.');
            }

            $idOrder = (int) ($this->request->getPost('idOrder') ?? 0);
            $idEmpresa = (int) ($this->request->getPost('idEmpresa') ?? 0);
            $sapDocEntry = (int) ($this->request->getPost('sapDocEntry') ?? 0);
            $emailsInput = $this->request->getPost('emails');
            $destinatarios = $this->extractValidEmails($emailsInput);

            if (empty($destinatarios)) {
                throw new Exception('Debes ingresar al menos un correo electrónico válido.');
            }

            $uid = (int) user()->id;
            $authEmps = $this->empresa->mdlEmpresasPorUsuario($uid);
            $authEmpIds = count($authEmps) === 0 ? [0] : array_map('intval', array_column($authEmps, 'id'));

            $localOrder = null;
            if ($idOrder > 0) {
                $localOrder = $this->purchaseOrdersModel
                        ->whereIn('idEmpresa', $authEmpIds)
                        ->where('id', $idOrder)
                        ->first();
                if (!$localOrder) {
                    throw new Exception('Orden de Compra no encontrada o sin acceso.');
                }
                if ((int) ($localOrder['sapSynced'] ?? 0) !== 1 || (int) ($localOrder['sapDocEntry'] ?? 0) <= 0) {
                    throw new Exception('Solo se pueden enviar por correo Órdenes de Compra sincronizadas en SAP.');
                }
                $idEmpresa = (int) ($localOrder['idEmpresa'] ?? 1);
                $sapDocEntry = (int) $localOrder['sapDocEntry'];
            } else {
                if ($idEmpresa <= 0 || !in_array($idEmpresa, $authEmpIds, true) || $sapDocEntry <= 0) {
                    throw new Exception('Documento inválido o sin acceso a la empresa.');
                }
                $localOrder = $this->purchaseOrdersModel
                        ->where('idEmpresa', $idEmpresa)
                        ->where('sapDocEntry', $sapDocEntry)
                        ->first();
            }

            $datosEmpresa = $this->empresa->find($idEmpresa) ?: [];
            if (empty($datosEmpresa)) {
                throw new Exception('No se encontró la configuración de la empresa emisora.');
            }

            // 1) Generar PDF de la Orden de Compra
            $built = $this->buildPurchaseOrderPdfBinary($idEmpresa, $sapDocEntry);
            $hdr = $built['header'];

            $cacheDir = WRITEPATH . 'cache/';
            if (!is_dir($cacheDir)) {
                @mkdir($cacheDir, 0775, true);
            }
            $tmpPdfPath = $cacheDir . 'mail_' . uniqid('oc_', true) . '_' . $built['fileName'];
            if (file_put_contents($tmpPdfPath, $built['pdfBinary']) === false) {
                throw new Exception('No se pudo preparar el archivo PDF temporal para envío.');
            }

            // 2) Configurar servicio Email desde EmpresasModel / Config\Email
            $mailCtx = $this->configureCompanyEmail($datosEmpresa);
            $email = $mailCtx['service'];

            if ($mailCtx['fromEmail'] === '' || !filter_var($mailCtx['fromEmail'], FILTER_VALIDATE_EMAIL)) {
                throw new Exception('La empresa emisora no tiene un correo electrónico válido configurado (correoElectronico).');
            }

            $emisorNombre = $hdr['compnyName'] ?: ($datosEmpresa['razonSocial'] ?? ($datosEmpresa['nombre'] ?? ''));
            $asunto = sprintf('Orden de Compra %s - %s', $built['serieFolio'], $emisorNombre);
            $estatusAut = $built['isAuthorized'] ? 'AUTORIZADA' : 'NO AUTORIZADA';

            $bodyHtml = '<div style="font-family: Arial, Helvetica, sans-serif; font-size: 14px; color: #333333; line-height: 1.5;">'
                    . '<p>Estimado proveedor <strong>' . esc($hdr['cardName']) . '</strong>,</p>'
                    . '<p>Adjunto encontrará nuestra <strong>Orden de Compra ' . esc($built['serieFolio']) . '</strong>.</p>'
                    . '<table style="border-collapse: collapse; margin: 12px 0; font-size: 13px;">'
                    . '<tr><td style="padding: 4px 12px 4px 0; font-weight: bold;">Empresa:</td><td>' . esc($emisorNombre) . ' (' . esc($hdr['compnyTaxIdNum']) . ')</td></tr>'
                    . '<tr><td style="padding: 4px 12px 4px 0; font-weight: bold;">Folio OC:</td><td>' . esc($built['serieFolio']) . '</td></tr>'
                    . '<tr><td style="padding: 4px 12px 4px 0; font-weight: bold;">Sucursal:</td><td>' . esc($hdr['bplName']) . '</td></tr>'
                    . '<tr><td style="padding: 4px 12px 4px 0; font-weight: bold;">Fecha:</td><td>' . esc($hdr['docDate']) . '</td></tr>'
                    . '<tr><td style="padding: 4px 12px 4px 0; font-weight: bold;">Fecha Entrega:</td><td>' . esc($hdr['docDueDate']) . '</td></tr>'
                    . '<tr><td style="padding: 4px 12px 4px 0; font-weight: bold;">Total:</td><td>$' . number_format((float) $hdr['docTotal'], 2) . ' ' . esc($hdr['docCur']) . '</td></tr>'
                    . ($hdr['comprador'] !== '' ? '<tr><td style="padding: 4px 12px 4px 0; font-weight: bold;">Comprador:</td><td>' . esc($hdr['comprador']) . '</td></tr>' : '')
                    . '<tr><td style="padding: 4px 12px 4px 0; font-weight: bold;">Estatus:</td><td><strong>' . esc($estatusAut) . '</strong></td></tr>'
                    . '</table>'
                    . ($hdr['comments'] !== '' ? '<p style="font-size: 13px;"><strong>Observaciones:</strong> ' . nl2br(esc($hdr['comments'])) . '</p>' : '')
                    . '<p style="font-size: 12px; color: #666666;">Este correo fue generado automáticamente desde el sistema. Favor de confirmar recepción con el comprador asignado.</p>'
                    . '</div>';

            $email->setTo($destinatarios);
            $email->setSubject($asunto);
            $email->setMessage($bodyHtml);
            $email->attach($tmpPdfPath, 'attachment', $built['fileName']);

            if (!$email->send(false)) {
                $debugInfo = strip_tags((string) $email->printDebugger(['headers', 'subject']));
                log_message('error', 'PurchaseOrdersSAPController::sendOrderEmailAjax -> ' . $debugInfo);
                throw new Exception('No se pudo enviar el correo: ' . mb_substr(trim($debugInfo), 0, 300));
            }

            // 3) Marcar U_MailSend = 'Y' en SAP vía Service Layer (si la OC está abierta y editable)
            if (($hdr['docStatus'] ?? 'O') === 'O' && ($hdr['canceled'] ?? 'N') !== 'Y') {
                try {
                    $this->requestServiceLayer($idEmpresa, 'PATCH', "PurchaseOrders({$sapDocEntry})", [
                        'U_MailSend' => 'Y',
                    ]);
                } catch (Throwable $ignoreSl) {
                    log_message('warning', "PurchaseOrdersSAPController::sendOrderEmailAjax -> No se pudo actualizar U_MailSend en DocEntry {$sapDocEntry}: " . $ignoreSl->getMessage());
                }
            }

            // 4) Actualizar registro local si existe y registrar en bitácora
            $destStr = implode(', ', $destinatarios);

            if ($localOrder) {
                $this->purchaseOrdersModel->update((int) $localOrder['id'], [
                    'mailSent' => 1,
                    'lastMailSentAt' => date('Y-m-d H:i:s'),
                    'emailProveedor' => mb_substr($destStr, 0, 255),
                ]);
            }

            $this->orderLogModel->record([
                'idOrder' => (int) ($localOrder['id'] ?? 0),
                'uuidOrder' => $localOrder['UUID'] ?? null,
                'idEmpresa' => $idEmpresa,
                'sapDocEntry' => $sapDocEntry,
                'sapDocNum' => (int) ($hdr['docNum'] ?? 0),
                'action' => 'SEND_EMAIL',
                'description' => "Orden de Compra {$built['serieFolio']} ({$estatusAut}) enviada por correo a: {$destStr}",
                'changes' => [
                    'destinatarios' => $destinatarios,
                    'archivo' => $built['fileName'],
                    'autorizada' => $built['isAuthorized'] ? 'SI' : 'NO',
                ],
            ]);

            $this->log->save([
                'description' => "Orden de Compra {$built['serieFolio']} enviada por correo a {$destStr}",
                'user' => (string) user()->username,
            ]);

            return $this->response->setJSON([
                        'error' => false,
                        'message' => "Orden de Compra {$built['serieFolio']} enviada correctamente (PDF) a: {$destStr}",
                        'token' => csrf_hash(),
            ]);
        } catch (Throwable $e) {
            return $this->response->setJSON([
                        'error' => true,
                        'message' => $e->getMessage(),
                        'token' => csrf_hash(),
            ]);
        } finally {
            if ($tmpPdfPath !== '' && is_file($tmpPdfPath)) {
                @unlink($tmpPdfPath);
            }
        }
    }

    // =========================================================================
    // 10. LOG DE MODIFICACIONES (MARIADB + ADOC DE SAP) Y MAPA DE RELACIONES
    // =========================================================================

    public function getOrderLogsAjax() {
        try {
            $idOrder = (int) ($this->request->getPost('idOrder') ?? 0);
            $idEmpresa = (int) ($this->request->getPost('idEmpresa') ?? 0);
            $sapDocEntry = (int) ($this->request->getPost('sapDocEntry') ?? 0);

            if ($idOrder > 0) {
                $order = $this->purchaseOrdersModel->find($idOrder);
                if ($order) {
                    $idEmpresa = (int) ($order['idEmpresa'] ?? $idEmpresa);
                    $sapDocEntry = (int) ($order['sapDocEntry'] ?? $sapDocEntry);
                }
            }

            $logBuilder = $this->orderLogModel->builder();
            $logBuilder->groupStart();
            if ($idOrder > 0) {
                $logBuilder->where('idOrder', $idOrder);
            }
            if ($sapDocEntry > 0 && $idEmpresa > 0) {
                if ($idOrder > 0) {
                    $logBuilder->orGroupStart()
                            ->where('idEmpresa', $idEmpresa)
                            ->where('sapDocEntry', $sapDocEntry)
                            ->groupEnd();
                } else {
                    $logBuilder->where('idEmpresa', $idEmpresa)->where('sapDocEntry', $sapDocEntry);
                }
            }
            $logBuilder->groupEnd();

            $localLogs = ($idOrder > 0 || ($sapDocEntry > 0 && $idEmpresa > 0)) ? $logBuilder->orderBy('id', 'DESC')->get()->getResultArray() : [];

            foreach ($localLogs as &$l) {
                $l['changes'] = !empty($l['changes_json']) ? json_decode($l['changes_json'], true) : null;
            }
            unset($l);

            $sapHistory = [];
            if ($idEmpresa > 0 && $sapDocEntry > 0) {
                try {
                    $conn = $this->connectODBC($idEmpresa);
                    $sqlHist = "
                        SELECT
                            A.\"LogInstanc\",
                            TO_VARCHAR(A.\"UpdateDate\", 'YYYY-MM-DD') AS \"UpdateDate\",
                            A.\"UpdateTS\",
                            A.\"DocStatus\",
                            CASE WHEN IFNULL(A.\"DocCur\", 'MXP') = 'MXP' THEN IFNULL(A.\"DocTotal\", 0) ELSE IFNULL(A.\"DocTotalFC\", 0) END AS \"DocTotal\",
                            IFNULL(A.\"DocCur\", 'MXP') AS \"DocCur\",
                            A.\"Comments\",
                            COALESCE(U.\"U_NAME\", CAST(A.\"UserSign2\" AS NVARCHAR(30))) AS \"UsuarioSAP\"
                        FROM \"ADOC\" A
                        LEFT JOIN \"OUSR\" U ON U.\"USERID\" = A.\"UserSign2\"
                        WHERE A.\"ObjType\" = '22'
                          AND A.\"DocEntry\" = {$sapDocEntry}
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
                                'moneda' => trim($this->toUtf8($row['DocCur'] ?? 'MXP')),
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

    /**
     * Construye el Mapa de Relaciones de Compras en SAP HANA:
     * OPRQ (1470000113) -> OPQT (540000006) -> OPOR (22) -> OPDN (20) -> ORPD (21) -> OPCH (18) -> ORPC (19) -> OVPM (46)
     */
    public function getRelationshipMapAjax() {
        try {
            $idOrder = (int) ($this->request->getPost('idOrder') ?? 0);
            $idEmpresa = (int) ($this->request->getPost('idEmpresa') ?? 0);
            $sapDocEntry = (int) ($this->request->getPost('sapDocEntry') ?? 0);

            $order = null;
            if ($idOrder > 0) {
                $order = $this->purchaseOrdersModel->find($idOrder);
                if (!$order) {
                    throw new Exception('Orden de Compra no encontrada.');
                }
                $idEmpresa = (int) ($order['idEmpresa'] ?? 1);
                $sapDocEntry = (int) ($order['sapDocEntry'] ?? 0);
            }

            $nodes = [];
            $edges = [];

            if ($sapDocEntry <= 0) {
                if (!$order) {
                    throw new Exception('No se recibió un documento válido.');
                }
                $localId = 'LOCAL_OPOR_' . $order['id'];
                if (!empty($order['baseEntry'])) {
                    $bType = (int) ($order['baseType'] ?? 1470000113);
                    $bKey = ($bType === 540000006 ? 'OPQT_' : 'OPRQ_') . $order['baseEntry'];
                    $nodes[$bKey] = [
                        'id' => $bKey,
                        'group' => $bType === 540000006 ? 'Oferta de Compra' : 'Requisición (OPRQ)',
                        'objType' => $bType,
                        'docEntry' => (int) $order['baseEntry'],
                        'docNum' => (string) ($order['baseDocNum'] ?: $order['baseEntry']),
                        'fecha' => '',
                        'total' => 0,
                        'moneda' => (string) ($order['moneda'] ?? 'MXP'),
                        'status' => 'Base',
                        'color' => '#17a2b8',
                    ];
                    $edges[] = ['from' => $bKey, 'to' => $localId, 'label' => 'Copiar de'];
                }

                $nodes[$localId] = [
                    'id' => $localId,
                    'group' => 'Orden de Compra (Borrador)',
                    'objType' => 22,
                    'docEntry' => (int) $order['id'],
                    'docNum' => 'BOR-' . $order['codigo'],
                    'fecha' => (string) ($order['fecha'] ?? ''),
                    'total' => (float) ($order['total'] ?? 0),
                    'moneda' => (string) ($order['moneda'] ?? 'MXP'),
                    'status' => 'Local',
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

            $conn = $this->connectODBC($idEmpresa);
            try {
                // 1. Orden de Compra actual (OPOR)
                $rsPo = odbc_exec($conn, "
                    SELECT \"DocEntry\", \"DocNum\", TO_VARCHAR(\"DocDate\", 'YYYY-MM-DD') AS \"DocDate\",
                           IFNULL(\"DocCur\", 'MXP') AS \"DocCur\", IFNULL(\"DocRate\", 1) AS \"DocRate\",
                           IFNULL(\"DocTotal\", 0) AS \"DocTotal\", IFNULL(\"DocTotalFC\", 0) AS \"DocTotalFC\",
                           \"DocStatus\", \"CANCELED\", IFNULL(\"U_Authorized\", 'U') AS \"U_Authorized\"
                    FROM \"OPOR\" WHERE \"DocEntry\" = {$sapDocEntry} LIMIT 1
                ");
                $poRow = $rsPo ? odbc_fetch_array($rsPo) : null;
                if ($rsPo) {
                    odbc_free_result($rsPo);
                }

                $poCur = trim($this->toUtf8($poRow['DocCur'] ?? 'MXP'));
                $poTotal = ($poCur === 'MXP') ? (float) ($poRow['DocTotal'] ?? 0) : (float) ($poRow['DocTotalFC'] ?? 0);
                $poAuth = strtoupper(trim((string) ($poRow['U_Authorized'] ?? 'U'))) === 'Y' ? 'Autorizada' : 'No Aut.';

                $poNodeId = 'OPOR_' . $sapDocEntry;
                $nodes[$poNodeId] = [
                    'id' => $poNodeId,
                    'group' => 'Orden de Compra',
                    'objType' => 22,
                    'docEntry' => $sapDocEntry,
                    'docNum' => (string) ($poRow['DocNum'] ?? $sapDocEntry),
                    'fecha' => trim((string) ($poRow['DocDate'] ?? '')),
                    'total' => round($poTotal, 2),
                    'totalMXP' => round((float) ($poRow['DocTotal'] ?? 0), 2),
                    'moneda' => $poCur,
                    'tipoCambio' => round((float) ($poRow['DocRate'] ?? 1), 4),
                    'status' => (($poRow['CANCELED'] ?? 'N') === 'Y') ? 'Cancelado' : (($poRow['DocStatus'] ?? 'O') === 'C' ? "Cerrado ({$poAuth})" : "Abierto ({$poAuth})"),
                    'color' => '#a82020',
                    'current' => true,
                ];

                // 2. Documentos Base: Oferta de Compra (OPQT / 540000006) y Requisición (OPRQ / 1470000113)
                $pqtEntries = [];
                $rsPqt = @odbc_exec($conn, "
                    SELECT DISTINCT Q.\"DocEntry\", Q.\"DocNum\", TO_VARCHAR(Q.\"DocDate\", 'YYYY-MM-DD') AS \"DocDate\",
                           IFNULL(Q.\"DocCur\", 'MXP') AS \"DocCur\", IFNULL(Q.\"DocRate\", 1) AS \"DocRate\",
                           IFNULL(Q.\"DocTotal\", 0) AS \"DocTotal\", IFNULL(Q.\"DocTotalFC\", 0) AS \"DocTotalFC\",
                           Q.\"DocStatus\", Q.\"CANCELED\"
                    FROM \"POR1\" P1
                    INNER JOIN \"OPQT\" Q ON Q.\"DocEntry\" = P1.\"BaseEntry\"
                    WHERE P1.\"DocEntry\" = {$sapDocEntry} AND P1.\"BaseType\" = 540000006
                ");
                if ($rsPqt) {
                    while ($q = odbc_fetch_array($rsPqt)) {
                        $qEntry = (int) $q['DocEntry'];
                        $pqtEntries[] = $qEntry;
                        $qCur = trim($this->toUtf8($q['DocCur'] ?? 'MXP'));
                        $qTot = ($qCur === 'MXP') ? (float) $q['DocTotal'] : (float) $q['DocTotalFC'];
                        $qId = 'OPQT_' . $qEntry;
                        $nodes[$qId] = [
                            'id' => $qId,
                            'group' => 'Oferta de Compra',
                            'objType' => 540000006,
                            'docEntry' => $qEntry,
                            'docNum' => (string) $q['DocNum'],
                            'fecha' => trim((string) $q['DocDate']),
                            'total' => round($qTot, 2),
                            'totalMXP' => round((float) $q['DocTotal'], 2),
                            'moneda' => $qCur,
                            'tipoCambio' => round((float) ($q['DocRate'] ?? 1), 4),
                            'status' => ($q['CANCELED'] === 'Y') ? 'Cancelado' : ($q['DocStatus'] === 'C' ? 'Cerrado' : 'Abierto'),
                            'color' => '#17a2b8',
                        ];
                        $edges[] = ['from' => $qId, 'to' => $poNodeId, 'label' => 'Oferta -> OC'];
                    }
                    odbc_free_result($rsPqt);
                }

                // Requisición directa desde POR1
                $rsReqDirect = @odbc_exec($conn, "
                    SELECT DISTINCT R.\"DocEntry\", R.\"DocNum\", TO_VARCHAR(R.\"DocDate\", 'YYYY-MM-DD') AS \"DocDate\",
                           IFNULL(R.\"DocCur\", 'MXP') AS \"DocCur\", IFNULL(R.\"DocTotal\", 0) AS \"DocTotal\",
                           R.\"DocStatus\", R.\"CANCELED\", IFNULL(R.\"ReqName\", '') AS \"ReqName\"
                    FROM \"POR1\" P1
                    INNER JOIN \"OPRQ\" R ON R.\"DocEntry\" = P1.\"BaseEntry\"
                    WHERE P1.\"DocEntry\" = {$sapDocEntry} AND P1.\"BaseType\" = 1470000113
                ");
                if ($rsReqDirect) {
                    while ($r = odbc_fetch_array($rsReqDirect)) {
                        $rId = 'OPRQ_' . $r['DocEntry'];
                        $nodes[$rId] = [
                            'id' => $rId,
                            'group' => 'Requisición (OPRQ)',
                            'objType' => 1470000113,
                            'docEntry' => (int) $r['DocEntry'],
                            'docNum' => (string) $r['DocNum'],
                            'fecha' => trim((string) $r['DocDate']),
                            'total' => round((float) $r['DocTotal'], 2),
                            'totalMXP' => round((float) $r['DocTotal'], 2),
                            'moneda' => trim($this->toUtf8($r['DocCur'] ?? 'MXP')),
                            'status' => ($r['CANCELED'] === 'Y') ? 'Cancelado' : ($r['DocStatus'] === 'C' ? 'Cerrado' : 'Abierto'),
                            'color' => '#6f42c1',
                        ];
                        $edges[] = ['from' => $rId, 'to' => $poNodeId, 'label' => 'Requisición -> OC'];
                    }
                    odbc_free_result($rsReqDirect);
                }

                // Requisición ligada a través de Oferta de Compra (PQT1 -> OPRQ)
                if (!empty($pqtEntries)) {
                    $inPqt = implode(',', $pqtEntries);
                    $rsReqViaPqt = @odbc_exec($conn, "
                        SELECT DISTINCT R.\"DocEntry\", R.\"DocNum\", TO_VARCHAR(R.\"DocDate\", 'YYYY-MM-DD') AS \"DocDate\",
                               IFNULL(R.\"DocCur\", 'MXP') AS \"DocCur\", IFNULL(R.\"DocTotal\", 0) AS \"DocTotal\",
                               R.\"DocStatus\", R.\"CANCELED\", L.\"DocEntry\" AS \"PqtEntry\"
                        FROM \"PQT1\" L
                        INNER JOIN \"OPRQ\" R ON R.\"DocEntry\" = L.\"BaseEntry\"
                        WHERE L.\"DocEntry\" IN ({$inPqt}) AND L.\"BaseType\" = 1470000113
                    ");
                    if ($rsReqViaPqt) {
                        while ($r = odbc_fetch_array($rsReqViaPqt)) {
                            $rId = 'OPRQ_' . $r['DocEntry'];
                            $nodes[$rId] = [
                                'id' => $rId,
                                'group' => 'Requisición (OPRQ)',
                                'objType' => 1470000113,
                                'docEntry' => (int) $r['DocEntry'],
                                'docNum' => (string) $r['DocNum'],
                                'fecha' => trim((string) $r['DocDate']),
                                'total' => round((float) $r['DocTotal'], 2),
                                'totalMXP' => round((float) $r['DocTotal'], 2),
                                'moneda' => trim($this->toUtf8($r['DocCur'] ?? 'MXP')),
                                'status' => ($r['CANCELED'] === 'Y') ? 'Cancelado' : ($r['DocStatus'] === 'C' ? 'Cerrado' : 'Abierto'),
                                'color' => '#6f42c1',
                            ];
                            $edges[] = ['from' => $rId, 'to' => 'OPQT_' . $r['PqtEntry'], 'label' => 'Req -> Oferta'];
                        }
                        odbc_free_result($rsReqViaPqt);
                    }
                }

                // 3. Entradas de Mercancías (OPDN / 20)
                $grpoEntries = [];
                $rsGrpo = @odbc_exec($conn, "
                    SELECT DISTINCT G.\"DocEntry\", G.\"DocNum\", TO_VARCHAR(G.\"DocDate\", 'YYYY-MM-DD') AS \"DocDate\",
                           IFNULL(G.\"DocCur\", 'MXP') AS \"DocCur\", IFNULL(G.\"DocRate\", 1) AS \"DocRate\",
                           IFNULL(G.\"DocTotal\", 0) AS \"DocTotal\", IFNULL(G.\"DocTotalFC\", 0) AS \"DocTotalFC\",
                           G.\"DocStatus\", G.\"CANCELED\"
                    FROM \"PDN1\" G1
                    INNER JOIN \"OPDN\" G ON G.\"DocEntry\" = G1.\"DocEntry\"
                    WHERE G1.\"BaseEntry\" = {$sapDocEntry} AND G1.\"BaseType\" = 22
                ");
                if ($rsGrpo) {
                    while ($g = odbc_fetch_array($rsGrpo)) {
                        $gEntry = (int) $g['DocEntry'];
                        $grpoEntries[] = $gEntry;
                        $gCur = trim($this->toUtf8($g['DocCur'] ?? 'MXP'));
                        $gTot = ($gCur === 'MXP') ? (float) $g['DocTotal'] : (float) $g['DocTotalFC'];
                        $gId = 'OPDN_' . $gEntry;
                        $nodes[$gId] = [
                            'id' => $gId,
                            'group' => 'Entrada Mercancías',
                            'objType' => 20,
                            'docEntry' => $gEntry,
                            'docNum' => (string) $g['DocNum'],
                            'fecha' => trim((string) $g['DocDate']),
                            'total' => round($gTot, 2),
                            'totalMXP' => round((float) $g['DocTotal'], 2),
                            'moneda' => $gCur,
                            'tipoCambio' => round((float) ($g['DocRate'] ?? 1), 4),
                            'status' => ($g['CANCELED'] === 'Y') ? 'Cancelado' : ($g['DocStatus'] === 'C' ? 'Cerrado' : 'Abierto'),
                            'color' => '#007bff',
                        ];
                        $edges[] = ['from' => $poNodeId, 'to' => $gId, 'label' => 'Entrada'];
                    }
                    odbc_free_result($rsGrpo);
                }

                // 4. Devoluciones de Mercancías (ORPD / 21)
                if (!empty($grpoEntries)) {
                    $inGrpo = implode(',', $grpoEntries);
                    $rsRpd = @odbc_exec($conn, "
                        SELECT DISTINCT R.\"DocEntry\", R.\"DocNum\", TO_VARCHAR(R.\"DocDate\", 'YYYY-MM-DD') AS \"DocDate\",
                               IFNULL(R.\"DocCur\", 'MXP') AS \"DocCur\", IFNULL(R.\"DocRate\", 1) AS \"DocRate\",
                               IFNULL(R.\"DocTotal\", 0) AS \"DocTotal\", IFNULL(R.\"DocTotalFC\", 0) AS \"DocTotalFC\",
                               R.\"DocStatus\", R.\"CANCELED\", R1.\"BaseEntry\"
                        FROM \"RPD1\" R1
                        INNER JOIN \"ORPD\" R ON R.\"DocEntry\" = R1.\"DocEntry\"
                        WHERE R1.\"BaseEntry\" IN ({$inGrpo}) AND R1.\"BaseType\" = 20
                    ");
                    if ($rsRpd) {
                        while ($r = odbc_fetch_array($rsRpd)) {
                            $rCur = trim($this->toUtf8($r['DocCur'] ?? 'MXP'));
                            $rTot = ($rCur === 'MXP') ? (float) $r['DocTotal'] : (float) $r['DocTotalFC'];
                            $rId = 'ORPD_' . $r['DocEntry'];
                            $nodes[$rId] = [
                                'id' => $rId,
                                'group' => 'Devolución Compra',
                                'objType' => 21,
                                'docEntry' => (int) $r['DocEntry'],
                                'docNum' => (string) $r['DocNum'],
                                'fecha' => trim((string) $r['DocDate']),
                                'total' => round($rTot, 2),
                                'totalMXP' => round((float) $r['DocTotal'], 2),
                                'moneda' => $rCur,
                                'tipoCambio' => round((float) ($r['DocRate'] ?? 1), 4),
                                'status' => ($r['CANCELED'] === 'Y') ? 'Cancelado' : 'Cerrado',
                                'color' => '#dc3545',
                            ];
                            $edges[] = ['from' => 'OPDN_' . $r['BaseEntry'], 'to' => $rId, 'label' => 'Devolución'];
                        }
                        odbc_free_result($rsRpd);
                    }
                }

                // 5. Facturas de Proveedores (OPCH / 18)
                $pchEntries = [];
                $condPch = "(P1.\"BaseType\" = 22 AND P1.\"BaseEntry\" = {$sapDocEntry})";
                if (!empty($grpoEntries)) {
                    $condPch .= ' OR (P1."BaseType" = 20 AND P1."BaseEntry" IN (' . implode(',', $grpoEntries) . '))';
                }

                $rsPch = @odbc_exec($conn, "
                    SELECT DISTINCT P.\"DocEntry\", P.\"DocNum\", TO_VARCHAR(P.\"DocDate\", 'YYYY-MM-DD') AS \"DocDate\",
                           IFNULL(P.\"DocCur\", 'MXP') AS \"DocCur\", IFNULL(P.\"DocRate\", 1) AS \"DocRate\",
                           IFNULL(P.\"DocTotal\", 0) AS \"DocTotal\", IFNULL(P.\"DocTotalFC\", 0) AS \"DocTotalFC\",
                           P.\"DocStatus\", P.\"CANCELED\", P1.\"BaseType\", P1.\"BaseEntry\"
                    FROM \"PCH1\" P1
                    INNER JOIN \"OPCH\" P ON P.\"DocEntry\" = P1.\"DocEntry\"
                    WHERE {$condPch}
                ");
                if ($rsPch) {
                    while ($inv = odbc_fetch_array($rsPch)) {
                        $iEntry = (int) $inv['DocEntry'];
                        $pchEntries[$iEntry] = $iEntry;
                        $iCur = trim($this->toUtf8($inv['DocCur'] ?? 'MXP'));
                        $iTot = ($iCur === 'MXP') ? (float) $inv['DocTotal'] : (float) $inv['DocTotalFC'];
                        $iId = 'OPCH_' . $iEntry;

                        $nodes[$iId] = [
                            'id' => $iId,
                            'group' => 'Factura Proveedor',
                            'objType' => 18,
                            'docEntry' => $iEntry,
                            'docNum' => (string) $inv['DocNum'],
                            'fecha' => trim((string) $inv['DocDate']),
                            'total' => round($iTot, 2),
                            'totalMXP' => round((float) $inv['DocTotal'], 2),
                            'moneda' => $iCur,
                            'tipoCambio' => round((float) ($inv['DocRate'] ?? 1), 4),
                            'status' => ($inv['CANCELED'] === 'Y') ? 'Cancelado' : ($inv['DocStatus'] === 'C' ? 'Pagada/Cerrada' : 'Abierta'),
                            'color' => '#28a745',
                        ];

                        $fromId = ((int) $inv['BaseType'] === 20) ? ('OPDN_' . $inv['BaseEntry']) : $poNodeId;
                        $edges[] = ['from' => $fromId, 'to' => $iId, 'label' => 'Factura'];
                    }
                    odbc_free_result($rsPch);
                }

                // 6. Notas de Crédito Proveedor (ORPC / 19) y Pagos Efectuados (OVPM / 46)
                if (!empty($pchEntries)) {
                    $inPch = implode(',', $pchEntries);

                    $rsRpc = @odbc_exec($conn, "
                        SELECT DISTINCT C.\"DocEntry\", C.\"DocNum\", TO_VARCHAR(C.\"DocDate\", 'YYYY-MM-DD') AS \"DocDate\",
                               IFNULL(C.\"DocCur\", 'MXP') AS \"DocCur\", IFNULL(C.\"DocRate\", 1) AS \"DocRate\",
                               IFNULL(C.\"DocTotal\", 0) AS \"DocTotal\", IFNULL(C.\"DocTotalFC\", 0) AS \"DocTotalFC\",
                               C.\"CANCELED\", C1.\"BaseEntry\"
                        FROM \"RPC1\" C1
                        INNER JOIN \"ORPC\" C ON C.\"DocEntry\" = C1.\"DocEntry\"
                        WHERE C1.\"BaseType\" = 18 AND C1.\"BaseEntry\" IN ({$inPch})
                    ");
                    if ($rsRpc) {
                        while ($nc = odbc_fetch_array($rsRpc)) {
                            $nCur = trim($this->toUtf8($nc['DocCur'] ?? 'MXP'));
                            $nTot = ($nCur === 'MXP') ? (float) $nc['DocTotal'] : (float) $nc['DocTotalFC'];
                            $ncId = 'ORPC_' . $nc['DocEntry'];
                            $nodes[$ncId] = [
                                'id' => $ncId,
                                'group' => 'Nota Crédito Prov.',
                                'objType' => 19,
                                'docEntry' => (int) $nc['DocEntry'],
                                'docNum' => (string) $nc['DocNum'],
                                'fecha' => trim((string) $nc['DocDate']),
                                'total' => round($nTot, 2),
                                'totalMXP' => round((float) $nc['DocTotal'], 2),
                                'moneda' => $nCur,
                                'tipoCambio' => round((float) ($nc['DocRate'] ?? 1), 4),
                                'status' => ($nc['CANCELED'] === 'Y') ? 'Cancelado' : 'Aplicada',
                                'color' => '#e83e8c',
                            ];
                            $edges[] = ['from' => 'OPCH_' . $nc['BaseEntry'], 'to' => $ncId, 'label' => 'Nota Crédito'];
                        }
                        odbc_free_result($rsRpc);
                    }

                    $rsPay = @odbc_exec($conn, "
                        SELECT DISTINCT P.\"DocEntry\", P.\"DocNum\", TO_VARCHAR(P.\"DocDate\", 'YYYY-MM-DD') AS \"DocDate\",
                               IFNULL(P.\"DocCurr\", 'MXP') AS \"DocCur\", IFNULL(P.\"DocRate\", 1) AS \"DocRate\",
                               IFNULL(V.\"SumApplied\", 0) AS \"SumApplied\", IFNULL(V.\"AppliedFC\", 0) AS \"AppliedFC\",
                               P.\"Canceled\", V.\"DocEntry\" AS \"PchEntry\"
                        FROM \"VPM2\" V
                        INNER JOIN \"OVPM\" P ON P.\"DocEntry\" = V.\"DocNum\"
                        WHERE V.\"InvType\" = 18 AND V.\"DocEntry\" IN ({$inPch})
                    ");
                    if ($rsPay) {
                        while ($p = odbc_fetch_array($rsPay)) {
                            $pCur = trim($this->toUtf8($p['DocCur'] ?? 'MXP'));
                            $pTot = ($pCur === 'MXP') ? (float) $p['SumApplied'] : (float) $p['AppliedFC'];
                            $pId = 'OVPM_' . $p['DocEntry'];
                            $nodes[$pId] = [
                                'id' => $pId,
                                'group' => 'Pago Efectuado',
                                'objType' => 46,
                                'docEntry' => (int) $p['DocEntry'],
                                'docNum' => (string) $p['DocNum'],
                                'fecha' => trim((string) $p['DocDate']),
                                'total' => round($pTot, 2),
                                'totalMXP' => round((float) $p['SumApplied'], 2),
                                'moneda' => $pCur,
                                'tipoCambio' => round((float) ($p['DocRate'] ?? 1), 4),
                                'status' => ($p['Canceled'] === 'Y') ? 'Cancelado' : 'Pagado',
                                'color' => '#20c997',
                            ];
                            $edges[] = ['from' => 'OPCH_' . $p['PchEntry'], 'to' => $pId, 'label' => 'Pago'];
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
    // 11. HELPERS: RUTAS COMPARTIDAS (/mnt/sapfiles), IMÁGENES TCPDF Y CORREO
    // =========================================================================

    /**
     * Resuelve una ruta UNC de Windows (ej. \\192.168.0.191\SAPFiles\Imagenes\firma.png)
     * al punto de montaje Linux (/mnt/sapfiles/Imagenes/firma.png).
     * Devuelve '' si apunta a un directorio vacío o archivo inexistente.
     */
    protected function resolveSapShareFilePath(int $idEmpresa, string $rawPath): string {
        $rawPath = trim($rawPath);
        if ($rawPath === '' || str_ends_with($rawPath, '\\') || str_ends_with($rawPath, '/')) {
            return '';
        }

        if (is_file($rawPath) && is_readable($rawPath)) {
            return $rawPath;
        }

        $cfg = [];
        try {
            $tableSL = $this->serviceLayerModel->table ?? 'sapservicelayer';
            $builder = $this->serviceLayerModel->builder();
            if ($idEmpresa > 0) {
                $this->applyCompanyFilter($builder, $tableSL, $idEmpresa);
            }
            $cfg = $builder->where('deleted_at', null)->get()->getRowArray() ?: [];
        } catch (Throwable $ignore) {
            
        }

        $mountBase = trim((string) ($cfg['xmlMountPath'] ?? ''));
        if ($mountBase === '') {
            $mountBase = trim((string) env('SAP_XML_MOUNT_PATH', '/mnt/sapfiles'));
        }
        if ($mountBase === '') {
            $mountBase = '/mnt/sapfiles';
        }
        $mountBase = rtrim(str_replace('\\', '/', $mountBase), '/');

        $uncPrefix = trim((string) ($cfg['xmlUncPrefix'] ?? ''));
        if ($uncPrefix === '') {
            $uncPrefix = trim((string) env('SAP_XML_UNC_PREFIX', ''));
        }
        $uncPrefix = rtrim(str_replace('\\', '/', $uncPrefix), '/');

        $normPath = str_replace('\\', '/', $rawPath);
        $rel = '';

        if ($uncPrefix !== '' && stripos($normPath, $uncPrefix . '/') === 0) {
            $rel = ltrim(substr($normPath, strlen($uncPrefix) + 1), '/');
        } elseif (preg_match('#^//[^/]+/[^/]+/(.+)$#', $normPath, $m)) {
            $rel = ltrim($m[1], '/');
        } elseif (preg_match('#^[A-Za-z]:/(.+)$#', $normPath, $m)) {
            $rel = ltrim($m[1], '/');
        } else {
            $rel = ltrim($normPath, '/');
        }

        $baseName = basename($normPath);
        if ($baseName === '' || $baseName === '.' || $baseName === '..') {
            return '';
        }

        $candidatos = array_unique(array_filter([
            $rel !== '' ? ($mountBase . '/' . $rel) : '',
            $mountBase . '/Imagenes/' . $baseName,
            $mountBase . '/imagenes/' . $baseName,
            $mountBase . '/' . $baseName,
        ]));

        foreach ($candidatos as $cand) {
            if (is_file($cand) && is_readable($cand)) {
                return $cand;
            }
        }

        // Búsqueda tolerante a mayúsculas/minúsculas dentro de /mnt/sapfiles/Imagenes
        foreach ([$mountBase . '/Imagenes', $mountBase . '/imagenes'] as $imgDir) {
            if (is_dir($imgDir)) {
                $entries = @scandir($imgDir);
                if (is_array($entries)) {
                    foreach ($entries as $entry) {
                        if (strcasecmp($entry, $baseName) === 0) {
                            $full = $imgDir . '/' . $entry;
                            if (is_file($full) && is_readable($full)) {
                                return $full;
                            }
                        }
                    }
                }
            }
        }

        return '';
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

        return $this->convertirImagenParaTCPDF($archivoOrigen, $cachePrefix);
    }

    private function prepararFirmaTCPDF(string $archivoAbsoluto, string $cachePrefix): string {
        if ($archivoAbsoluto === '' || !is_file($archivoAbsoluto) || !is_readable($archivoAbsoluto)) {
            return '';
        }
        return $this->convertirImagenParaTCPDF($archivoAbsoluto, $cachePrefix);
    }

    private function convertirImagenParaTCPDF(string $archivoOrigen, string $cachePrefix): string {
        $publicCacheDir = rtrim(FCPATH, '/\\') . '/images/logo/';
        if (!is_dir($publicCacheDir)) {
            @mkdir($publicCacheDir, 0775, true);
        }

        $destinoJpg = $publicCacheDir . $cachePrefix . '.jpg';

        if (!is_file($destinoJpg) || @filemtime($archivoOrigen) > @filemtime($destinoJpg)) {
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

    /**
     * Extrae, limpia y valida correos desde cadena separada por coma/punto y coma/espacio o arreglo.
     */
    private function extractValidEmails($input): array {
        $parts = [];
        if (is_array($input)) {
            foreach ($input as $item) {
                $parts = array_merge($parts, preg_split('/[\s,;]+/', (string) $item) ?: []);
            }
        } else {
            $parts = preg_split('/[\s,;]+/', (string) $input) ?: [];
        }

        $valid = [];
        foreach ($parts as $p) {
            $clean = trim($p);
            if ($clean !== '' && filter_var($clean, FILTER_VALIDATE_EMAIL)) {
                $valid[strtolower($clean)] = $clean;
            }
        }

        return array_values($valid);
    }

    /**
     * Configura el servicio Email de CodeIgniter 4 usando los datos SMTP de la empresa emisora
     * (EmpresasModel) con respaldo en app/Config/Email.php.
     */
    protected function configureCompanyEmail(array $datosEmpresa): array {
        $emailConfig = config('Email');
        $email = \Config\Services::email();

        $host = trim((string) ($datosEmpresa['host'] ?? $datosEmpresa['smtpHost'] ?? $datosEmpresa['SMTPHost'] ?? $emailConfig->SMTPHost ?? ''));
        $port = (int) ($datosEmpresa['port'] ?? $datosEmpresa['smtpPort'] ?? $datosEmpresa['SMTPPort'] ?? $emailConfig->SMTPPort ?? 587);
        $user = trim((string) ($datosEmpresa['email'] ?? $datosEmpresa['smtpUser'] ?? $datosEmpresa['SMTPUser'] ?? $datosEmpresa['correoElectronico'] ?? $emailConfig->SMTPUser ?? ''));
        $pass = (string) ($datosEmpresa['pass'] ?? $datosEmpresa['smtpPass'] ?? $datosEmpresa['SMTPPass'] ?? $datosEmpresa['contraCorreo'] ?? $emailConfig->SMTPPass ?? '');
        $crypto = strtolower(trim((string) ($datosEmpresa['smptSecurity'] ?? $datosEmpresa['smtpSecurity'] ?? $datosEmpresa['SMTPCrypto'] ?? $emailConfig->SMTPCrypto ?? 'tls')));

        if ($crypto === 'none' || $crypto === 'ninguna') {
            $crypto = '';
        }

        $fromEmail = trim((string) ($datosEmpresa['correoElectronico'] ?? $datosEmpresa['email'] ?? $user ?: ($emailConfig->fromEmail ?? '')));
        $fromName = trim((string) ($datosEmpresa['razonSocial'] ?? $datosEmpresa['nombre'] ?? $emailConfig->fromName ?? 'Compras'));

        $configInit = [
            'protocol' => $host !== '' ? 'smtp' : ($emailConfig->protocol ?? 'mail'),
            'mailType' => 'html',
            'charset' => 'UTF-8',
            'wordWrap' => true,
            'newline' => "\r\n",
            'CRLF' => "\r\n",
        ];

        if ($host !== '') {
            $configInit['SMTPHost'] = $host;
            $configInit['SMTPPort'] = $port > 0 ? $port : 587;
            $configInit['SMTPUser'] = $user;
            $configInit['SMTPPass'] = $pass;
            $configInit['SMTPCrypto'] = $crypto;
            $configInit['SMTPTimeout'] = (int) ($emailConfig->SMTPTimeout ?? 15);
        }

        $email->initialize($configInit);
        $email->clear(true);

        if ($fromEmail !== '' && filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
            $email->setFrom($fromEmail, $fromName);
        }

        return [
            'service' => $email,
            'fromEmail' => $fromEmail,
            'fromName' => $fromName,
        ];
    }

    // =========================================================================
    // 12. CONEXIONES ODBC (SOLO LECTURA) Y SERVICE LAYER (ESCRITURA)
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
