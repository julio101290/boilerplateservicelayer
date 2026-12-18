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
use julio101290\boilerplateservicelayer\Models\PurchaseRequestsSAPModel;
use julio101290\boilerplateservicelayer\Models\PurchaseRequestsSAPLogModel;

class PurchaseRequestsSAPController extends BaseController
{
    use ResponseTrait;

    /** Rol de SAP B1 (OHTY.typeID / HEM6.roleID) correspondiente a Compras */
    private const SAP_ROLE_COMPRAS = -4;

    protected $log;
    protected $empresa;
    protected $sucursales;
    protected $serviceLayerModel;
    protected $users;
    protected $userSapLink;
    protected $employeeSapLink;
    protected $linkSapBranchOffice;
    protected $purchaseRequestsModel;
    protected $requestLogModel;

    public function __construct()
    {
        $this->log                   = new LogModel();
        $this->empresa               = new EmpresasModel();
        $this->sucursales            = new BranchofficesModel();
        $this->serviceLayerModel     = new SapservicelayerModel();
        $this->users                 = new UserModel();
        $this->userSapLink           = new User_sap_linkModel();
        $this->employeeSapLink       = new Employee_sap_linkModel();
        $this->linkSapBranchOffice   = new Link_sap_branchofficeModel();
        $this->purchaseRequestsModel = new PurchaseRequestsSAPModel();
        $this->requestLogModel       = new PurchaseRequestsSAPLogModel();

        helper(['menu', 'utilerias', 'auth']);
    }

    private function applyCompanyFilter($target, string $tableName, $companyVal)
    {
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

    private function canViewAll(): bool
    {
        return has_permission('purchaseRequestsSAP-view-all')
            || has_permission('purchaseRequestsSAP-authorize')
            || has_permission('prauth-permission')
            || has_permission('reqauth-permission')
            || in_groups('super-admin');
    }

    private function canCreateRequest(): bool
    {
        return has_permission('purchaseRequestsSAP-create') || in_groups('super-admin');
    }

    private function canSendToSAP(): bool
    {
        return has_permission('purchaseRequestsSAP-send-sap') || in_groups('super-admin');
    }

    private function canAuthorizeRequest(): bool
    {
        return has_permission('purchaseRequestsSAP-authorize')
            || has_permission('prauth-permission')
            || has_permission('reqauth-permission')
            || in_groups('super-admin');
    }

    // =========================================================================
    // 1. VISTA PRINCIPAL + LISTADO BORRADORES WEB (MARIADB)
    // =========================================================================

    public function index()
    {
        $auth = service('authentication');
        if (!$auth->check()) {
            return redirect()->route('admin');
        }

        $idUser = (int) user()->id;
        $titulos['empresas'] = $this->empresa->mdlEmpresasPorUsuario($idUser);
        $empresasID = count($titulos['empresas']) === 0 ? [0] : array_map('intval', array_column($titulos['empresas'], 'id'));
        $allowedBranches = $this->getAllowedBranchIdsForUser($idUser, $empresasID);
        $canViewAll = $this->canViewAll();

        // DataTable de Borradores / Requisiciones Web (MariaDB)
        if ($this->request->isAJAX()) {
            $request = service('request');
            $draw    = (int) $request->getGet('draw');
            $db      = \Config\Database::connect();

            if (!$db->tableExists('purchase_requests_sap')) {
                return $this->response->setJSON([
                    'draw'            => $draw,
                    'recordsTotal'    => 0,
                    'recordsFiltered' => 0,
                    'data'            => [],
                    'error'           => 'La tabla purchase_requests_sap no existe. Ejecuta php spark migrate --all.',
                ]);
            }

            $start           = (int) $request->getGet('start');
            $length          = (int) $request->getGet('length');
            $searchValue     = trim((string) ($request->getGet('search')['value'] ?? ''));
            $fechaIni        = trim((string) ($request->getGet('fechaInicial') ?? ''));
            $fechaFin        = trim((string) ($request->getGet('fechaFinal') ?? ''));
            $statusFilter    = trim((string) ($request->getGet('status') ?? ''));
            $idEmpresaFilter = (int) ($request->getGet('idEmpresa') ?? 0);

            $orderColumnIndex = (int) ($request->getGet('order')[0]['column'] ?? 0);
            $orderDir = strtolower((string) ($request->getGet('order')[0]['dir'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';

            $columns = [
                'id',
                'codigo',
                'sapDocNum',
                'docType',
                'requesterName',
                'whsCode',
                'nombreAutorizador',
                'total',
                'fecha',
                'fechaNecesaria',
                'authorizedStatus',
                'status',
                'sapSynced',
            ];

            $orderField = $columns[$orderColumnIndex] ?? 'id';

            $builder = $this->purchaseRequestsModel->builder();
            $this->applyCompanyFilter(
                $builder,
                'purchase_requests_sap',
                $idEmpresaFilter > 0 && in_array($idEmpresaFilter, $empresasID, true) ? [$idEmpresaFilter] : $empresasID
            );
            $builder->whereIn('idSucursal', $allowedBranches);
            $builder->where('deleted_at', null);

            if (!$canViewAll) {
                $builder->where('idSolicitanteWeb', $idUser);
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
                    ->orLike('requesterCode', $searchValue)
                    ->orLike('requesterName', $searchValue)
                    ->orLike('departmentName', $searchValue)
                    ->orLike('whsCode', $searchValue)
                    ->orLike('nombreAutorizador', $searchValue)
                    ->orLike('sapDocNum', $searchValue)
                    ->orLike('observaciones', $searchValue)
                    ->groupEnd();
            }

            $recordsFiltered = $builder->countAllResults(false);

            $data = $builder
                ->orderBy($orderField, $orderDir)
                ->limit($length, $start)
                ->get()
                ->getResultArray();

            $data = $this->enrichLocalRequestsWithSAPFlow($data);

            return $this->response->setJSON([
                'draw'            => $draw,
                'recordsTotal'    => $recordsTotal,
                'recordsFiltered' => $recordsFiltered,
                'data'            => $data,
            ]);
        }

        $idEmpresaDefault = (int) ($titulos['empresas'][0]['id'] ?? 1);
        $titulos['idEmpresaDefault'] = $idEmpresaDefault;
        $titulos['sucursalesSAP']    = $this->getUserBranchesWithSAP($idUser, $idEmpresaDefault);
        $titulos['title']            = 'Requisiciones / Solicitudes de Compra SAP';
        $titulos['subtitle']         = 'Consulta OPRQ, Captura Web (Artículo/Servicio), Autorización, PDF y Mapa de Relaciones';
        $titulos['canCreate']        = $this->canCreateRequest();
        $titulos['canSendToSAP']     = $this->canSendToSAP();
        $titulos['canAuthorize']     = $this->canAuthorizeRequest();

        return view('julio101290\boilerplateservicelayer\Views\purchaseRequestsSAP', $titulos);
    }

    /**
     * DataTable server-side EN VIVO directamente contra SAP HANA (OPRQ).
     */
    public function getSapRequestsAjax()
    {
        try {
            $idUser = (int) user()->id;
            $empresas = $this->empresa->mdlEmpresasPorUsuario($idUser);
            $empresasID = count($empresas) === 0 ? [0] : array_map('intval', array_column($empresas, 'id'));

            $idEmpresa = (int) ($this->request->getPost('idEmpresa') ?? ($empresasID[0] ?? 1));
            if (!in_array($idEmpresa, $empresasID, true)) {
                throw new Exception('Sin acceso a la empresa seleccionada.');
            }

            $draw   = (int) ($this->request->getPost('draw') ?? 1);
            $start  = max(0, (int) ($this->request->getPost('start') ?? 0));
            $length = (int) ($this->request->getPost('length') ?? 25);
            if ($length <= 0 || $length > 200) {
                $length = 25;
            }

            $searchValue   = trim((string) ($this->request->getPost('search')['value'] ?? ''));
            $fechaIni      = trim((string) ($this->request->getPost('fechaInicial') ?? ''));
            $fechaFin      = trim((string) ($this->request->getPost('fechaFinal') ?? ''));
            $bplFilter     = (int) ($this->request->getPost('bplIdSAP') ?? 0);
            $statusFilter  = strtoupper(trim((string) ($this->request->getPost('status') ?? 'ALL')));
            $authFilter    = strtoupper(trim((string) ($this->request->getPost('authStatus') ?? 'ALL')));
            $originFilter  = strtoupper(trim((string) ($this->request->getPost('origin') ?? 'ALL')));
            $docTypeFilter = strtoupper(trim((string) ($this->request->getPost('docType') ?? 'ALL')));

            $allowedBranches = $this->getUserBranchesWithSAP($idUser, $idEmpresa);
            $allowedBplIds = array_values(array_unique(array_filter(array_map(fn($b) => (int) ($b['bplIdSAP'] ?? 0), $allowedBranches))));

            // Mapa de Requisiciones sincronizadas desde Web en MariaDB
            $db = \Config\Database::connect();
            $webReqByEntry = [];
            if ($db->tableExists('purchase_requests_sap')) {
                $webRows = $db->table('purchase_requests_sap')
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
                        $webReqByEntry[$de] = [
                            'id'     => (int) ($wr['id'] ?? 0),
                            'codigo' => (int) ($wr['codigo'] ?? 0),
                            'uuid'   => (string) ($wr['UUID'] ?? ''),
                        ];
                    }
                }
            }
            $webDocEntries = array_keys($webReqByEntry);

            $where = ' WHERE 1 = 1 ';

            if (!empty($allowedBplIds)) {
                if ($bplFilter > 0 && in_array($bplFilter, $allowedBplIds, true)) {
                    $where .= " AND R.\"BPLId\" = {$bplFilter} ";
                } else {
                    $where .= ' AND R."BPLId" IN (' . implode(',', $allowedBplIds) . ') ';
                }
            } elseif ($bplFilter > 0) {
                $where .= " AND R.\"BPLId\" = {$bplFilter} ";
            }

            if ($fechaIni !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaIni)) {
                $where .= " AND R.\"DocDate\" >= '{$fechaIni}' ";
            }
            if ($fechaFin !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaFin)) {
                $where .= " AND R.\"DocDate\" <= '{$fechaFin}' ";
            }

            if ($statusFilter === 'O') {
                $where .= " AND R.\"DocStatus\" = 'O' AND IFNULL(R.\"CANCELED\", 'N') = 'N' ";
            } elseif ($statusFilter === 'C') {
                $where .= " AND R.\"DocStatus\" = 'C' AND IFNULL(R.\"CANCELED\", 'N') = 'N' ";
            } elseif ($statusFilter === 'CAN') {
                $where .= " AND IFNULL(R.\"CANCELED\", 'N') IN ('Y', 'C') ";
            }

            if ($authFilter === 'Y') {
                $where .= " AND IFNULL(R.\"U_Authorized\", 'U') = 'Y' ";
            } elseif ($authFilter === 'N') {
                $where .= " AND IFNULL(R.\"U_Authorized\", 'U') = 'N' ";
            } elseif ($authFilter === 'U') {
                $where .= " AND IFNULL(R.\"U_Authorized\", 'U') NOT IN ('Y', 'N') ";
            }

            if (in_array($docTypeFilter, ['I', 'S'], true)) {
                $where .= " AND R.\"DocType\" = '{$docTypeFilter}' ";
            }

            if ($originFilter === 'WEB') {
                if (empty($webDocEntries)) {
                    $where .= ' AND 1 = 0 ';
                } else {
                    $where .= ' AND (' . $this->buildDocEntryInClause('R."DocEntry"', $webDocEntries, false) . ') ';
                }
            } elseif ($originFilter === 'SAP') {
                if (!empty($webDocEntries)) {
                    $where .= ' AND (' . $this->buildDocEntryInClause('R."DocEntry"', $webDocEntries, true) . ') ';
                }
            }

            if (!$this->canViewAll()) {
                $empInfo = $this->resolveLinkedEmployeeInfo($idEmpresa, $idUser);
                $userSap = $this->resolveLinkedSapUserId($idEmpresa, $idUser);
                $ownerConds = [];
                if (!empty($empInfo['empID'])) {
                    $empIdInt = (int) $empInfo['empID'];
                    $ownerConds[] = 'R."OwnerCode" = ' . $empIdInt;
                    $ownerConds[] = "(R.\"ReqType\" = 171 AND R.\"Requester\" = '{$empIdInt}')";
                }
                if ($userSap > 0) {
                    $ownerConds[] = 'R."UserSign" = ' . $userSap;
                    $ownerConds[] = 'R."U_Autorizador" = ' . $userSap;
                }
                $uNameEsc = str_replace("'", "''", (string) user()->username);
                $ownerConds[] = "UPPER(IFNULL(R.\"U_userName\", '')) = UPPER('{$uNameEsc}')";
                $where .= ' AND (' . implode(' OR ', $ownerConds) . ') ';
            }

            $whereSearch = $where;
            if ($searchValue !== '') {
                $esc = str_replace("'", "''", $searchValue);
                $whereSearch .= " AND (
                    CAST(R.\"DocNum\" AS NVARCHAR(30)) LIKE '%{$esc}%'
                    OR CAST(R.\"DocEntry\" AS NVARCHAR(30)) LIKE '%{$esc}%'
                    OR UPPER(IFNULL(N.\"SeriesName\", '')) LIKE UPPER('%{$esc}%')
                    OR UPPER(IFNULL(R.\"Requester\", '')) LIKE UPPER('%{$esc}%')
                    OR UPPER(IFNULL(R.\"ReqName\", '')) LIKE UPPER('%{$esc}%')
                    OR UPPER(IFNULL(D.\"Name\", '')) LIKE UPPER('%{$esc}%')
                    OR UPPER(IFNULL(R.\"U_WhsCode\", '')) LIKE UPPER('%{$esc}%')
                    OR UPPER(IFNULL(W.\"WhsName\", '')) LIKE UPPER('%{$esc}%')
                    OR UPPER(IFNULL(R.\"Comments\", '')) LIKE UPPER('%{$esc}%')
                    OR UPPER(IFNULL(B.\"BPLName\", '')) LIKE UPPER('%{$esc}%')
                    OR UPPER(IFNULL(T8.\"lastName\", '')) LIKE UPPER('%{$esc}%')
                    OR UPPER(IFNULL(R.\"U_NombreEmpleado\", '')) LIKE UPPER('%{$esc}%')
                ) ";
            }

            $orderColIdx = (int) ($this->request->getPost('order')[0]['column'] ?? 0);
            $orderDir = strtolower((string) ($this->request->getPost('order')[0]['dir'] ?? 'desc')) === 'asc' ? 'ASC' : 'DESC';
            $orderCols = [
                0  => 'R."DocEntry"',
                1  => 'R."DocNum"',
                2  => 'R."DocEntry"',
                3  => 'B."BPLName"',
                4  => 'R."U_WhsCode"',
                5  => 'R."ReqName"',
                6  => 'R."DocDate"',
                7  => 'R."ReqDate"',
                8  => 'R."U_NombreEmpleado"',
                9  => 'R."DocTotal"',
                10 => 'R."U_Authorized"',
                11 => 'R."DocStatus"',
            ];
            $orderExpr = $orderCols[$orderColIdx] ?? 'R."DocEntry"';

            $conn = $this->connectODBC($idEmpresa);
            try {
                $baseFrom = "
                    FROM \"OPRQ\" R
                    LEFT JOIN \"NNM1\" N ON N.\"Series\" = R.\"Series\"
                    LEFT JOIN \"OBPL\" B ON B.\"BPLId\" = R.\"BPLId\"
                    LEFT JOIN \"OWHS\" W ON W.\"WhsCode\" = R.\"U_WhsCode\"
                    LEFT JOIN \"OUDP\" D ON D.\"Code\" = R.\"Department\"
                    LEFT JOIN \"OUSR\" T81 ON R.\"U_Autorizador\" = T81.\"USERID\"
                    LEFT JOIN \"OHEM\" T8 ON T81.\"USERID\" = T8.\"userId\"
                    LEFT JOIN \"OHEM\" T9 ON R.\"OwnerCode\" = T9.\"empID\"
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
                            R.\"DocEntry\",
                            R.\"DocNum\",
                            IFNULL(R.\"DocType\", 'I') AS \"DocType\",
                            IFNULL(N.\"SeriesName\", '') AS \"SeriesName\",
                            R.\"BPLId\",
                            IFNULL(B.\"BPLName\", '') AS \"BPLName\",
                            IFNULL(R.\"U_WhsCode\", '') AS \"WhsCode\",
                            IFNULL(W.\"WhsName\", '') AS \"WhsName\",
                            IFNULL(R.\"Requester\", '') AS \"Requester\",
                            IFNULL(R.\"ReqName\", '') AS \"ReqName\",
                            IFNULL(D.\"Name\", '') AS \"DepartmentName\",
                            TO_VARCHAR(R.\"DocDate\", 'YYYY-MM-DD') AS \"DocDate\",
                            TO_VARCHAR(R.\"DocDueDate\", 'YYYY-MM-DD') AS \"DocDueDate\",
                            TO_VARCHAR(R.\"ReqDate\", 'YYYY-MM-DD') AS \"ReqDate\",
                            IFNULL(R.\"DocCur\", 'MXP') AS \"DocCur\",
                            IFNULL(R.\"DocRate\", 1) AS \"DocRate\",
                            CASE WHEN IFNULL(R.\"DocCur\", 'MXP') = 'MXP' THEN IFNULL(R.\"DocTotal\", 0) ELSE IFNULL(R.\"DocTotalFC\", 0) END AS \"DocTotalDisplay\",
                            IFNULL(R.\"DocTotal\", 0) AS \"DocTotalMXP\",
                            IFNULL(R.\"DocStatus\", 'O') AS \"DocStatus\",
                            IFNULL(R.\"CANCELED\", 'N') AS \"CANCELED\",
                            IFNULL(R.\"U_Authorized\", 'U') AS \"U_Authorized\",
                            IFNULL(R.\"U_AuthrzdCmmnt\", '') AS \"U_AuthrzdCmmnt\",
                            IFNULL(R.\"U_Prioridad\", 'Normal') AS \"U_Prioridad\",
                            IFNULL(R.\"U_DocEntryLLS\", 0) AS \"U_DocEntryLLS\",
                            COALESCE(
                                NULLIF(TRIM(IFNULL(T9.\"lastName\", '')), ''),
                                NULLIF(TRIM(IFNULL(T9.\"firstName\", '') || ' ' || IFNULL(T9.\"lastName\", '')), ''),
                                ''
                            ) AS \"Propietario\",
                            COALESCE(
                                NULLIF(TRIM(IFNULL(R.\"U_NombreEmpleado\", '')), ''),
                                NULLIF(TRIM(IFNULL(T8.\"lastName\", '')), ''),
                                ''
                            ) AS \"Autorizador\",
                            IFNULL(R.\"Comments\", '') AS \"Comments\",
                            ROW_NUMBER() OVER (ORDER BY {$orderExpr} {$orderDir}, R.\"DocEntry\" DESC) AS rn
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
                        $webMeta = $webReqByEntry[$de] ?? null;

                        $rows[] = [
                            'idEmpresa'      => $idEmpresa,
                            'DocEntry'       => $de,
                            'DocNum'         => (int) ($r['DocNum'] ?? 0),
                            'DocType'        => strtoupper(trim((string) ($r['DocType'] ?? 'I'))),
                            'SeriesName'     => trim($this->toUtf8($r['SeriesName'] ?? '')),
                            'origin'         => $webMeta !== null ? 'WEB' : 'SAP',
                            'webRequestId'   => $webMeta['id'] ?? 0,
                            'webCodigo'      => $webMeta['codigo'] ?? 0,
                            'webUuid'        => $webMeta['uuid'] ?? '',
                            'BPLId'          => (int) ($r['BPLId'] ?? 0),
                            'BPLName'        => trim($this->toUtf8($r['BPLName'] ?? '')),
                            'WhsCode'        => trim($this->toUtf8($r['WhsCode'] ?? '')),
                            'WhsName'        => trim($this->toUtf8($r['WhsName'] ?? '')),
                            'Requester'      => trim($this->toUtf8($r['Requester'] ?? '')),
                            'ReqName'        => trim($this->toUtf8($r['ReqName'] ?? '')),
                            'DepartmentName' => trim($this->toUtf8($r['DepartmentName'] ?? '')),
                            'DocDate'        => trim((string) ($r['DocDate'] ?? '')),
                            'DocDueDate'     => trim((string) ($r['DocDueDate'] ?? '')),
                            'ReqDate'        => trim((string) ($r['ReqDate'] ?? '')),
                            'DocCur'         => trim($this->toUtf8($r['DocCur'] ?? 'MXP')),
                            'DocRate'        => round((float) ($r['DocRate'] ?? 1), 4),
                            'DocTotal'       => round((float) ($r['DocTotalDisplay'] ?? 0), 2),
                            'DocTotalMXP'    => round((float) ($r['DocTotalMXP'] ?? 0), 2),
                            'DocStatus'      => strtoupper(trim((string) ($r['DocStatus'] ?? 'O'))),
                            'CANCELED'       => in_array($cancRaw, ['Y', 'C'], true) ? 'Y' : 'N',
                            'U_Authorized'   => strtoupper(trim((string) ($r['U_Authorized'] ?? 'U'))) ?: 'U',
                            'U_AuthrzdCmmnt' => trim($this->toUtf8($r['U_AuthrzdCmmnt'] ?? '')),
                            'U_Prioridad'    => trim($this->toUtf8($r['U_Prioridad'] ?? 'Normal')),
                            'U_DocEntryLLS'  => (int) ($r['U_DocEntryLLS'] ?? 0),
                            'Propietario'    => trim($this->toUtf8($r['Propietario'] ?? '')),
                            'Autorizador'    => trim($this->toUtf8($r['Autorizador'] ?? '')),
                            'Comments'       => trim($this->toUtf8($r['Comments'] ?? '')),
                            'quoteNums'      => '',
                            'orderNums'      => '',
                        ];
                    }
                    odbc_free_result($rsData);
                }

                // Enriquecer con Ofertas de Compra (OPQT) y Órdenes de Compra (OPOR) generadas
                if (!empty($docEntries)) {
                    $inList = implode(',', array_map('intval', $docEntries));
                    $flowMap = [];
                    $sqlFlow = "
                        SELECT
                            R.\"DocEntry\" AS \"ReqEntry\",
                            STRING_AGG(DISTINCT CAST(Q.\"DocNum\" AS NVARCHAR(30)), ', ') AS \"QuoteNums\",
                            STRING_AGG(DISTINCT CAST(COALESCE(O1.\"DocNum\", O2.\"DocNum\") AS NVARCHAR(30)), ', ') AS \"OrderNums\"
                        FROM \"OPRQ\" R
                        LEFT JOIN \"PQT1\" Q1 ON Q1.\"BaseEntry\" = R.\"DocEntry\" AND Q1.\"BaseType\" = 1470000113
                        LEFT JOIN \"OPQT\" Q ON Q.\"DocEntry\" = Q1.\"DocEntry\" AND Q.\"CANCELED\" = 'N'
                        LEFT JOIN \"POR1\" P1 ON P1.\"BaseEntry\" = R.\"DocEntry\" AND P1.\"BaseType\" = 1470000113
                        LEFT JOIN \"OPOR\" O1 ON O1.\"DocEntry\" = P1.\"DocEntry\" AND O1.\"CANCELED\" = 'N'
                        LEFT JOIN \"POR1\" P2 ON P2.\"BaseEntry\" = Q.\"DocEntry\" AND P2.\"BaseType\" = 540000006
                        LEFT JOIN \"OPOR\" O2 ON O2.\"DocEntry\" = P2.\"DocEntry\" AND O2.\"CANCELED\" = 'N'
                        WHERE R.\"DocEntry\" IN ({$inList})
                        GROUP BY R.\"DocEntry\"
                    ";
                    $rsFlow = @odbc_exec($conn, $sqlFlow);
                    if ($rsFlow) {
                        while ($fl = odbc_fetch_array($rsFlow)) {
                            $flowMap[(int) $fl['ReqEntry']] = [
                                'quotes' => trim($this->toUtf8($fl['QuoteNums'] ?? '')),
                                'orders' => trim($this->toUtf8($fl['OrderNums'] ?? '')),
                            ];
                        }
                        odbc_free_result($rsFlow);
                    }

                    foreach ($rows as &$row) {
                        $de = (int) $row['DocEntry'];
                        if (isset($flowMap[$de])) {
                            $row['quoteNums'] = $flowMap[$de]['quotes'];
                            $row['orderNums'] = $flowMap[$de]['orders'];
                        }
                    }
                    unset($row);
                }
            } finally {
                odbc_close($conn);
            }

            return $this->response->setJSON([
                'draw'            => $draw,
                'recordsTotal'    => $recordsTotal,
                'recordsFiltered' => $recordsFiltered,
                'data'            => $rows,
                'token'           => csrf_hash(),
            ]);
        } catch (Throwable $e) {
            return $this->response->setJSON([
                'draw'            => (int) ($this->request->getPost('draw') ?? 1),
                'recordsTotal'    => 0,
                'recordsFiltered' => 0,
                'data'            => [],
                'error'           => $e->getMessage(),
                'token'           => csrf_hash(),
            ]);
        }
    }

    private function buildDocEntryInClause(string $columnSql, array $docEntries, bool $negate = false): string
    {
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
     * Sincroniza en lote el estado real en SAP (OPRQ / OPQT / OPOR) de las requisiciones Web.
     */
    private function enrichLocalRequestsWithSAPFlow(array $rows): array
    {
        if (empty($rows)) {
            return $rows;
        }

        $byCompany = [];
        foreach ($rows as $idx => $r) {
            $rows[$idx]['sapDocStatus'] = '';
            $rows[$idx]['sapCanceled']  = (strtoupper((string) ($r['status'] ?? '')) === 'CAN') ? 'Y' : 'N';
            $rows[$idx]['sapQuoteNum']  = '';
            $rows[$idx]['sapOrderNum']  = '';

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
                        R.\"DocEntry\" AS \"ReqEntry\",
                        R.\"DocStatus\" AS \"ReqStatus\",
                        R.\"CANCELED\" AS \"ReqCanceled\",
                        IFNULL(R.\"U_Authorized\", 'U') AS \"AuthStatus\",
                        STRING_AGG(DISTINCT CAST(Q.\"DocNum\" AS NVARCHAR(30)), ', ') AS \"QuoteNums\",
                        STRING_AGG(DISTINCT CAST(COALESCE(O1.\"DocNum\", O2.\"DocNum\") AS NVARCHAR(30)), ', ') AS \"OrderNums\"
                    FROM \"OPRQ\" R
                    LEFT JOIN \"PQT1\" Q1 ON Q1.\"BaseEntry\" = R.\"DocEntry\" AND Q1.\"BaseType\" = 1470000113
                    LEFT JOIN \"OPQT\" Q ON Q.\"DocEntry\" = Q1.\"DocEntry\" AND Q.\"CANCELED\" = 'N'
                    LEFT JOIN \"POR1\" P1 ON P1.\"BaseEntry\" = R.\"DocEntry\" AND P1.\"BaseType\" = 1470000113
                    LEFT JOIN \"OPOR\" O1 ON O1.\"DocEntry\" = P1.\"DocEntry\" AND O1.\"CANCELED\" = 'N'
                    LEFT JOIN \"POR1\" P2 ON P2.\"BaseEntry\" = Q.\"DocEntry\" AND P2.\"BaseType\" = 540000006
                    LEFT JOIN \"OPOR\" O2 ON O2.\"DocEntry\" = P2.\"DocEntry\" AND O2.\"CANCELED\" = 'N'
                    WHERE R.\"DocEntry\" IN ({$inList})
                    GROUP BY R.\"DocEntry\", R.\"DocStatus\", R.\"CANCELED\", R.\"U_Authorized\"
                ";
                $rs = @odbc_exec($conn, $sql);
                if ($rs) {
                    while ($sr = odbc_fetch_array($rs)) {
                        $rEntry  = (int) ($sr['ReqEntry'] ?? 0);
                        $rStatus = trim((string) ($sr['ReqStatus'] ?? 'O'));
                        $rCanc   = in_array(strtoupper(trim((string) ($sr['ReqCanceled'] ?? 'N'))), ['Y', 'C'], true) ? 'Y' : 'N';
                        $rAuth   = strtoupper(trim((string) ($sr['AuthStatus'] ?? 'U'))) ?: 'U';
                        $quotes  = trim($this->toUtf8($sr['QuoteNums'] ?? ''));
                        $orders  = trim($this->toUtf8($sr['OrderNums'] ?? ''));

                        if (isset($entryMap[$rEntry])) {
                            foreach ($entryMap[$rEntry] as $rowIndex) {
                                $rows[$rowIndex]['sapDocStatus']     = $rStatus;
                                $rows[$rowIndex]['sapCanceled']      = $rCanc;
                                $rows[$rowIndex]['authorizedStatus'] = $rAuth;
                                $rows[$rowIndex]['sapQuoteNum']      = $quotes;
                                $rows[$rowIndex]['sapOrderNum']      = $orders;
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
            } elseif (!empty($r['sapOrderNum'])) {
                $newStatus = 'ODC';
            } elseif (!empty($r['sapQuoteNum'])) {
                $newStatus = 'COT';
            } elseif (($r['sapDocStatus'] ?? 'O') === 'C') {
                $newStatus = 'CER';
            }

            if ((int) ($r['id'] ?? 0) > 0 && ($r['status'] !== $newStatus || !empty($r['authorizedStatus']))) {
                $this->purchaseRequestsModel->update((int) $r['id'], [
                    'status'           => $newStatus,
                    'authorizedStatus' => $r['authorizedStatus'] ?? 'U',
                ]);
                $r['status'] = $newStatus;
            }
        }
        unset($r);

        return $rows;
    }

    // =========================================================================
    // 2. FORMULARIO NUEVA / EDITAR REQUISICIÓN DE COMPRA (CAPTURA WEB)
    // =========================================================================

    public function newRequest()
    {
        $auth = service('authentication');
        if (!$auth->check()) {
            return redirect()->route('admin');
        }
        if (!$this->canCreateRequest()) {
            return redirect()->to(base_url('admin/purchaseRequestsSAP'))->with('error', 'No tienes permiso para crear Requisiciones de Compra.');
        }

        $idUser   = (int) user()->id;
        $userName = trim(user()->username . ' ' . (user()->firstname ?? '') . ' ' . (user()->lastname ?? ''));

        $titulos = $this->buildRequestFormData($idUser, $userName);
        $titulos['title']    = 'Nueva Solicitud / Requisición de Compra SAP';
        $titulos['subtitle'] = 'Captura de Solicitud de Compra (OPRQ) - Artículos y Servicios';

        return view('julio101290\boilerplateservicelayer\Views\newPurchaseRequestSAP', $titulos);
    }

    public function editRequest(string $uuid)
    {
        $auth = service('authentication');
        if (!$auth->check()) {
            return redirect()->route('admin');
        }

        $idUser   = (int) user()->id;
        $userName = trim(user()->username . ' ' . (user()->firstname ?? '') . ' ' . (user()->lastname ?? ''));

        $empresas = $this->empresa->mdlEmpresasPorUsuario($idUser);
        $empresasID = count($empresas) === 0 ? [0] : array_map('intval', array_column($empresas, 'id'));
        $allowedBranches = $this->getAllowedBranchIdsForUser($idUser, $empresasID);

        $this->applyCompanyFilter($this->purchaseRequestsModel, 'purchase_requests_sap', $empresasID);
        $this->purchaseRequestsModel->whereIn('idSucursal', $allowedBranches);
        if (!$this->canViewAll()) {
            $this->purchaseRequestsModel->where('idSolicitanteWeb', $idUser);
        }

        $req = $this->purchaseRequestsModel->where('UUID', $uuid)->first();
        if (!$req) {
            return redirect()->to(base_url('admin/purchaseRequestsSAP'))->with('error', 'Requisición no encontrada o sin permiso.');
        }

        $titulos = $this->buildRequestFormData($idUser, $userName, $req);
        $titulos['title']    = 'Requisición #' . $req['codigo'] . (!empty($req['sapDocNum']) ? ' (SAP ' . $req['sapDocNum'] . ')' : '');
        $titulos['subtitle'] = 'Solicitante: ' . ($req['requesterName'] ?: $req['requesterCode']) . ' | Almacén: ' . ($req['whsCode'] ?: '-');

        return view('julio101290\boilerplateservicelayer\Views\newPurchaseRequestSAP', $titulos);
    }

    private function buildRequestFormData(int $idUser, string $userName, ?array $req = null): array
    {
        $empresas    = $this->empresa->mdlEmpresasPorUsuario($idUser);
        $idEmpresa   = $req ? (int) ($req['idEmpresa'] ?? 1) : (int) ($empresas[0]['id'] ?? 1);
        $fechaActual = date('Y-m-d');
        $fechaUnMes  = date('Y-m-d', strtotime('+1 month'));

        $prioridades = [
            ['id' => 'Normal', 'texto' => 'Normal'],
            ['id' => 'Lo antes posible', 'texto' => 'Lo antes posible'],
            ['id' => 'Urgente', 'texto' => 'Urgente'],
        ];

        return [
            'empresas'          => $empresas,
            'idRequest'         => (int) ($req['id'] ?? 0),
            'idEmpresa'         => $idEmpresa,
            'idSucursal'        => (int) ($req['idSucursal'] ?? 0),
            'bplIdSAP'          => (int) ($req['bplIdSAP'] ?? 0),
            'seriesSAP'         => $req['seriesSAP'] ?? '',
            'seriesName'        => $req['seriesName'] ?? '',
            'codigo'            => (int) ($req['codigo'] ?? 1),
            'docType'           => $req['docType'] ?? 'I',
            'reqType'           => 171, // Siempre Empleado (OHEM)
            'requesterCode'     => $req['requesterCode'] ?? '',
            'requesterName'     => $req['requesterName'] ?? '',
            'departmentCode'    => $req['departmentCode'] ?? '',
            'departmentName'    => $req['departmentName'] ?? '',
            'notifyEmail'       => (int) ($req['notifyEmail'] ?? 0),
            'requesterEmail'    => $req['requesterEmail'] ?? '',
            'whsCode'           => $req['whsCode'] ?? '',
            'prioridad'         => $req['prioridad'] ?? 'Normal',
            'docEntryLLS'       => $req['docEntryLLS'] ?? '',
            'idSolicitanteWeb'  => (int) ($req['idSolicitanteWeb'] ?? $idUser),
            'nombreCapturoWeb'  => $req['nombreCapturoWeb'] ?? $userName,
            'ownerCodeSAP'      => $req['ownerCodeSAP'] ?? '',
            'ownerNameSAP'      => $req['ownerNameSAP'] ?? '',
            'autorizadorUserId' => $req['autorizadorUserId'] ?? '',
            'nombreAutorizador' => $req['nombreAutorizador'] ?? '',
            'authorizedStatus'  => $req['authorizedStatus'] ?? 'U',
            'authorizedComment' => $req['authorizedComment'] ?? '',
            'moneda'            => $req['moneda'] ?? 'MXP',
            'tipoCambio'        => $req['tipoCambio'] ?? 1,
            'fecha'             => $req['fecha'] ?? $fechaActual,
            'fechaValidoHasta'  => $req['fechaValidoHasta'] ?? $fechaUnMes,
            'fechaDocumento'    => $req['fechaDocumento'] ?? $fechaActual,
            'fechaNecesaria'    => $req['fechaNecesaria'] ?? $fechaActual,
            'proyecto'          => $req['proyecto'] ?? '',
            'porcIva'           => $req['porcIva'] ?? 16,
            'neto'              => number_format((float) ($req['neto'] ?? 0), 2, '.', ''),
            'impuesto'          => number_format((float) ($req['impuesto'] ?? 0), 2, '.', ''),
            'total'             => number_format((float) ($req['total'] ?? 0), 2, '.', ''),
            'observaciones'     => $req['observaciones'] ?? '',
            'productos'         => !empty($req['productos']) ? json_decode($req['productos'], true) : [],
            'status'            => $req['status'] ?? 'BOR',
            'sapSynced'         => (int) ($req['sapSynced'] ?? 0),
            'sapDocEntry'       => (int) ($req['sapDocEntry'] ?? 0),
            'sapDocNum'         => (int) ($req['sapDocNum'] ?? 0),
            'uuid'              => $req['UUID'] ?? generaUUID(),
            'prioridades'       => $prioridades,
            'canSendToSAP'      => $this->canSendToSAP(),
            'canAuthorize'      => $this->canAuthorizeRequest(),
        ];
    }

    // =========================================================================
    // 3. CONTEXTO DE USUARIO, SUCURSALES, SERIES OPRQ (1470000113), ALMACENES Y CATÁLOGOS
    // =========================================================================

    public function getUserContextAjax()
    {
        try {
            $idUser     = (int) user()->id;
            $idEmpresa  = (int) ($this->request->getPost('idEmpresa') ?? 0);
            $idSucursal = (int) ($this->request->getPost('idSucursal') ?? 0);

            if ($idEmpresa <= 0) {
                $emps = $this->empresa->mdlEmpresasPorUsuario($idUser);
                $idEmpresa = (int) ($emps[0]['id'] ?? 1);
            }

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

            $almacenes     = $this->getUserWarehouses($idUser, $idEmpresa, $idSucursal);
            $series        = $this->getRequestSeriesSAP($idEmpresa, $bplIdSAP, '1470000113');
            $empInfo       = $this->resolveLinkedEmployeeInfo($idEmpresa, $idUser);
            $requesterInfo = $this->resolveDefaultRequesterSAP($idEmpresa, $idUser, $empInfo);

            // Blindado: si la migración aún no ha corrido, no rompe la carga de sucursales/almacenes
            $nextFolio = 1;
            $db = \Config\Database::connect();
            if ($db->tableExists('purchase_requests_sap')) {
                try {
                    $nextFolio = $this->purchaseRequestsModel->getNextFolio($idEmpresa, $idSucursal);
                } catch (Throwable $ignore) {
                    $nextFolio = 1;
                }
            }

            return $this->response->setJSON([
                'error'         => false,
                'token'         => csrf_hash(),
                'sucursales'    => $sucursales,
                'bplIdSAP'      => $bplIdSAP,
                'almacenes'     => $almacenes,
                'series'        => $series,
                'employeeInfo'  => $empInfo,
                'requesterInfo' => $requesterInfo,
                'nextFolio'     => $nextFolio,
            ]);
        } catch (Throwable $e) {
            return $this->response->setJSON([
                'error'   => true,
                'message' => $e->getMessage(),
                'token'   => csrf_hash(),
            ]);
        }
    }

    public function getCatalogsSAPAjax()
    {
        try {
            $idEmpresa = (int) ($this->request->getPost('idEmpresa') ?? 0);
            $conn = $this->connectODBC($idEmpresa);

            try {
                // Departamentos (OUDP)
                $departamentos = [];
                $rs = @odbc_exec($conn, 'SELECT "Code", "Name" FROM "OUDP" ORDER BY "Name" ASC');
                if ($rs) {
                    while ($r = odbc_fetch_array($rs)) {
                        $departamentos[] = [
                            'id'   => (int) $r['Code'],
                            'text' => trim($this->toUtf8($r['Name'] ?? '')),
                        ];
                    }
                    odbc_free_result($rs);
                }

                // Proyectos (OPRJ)
                $proyectos = [];
                $rs = @odbc_exec($conn, 'SELECT "PrjCode", "PrjName" FROM "OPRJ" WHERE "Active" = \'Y\' ORDER BY "PrjCode" ASC');
                if ($rs) {
                    while ($r = odbc_fetch_array($rs)) {
                        $cod = trim($this->toUtf8($r['PrjCode'] ?? ''));
                        $nom = trim($this->toUtf8($r['PrjName'] ?? ''));
                        $proyectos[] = [
                            'id'   => $cod,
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
                            'id'   => $cod,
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
                            'id'   => $code,
                            'text' => $code . ' (' . (float) ($r['Rate'] ?? 0) . '%)',
                            'rate' => (float) ($r['Rate'] ?? 0),
                        ];
                    }
                    odbc_free_result($rs);
                }

                // Propietarios / Encargados de Compra: solo empleados activos en OHEM con rol Compras (HEM6.roleID = -4)
                $propietarios = [];
                $roleCompras  = self::SAP_ROLE_COMPRAS;
                $rs = @odbc_exec($conn, "
                    SELECT DISTINCT
                        H.\"empID\",
                        H.\"firstName\",
                        H.\"middleName\",
                        H.\"lastName\"
                    FROM \"OHEM\" H
                    INNER JOIN \"HEM6\" M ON M.\"empID\" = H.\"empID\"
                    WHERE H.\"Active\" = 'Y'
                      AND M.\"roleID\" = {$roleCompras}
                    ORDER BY H.\"lastName\" ASC, H.\"firstName\" ASC
                ");
                if ($rs) {
                    while ($r = odbc_fetch_array($rs)) {
                        $full = trim(implode(' ', array_filter([
                            trim($this->toUtf8($r['firstName'] ?? '')),
                            trim($this->toUtf8($r['middleName'] ?? '')),
                            trim($this->toUtf8($r['lastName'] ?? '')),
                        ])));
                        $propietarios[] = [
                            'id'   => (int) $r['empID'],
                            'text' => $full ?: ('Empleado #' . $r['empID']),
                        ];
                    }
                    odbc_free_result($rs);
                }

                // Monedas (OCRN)
                $monedas = [];
                $rs = @odbc_exec($conn, 'SELECT "CurrCode", "CurrName" FROM "OCRN" ORDER BY "CurrCode" ASC');
                if ($rs) {
                    while ($r = odbc_fetch_array($rs)) {
                        $cc = trim($this->toUtf8($r['CurrCode'] ?? ''));
                        $monedas[] = [
                            'id'   => $cc,
                            'text' => $cc . ' - ' . trim($this->toUtf8($r['CurrName'] ?? '')),
                        ];
                    }
                    odbc_free_result($rs);
                }
            } finally {
                odbc_close($conn);
            }

            return $this->response->setJSON([
                'error'         => false,
                'token'         => csrf_hash(),
                'departamentos' => $departamentos,
                'proyectos'     => $proyectos,
                'dimEquipoAF'   => $dim1,
                'dimDepto'      => $dim2,
                'dimSubSuc'     => $dim3,
                'impuestos'     => $impuestos,
                'propietarios'  => $propietarios,
                'monedas'       => $monedas,
            ]);
        } catch (Throwable $e) {
            return $this->response->setJSON([
                'error'   => true,
                'message' => $e->getMessage(),
                'token'   => csrf_hash(),
            ]);
        }
    }

    /**
     * Obtiene los autorizadores permitidos para un almacén específico desde
     * @AUTORIZACOMPRA / @AUTORIZACOMPRADET (U_SolComp = 'Y'), conforme al Transaction Notification.
     */
    public function getAuthorizersByWarehouseAjax()
    {
        try {
            $idEmpresa = (int) ($this->request->getPost('idEmpresa') ?? 0);
            $whsCode   = trim((string) ($this->request->getPost('whsCode') ?? ''));

            if ($whsCode === '') {
                return $this->response->setJSON([
                    'error'         => false,
                    'autorizadores' => [],
                    'token'         => csrf_hash(),
                ]);
            }

            $conn = $this->connectODBC($idEmpresa);
            $autorizadores = [];
            try {
                $whsEsc = str_replace("'", "''", $whsCode);
                $sql = "
                    SELECT
                        T2.\"U_USERID\" AS \"USERID\",
                        IFNULL(U.\"USER_CODE\", '') AS \"USER_CODE\",
                        COALESCE(
                            NULLIF(TRIM(U.\"U_NAME\"), ''),
                            NULLIF(TRIM(H.\"lastName\"), ''),
                            IFNULL(U.\"USER_CODE\", '')
                        ) AS \"U_NAME\",
                        IFNULL(T2.\"U_Pedido\", 'N') AS \"U_Pedido\"
                    FROM \"@AUTORIZACOMPRA\" T1
                    INNER JOIN \"@AUTORIZACOMPRADET\" T2 ON T2.\"Code\" = T1.\"Code\"
                    LEFT JOIN \"OUSR\" U ON U.\"USERID\" = T2.\"U_USERID\"
                    LEFT JOIN \"OHEM\" H ON H.\"userId\" = U.\"USERID\"
                    WHERE T1.\"Code\" = '{$whsEsc}'
                      AND T2.\"U_SolComp\" = 'Y'
                    ORDER BY U.\"U_NAME\" ASC
                ";
                $rs = @odbc_exec($conn, $sql);
                if ($rs) {
                    while ($r = odbc_fetch_array($rs)) {
                        $uid   = (int) ($r['USERID'] ?? 0);
                        $uName = trim($this->toUtf8($r['U_NAME'] ?? ''));
                        $uCode = trim($this->toUtf8($r['USER_CODE'] ?? ''));
                        if ($uid <= 0) {
                            continue;
                        }
                        $autorizadores[] = [
                            'id'       => $uid,
                            'name'     => $uName ?: $uCode,
                            'userCode' => $uCode,
                            'uPedido'  => strtoupper(trim((string) ($r['U_Pedido'] ?? 'N'))),
                            'text'     => $uid . ' - ' . ($uName ?: $uCode) . ($uCode !== '' ? " ({$uCode})" : ''),
                        ];
                    }
                    odbc_free_result($rs);
                }
            } finally {
                odbc_close($conn);
            }

            return $this->response->setJSON([
                'error'         => false,
                'autorizadores' => $autorizadores,
                'token'         => csrf_hash(),
            ]);
        } catch (Throwable $e) {
            return $this->response->setJSON([
                'error'         => true,
                'message'       => $e->getMessage(),
                'autorizadores' => [],
                'token'         => csrf_hash(),
            ]);
        }
    }

    private function getRequestSeriesSAP(int $idEmpresa, int $bplIdSAP, string $objectCode = '1470000113'): array
    {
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
                        'id'         => (int) $row['Series'],
                        'seriesName' => trim($this->toUtf8($row['SeriesName'] ?? '')),
                        'nextNumber' => (int) ($row['NextNumber'] ?? 0),
                        'bplId'      => (int) ($row['BPLId'] ?? 0),
                        'text'       => trim($this->toUtf8($row['SeriesName'] ?? '')) . ' (Sig: ' . (int) ($row['NextNumber'] ?? 0) . ')',
                    ];
                }
                odbc_free_result($rs);
            }
            odbc_close($conn);
        } catch (Throwable $ignore) {
        }
        return $series;
    }

    /**
     * Obtiene los IDs de sucursales activas permitidas para el usuario dentro de las empresas indicadas.
     */
    private function getAllowedBranchIdsForUser(int $idUser, array $empresasID): array
    {
        $db = \Config\Database::connect();
        $empresasClean = array_values(array_filter(array_map('intval', $empresasID), fn($v) => $v > 0));

        if ($db->tableExists('usuarios_sucursal') && $db->tableExists('branchoffices')) {
            $ub = $db->table('usuarios_sucursal us')
                ->select('us.idSucursal')
                ->join('branchoffices b', 'b.id = us.idSucursal', 'inner')
                ->where('us.idUsuario', $idUser)
                ->whereIn('us.status', ['on', '1', 1]);

            if (!empty($empresasClean)) {
                if ($db->fieldExists('idEmpresa', 'branchoffices')) {
                    $ub->whereIn('b.idEmpresa', $empresasClean);
                } elseif ($db->fieldExists('companie', 'branchoffices')) {
                    $ub->whereIn('b.companie', $empresasClean);
                } elseif ($db->fieldExists('idCompany', 'branchoffices')) {
                    $ub->whereIn('b.idCompany', $empresasClean);
                }
            }
            if ($db->fieldExists('deleted_at', 'branchoffices')) {
                $ub->where('b.deleted_at', null);
            }
            if ($db->fieldExists('deleted_at', 'usuarios_sucursal')) {
                $ub->where('us.deleted_at', null);
            }

            $rows = $ub->get()->getResultArray();
            if (!empty($rows)) {
                return array_values(array_unique(array_map('intval', array_column($rows, 'idSucursal'))));
            }
        }

        $builder = $this->sucursales->builder();
        if (!empty($empresasClean)) {
            $this->applyCompanyFilter($builder, 'branchoffices', $empresasClean);
        }
        if ($db->fieldExists('deleted_at', 'branchoffices')) {
            $builder->where('deleted_at', null);
        }
        $rows = $builder->get()->getResultArray();
        return !empty($rows) ? array_values(array_unique(array_map('intval', array_column($rows, 'id')))) : [0];
    }

    private function getUserBranchesWithSAP(int $idUser, int $idEmpresa): array
    {
        $db = \Config\Database::connect();
        $allowedIds = $this->getAllowedBranchIdsForUser($idUser, [$idEmpresa]);

        $builder = $this->sucursales->builder();
        $this->applyCompanyFilter($builder, 'branchoffices', $idEmpresa);
        $builder->whereIn('id', $allowedIds);
        if ($db->fieldExists('deleted_at', 'branchoffices')) {
            $builder->where('deleted_at', null);
        }
        $localBranches = $builder->get()->getResultArray();

        if (empty($localBranches)) {
            return [];
        }

        $mapBpl = [];
        if ($db->tableExists('link_sap_branchoffice')) {
            $enlBuilder = $this->linkSapBranchOffice->builder();
            $this->applyCompanyFilter($enlBuilder, 'link_sap_branchoffice', $idEmpresa);
            if ($db->fieldExists('deleted_at', 'link_sap_branchoffice')) {
                $enlBuilder->where('deleted_at', null);
            }
            $enlaces = $enlBuilder->get()->getResultArray();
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
                        'name'    => $this->toUtf8($row['BPLName'] ?? ''),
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
            $idSuc    = (int) $br['id'];
            $bplId    = $mapBpl[$idSuc] ?? (int) ($br['key'] ?? $idSuc);
            $ivaLocal = isset($br['tax']) && is_numeric($br['tax']) && (float) $br['tax'] > 0 ? (float) $br['tax'] : null;
            $ivaSap   = $ivaLocal ?? ($sapBplInfo[$bplId]['porcIva'] ?? 16.0);
            $nombre   = ($br['key'] ?? $idSuc) . ' - ' . ($br['name'] ?? $sapBplInfo[$bplId]['name'] ?? 'Sucursal');

            $result[] = [
                'idSucursal' => $idSuc,
                'bplIdSAP'   => $bplId,
                'text'       => $nombre,
                'porcIva'    => $ivaSap,
            ];
        }

        return $result;
    }

    private function getUserWarehouses(int $idUser, int $idEmpresa, int $idSucursal): array
    {
        $bplIdSAP = 0;
        $db = \Config\Database::connect();

        if ($db->tableExists('link_sap_branchoffice')) {
            $enlBuilder = $this->linkSapBranchOffice->builder();
            $this->applyCompanyFilter($enlBuilder, 'link_sap_branchoffice', $idEmpresa);
            if ($db->fieldExists('deleted_at', 'link_sap_branchoffice')) {
                $enlBuilder->where('deleted_at', null);
            }
            $enlace = $enlBuilder->where('idBranchOffice', $idSucursal)->get()->getRowArray();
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
                        'id'   => $code,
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

    /**
     * Resuelve el empleado SAP (OHEM) ligado al usuario web en `employee_sap_link`.
     * En `employee_sap_link.sapemployee` se almacena `OSLP.SlpCode`, por lo que se busca
     * primero por `OHEM."salesPrson"` (y respaldo por `OHEM."empID"` solo si no hay coincidencia).
     */
    private function resolveLinkedEmployeeInfo(int $idEmpresa, int $idUser): array
    {
        $info = [
            'hasLink'        => false,
            'linkError'      => '',
            'slpCode'        => null,
            'empID'          => null,
            'ownerCode'      => null,
            'ownerName'      => '',
            'departmentCode' => '',
            'email'          => '',
            'nameEmployeeLink' => '',
        ];

        $db = \Config\Database::connect();
        if (!$db->tableExists('employee_sap_link')) {
            $info['linkError'] = 'No existe la tabla de enlace employee_sap_link.';
            return $info;
        }

        $builder = $this->employeeSapLink->builder();
        $this->applyCompanyFilter($builder, 'employee_sap_link', $idEmpresa);
        if ($db->fieldExists('deleted_at', 'employee_sap_link')) {
            $builder->where('deleted_at', null);
        }
        $linkRow = $builder->where('iduser', $idUser)->get()->getRowArray();

        if (!$linkRow || empty($linkRow['sapemployee']) || (int) $linkRow['sapemployee'] <= 0) {
            $info['linkError'] = 'Tu usuario no tiene un Empleado SAP enlazado (employee_sap_link) para esta empresa. Solicita a Sistemas configurarlo antes de crear requisiciones.';
            return $info;
        }

        $rawSapEmp = (int) $linkRow['sapemployee'];
        $info['slpCode'] = $rawSapEmp;
        $info['nameEmployeeLink'] = trim((string) ($linkRow['nameemployeesap'] ?? ''));

        try {
            $conn = $this->connectODBC($idEmpresa);
            try {
                // 1) Buscar en OHEM por salesPrson = sapemployee (OSLP.SlpCode)
                $rowOhem = null;
                $rsOhem = @odbc_exec($conn, "
                    SELECT \"empID\", \"salesPrson\", \"firstName\", \"middleName\", \"lastName\", \"dept\", IFNULL(\"email\", '') AS \"email\", \"Active\"
                    FROM \"OHEM\"
                    WHERE \"salesPrson\" = {$rawSapEmp}
                    ORDER BY CASE WHEN \"Active\" = 'Y' THEN 0 ELSE 1 END, \"empID\" DESC
                    LIMIT 1
                ");
                if ($rsOhem) {
                    $rowOhem = odbc_fetch_array($rsOhem) ?: null;
                    odbc_free_result($rsOhem);
                }

                // 2) Respaldo: si no hubo coincidencia en salesPrson, intentar por empID
                if (!$rowOhem) {
                    $rsById = @odbc_exec($conn, "
                        SELECT \"empID\", \"salesPrson\", \"firstName\", \"middleName\", \"lastName\", \"dept\", IFNULL(\"email\", '') AS \"email\", \"Active\"
                        FROM \"OHEM\"
                        WHERE \"empID\" = {$rawSapEmp}
                        LIMIT 1
                    ");
                    if ($rsById) {
                        $rowOhem = odbc_fetch_array($rsById) ?: null;
                        odbc_free_result($rsById);
                    }
                }

                if ($rowOhem && !empty($rowOhem['empID'])) {
                    $fullName = trim(implode(' ', array_filter([
                        trim($this->toUtf8($rowOhem['firstName'] ?? '')),
                        trim($this->toUtf8($rowOhem['middleName'] ?? '')),
                        trim($this->toUtf8($rowOhem['lastName'] ?? '')),
                    ])));

                    $info['hasLink']        = true;
                    $info['empID']          = (int) $rowOhem['empID'];
                    $info['ownerCode']      = (int) $rowOhem['empID'];
                    $info['ownerName']      = $fullName ?: $info['nameEmployeeLink'];
                    $info['departmentCode'] = ($rowOhem['dept'] !== null && (int) $rowOhem['dept'] > 0) ? (int) $rowOhem['dept'] : '';
                    $info['email']          = trim($this->toUtf8($rowOhem['email'] ?? ''));

                    $sp = (int) ($rowOhem['salesPrson'] ?? -1);
                    if ($sp > 0) {
                        $info['slpCode'] = $sp;
                    }
                } else {
                    $info['linkError'] = "El enlace employee_sap_link (SlpCode {$rawSapEmp}) no corresponde a ningún empleado registrado en OHEM de SAP.";
                }
            } finally {
                odbc_close($conn);
            }
        } catch (Throwable $e) {
            $info['linkError'] = 'Error consultando el empleado en SAP (OHEM): ' . $e->getMessage();
        }

        return $info;
    }

    private function resolveLinkedSapUserId(int $idEmpresa, int $idUser): int
    {
        $db = \Config\Database::connect();
        if (!$db->tableExists('user_sap_link')) {
            return 0;
        }
        $builder = $this->userSapLink->builder();
        $this->applyCompanyFilter($builder, 'user_sap_link', $idEmpresa);
        if ($db->fieldExists('deleted_at', 'user_sap_link')) {
            $builder->where('deleted_at', null);
        }
        $row = $builder->where('iduser', $idUser)->get()->getRowArray();
        if (!$row) {
            return 0;
        }
        return (int) ($row['sapuser'] ?? $row['idUserSAP'] ?? $row['sap_user_id'] ?? 0);
    }

    /**
     * Construye el Solicitante fijo de tipo Empleado (ReqType = 171) a partir de employee_sap_link -> OHEM.
     */
    private function resolveDefaultRequesterSAP(int $idEmpresa, int $idUser, ?array $empInfo = null): array
    {
        $emp = $empInfo ?? $this->resolveLinkedEmployeeInfo($idEmpresa, $idUser);

        return [
            'hasLink'        => (bool) ($emp['hasLink'] ?? false),
            'linkError'      => (string) ($emp['linkError'] ?? ''),
            'reqType'        => 171,
            'requesterCode'  => !empty($emp['empID']) ? (string) ((int) $emp['empID']) : '',
            'requesterName'  => (string) ($emp['ownerName'] ?? ''),
            'departmentCode' => $emp['departmentCode'] ?? '',
            'requesterEmail' => (string) ($emp['email'] ?? ''),
            'slpCode'        => $emp['slpCode'] ?? null,
        ];
    }

    // =========================================================================
    // 4. BUSCADORES AJAX SAP: SOLICITANTES (EMPLEADOS OHEM), ARTÍCULOS, CUENTAS Y PROVEEDORES
    // =========================================================================

    public function getRequestersSAPAjax()
    {
        try {
            $idEmpresa  = (int) ($this->request->getPost('idEmpresa') ?? 0);
            $searchTerm = trim((string) ($this->request->getPost('searchTerm') ?? ''));

            $conn = $this->connectODBC($idEmpresa);
            $results = [];

            try {
                $esc = str_replace("'", "''", $searchTerm);
                $where = " WHERE \"Active\" = 'Y' ";
                if ($esc !== '') {
                    $where .= " AND (
                        CAST(\"empID\" AS NVARCHAR(20)) LIKE '%{$esc}%'
                        OR UPPER(IFNULL(\"firstName\", '')) LIKE UPPER('%{$esc}%')
                        OR UPPER(IFNULL(\"middleName\", '')) LIKE UPPER('%{$esc}%')
                        OR UPPER(IFNULL(\"lastName\", '')) LIKE UPPER('%{$esc}%')
                    ) ";
                }
                $rs = @odbc_exec($conn, "
                    SELECT \"empID\", \"firstName\", \"middleName\", \"lastName\", \"dept\", IFNULL(\"email\", '') AS \"email\"
                    FROM \"OHEM\"
                    {$where}
                    ORDER BY \"lastName\" ASC, \"firstName\" ASC
                    LIMIT 30
                ");
                if ($rs) {
                    while ($r = odbc_fetch_array($rs)) {
                        $full = trim(implode(' ', array_filter([
                            trim($this->toUtf8($r['firstName'] ?? '')),
                            trim($this->toUtf8($r['middleName'] ?? '')),
                            trim($this->toUtf8($r['lastName'] ?? '')),
                        ])));
                        $empId = (string) ((int) $r['empID']);
                        $results[] = [
                            'id'         => $empId,
                            'text'       => "{$empId} - {$full}",
                            'name'       => $full,
                            'department' => ($r['dept'] !== null && (int) $r['dept'] > 0) ? (int) $r['dept'] : '',
                            'email'      => trim($this->toUtf8($r['email'] ?? '')),
                        ];
                    }
                    odbc_free_result($rs);
                }
            } finally {
                odbc_close($conn);
            }

            return $this->response->setJSON([
                'token'   => csrf_hash(),
                'results' => $results,
            ]);
        } catch (Throwable $e) {
            return $this->response->setJSON(['token' => csrf_hash(), 'results' => []]);
        }
    }

    public function getProductsSAPAjax()
    {
        $idEmpresa   = (int) ($this->request->getPost('idEmpresa') ?? 0);
        $whsCode     = trim((string) ($this->request->getPost('whsCode') ?? ''));
        $draw        = (int) ($this->request->getPost('draw') ?? 1);
        $start       = (int) ($this->request->getPost('start') ?? 0);
        $length      = (int) ($this->request->getPost('length') ?? 10);
        $searchValue = trim((string) ($this->request->getPost('search')['value'] ?? ''));

        try {
            $conn = $this->connectODBC($idEmpresa);
            $whsClean = str_replace("'", "''", $whsCode);

            $joinWhs   = $whsClean !== '' ? " LEFT JOIN \"OITW\" T2 ON T0.\"ItemCode\" = T2.\"ItemCode\" AND T2.\"WhsCode\" = '{$whsClean}' " : '';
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
                        'ItemCode'  => trim($this->toUtf8($row['ItemCode'] ?? '')),
                        'ItemName'  => trim($this->toUtf8($row['ItemName'] ?? '')),
                        'Unidad'    => trim($this->toUtf8($row['Unidad'] ?? 'PIEZA')) ?: 'PIEZA',
                        'Price'     => round((float) ($row['Price'] ?? 0), 4),
                        'TaxCodeAP' => trim($this->toUtf8($row['TaxCodeAP'] ?? '')),
                        'Stock'     => round((float) ($row['Stock'] ?? 0), 2),
                    ];
                }
                odbc_free_result($rsData);
            }
            odbc_close($conn);

            return $this->response->setJSON([
                'draw'            => $draw,
                'recordsTotal'    => $recordsTotal,
                'recordsFiltered' => $recordsTotal,
                'data'            => $data,
                'token'           => csrf_hash(),
            ]);
        } catch (Throwable $e) {
            return $this->response->setJSON([
                'draw'            => $draw,
                'recordsTotal'    => 0,
                'recordsFiltered' => 0,
                'data'            => [],
                'error'           => $e->getMessage(),
                'token'           => csrf_hash(),
            ]);
        }
    }

    public function getAccountsSAPAjax()
    {
        try {
            $idEmpresa  = (int) ($this->request->getPost('idEmpresa') ?? 0);
            $searchTerm = trim((string) ($this->request->getPost('searchTerm') ?? ''));

            $conn = $this->connectODBC($idEmpresa);
            $results = [];

            try {
                $where = " WHERE \"Postable\" = 'Y' AND IFNULL(\"FrozenFor\", 'N') = 'N' ";
                if ($searchTerm !== '') {
                    $esc = str_replace("'", "''", $searchTerm);
                    $where .= " AND (
                        UPPER(IFNULL(\"FormatCode\", '')) LIKE UPPER('%{$esc}%')
                        OR UPPER(IFNULL(\"AcctCode\", '')) LIKE UPPER('%{$esc}%')
                        OR UPPER(IFNULL(\"AcctName\", '')) LIKE UPPER('%{$esc}%')
                    ) ";
                }

                $sql = "
                    SELECT
                        \"AcctCode\",
                        COALESCE(NULLIF(TRIM(\"FormatCode\"), ''), \"AcctCode\") AS \"DisplayCode\",
                        \"AcctName\"
                    FROM \"OACT\"
                    {$where}
                    ORDER BY \"FormatCode\" ASC, \"AcctCode\" ASC
                    LIMIT 30
                ";

                $rs = @odbc_exec($conn, $sql);
                if ($rs) {
                    while ($row = odbc_fetch_array($rs)) {
                        $acctCode    = trim($this->toUtf8($row['AcctCode'] ?? ''));
                        $displayCode = trim($this->toUtf8($row['DisplayCode'] ?? $acctCode));
                        $acctName    = trim($this->toUtf8($row['AcctName'] ?? ''));
                        $results[] = [
                            'id'          => $acctCode,
                            'displayCode' => $displayCode,
                            'acctName'    => $acctName,
                            'text'        => "{$displayCode} - {$acctName}",
                        ];
                    }
                    odbc_free_result($rs);
                }
            } finally {
                odbc_close($conn);
            }

            return $this->response->setJSON([
                'token'   => csrf_hash(),
                'results' => $results,
            ]);
        } catch (Throwable $e) {
            return $this->response->setJSON(['token' => csrf_hash(), 'results' => []]);
        }
    }

    public function getSuppliersSAPAjax()
    {
        try {
            $idEmpresa  = (int) ($this->request->getPost('idEmpresa') ?? 0);
            $bplIdSAP   = (int) ($this->request->getPost('bplIdSAP') ?? 0);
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
                $where .= " AND (UPPER(T0.\"CardCode\") LIKE UPPER('%{$escaped}%') OR UPPER(T0.\"CardName\") LIKE UPPER('%{$escaped}%')) ";
            }

            $sql = "
                SELECT T0.\"CardCode\", T0.\"CardName\"
                FROM \"OCRD\" T0
                {$joinBranch}
                {$where}
                ORDER BY T0.\"CardName\" ASC
                LIMIT 25
            ";

            $results = [];
            $rs = odbc_exec($conn, $sql);
            if ($rs) {
                while ($row = odbc_fetch_array($rs)) {
                    $code = trim($this->toUtf8($row['CardCode'] ?? ''));
                    $name = trim($this->toUtf8($row['CardName'] ?? ''));
                    $results[] = [
                        'id'       => $code,
                        'text'     => "{$code} - {$name}",
                        'cardName' => $name,
                    ];
                }
                odbc_free_result($rs);
            }
            odbc_close($conn);

            return $this->response->setJSON([
                'token'   => csrf_hash(),
                'results' => $results,
            ]);
        } catch (Throwable $e) {
            return $this->response->setJSON(['token' => csrf_hash(), 'results' => []]);
        }
    }

    // =========================================================================
    // 5. GUARDAR BORRADOR (MARIADB), VER PARTIDAS (WEB O SAP) Y ELIMINAR
    // =========================================================================

    public function save()
    {
        $auth = service('authentication');
        if (!$auth->check()) {
            return $this->response->setJSON(['error' => true, 'message' => 'Sesión expirada.', 'token' => csrf_hash()]);
        }
        if (!$this->canCreateRequest()) {
            return $this->response->setJSON(['error' => true, 'message' => 'Sin permiso para guardar Requisiciones de Compra.', 'token' => csrf_hash()]);
        }

        $idUser   = (int) user()->id;
        $userName = (string) user()->username;
        $fullName = trim(user()->username . ' ' . (user()->firstname ?? '') . ' ' . (user()->lastname ?? ''));
        $datos    = $this->request->getPost();

        try {
            $db = \Config\Database::connect();
            if (!$db->tableExists('purchase_requests_sap')) {
                throw new Exception('La tabla purchase_requests_sap no existe en MariaDB. Ejecuta: php spark migrate --all');
            }

            $idRequest  = (int) ($datos['idRequest'] ?? 0);
            $idEmpresa  = (int) ($datos['idEmpresa'] ?? 0);
            $idSucursal = (int) ($datos['idSucursal'] ?? 0);
            $docType    = strtoupper(trim((string) ($datos['docType'] ?? 'I'))) === 'S' ? 'S' : 'I';
            $whsCode    = trim((string) ($datos['whsCode'] ?? ''));
            $ownerCodeSAP  = !empty($datos['ownerCodeSAP']) ? (int) $datos['ownerCodeSAP'] : 0;
            $autorizadorId = !empty($datos['autorizadorUserId']) ? (int) $datos['autorizadorUserId'] : 0;
            $uuid          = trim((string) ($datos['UUID'] ?? generaUUID()));
            $productos     = json_decode((string) ($datos['listaProductos'] ?? '[]'), true);

            if ($idEmpresa <= 0 || $idSucursal <= 0) {
                throw new Exception('Seleccione una Empresa y Sucursal válidas.');
            }

            $existing = $idRequest > 0
                ? $this->purchaseRequestsModel->find($idRequest)
                : $this->purchaseRequestsModel->where('UUID', $uuid)->first();

            if ($existing && (int) ($existing['sapSynced'] ?? 0) === 1) {
                throw new Exception("Esta requisición ya fue enviada a SAP (DocNum: {$existing['sapDocNum']}) y no puede editarse aquí.");
            }

            // Solicitante obligatorio y bloqueado: siempre Empleado (171) resuelto desde employee_sap_link -> OHEM
            $targetUserId = (int) ($existing['idSolicitanteWeb'] ?? $idUser);
            $linkedEmp    = $this->resolveLinkedEmployeeInfo($idEmpresa, $targetUserId);

            if (empty($linkedEmp['hasLink']) || empty($linkedEmp['empID'])) {
                throw new Exception(
                    $linkedEmp['linkError']
                        ?: 'Tu usuario no tiene un Empleado SAP enlazado (employee_sap_link) para esta empresa. No es posible crear requisiciones.'
                );
            }

            $reqType       = 171;
            $requesterCode = (string) ((int) $linkedEmp['empID']);
            $requesterName = trim((string) ($linkedEmp['ownerName'] ?? ''));
            if ($requesterName === '') {
                $requesterName = trim((string) ($datos['requesterName'] ?? $requesterCode));
            }

            if ($whsCode === '') {
                throw new Exception('Seleccione el Almacén del documento (obligatorio en SAP).');
            }
            if ($ownerCodeSAP <= 0) {
                throw new Exception('Seleccione el Encargado / Empleado de compra con rol Compras (obligatorio en SAP).');
            }
            if ($autorizadorId <= 0) {
                throw new Exception('Seleccione el Autorizador autorizado para el almacén seleccionado.');
            }
            if (empty($productos) || !is_array($productos)) {
                throw new Exception('La Requisición debe incluir al menos una partida.');
            }

            // Normalizar partidas y forzar el mismo almacén de cabecera (regla Transaction Notification)
            foreach ($productos as $idx => &$prod) {
                $numLinea = $idx + 1;
                $prod['whsCode'] = $whsCode;

                if ($docType === 'I') {
                    if (trim((string) ($prod['clave'] ?? '')) === '') {
                        throw new Exception("La partida #{$numLinea} requiere una Clave de Artículo.");
                    }
                    if ((float) ($prod['cantidad'] ?? 0) <= 0) {
                        throw new Exception("La partida #{$numLinea} debe tener cantidad mayor a 0.");
                    }
                } else {
                    if (trim((string) ($prod['descripcion'] ?? '')) === '') {
                        throw new Exception("La partida de servicio #{$numLinea} requiere una descripción.");
                    }
                    if (trim((string) ($prod['acctCode'] ?? '')) === '') {
                        throw new Exception("La partida de servicio #{$numLinea} requiere una Cuenta de Mayor.");
                    }
                }
            }
            unset($prod);

            $bplIdSAP = (int) ($datos['bplIdSAP'] ?? 0);
            if ($bplIdSAP <= 0 && $db->tableExists('link_sap_branchoffice')) {
                $enlBuilder = $this->linkSapBranchOffice->builder();
                $this->applyCompanyFilter($enlBuilder, 'link_sap_branchoffice', $idEmpresa);
                if ($db->fieldExists('deleted_at', 'link_sap_branchoffice')) {
                    $enlBuilder->where('deleted_at', null);
                }
                $enlace = $enlBuilder->where('idBranchOffice', $idSucursal)->get()->getRowArray();
                if ($enlace && !empty($enlace['idBranchOfficeSAP'])) {
                    $bplIdSAP = (int) $enlace['idBranchOfficeSAP'];
                }
            }
            if ($bplIdSAP <= 0) {
                $bplIdSAP = $idSucursal;
            }

            $codigo   = $existing ? (int) $existing['codigo'] : $this->purchaseRequestsModel->getNextFolio($idEmpresa, $idSucursal);
            $fechaDoc = !empty($datos['fecha']) ? date('Y-m-d', strtotime((string) $datos['fecha'])) : date('Y-m-d');
            $fechaVal = !empty($datos['fechaValidoHasta']) ? date('Y-m-d', strtotime((string) $datos['fechaValidoHasta'])) : date('Y-m-d', strtotime($fechaDoc . ' +1 month'));
            $fechaTax = !empty($datos['fechaDocumento']) ? date('Y-m-d', strtotime((string) $datos['fechaDocumento'])) : $fechaDoc;
            $fechaReq = !empty($datos['fechaNecesaria']) ? date('Y-m-d', strtotime((string) $datos['fechaNecesaria'])) : $fechaDoc;

            $prioridadRaw = trim((string) ($datos['prioridad'] ?? 'Normal'));
            if (!in_array($prioridadRaw, ['Normal', 'Lo antes posible', 'Urgente'], true)) {
                $prioridadRaw = 'Normal';
            }

            $deptCode = (isset($datos['departmentCode']) && $datos['departmentCode'] !== '')
                ? (int) $datos['departmentCode']
                : (($linkedEmp['departmentCode'] !== '' && $linkedEmp['departmentCode'] !== null) ? (int) $linkedEmp['departmentCode'] : null);

            $reqEmail = trim((string) ($datos['requesterEmail'] ?? ''));
            if ($reqEmail === '' && !empty($linkedEmp['email'])) {
                $reqEmail = (string) $linkedEmp['email'];
            }

            $saveData = [
                'idEmpresa'         => $idEmpresa,
                'idSucursal'        => $idSucursal,
                'bplIdSAP'          => $bplIdSAP,
                'seriesSAP'         => !empty($datos['seriesSAP']) ? (int) $datos['seriesSAP'] : null,
                'seriesName'        => trim((string) ($datos['seriesName'] ?? '')),
                'codigo'            => $codigo,
                'docType'           => $docType,
                'reqType'           => $reqType,
                'requesterCode'     => mb_substr($requesterCode, 0, 50),
                'requesterName'     => mb_substr($requesterName, 0, 150),
                'departmentCode'    => $deptCode,
                'departmentName'    => mb_substr(trim((string) ($datos['departmentName'] ?? '')), 0, 100),
                'notifyEmail'       => !empty($datos['notifyEmail']) ? 1 : 0,
                'requesterEmail'    => mb_substr($reqEmail, 0, 150),
                'whsCode'           => mb_substr($whsCode, 0, 20),
                'prioridad'         => $prioridadRaw,
                'docEntryLLS'       => isset($datos['docEntryLLS']) && $datos['docEntryLLS'] !== '' && (int) $datos['docEntryLLS'] > 0 ? (int) $datos['docEntryLLS'] : null,
                'idSolicitanteWeb'  => $targetUserId,
                'nombreCapturoWeb'  => $existing['nombreCapturoWeb'] ?? $fullName,
                'ownerCodeSAP'      => $ownerCodeSAP,
                'ownerNameSAP'      => mb_substr(trim((string) ($datos['ownerNameSAP'] ?? '')), 0, 150),
                'autorizadorUserId' => $autorizadorId,
                'nombreAutorizador' => mb_substr(trim((string) ($datos['nombreAutorizador'] ?? '')), 0, 120),
                'authorizedStatus'  => $existing['authorizedStatus'] ?? 'U',
                'moneda'            => trim((string) ($datos['moneda'] ?? 'MXP')) ?: 'MXP',
                'tipoCambio'        => (float) ($datos['tipoCambio'] ?? 1) ?: 1.0,
                'fecha'             => $fechaDoc,
                'fechaValidoHasta'  => $fechaVal,
                'fechaDocumento'    => $fechaTax,
                'fechaNecesaria'    => $fechaReq,
                'proyecto'          => trim((string) ($datos['proyecto'] ?? '')),
                'porcIva'           => (float) ($datos['porcIva'] ?? 16),
                'neto'              => (float) ($datos['neto'] ?? 0),
                'impuesto'          => (float) ($datos['impuesto'] ?? 0),
                'total'             => (float) ($datos['total'] ?? 0),
                'observaciones'     => trim((string) ($datos['observaciones'] ?? '')),
                'productos'         => json_encode($productos, JSON_UNESCAPED_UNICODE),
                'UUID'              => $uuid,
                'status'            => 'BOR',
                'updated_by'        => $idUser,
            ];

            if (!$existing) {
                $saveData['created_by'] = $idUser;
                $this->purchaseRequestsModel->insert($saveData);
                $idRequest = (int) $this->purchaseRequestsModel->getInsertID();

                $msgLog = "Se creó borrador Requisición #{$codigo} (Almacén: {$whsCode}, Tipo: " . ($docType === 'S' ? 'Servicio' : 'Artículo') . ')';
                $this->requestLogModel->record([
                    'idRequest'   => $idRequest,
                    'uuidRequest' => $uuid,
                    'idEmpresa'   => $idEmpresa,
                    'action'      => 'CREATE',
                    'description' => $msgLog,
                    'changes'     => [
                        'solicitante' => $requesterCode . ' - ' . $requesterName,
                        'almacen'     => $whsCode,
                        'encargado'   => $ownerCodeSAP . ' - ' . $saveData['ownerNameSAP'],
                        'autorizador' => $saveData['nombreAutorizador'],
                        'partidas'    => count($productos),
                        'total'       => $saveData['total'],
                    ],
                ]);
            } else {
                $idRequest = (int) $existing['id'];
                $this->purchaseRequestsModel->update($idRequest, $saveData);
                $msgLog = "Se actualizó borrador Requisición #{$codigo}";
                $this->requestLogModel->record([
                    'idRequest'   => $idRequest,
                    'uuidRequest' => $uuid,
                    'idEmpresa'   => $idEmpresa,
                    'action'      => 'UPDATE',
                    'description' => $msgLog,
                ]);
            }

            $this->log->save(['description' => $msgLog, 'user' => $userName]);

            return $this->response->setJSON([
                'error'     => false,
                'message'   => "Requisición #{$codigo} guardada correctamente.",
                'idRequest' => $idRequest,
                'uuid'      => $uuid,
                'token'     => csrf_hash(),
            ]);
        } catch (Throwable $e) {
            return $this->response->setJSON([
                'error'   => true,
                'message' => $e->getMessage(),
                'token'   => csrf_hash(),
            ]);
        }
    }

    /**
     * Devuelve partidas tanto de un borrador local (idRequest) como de una OPRQ en vivo de SAP (sapDocEntry + idEmpresa).
     */
    public function showRequestDetails()
    {
        try {
            $idRequest   = (int) ($this->request->getPost('idRequest') ?? 0);
            $sapDocEntry = (int) ($this->request->getPost('sapDocEntry') ?? 0);
            $idEmpresa   = (int) ($this->request->getPost('idEmpresa') ?? 0);

            $out = [];

            if ($sapDocEntry > 0 && $idEmpresa > 0) {
                $conn = $this->connectODBC($idEmpresa);
                try {
                    $rs = odbc_exec($conn, "
                        SELECT
                            L.\"LineNum\",
                            IFNULL(H.\"DocType\", 'I') AS \"DocType\",
                            IFNULL(L.\"ItemCode\", '') AS \"ItemCode\",
                            CASE WHEN CAST(IFNULL(L.\"Text\", '') AS NVARCHAR(500)) = '' THEN IFNULL(L.\"Dscription\", '') ELSE CAST(IFNULL(L.\"Text\", '') AS NVARCHAR(500)) END AS \"Dscription\",
                            IFNULL(L.\"LineVendor\", '') AS \"LineVendor\",
                            IFNULL(L.\"WhsCode\", '') AS \"WhsCode\",
                            COALESCE(NULLIF(TRIM(L.\"UomCode\"), ''), NULLIF(TRIM(L.\"unitMsr\"), ''), 'PIEZA') AS \"Unidad\",
                            IFNULL(L.\"Quantity\", 0) AS \"Quantity\",
                            IFNULL(L.\"OpenQty\", 0) AS \"OpenQty\",
                            IFNULL(L.\"Price\", 0) AS \"Price\",
                            IFNULL(L.\"DiscPrcnt\", 0) AS \"DiscPrcnt\",
                            IFNULL(L.\"TaxCode\", '') AS \"TaxCode\",
                            CASE WHEN IFNULL(H.\"DocCur\", 'MXP') = 'MXP' THEN IFNULL(L.\"LineTotal\", 0) ELSE IFNULL(L.\"TotalFrgn\", 0) END AS \"LineTotal\",
                            COALESCE(NULLIF(TRIM(A.\"FormatCode\"), ''), IFNULL(L.\"AcctCode\", '')) AS \"AcctDisplay\",
                            IFNULL(L.\"Project\", '') AS \"Project\",
                            IFNULL(L.\"OcrCode\", '') AS \"OcrCode\",
                            IFNULL(L.\"OcrCode2\", '') AS \"OcrCode2\",
                            IFNULL(L.\"OcrCode3\", '') AS \"OcrCode3\"
                        FROM \"PRQ1\" L
                        INNER JOIN \"OPRQ\" H ON H.\"DocEntry\" = L.\"DocEntry\"
                        LEFT JOIN \"OACT\" A ON A.\"AcctCode\" = L.\"AcctCode\"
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

                            $isSvc = strtoupper(trim((string) ($it['DocType'] ?? 'I'))) === 'S';
                            $out[] = [
                                'renglon'     => $idx++,
                                'clave'       => $isSvc ? trim($this->toUtf8($it['AcctDisplay'] ?? 'SERVICIO')) : trim($this->toUtf8($it['ItemCode'] ?? '')),
                                'descripcion' => trim($this->toUtf8($it['Dscription'] ?? '')),
                                'proveedor'   => trim($this->toUtf8($it['LineVendor'] ?? '')) ?: '-',
                                'almacen'     => trim($this->toUtf8($it['WhsCode'] ?? '')),
                                'unidad'      => $isSvc ? 'SERVICIO' : trim($this->toUtf8($it['Unidad'] ?? 'PIEZA')),
                                'cantidad'    => number_format((float) ($it['Quantity'] ?? 0), 2),
                                'abierta'     => number_format((float) ($it['OpenQty'] ?? 0), 2),
                                'precio'      => '$' . number_format((float) ($it['Price'] ?? 0), 2),
                                'impuesto'    => trim($this->toUtf8($it['TaxCode'] ?? '')),
                                'dimensiones' => $dims,
                                'total'       => '$' . number_format((float) ($it['LineTotal'] ?? 0), 2),
                            ];
                        }
                        odbc_free_result($rs);
                    }
                } finally {
                    odbc_close($conn);
                }
            } elseif ($idRequest > 0) {
                $req   = $this->purchaseRequestsModel->find($idRequest);
                $items = ($req && !empty($req['productos'])) ? json_decode($req['productos'], true) : [];
                $isSvc = strtoupper((string) ($req['docType'] ?? 'I')) === 'S';

                foreach ($items as $idx => $it) {
                    $out[] = [
                        'renglon'     => $idx + 1,
                        'clave'       => $isSvc ? ($it['acctDisplay'] ?? ($it['acctCode'] ?? 'SERVICIO')) : ($it['clave'] ?? ''),
                        'descripcion' => ($it['textoLibre'] ?? '') !== '' ? $it['textoLibre'] : ($it['descripcion'] ?? ''),
                        'proveedor'   => ($it['lineVendor'] ?? '') !== '' ? $it['lineVendor'] : '-',
                        'almacen'     => $it['whsCode'] ?? ($req['whsCode'] ?? ''),
                        'unidad'      => $isSvc ? 'SERVICIO' : ($it['unidad'] ?? 'PIEZA'),
                        'cantidad'    => number_format((float) ($it['cantidad'] ?? 1), 2),
                        'abierta'     => number_format((float) ($it['cantidad'] ?? 1), 2),
                        'precio'      => '$' . number_format((float) ($it['precio'] ?? 0), 2),
                        'impuesto'    => $it['taxCode'] ?? 'C16',
                        'dimensiones' => implode(' / ', array_filter([
                            $it['proyecto'] ?? '',
                            $it['ocrCode'] ?? '',
                            $it['ocrCode2'] ?? '',
                            $it['ocrCode3'] ?? '',
                        ])) ?: '-',
                        'total'       => '$' . number_format((float) ($it['total'] ?? 0), 2),
                    ];
                }
            }

            return $this->response->setJSON([
                'error' => false,
                'data'  => $out,
                'token' => csrf_hash(),
            ]);
        } catch (Throwable $e) {
            return $this->response->setJSON([
                'error'   => true,
                'message' => $e->getMessage(),
                'data'    => [],
                'token'   => csrf_hash(),
            ]);
        }
    }

    public function delete($id)
    {
        $req = $this->purchaseRequestsModel->find($id);
        if (!$req) {
            return $this->failNotFound('Requisición de Compra no encontrada.');
        }
        if ((int) ($req['sapSynced'] ?? 0) === 1) {
            return $this->failValidationErrors('La Requisición ya está sincronizada en SAP y no puede eliminarse.');
        }

        $this->requestLogModel->record([
            'idRequest'   => (int) $req['id'],
            'uuidRequest' => $req['UUID'] ?? null,
            'idEmpresa'   => (int) ($req['idEmpresa'] ?? 1),
            'action'      => 'DELETE',
            'description' => "Se eliminó borrador Requisición #{$req['codigo']}",
            'payload'     => $req,
        ]);

        $this->purchaseRequestsModel->delete($id);
        $this->log->save([
            'description' => "Se eliminó borrador Requisición #{$req['codigo']}",
            'user'        => user()->username,
        ]);

        return $this->respondDeleted($req, 'Borrador de Requisición eliminado.');
    }

    // =========================================================================
    // 6. ENVIAR A SAP SERVICE LAYER (POST /PurchaseRequests) Y AUTORIZAR (PATCH)
    // =========================================================================

    public function sendToSAP()
    {
        try {
            if (!$this->canSendToSAP()) {
                throw new Exception('No tienes permiso (purchaseRequestsSAP-send-sap) para enviar Requisiciones a SAP.');
            }

            $idRequest = (int) ($this->request->getPost('idRequest') ?? 0);
            $req = $this->purchaseRequestsModel->find($idRequest);

            if (!$req) {
                throw new Exception('No se encontró la Requisición de Compra.');
            }
            if ((int) ($req['sapSynced'] ?? 0) === 1) {
                throw new Exception("Esta requisición ya fue enviada a SAP (DocNum: {$req['sapDocNum']}).");
            }

            $productos = json_decode((string) $req['productos'], true);
            if (empty($productos) || !is_array($productos)) {
                throw new Exception('La Requisición no tiene partidas.');
            }

            $idEmpresa     = (int) ($req['idEmpresa'] ?? 1);
            $bplIdSAP      = (int) ($req['bplIdSAP'] ?: ($req['idSucursal'] ?? 1));
            $whsCode       = trim((string) ($req['whsCode'] ?? ''));
            $docType       = strtoupper(trim((string) ($req['docType'] ?? 'I'))) === 'S' ? 'S' : 'I';
            $seriesSAP     = (int) ($req['seriesSAP'] ?? 0);
            $porcIva       = (float) ($req['porcIva'] ?? 16);
            $defaultTax    = $porcIva == 8 ? 'C8' : ($porcIva == 0 ? 'C0' : 'C16');
            $autorizadorId = (int) ($req['autorizadorUserId'] ?? 0);
            $ownerCode     = (int) ($req['ownerCodeSAP'] ?? 0);

            // Revalidar enlace obligatorio en employee_sap_link -> OHEM (siempre ReqType = 171)
            $solicitanteWebId = (int) ($req['idSolicitanteWeb'] ?: user()->id);
            $linkedEmp        = $this->resolveLinkedEmployeeInfo($idEmpresa, $solicitanteWebId);

            if (empty($linkedEmp['hasLink']) || empty($linkedEmp['empID'])) {
                throw new Exception(
                    $linkedEmp['linkError']
                        ?: 'El usuario no tiene un Empleado SAP enlazado en employee_sap_link. No es posible enviar la requisición a SAP.'
                );
            }

            $requesterEmpId = (string) ((int) $linkedEmp['empID']);
            $requesterName  = trim((string) ($linkedEmp['ownerName'] ?: ($req['requesterName'] ?: $requesterEmpId)));

            if ($whsCode === '') {
                throw new Exception('Seleccione el almacén del documento antes de enviar a SAP.');
            }
            if ($ownerCode <= 0) {
                throw new Exception('Seleccione al encargado / empleado de compra (rol Compras) antes de enviar a SAP.');
            }
            if ($autorizadorId <= 0) {
                throw new Exception('Seleccione al autorizador antes de enviar a SAP.');
            }

            $conn = $this->connectODBC($idEmpresa);
            try {
                // 1) Validar que el Encargado / Propietario tenga rol Compras (HEM6.roleID = -4)
                $roleCompras = self::SAP_ROLE_COMPRAS;
                $rsOwn = @odbc_exec($conn, "
                    SELECT COUNT(*) AS \"Valido\"
                    FROM \"OHEM\" H
                    INNER JOIN \"HEM6\" M ON M.\"empID\" = H.\"empID\"
                    WHERE H.\"empID\" = {$ownerCode}
                      AND H.\"Active\" = 'Y'
                      AND M.\"roleID\" = {$roleCompras}
                ");
                $rowOwn = $rsOwn ? odbc_fetch_array($rsOwn) : null;
                if ($rsOwn) {
                    odbc_free_result($rsOwn);
                }
                if ($rowOwn !== null && (int) ($rowOwn['Valido'] ?? 0) === 0) {
                    throw new Exception("El propietario/encargado seleccionado (empID {$ownerCode}) no está activo o no cuenta con el rol Compras en SAP.");
                }

                // 2) Validar que el autorizador tenga permiso U_SolComp = 'Y' para el almacén (Transaction Notification)
                $whsEsc = str_replace("'", "''", $whsCode);
                $rsAut = @odbc_exec($conn, "
                    SELECT COUNT(*) AS \"Valido\"
                    FROM \"@AUTORIZACOMPRA\" T1
                    INNER JOIN \"@AUTORIZACOMPRADET\" T2
                        ON T2.\"Code\" = T1.\"Code\"
                       AND T2.\"U_USERID\" = {$autorizadorId}
                       AND T2.\"U_SolComp\" = 'Y'
                    WHERE T1.\"Code\" = '{$whsEsc}'
                ");
                $rowAut = $rsAut ? odbc_fetch_array($rsAut) : null;
                if ($rsAut) {
                    odbc_free_result($rsAut);
                }
                if ($rowAut !== null && (int) ($rowAut['Valido'] ?? 0) === 0) {
                    throw new Exception("El autorizador seleccionado (USERID {$autorizadorId}) no tiene permisos (U_SolComp='Y') para el almacén {$whsCode}.");
                }

                if ($seriesSAP <= 0) {
                    $rsSer = @odbc_exec($conn, "SELECT \"Series\" FROM \"NNM1\" WHERE \"ObjectCode\" = '1470000113' AND \"BPLId\" = {$bplIdSAP} AND \"Locked\" = 'N' ORDER BY \"Series\" ASC LIMIT 1");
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

            $fechaDoc = substr((string) $req['fecha'], 0, 10);
            $fechaVal = substr((string) ($req['fechaValidoHasta'] ?: $fechaDoc), 0, 10);
            $fechaTax = substr((string) ($req['fechaDocumento'] ?: $fechaDoc), 0, 10);
            $fechaReq = substr((string) ($req['fechaNecesaria'] ?: $fechaDoc), 0, 10);

            $docLines = [];
            foreach ($productos as $prod) {
                $lineTax     = trim((string) ($prod['taxCode'] ?? '')) ?: $defaultTax;
                $lineReqDate = !empty($prod['fechaNecesaria']) ? substr((string) $prod['fechaNecesaria'], 0, 10) : $fechaReq;

                if ($docType === 'S') {
                    $line = [
                        'ItemDescription' => mb_substr((string) ($prod['descripcion'] ?? ''), 0, 100),
                        'AccountCode'     => trim((string) ($prod['acctCode'] ?? '')),
                        'WarehouseCode'   => $whsCode,
                        'TaxCode'         => $lineTax,
                        'RequiredDate'    => $lineReqDate,
                    ];
                    $precioSvc = (float) ($prod['precio'] ?? 0);
                    if ($precioSvc > 0) {
                        $line['UnitPrice'] = $precioSvc;
                    }
                    if ((float) ($prod['descuento'] ?? 0) > 0) {
                        $line['DiscountPercent'] = (float) $prod['descuento'];
                    }
                } else {
                    $line = [
                        'ItemCode'        => (string) $prod['clave'],
                        'ItemDescription' => mb_substr((string) ($prod['descripcion'] ?? ''), 0, 100),
                        'Quantity'        => (float) ($prod['cantidad'] ?? 1),
                        'UnitPrice'       => (float) ($prod['precio'] ?? 0),
                        'DiscountPercent' => (float) ($prod['descuento'] ?? 0),
                        'WarehouseCode'   => $whsCode,
                        'TaxCode'         => $lineTax,
                        'RequiredDate'    => $lineReqDate,
                    ];
                }

                if (!empty($prod['lineVendor'])) {
                    $line['LineVendor'] = trim((string) $prod['lineVendor']);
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

                $docLines[] = $line;
            }

            $payload = [
                'DocType'                 => $docType === 'S' ? 'dDocument_Service' : 'dDocument_Items',
                'ReqType'                 => 171, // Siempre Empleado (OHEM)
                'Requester'               => $requesterEmpId,
                'RequesterName'           => mb_substr($requesterName, 0, 150),
                'SendNotification'        => !empty($req['notifyEmail']) ? 'tYES' : 'tNO',
                'DocDate'                 => $fechaDoc,
                'DocDueDate'              => $fechaVal,
                'TaxDate'                 => $fechaTax,
                'RequriedDate'            => $fechaReq, // Nombre oficial del campo en SAP B1 Service Layer
                'BPL_IDAssignedToInvoice' => $bplIdSAP,
                'DocumentsOwner'          => $ownerCode,
                'Comments'                => mb_substr((string) ($req['observaciones'] ?: "Requisición Web #{$req['codigo']}"), 0, 254),
                'U_WhsCode'               => $whsCode,
                'U_Autorizador'           => $autorizadorId,
                'U_Authorized'            => 'U',
                'U_Prioridad'             => (string) ($req['prioridad'] ?: 'Normal'),
                'U_userName'              => mb_substr((string) user()->username, 0, 50),
                'U_Solicitante'           => mb_substr($requesterName, 0, 50),
                'DocumentLines'           => $docLines,
            ];

            if ($seriesSAP > 0) {
                $payload['Series'] = $seriesSAP;
            }
            if (!empty($req['departmentCode'])) {
                $payload['RequesterDepartment'] = (int) $req['departmentCode'];
            }
            if (!empty($req['requesterEmail'])) {
                $payload['RequesterEmail'] = mb_substr((string) $req['requesterEmail'], 0, 100);
            }
            if (!empty($req['nombreAutorizador'])) {
                $payload['U_NombreEmpleado'] = mb_substr((string) $req['nombreAutorizador'], 0, 40);
            }
            if (!empty($req['docEntryLLS']) && (int) $req['docEntryLLS'] > 0) {
                $payload['U_DocEntryLLS'] = (int) $req['docEntryLLS'];
            }
            if (!empty($req['proyecto'])) {
                $payload['Project'] = (string) $req['proyecto'];
            }
            if (!empty($req['moneda'])) {
                $payload['DocCurrency'] = (string) $req['moneda'];
                if (strtoupper((string) $req['moneda']) !== 'MXP' && (float) ($req['tipoCambio'] ?? 0) > 0) {
                    $payload['DocRate'] = (float) $req['tipoCambio'];
                }
            }

            $sapRes   = $this->requestServiceLayer($idEmpresa, 'POST', 'PurchaseRequests', $payload);
            $docEntry = (int) ($sapRes['DocEntry'] ?? 0);
            $docNum   = (int) ($sapRes['DocNum'] ?? $docEntry);

            // Releer U_Authorized real desde SAP (el Transaction Notification puede auto-autorizarla a 'Y')
            $authFinal = 'U';
            if ($docEntry > 0) {
                try {
                    $connCheck = $this->connectODBC($idEmpresa);
                    $rsCheck = @odbc_exec($connCheck, "SELECT IFNULL(\"U_Authorized\", 'U') AS \"U_Authorized\" FROM \"OPRQ\" WHERE \"DocEntry\" = {$docEntry} LIMIT 1");
                    if ($rsCheck && ($rChk = odbc_fetch_array($rsCheck))) {
                        $authFinal = strtoupper(trim((string) ($rChk['U_Authorized'] ?? 'U'))) ?: 'U';
                        odbc_free_result($rsCheck);
                    }
                    odbc_close($connCheck);
                } catch (Throwable $ignore) {
                }
            }

            $this->purchaseRequestsModel->update($idRequest, [
                'seriesSAP'        => $seriesSAP ?: ($req['seriesSAP'] ?? null),
                'reqType'          => 171,
                'requesterCode'    => $requesterEmpId,
                'requesterName'    => mb_substr($requesterName, 0, 150),
                'ownerCodeSAP'     => $ownerCode,
                'authorizedStatus' => $authFinal,
                'sapDocEntry'      => $docEntry,
                'sapDocNum'        => $docNum,
                'sapSynced'        => 1,
                'status'           => 'ABI',
                'updated_by'       => (int) user()->id,
            ]);

            $this->requestLogModel->record([
                'idRequest'   => $idRequest,
                'uuidRequest' => $req['UUID'] ?? null,
                'idEmpresa'   => $idEmpresa,
                'sapDocEntry' => $docEntry,
                'sapDocNum'   => $docNum,
                'action'      => 'SEND_SAP',
                'description' => "Requisición creada en SAP (DocNum: {$docNum}, DocEntry: {$docEntry}, U_Authorized: {$authFinal})",
                'payload'     => $payload,
            ]);

            $this->log->save([
                'description' => "Requisición #{$req['codigo']} enviada a SAP -> DocNum {$docNum}",
                'user'        => user()->username,
            ]);

            return $this->response->setJSON([
                'error'            => false,
                'message'          => "Requisición creada en SAP exitosamente (DocNum: {$docNum}).",
                'docEntry'         => $docEntry,
                'docNum'           => $docNum,
                'authorizedStatus' => $authFinal,
                'token'            => csrf_hash(),
            ]);
        } catch (Throwable $e) {
            return $this->response->setJSON([
                'error'   => true,
                'message' => $e->getMessage(),
                'token'   => csrf_hash(),
            ]);
        }
    }

    /**
     * Autorizar o rechazar una Requisición en SAP vía Service Layer (PATCH /PurchaseRequests(DocEntry)).
     */
    public function authorizeRequest()
    {
        try {
            if (!$this->canAuthorizeRequest()) {
                throw new Exception('No tienes permiso (purchaseRequestsSAP-authorize) para autorizar Requisiciones de Compra.');
            }

            $idEmpresa   = (int) ($this->request->getPost('idEmpresa') ?? 0);
            $sapDocEntry = (int) ($this->request->getPost('sapDocEntry') ?? 0);
            $idRequest   = (int) ($this->request->getPost('idRequest') ?? 0);
            $decision    = strtoupper(trim((string) ($this->request->getPost('decision') ?? 'Y')));
            $comment     = trim((string) ($this->request->getPost('comment') ?? ''));

            if (!in_array($decision, ['Y', 'N', 'U'], true)) {
                throw new Exception('Valor de autorización inválido.');
            }

            $db = \Config\Database::connect();
            $localReq = null;
            if ($db->tableExists('purchase_requests_sap')) {
                if ($idRequest > 0) {
                    $localReq = $this->purchaseRequestsModel->find($idRequest);
                    if ($localReq) {
                        $idEmpresa   = (int) ($localReq['idEmpresa'] ?? $idEmpresa);
                        $sapDocEntry = (int) ($localReq['sapDocEntry'] ?? $sapDocEntry);
                    }
                } elseif ($sapDocEntry > 0 && $idEmpresa > 0) {
                    $localReq = $this->purchaseRequestsModel
                        ->where('idEmpresa', $idEmpresa)
                        ->where('sapDocEntry', $sapDocEntry)
                        ->first();
                }
            }

            if ($idEmpresa <= 0 || $sapDocEntry <= 0) {
                throw new Exception('Faltan datos de Empresa o DocEntry de SAP para autorizar.');
            }

            $uid          = (int) user()->id;
            $approverName = trim((user()->firstname ?? '') . ' ' . (user()->lastname ?? '')) ?: (string) user()->username;
            $sapUserId    = $this->resolveLinkedSapUserId($idEmpresa, $uid);

            $patchPayload = [
                'U_Authorized'   => $decision,
                'U_AuthrzdCmmnt' => mb_substr($comment !== '' ? $comment : ("Actualizado por {$approverName}"), 0, 100),
            ];
            if ($sapUserId > 0) {
                $patchPayload['U_Autorizador']    = $sapUserId;
                $patchPayload['U_NombreEmpleado'] = mb_substr($approverName, 0, 40);
            }

            $this->requestServiceLayer($idEmpresa, 'PATCH', "PurchaseRequests({$sapDocEntry})", $patchPayload);

            if ($localReq) {
                $this->purchaseRequestsModel->update((int) $localReq['id'], [
                    'authorizedStatus'  => $decision,
                    'authorizedComment' => $patchPayload['U_AuthrzdCmmnt'],
                    'authorized_by'     => $uid,
                    'authorized_at'     => date('Y-m-d H:i:s'),
                    'updated_by'        => $uid,
                ]);
            }

            $labelDec = $decision === 'Y' ? 'AUTORIZADA' : ($decision === 'N' ? 'NO AUTORIZADA' : 'SIN DEFINIR');
            if ($db->tableExists('purchase_requests_sap_logs')) {
                $this->requestLogModel->record([
                    'idRequest'   => (int) ($localReq['id'] ?? 0),
                    'uuidRequest' => $localReq['UUID'] ?? null,
                    'idEmpresa'   => $idEmpresa,
                    'sapDocEntry' => $sapDocEntry,
                    'sapDocNum'   => (int) ($localReq['sapDocNum'] ?? 0),
                    'action'      => $decision === 'Y' ? 'AUTHORIZE' : 'REJECT_AUTH',
                    'description' => "Requisición DocEntry {$sapDocEntry} marcada como {$labelDec} por {$approverName}. {$comment}",
                    'changes'     => $patchPayload,
                ]);
            }

            $this->log->save([
                'description' => "Requisición SAP DocEntry {$sapDocEntry} -> {$labelDec} por " . user()->username,
                'user'        => user()->username,
            ]);

            return $this->response->setJSON([
                'error'    => false,
                'message'  => "Requisición marcada como {$labelDec} en SAP correctamente.",
                'decision' => $decision,
                'token'    => csrf_hash(),
            ]);
        } catch (Throwable $e) {
            return $this->response->setJSON([
                'error'   => true,
                'message' => $e->getMessage(),
                'token'   => csrf_hash(),
            ]);
        }
    }

    // =========================================================================
    // 7. IMPRESIÓN PDF REQUISICIÓN DE COMPRA (SBO_RP_REQUISICION + FIRMAS + TCPDF)
    // =========================================================================

    public function printRequest(int $idRequest)
    {
        $auth = service('authentication');
        if (!$auth->check()) {
            return redirect()->route('admin');
        }

        $uid = (int) user()->id;
        $empresas = $this->empresa->mdlEmpresasPorUsuario($uid);
        $empresasID = count($empresas) === 0 ? [0] : array_map('intval', array_column($empresas, 'id'));
        $allowedBranches = $this->getAllowedBranchIdsForUser($uid, $empresasID);

        $builder = $this->purchaseRequestsModel->builder();
        $this->applyCompanyFilter($builder, 'purchase_requests_sap', $empresasID);
        $builder->whereIn('idSucursal', $allowedBranches);
        $builder->where('deleted_at', null);
        if (!$this->canViewAll()) {
            $builder->where('idSolicitanteWeb', $uid);
        }
        $req = $builder->where('id', $idRequest)->get()->getRowArray();

        if (!$req || (int) ($req['sapSynced'] ?? 0) !== 1 || (int) ($req['sapDocEntry'] ?? 0) <= 0) {
            return $this->response
                ->setStatusCode(404)
                ->setHeader('Content-Type', 'text/plain; charset=UTF-8')
                ->setBody('Requisición no encontrada o aún no sincronizada en SAP.');
        }

        return $this->streamPurchaseRequestPdf((int) ($req['idEmpresa'] ?? 1), (int) $req['sapDocEntry']);
    }

    public function printSapRequest(int $idEmpresa, int $docEntry)
    {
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

        return $this->streamPurchaseRequestPdf($idEmpresa, $docEntry);
    }

    private function streamPurchaseRequestPdf(int $idEmpresa, int $docEntry)
    {
        try {
            $built = $this->buildPurchaseRequestPdfBinary($idEmpresa, $docEntry);
        } catch (Throwable $e) {
            return $this->response
                ->setStatusCode(500)
                ->setHeader('Content-Type', 'text/plain; charset=UTF-8')
                ->setBody('Error generando PDF de Requisición de Compra: ' . $e->getMessage());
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

    private function buildPurchaseRequestPdfBinary(int $idEmpresa, int $docEntry): array
    {
        $templateHtml = $this->cargarPlantillaRequisicion('requisicion_compra.html');
        if ($templateHtml === '') {
            throw new Exception('No se encontró writable/templates/purchase_requests_sap/requisicion_compra.html.');
        }

        $spData = $this->fetchPurchaseRequestSPData($idEmpresa, $docEntry);
        $hdr    = $spData['header'];
        $lines  = $spData['lines'];

        $datosEmpresa = $this->empresa->find($idEmpresa) ?: $this->empresa->first();
        $rutasLogo = [
            'writable/templates/purchase_requests_sap/logoReportes.png',
            'writable/templates/purchase_orders_sap/logoReportes.png',
            'writable/templates/sales_orders_sap/logoReportes.png',
            'writable/templates/invoices_sap/logoReportes.png',
            'writable/templates/vales/logoReportes.png',
            'public/img/logoReportes.png',
            'public/images/logoReportes.png',
        ];
        if (!empty($datosEmpresa['logo'])) {
            array_unshift($rutasLogo, 'public/images/logo/' . $datosEmpresa['logo']);
        }
        $logoPath = $this->prepararImagenTCPDF($rutasLogo, 'pdf_req_logo_' . $idEmpresa);
        $logoHtml = $logoPath ? '<img src="' . $logoPath . '" style="width:130px;">' : '';

        $isAuthorized = (strtoupper(trim($hdr['uAuthorized'])) === 'Y');

        // Firma de quien Capturó
        $firmaCapturoHtml = '&nbsp;';
        $firmaCapRaw = trim((string) ($hdr['firmaCapturo'] ?? ''));
        if ($firmaCapRaw !== '') {
            $firmaCapAbs = $this->resolveSapShareFilePath($idEmpresa, $firmaCapRaw);
            if ($firmaCapAbs !== '') {
                $firmaCapTcpdf = $this->prepararFirmaTCPDF($firmaCapAbs, 'sig_req_cap_' . md5($firmaCapAbs));
                if ($firmaCapTcpdf !== '') {
                    $firmaCapturoHtml = '<img src="' . $firmaCapTcpdf . '" style="height:36px;">';
                }
            }
        }

        // Firma del Autorizador (SOLO si U_Authorized = 'Y')
        $firmaAutorizadorHtml = '&nbsp;';
        if ($isAuthorized) {
            $firmaAutRaw = trim((string) ($hdr['firmaAutorizador'] ?? ''));
            if ($firmaAutRaw !== '') {
                $firmaAutAbs = $this->resolveSapShareFilePath($idEmpresa, $firmaAutRaw);
                if ($firmaAutAbs !== '') {
                    $firmaAutTcpdf = $this->prepararFirmaTCPDF($firmaAutAbs, 'sig_req_aut_' . md5($firmaAutAbs));
                    if ($firmaAutTcpdf !== '') {
                        $firmaAutorizadorHtml = '<img src="' . $firmaAutTcpdf . '" style="height:36px;">';
                    }
                }
            }
        }

        $fmtQty = static function (float $val): string {
            if (floor($val) == $val) {
                return number_format($val, 2);
            }
            return rtrim(rtrim(number_format($val, 4), '0'), '.');
        };

        $filasPartidas = '';
        foreach ($lines as $ln) {
            $filasPartidas .= '<tr>'
                . '<td width="14%" align="left"   style="font-size:7.6pt; border-left:0.5px solid #444444; border-bottom:0.3px solid #cccccc;">' . esc($ln['itemCode']) . '</td>'
                . '<td width="44%" align="left"   style="font-size:7.6pt; border-bottom:0.3px solid #cccccc;">' . nl2br(esc($ln['dscription'])) . '</td>'
                . '<td width="11%" align="center" style="font-size:7.6pt; border-bottom:0.3px solid #cccccc;">' . esc($ln['uomCode'] ?: 'PIEZA') . '</td>'
                . '<td width="10%" align="right"  style="font-size:7.6pt; border-bottom:0.3px solid #cccccc;">' . $fmtQty((float) $ln['quantity']) . '</td>'
                . '<td width="11%" align="right"  style="font-size:7.6pt; border-bottom:0.3px solid #cccccc;">' . $fmtQty((float) $ln['ordenado']) . '</td>'
                . '<td width="10%" align="right"  style="font-size:7.6pt; border-right:0.5px solid #444444; border-bottom:0.3px solid #cccccc;">' . $fmtQty((float) $ln['surtido']) . '</td>'
                . '</tr>';
        }

        $badgeCancelada = ($hdr['canceled'] === 'Y')
            ? '<table width="100%" cellpadding="2" cellspacing="0" border="0" style="margin-top:3px;"><tr><td align="center" style="border:1px solid #c00000; color:#c00000; background-color:#fdecea; font-size:7.5pt; font-weight:bold;">CANCELADA EN SAP</td></tr></table>'
            : '';

        $filaFolioTaller = ((int) ($hdr['docEntryLLS'] ?? 0) > 0)
            ? '<tr><td width="48%" align="right" style="font-size:8pt; font-weight:bold;">Folio Taller:</td><td width="52%" align="center" style="font-size:8pt;">' . esc((string) $hdr['docEntryLLS']) . '</td></tr>'
            : '';

        $almacenCompleto   = trim($hdr['whsCode'] . ' ' . $hdr['whsName']);
        $autorizadorNombre = $hdr['autorizadorOC'] !== '' ? $hdr['autorizadorOC'] : $hdr['autorizadorRequi'];
        $serieFolio        = ($hdr['seriesName'] !== '' ? ($hdr['seriesName'] . '-') : '') . $hdr['docNum'];

        $reemplazos = [
            '{{LOGO_IMG}}'              => $logoHtml,
            '{{SUCURSAL_NOMBRE}}'       => esc($hdr['bplName']),
            '{{DOC_NUM}}'               => esc((string) $hdr['docNum']),
            '{{SERIES_NAME}}'           => esc($hdr['seriesName']),
            '{{BADGE_CANCELADA}}'       => $badgeCancelada,
            '{{ALMACEN_COMPLETO}}'      => esc($almacenCompleto),
            '{{SOLICITANTE}}'           => esc($hdr['solicitante']),
            '{{COMPRADOR}}'             => esc($hdr['comprador']),
            '{{COMENTARIOS}}'           => nl2br(esc($hdr['comments'])),
            '{{DOC_DATE}}'              => esc($hdr['docDate']),
            '{{DOC_DUE_DATE}}'          => esc($hdr['docDueDate']),
            '{{FILA_FOLIO_TALLER}}'     => $filaFolioTaller,
            '{{FILAS_PARTIDAS}}'        => $filasPartidas,
            '{{FIRMA_CAPTURO_IMG}}'     => $firmaCapturoHtml,
            '{{CAPTURO_NOMBRE}}'        => esc($hdr['capturo']),
            '{{FIRMA_AUTORIZADOR_IMG}}' => $firmaAutorizadorHtml,
            '{{AUTORIZADOR_NOMBRE}}'    => esc($autorizadorNombre),
        ];

        $htmlFinal = strtr($templateHtml, $reemplazos);

        $pdf = new class('P', 'mm', 'LETTER', true, 'UTF-8', false) extends \TCPDF {
            public bool $showUnauthorizedWatermark = false;

            public function Header()
            {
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

            public function Footer()
            {
                $this->SetY(-12);
                $this->SetDrawColor(34, 34, 34);
                $this->SetLineWidth(0.3);
                $this->Line(9, $this->GetY(), $this->getPageWidth() - 9, $this->GetY());
                $this->SetY(-11);
                $this->SetFont('helvetica', '', 7.5);
                $this->Cell(0, 6, 'Page ' . $this->getAliasNumPage() . ' of ' . $this->getAliasNbPages(), 0, 0, 'R');
            }
        };

        $pdf->showUnauthorizedWatermark = !$isAuthorized;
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

        $fileName  = preg_replace('/[^A-Za-z0-9_\-]/', '_', 'REQ_' . $serieFolio) . '.pdf';
        $pdfBinary = $pdf->Output($fileName, 'S');

        return [
            'pdfBinary'    => $pdfBinary,
            'fileName'     => $fileName,
            'serieFolio'   => $serieFolio,
            'header'       => $hdr,
            'lines'        => $lines,
            'isAuthorized' => $isAuthorized,
        ];
    }

    /**
     * Ejecuta CALL "SBO_RP_REQUISICION"(DocEntry) en SAP HANA.
     * Si el documento es de tipo Servicio (sin ItemCode en OITM) y el SP devuelve vacío,
     * usa consulta de respaldo con LEFT JOIN a OITM/OACT.
     */
    private function fetchPurchaseRequestSPData(int $idEmpresa, int $docEntry): array
    {
        $conn = $this->connectODBC($idEmpresa);

        try {
            $rows = [];
            $rs = @odbc_exec($conn, "CALL \"SBO_RP_REQUISICION\"({$docEntry})");
            if ($rs) {
                while ($r = odbc_fetch_array($rs)) {
                    $rows[] = $r;
                }
                odbc_free_result($rs);
            }

            // Respaldo para Requisiciones de Servicio (DocType = 'S') donde INNER JOIN OITM no devuelve filas
            if (empty($rows)) {
                $sqlFallback = "
                    SELECT
                        T0.\"DocEntry\", T0.\"DocNum\", T0.\"DocDate\", T0.\"DocDueDate\",
                        IFNULL(T3.\"BPLName\", '') AS \"BPLName\",
                        COALESCE(NULLIF(TRIM(T1.\"ItemCode\"), ''), NULLIF(TRIM(A.\"FormatCode\"), ''), IFNULL(T1.\"AcctCode\", 'SERVICIO')) AS \"ItemCode\",
                        CASE WHEN CAST(IFNULL(T1.\"Text\", '') AS NVARCHAR(500)) = '' THEN IFNULL(T1.\"Dscription\", '') ELSE CAST(IFNULL(T1.\"Text\", '') AS NVARCHAR(500)) END AS \"Dscription\",
                        IFNULL(T1.\"Quantity\", 1) AS \"Quantity\",
                        0 AS \"Ordenado\",
                        0 AS \"Surtido\",
                        IFNULL(T2.\"SeriesName\", '') AS \"SeriesName\",
                        CASE WHEN T0.\"DocType\" = 'S' THEN 'SERVICIO' ELSE COALESCE(NULLIF(TRIM(T1.\"UomCode\"), ''), 'PIEZA') END AS \"UomCode\",
                        IFNULL(T0.\"Comments\", '') AS \"Comments\",
                        IFNULL(T5.\"WhsCode\", IFNULL(T0.\"U_WhsCode\", '')) AS \"WhsCode\",
                        IFNULL(T5.\"WhsName\", '') AS \"WhsName\",
                        IFNULL(T8.\"lastName\", '') AS \"AutorizadorOC\",
                        IFNULL(T10.\"lastName\", '') AS \"Capturo\",
                        '\\\\192.168.0.191\\SAPFiles\\Imagenes\\' || IFNULL(T8.\"picture\", '') AS \"FirmaAutorizador\",
                        IFNULL(T9.\"lastName\", '') AS \"Comprador\",
                        '\\\\192.168.0.191\\SAPFiles\\Imagenes\\' || IFNULL(T10.\"picture\", '') AS \"FirmaCapturo\",
                        IFNULL(T0.\"ReqName\", '') AS \"Solicitante\",
                        IFNULL(T0.\"U_NombreEmpleado\", '') AS \"AutorizadorRequi\"
                    FROM \"OPRQ\" T0
                    INNER JOIN \"PRQ1\" T1 ON T0.\"DocEntry\" = T1.\"DocEntry\"
                    LEFT JOIN \"NNM1\" T2 ON T0.\"Series\" = T2.\"Series\"
                    LEFT JOIN \"OBPL\" T3 ON T0.\"BPLId\" = T3.\"BPLId\"
                    LEFT JOIN \"OACT\" A ON A.\"AcctCode\" = T1.\"AcctCode\"
                    LEFT JOIN \"OWHS\" T5 ON T5.\"WhsCode\" = T0.\"U_WhsCode\"
                    LEFT JOIN \"OUSR\" T81 ON T0.\"U_Autorizador\" = T81.\"USERID\"
                    LEFT JOIN \"OHEM\" T8 ON T81.\"USERID\" = T8.\"userId\"
                    LEFT JOIN \"OHEM\" T9 ON T0.\"OwnerCode\" = T9.\"empID\"
                    LEFT JOIN \"OHEM\" T10 ON T0.\"UserSign\" = T10.\"userId\"
                    WHERE T0.\"DocEntry\" = {$docEntry}
                    ORDER BY T1.\"LineNum\" ASC
                ";
                $rsFb = @odbc_exec($conn, $sqlFallback);
                if ($rsFb) {
                    while ($r = odbc_fetch_array($rsFb)) {
                        $rows[] = $r;
                    }
                    odbc_free_result($rsFb);
                }
            }

            if (empty($rows)) {
                throw new Exception("No se encontraron partidas para la Requisición DocEntry {$docEntry}.");
            }

            // Datos complementarios desde OPRQ (U_Authorized, CANCELED, DocStatus, U_DocEntryLLS)
            $uAuthorized = 'U';
            $canceled    = 'N';
            $docStatus   = 'O';
            $docEntryLLS = 0;

            $rsSt = @odbc_exec($conn, "
                SELECT
                    IFNULL(\"U_Authorized\", 'U') AS \"U_Authorized\",
                    IFNULL(\"CANCELED\", 'N') AS \"CANCELED\",
                    IFNULL(\"DocStatus\", 'O') AS \"DocStatus\",
                    IFNULL(\"U_DocEntryLLS\", 0) AS \"U_DocEntryLLS\"
                FROM \"OPRQ\"
                WHERE \"DocEntry\" = {$docEntry}
                LIMIT 1
            ");
            if ($rsSt && ($rst = odbc_fetch_array($rsSt))) {
                $uAuthorized = strtoupper(trim((string) ($rst['U_Authorized'] ?? 'U'))) ?: 'U';
                $cancRaw     = strtoupper(trim((string) ($rst['CANCELED'] ?? 'N')));
                $canceled    = in_array($cancRaw, ['Y', 'C'], true) ? 'Y' : 'N';
                $docStatus   = strtoupper(trim((string) ($rst['DocStatus'] ?? 'O')));
                $docEntryLLS = (int) ($rst['U_DocEntryLLS'] ?? 0);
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
                'docEntry'         => (int) ($first['DocEntry'] ?? $docEntry),
                'docNum'           => (int) ($first['DocNum'] ?? 0),
                'docDate'          => $fmtDate($first['DocDate'] ?? ''),
                'docDueDate'       => $fmtDate($first['DocDueDate'] ?? ''),
                'seriesName'       => trim($this->toUtf8($first['SeriesName'] ?? '')),
                'bplName'          => trim($this->toUtf8($first['BPLName'] ?? '')),
                'whsCode'          => trim($this->toUtf8($first['WhsCode'] ?? '')),
                'whsName'          => trim($this->toUtf8($first['WhsName'] ?? '')),
                'comments'         => trim($this->toUtf8($first['Comments'] ?? '')),
                'solicitante'      => trim($this->toUtf8($first['Solicitante'] ?? '')),
                'comprador'        => trim($this->toUtf8($first['Comprador'] ?? '')),
                'capturo'          => trim($this->toUtf8($first['Capturo'] ?? '')),
                'autorizadorOC'    => trim($this->toUtf8($first['AutorizadorOC'] ?? '')),
                'autorizadorRequi' => trim($this->toUtf8($first['AutorizadorRequi'] ?? '')),
                'firmaCapturo'     => trim($this->toUtf8($first['FirmaCapturo'] ?? '')),
                'firmaAutorizador' => trim($this->toUtf8($first['FirmaAutorizador'] ?? '')),
                'uAuthorized'      => $uAuthorized,
                'canceled'         => $canceled,
                'docStatus'        => $docStatus,
                'docEntryLLS'      => $docEntryLLS,
            ];

            $lines = [];
            foreach ($rows as $row) {
                $lines[] = [
                    'itemCode'   => trim($this->toUtf8($row['ItemCode'] ?? '')),
                    'dscription' => trim($this->toUtf8($row['Dscription'] ?? '')),
                    'uomCode'    => trim($this->toUtf8($row['UomCode'] ?? 'PIEZA')),
                    'quantity'   => (float) ($row['Quantity'] ?? 0),
                    'ordenado'   => (float) ($row['Ordenado'] ?? 0),
                    'surtido'    => (float) ($row['Surtido'] ?? 0),
                ];
            }

            return [
                'header' => $header,
                'lines'  => $lines,
            ];
        } finally {
            odbc_close($conn);
        }
    }

    private function cargarPlantillaRequisicion(string $fileName): string
    {
        $clean = basename($fileName);
        if (!preg_match('/^[a-zA-Z0-9_\-\.]+\.html$/', $clean)) {
            return '';
        }

        $path = WRITEPATH . 'templates/purchase_requests_sap/' . $clean;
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
    // 8. LOG DE MODIFICACIONES (MARIADB + ADOC DE SAP) Y MAPA DE RELACIONES
    // =========================================================================

    public function getRequestLogsAjax()
    {
        try {
            $idRequest   = (int) ($this->request->getPost('idRequest') ?? 0);
            $idEmpresa   = (int) ($this->request->getPost('idEmpresa') ?? 0);
            $sapDocEntry = (int) ($this->request->getPost('sapDocEntry') ?? 0);
            $db          = \Config\Database::connect();

            if ($idRequest > 0 && $db->tableExists('purchase_requests_sap')) {
                $req = $this->purchaseRequestsModel->find($idRequest);
                if ($req) {
                    $idEmpresa   = (int) ($req['idEmpresa'] ?? $idEmpresa);
                    $sapDocEntry = (int) ($req['sapDocEntry'] ?? $sapDocEntry);
                }
            }

            $localLogs = [];
            if ($db->tableExists('purchase_requests_sap_logs') && ($idRequest > 0 || ($sapDocEntry > 0 && $idEmpresa > 0))) {
                $logBuilder = $this->requestLogModel->builder();
                $logBuilder->groupStart();
                if ($idRequest > 0) {
                    $logBuilder->where('idRequest', $idRequest);
                }
                if ($sapDocEntry > 0 && $idEmpresa > 0) {
                    if ($idRequest > 0) {
                        $logBuilder->orGroupStart()
                            ->where('idEmpresa', $idEmpresa)
                            ->where('sapDocEntry', $sapDocEntry)
                            ->groupEnd();
                    } else {
                        $logBuilder->where('idEmpresa', $idEmpresa)->where('sapDocEntry', $sapDocEntry);
                    }
                }
                $logBuilder->groupEnd();

                $localLogs = $logBuilder->orderBy('id', 'DESC')->get()->getResultArray();
                foreach ($localLogs as &$l) {
                    $l['changes'] = !empty($l['changes_json']) ? json_decode($l['changes_json'], true) : null;
                }
                unset($l);
            }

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
                            IFNULL(A.\"U_Authorized\", 'U') AS \"U_Authorized\",
                            CASE WHEN IFNULL(A.\"DocCur\", 'MXP') = 'MXP' THEN IFNULL(A.\"DocTotal\", 0) ELSE IFNULL(A.\"DocTotalFC\", 0) END AS \"DocTotal\",
                            IFNULL(A.\"DocCur\", 'MXP') AS \"DocCur\",
                            A.\"Comments\",
                            COALESCE(U.\"U_NAME\", CAST(A.\"UserSign2\" AS NVARCHAR(30))) AS \"UsuarioSAP\"
                        FROM \"ADOC\" A
                        LEFT JOIN \"OUSR\" U ON U.\"USERID\" = A.\"UserSign2\"
                        WHERE A.\"ObjType\" = '1470000113'
                          AND A.\"DocEntry\" = {$sapDocEntry}
                        ORDER BY A.\"LogInstanc\" DESC
                    ";
                    $rs = @odbc_exec($conn, $sqlHist);
                    if ($rs) {
                        while ($row = odbc_fetch_array($rs)) {
                            $ts  = str_pad((string) ($row['UpdateTS'] ?? '0'), 6, '0', STR_PAD_LEFT);
                            $hms = substr($ts, 0, 2) . ':' . substr($ts, 2, 2) . ':' . substr($ts, 4, 2);
                            $sapHistory[] = [
                                'instancia'   => (int) ($row['LogInstanc'] ?? 0),
                                'fecha'       => trim((string) ($row['UpdateDate'] ?? '')) . ' ' . $hms,
                                'usuario'     => trim($this->toUtf8($row['UsuarioSAP'] ?? '')),
                                'estatus'     => trim((string) ($row['DocStatus'] ?? '')) . ' / Aut:' . trim((string) ($row['U_Authorized'] ?? 'U')),
                                'total'       => round((float) ($row['DocTotal'] ?? 0), 2),
                                'moneda'      => trim($this->toUtf8($row['DocCur'] ?? 'MXP')),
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
                'error'      => false,
                'localLogs'  => $localLogs,
                'sapHistory' => $sapHistory,
                'token'      => csrf_hash(),
            ]);
        } catch (Throwable $e) {
            return $this->response->setJSON([
                'error'   => true,
                'message' => $e->getMessage(),
                'token'   => csrf_hash(),
            ]);
        }
    }

    /**
     * Mapa de Relaciones completo hacia adelante partiendo de la Requisición (OPRQ / 1470000113):
     * OPRQ -> OPQT (540000006) -> OPOR (22) -> OPDN (20) -> ORPD (21) -> OPCH (18) -> ORPC (19) -> OVPM (46)
     */
    public function getRelationshipMapAjax()
    {
        try {
            $idRequest   = (int) ($this->request->getPost('idRequest') ?? 0);
            $idEmpresa   = (int) ($this->request->getPost('idEmpresa') ?? 0);
            $sapDocEntry = (int) ($this->request->getPost('sapDocEntry') ?? 0);

            $req = null;
            if ($idRequest > 0) {
                $req = $this->purchaseRequestsModel->find($idRequest);
                if (!$req) {
                    throw new Exception('Requisición no encontrada.');
                }
                $idEmpresa   = (int) ($req['idEmpresa'] ?? 1);
                $sapDocEntry = (int) ($req['sapDocEntry'] ?? 0);
            }

            $nodes = [];
            $edges = [];

            if ($sapDocEntry <= 0) {
                if (!$req) {
                    throw new Exception('No se recibió un documento válido.');
                }
                $localId = 'LOCAL_OPRQ_' . $req['id'];
                $nodes[$localId] = [
                    'id'       => $localId,
                    'group'    => 'Requisición (Borrador)',
                    'objType'  => 1470000113,
                    'docEntry' => (int) $req['id'],
                    'docNum'   => 'BOR-' . $req['codigo'],
                    'fecha'    => (string) ($req['fecha'] ?? ''),
                    'total'    => (float) ($req['total'] ?? 0),
                    'moneda'   => (string) ($req['moneda'] ?? 'MXP'),
                    'status'   => 'Local',
                    'color'    => '#6c757d',
                    'current'  => true,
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
                // 1. Requisición actual (OPRQ / 1470000113)
                $rsReq = odbc_exec($conn, "
                    SELECT \"DocEntry\", \"DocNum\", TO_VARCHAR(\"DocDate\", 'YYYY-MM-DD') AS \"DocDate\",
                           IFNULL(\"DocCur\", 'MXP') AS \"DocCur\", IFNULL(\"DocRate\", 1) AS \"DocRate\",
                           IFNULL(\"DocTotal\", 0) AS \"DocTotal\", IFNULL(\"DocTotalFC\", 0) AS \"DocTotalFC\",
                           \"DocStatus\", \"CANCELED\", IFNULL(\"U_Authorized\", 'U') AS \"U_Authorized\"
                    FROM \"OPRQ\" WHERE \"DocEntry\" = {$sapDocEntry} LIMIT 1
                ");
                $reqRow = $rsReq ? odbc_fetch_array($rsReq) : null;
                if ($rsReq) {
                    odbc_free_result($rsReq);
                }

                $rCur   = trim($this->toUtf8($reqRow['DocCur'] ?? 'MXP'));
                $rTotal = ($rCur === 'MXP') ? (float) ($reqRow['DocTotal'] ?? 0) : (float) ($reqRow['DocTotalFC'] ?? 0);
                $rAuth  = strtoupper(trim((string) ($reqRow['U_Authorized'] ?? 'U'))) === 'Y' ? 'Autorizada' : 'No Aut.';

                $reqNodeId = 'OPRQ_' . $sapDocEntry;
                $nodes[$reqNodeId] = [
                    'id'         => $reqNodeId,
                    'group'      => 'Requisición (OPRQ)',
                    'objType'    => 1470000113,
                    'docEntry'   => $sapDocEntry,
                    'docNum'     => (string) ($reqRow['DocNum'] ?? $sapDocEntry),
                    'fecha'      => trim((string) ($reqRow['DocDate'] ?? '')),
                    'total'      => round($rTotal, 2),
                    'totalMXP'   => round((float) ($reqRow['DocTotal'] ?? 0), 2),
                    'moneda'     => $rCur,
                    'tipoCambio' => round((float) ($reqRow['DocRate'] ?? 1), 4),
                    'status'     => (($reqRow['CANCELED'] ?? 'N') === 'Y') ? 'Cancelada' : (($reqRow['DocStatus'] ?? 'O') === 'C' ? "Cerrada ({$rAuth})" : "Abierta ({$rAuth})"),
                    'color'      => '#6f42c1',
                    'current'    => true,
                ];

                // 2. Ofertas de Compra (OPQT / 540000006)
                $pqtEntries = [];
                $rsPqt = @odbc_exec($conn, "
                    SELECT DISTINCT Q.\"DocEntry\", Q.\"DocNum\", TO_VARCHAR(Q.\"DocDate\", 'YYYY-MM-DD') AS \"DocDate\",
                           IFNULL(Q.\"DocCur\", 'MXP') AS \"DocCur\", IFNULL(Q.\"DocRate\", 1) AS \"DocRate\",
                           IFNULL(Q.\"DocTotal\", 0) AS \"DocTotal\", IFNULL(Q.\"DocTotalFC\", 0) AS \"DocTotalFC\",
                           Q.\"DocStatus\", Q.\"CANCELED\"
                    FROM \"PQT1\" Q1
                    INNER JOIN \"OPQT\" Q ON Q.\"DocEntry\" = Q1.\"DocEntry\"
                    WHERE Q1.\"BaseEntry\" = {$sapDocEntry} AND Q1.\"BaseType\" = 1470000113
                ");
                if ($rsPqt) {
                    while ($q = odbc_fetch_array($rsPqt)) {
                        $qEntry = (int) $q['DocEntry'];
                        $pqtEntries[$qEntry] = $qEntry;
                        $qCur = trim($this->toUtf8($q['DocCur'] ?? 'MXP'));
                        $qTot = ($qCur === 'MXP') ? (float) $q['DocTotal'] : (float) $q['DocTotalFC'];
                        $qId  = 'OPQT_' . $qEntry;
                        $nodes[$qId] = [
                            'id'         => $qId,
                            'group'      => 'Oferta de Compra',
                            'objType'    => 540000006,
                            'docEntry'   => $qEntry,
                            'docNum'     => (string) $q['DocNum'],
                            'fecha'      => trim((string) $q['DocDate']),
                            'total'      => round($qTot, 2),
                            'totalMXP'   => round((float) $q['DocTotal'], 2),
                            'moneda'     => $qCur,
                            'tipoCambio' => round((float) ($q['DocRate'] ?? 1), 4),
                            'status'     => ($q['CANCELED'] === 'Y') ? 'Cancelado' : ($q['DocStatus'] === 'C' ? 'Cerrado' : 'Abierto'),
                            'color'      => '#17a2b8',
                        ];
                        $edges[] = ['from' => $reqNodeId, 'to' => $qId, 'label' => 'Req -> Oferta'];
                    }
                    odbc_free_result($rsPqt);
                }

                // 3. Órdenes de Compra (OPOR / 22) directas desde OPRQ o vía OPQT
                $poEntries = [];
                $condPor = "(P1.\"BaseType\" = 1470000113 AND P1.\"BaseEntry\" = {$sapDocEntry})";
                if (!empty($pqtEntries)) {
                    $condPor .= ' OR (P1."BaseType" = 540000006 AND P1."BaseEntry" IN (' . implode(',', $pqtEntries) . '))';
                }

                $rsPor = @odbc_exec($conn, "
                    SELECT DISTINCT O.\"DocEntry\", O.\"DocNum\", TO_VARCHAR(O.\"DocDate\", 'YYYY-MM-DD') AS \"DocDate\",
                           IFNULL(O.\"DocCur\", 'MXP') AS \"DocCur\", IFNULL(O.\"DocRate\", 1) AS \"DocRate\",
                           IFNULL(O.\"DocTotal\", 0) AS \"DocTotal\", IFNULL(O.\"DocTotalFC\", 0) AS \"DocTotalFC\",
                           O.\"DocStatus\", O.\"CANCELED\", IFNULL(O.\"U_Authorized\", 'U') AS \"U_Authorized\",
                           P1.\"BaseType\", P1.\"BaseEntry\"
                    FROM \"POR1\" P1
                    INNER JOIN \"OPOR\" O ON O.\"DocEntry\" = P1.\"DocEntry\"
                    WHERE {$condPor}
                ");
                if ($rsPor) {
                    while ($o = odbc_fetch_array($rsPor)) {
                        $oEntry = (int) $o['DocEntry'];
                        $poEntries[$oEntry] = $oEntry;
                        $oCur  = trim($this->toUtf8($o['DocCur'] ?? 'MXP'));
                        $oTot  = ($oCur === 'MXP') ? (float) $o['DocTotal'] : (float) $o['DocTotalFC'];
                        $oAuth = strtoupper(trim((string) ($o['U_Authorized'] ?? 'U'))) === 'Y' ? 'Aut.' : 'No Aut.';
                        $oId   = 'OPOR_' . $oEntry;

                        $nodes[$oId] = [
                            'id'         => $oId,
                            'group'      => 'Orden de Compra',
                            'objType'    => 22,
                            'docEntry'   => $oEntry,
                            'docNum'     => (string) $o['DocNum'],
                            'fecha'      => trim((string) $o['DocDate']),
                            'total'      => round($oTot, 2),
                            'totalMXP'   => round((float) $o['DocTotal'], 2),
                            'moneda'     => $oCur,
                            'tipoCambio' => round((float) ($o['DocRate'] ?? 1), 4),
                            'status'     => ($o['CANCELED'] === 'Y') ? 'Cancelado' : ($o['DocStatus'] === 'C' ? "Cerrado ({$oAuth})" : "Abierto ({$oAuth})"),
                            'color'      => '#a82020',
                        ];

                        $fromId = ((int) $o['BaseType'] === 540000006) ? ('OPQT_' . $o['BaseEntry']) : $reqNodeId;
                        $edges[] = ['from' => $fromId, 'to' => $oId, 'label' => 'Pedido'];
                    }
                    odbc_free_result($rsPor);
                }

                // 4. Entradas de Mercancías (OPDN / 20)
                $grpoEntries = [];
                if (!empty($poEntries)) {
                    $inPo = implode(',', $poEntries);
                    $rsGrpo = @odbc_exec($conn, "
                        SELECT DISTINCT G.\"DocEntry\", G.\"DocNum\", TO_VARCHAR(G.\"DocDate\", 'YYYY-MM-DD') AS \"DocDate\",
                               IFNULL(G.\"DocCur\", 'MXP') AS \"DocCur\", IFNULL(G.\"DocRate\", 1) AS \"DocRate\",
                               IFNULL(G.\"DocTotal\", 0) AS \"DocTotal\", IFNULL(G.\"DocTotalFC\", 0) AS \"DocTotalFC\",
                               G.\"DocStatus\", G.\"CANCELED\", G1.\"BaseEntry\"
                        FROM \"PDN1\" G1
                        INNER JOIN \"OPDN\" G ON G.\"DocEntry\" = G1.\"DocEntry\"
                        WHERE G1.\"BaseEntry\" IN ({$inPo}) AND G1.\"BaseType\" = 22
                    ");
                    if ($rsGrpo) {
                        while ($g = odbc_fetch_array($rsGrpo)) {
                            $gEntry = (int) $g['DocEntry'];
                            $grpoEntries[$gEntry] = $gEntry;
                            $gCur = trim($this->toUtf8($g['DocCur'] ?? 'MXP'));
                            $gTot = ($gCur === 'MXP') ? (float) $g['DocTotal'] : (float) $g['DocTotalFC'];
                            $gId  = 'OPDN_' . $gEntry;

                            $nodes[$gId] = [
                                'id'         => $gId,
                                'group'      => 'Entrada Mercancías',
                                'objType'    => 20,
                                'docEntry'   => $gEntry,
                                'docNum'     => (string) $g['DocNum'],
                                'fecha'      => trim((string) $g['DocDate']),
                                'total'      => round($gTot, 2),
                                'totalMXP'   => round((float) $g['DocTotal'], 2),
                                'moneda'     => $gCur,
                                'tipoCambio' => round((float) ($g['DocRate'] ?? 1), 4),
                                'status'     => ($g['CANCELED'] === 'Y') ? 'Cancelado' : ($g['DocStatus'] === 'C' ? 'Cerrado' : 'Abierto'),
                                'color'      => '#007bff',
                            ];
                            $edges[] = ['from' => 'OPOR_' . $g['BaseEntry'], 'to' => $gId, 'label' => 'Entrada'];
                        }
                        odbc_free_result($rsGrpo);
                    }
                }

                // 5. Devoluciones (ORPD / 21)
                if (!empty($grpoEntries)) {
                    $inGrpo = implode(',', $grpoEntries);
                    $rsRpd = @odbc_exec($conn, "
                        SELECT DISTINCT R.\"DocEntry\", R.\"DocNum\", TO_VARCHAR(R.\"DocDate\", 'YYYY-MM-DD') AS \"DocDate\",
                               IFNULL(R.\"DocCur\", 'MXP') AS \"DocCur\", IFNULL(R.\"DocRate\", 1) AS \"DocRate\",
                               IFNULL(R.\"DocTotal\", 0) AS \"DocTotal\", IFNULL(R.\"DocTotalFC\", 0) AS \"DocTotalFC\",
                               R.\"CANCELED\", R1.\"BaseEntry\"
                        FROM \"RPD1\" R1
                        INNER JOIN \"ORPD\" R ON R.\"DocEntry\" = R1.\"DocEntry\"
                        WHERE R1.\"BaseEntry\" IN ({$inGrpo}) AND R1.\"BaseType\" = 20
                    ");
                    if ($rsRpd) {
                        while ($r = odbc_fetch_array($rsRpd)) {
                            $rCur = trim($this->toUtf8($r['DocCur'] ?? 'MXP'));
                            $rTot = ($rCur === 'MXP') ? (float) $r['DocTotal'] : (float) $r['DocTotalFC'];
                            $rId  = 'ORPD_' . $r['DocEntry'];
                            $nodes[$rId] = [
                                'id'         => $rId,
                                'group'      => 'Devolución Compra',
                                'objType'    => 21,
                                'docEntry'   => (int) $r['DocEntry'],
                                'docNum'     => (string) $r['DocNum'],
                                'fecha'      => trim((string) $r['DocDate']),
                                'total'      => round($rTot, 2),
                                'totalMXP'   => round((float) $r['DocTotal'], 2),
                                'moneda'     => $rCur,
                                'tipoCambio' => round((float) ($r['DocRate'] ?? 1), 4),
                                'status'     => ($r['CANCELED'] === 'Y') ? 'Cancelado' : 'Cerrado',
                                'color'      => '#dc3545',
                            ];
                            $edges[] = ['from' => 'OPDN_' . $r['BaseEntry'], 'to' => $rId, 'label' => 'Devolución'];
                        }
                        odbc_free_result($rsRpd);
                    }
                }

                // 6. Facturas Proveedor (OPCH / 18)
                $pchEntries = [];
                $pchConds   = [];
                if (!empty($poEntries)) {
                    $pchConds[] = '(P1."BaseType" = 22 AND P1."BaseEntry" IN (' . implode(',', $poEntries) . '))';
                }
                if (!empty($grpoEntries)) {
                    $pchConds[] = '(P1."BaseType" = 20 AND P1."BaseEntry" IN (' . implode(',', $grpoEntries) . '))';
                }

                if (!empty($pchConds)) {
                    $rsPch = @odbc_exec($conn, "
                        SELECT DISTINCT P.\"DocEntry\", P.\"DocNum\", TO_VARCHAR(P.\"DocDate\", 'YYYY-MM-DD') AS \"DocDate\",
                               IFNULL(P.\"DocCur\", 'MXP') AS \"DocCur\", IFNULL(P.\"DocRate\", 1) AS \"DocRate\",
                               IFNULL(P.\"DocTotal\", 0) AS \"DocTotal\", IFNULL(P.\"DocTotalFC\", 0) AS \"DocTotalFC\",
                               P.\"DocStatus\", P.\"CANCELED\", P1.\"BaseType\", P1.\"BaseEntry\"
                        FROM \"PCH1\" P1
                        INNER JOIN \"OPCH\" P ON P.\"DocEntry\" = P1.\"DocEntry\"
                        WHERE " . implode(' OR ', $pchConds)
                    );
                    if ($rsPch) {
                        while ($inv = odbc_fetch_array($rsPch)) {
                            $iEntry = (int) $inv['DocEntry'];
                            $pchEntries[$iEntry] = $iEntry;
                            $iCur = trim($this->toUtf8($inv['DocCur'] ?? 'MXP'));
                            $iTot = ($iCur === 'MXP') ? (float) $inv['DocTotal'] : (float) $inv['DocTotalFC'];
                            $iId  = 'OPCH_' . $iEntry;

                            $nodes[$iId] = [
                                'id'         => $iId,
                                'group'      => 'Factura Proveedor',
                                'objType'    => 18,
                                'docEntry'   => $iEntry,
                                'docNum'     => (string) $inv['DocNum'],
                                'fecha'      => trim((string) $inv['DocDate']),
                                'total'      => round($iTot, 2),
                                'totalMXP'   => round((float) $inv['DocTotal'], 2),
                                'moneda'     => $iCur,
                                'tipoCambio' => round((float) ($inv['DocRate'] ?? 1), 4),
                                'status'     => ($inv['CANCELED'] === 'Y') ? 'Cancelado' : ($inv['DocStatus'] === 'C' ? 'Pagada/Cerrada' : 'Abierta'),
                                'color'      => '#28a745',
                            ];

                            $fromId = ((int) $inv['BaseType'] === 20) ? ('OPDN_' . $inv['BaseEntry']) : ('OPOR_' . $inv['BaseEntry']);
                            $edges[] = ['from' => $fromId, 'to' => $iId, 'label' => 'Factura'];
                        }
                        odbc_free_result($rsPch);
                    }
                }

                // 7. Notas de Crédito (ORPC / 19) y Pagos Efectuados (OVPM / 46)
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
                                'id'         => $ncId,
                                'group'      => 'Nota Crédito Prov.',
                                'objType'    => 19,
                                'docEntry'   => (int) $nc['DocEntry'],
                                'docNum'     => (string) $nc['DocNum'],
                                'fecha'      => trim((string) $nc['DocDate']),
                                'total'      => round($nTot, 2),
                                'totalMXP'   => round((float) $nc['DocTotal'], 2),
                                'moneda'     => $nCur,
                                'tipoCambio' => round((float) ($nc['DocRate'] ?? 1), 4),
                                'status'     => ($nc['CANCELED'] === 'Y') ? 'Cancelado' : 'Aplicada',
                                'color'      => '#e83e8c',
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
                            $pId  = 'OVPM_' . $p['DocEntry'];
                            $nodes[$pId] = [
                                'id'         => $pId,
                                'group'      => 'Pago Efectuado',
                                'objType'    => 46,
                                'docEntry'   => (int) $p['DocEntry'],
                                'docNum'     => (string) $p['DocNum'],
                                'fecha'      => trim((string) $p['DocDate']),
                                'total'      => round($pTot, 2),
                                'totalMXP'   => round((float) $p['SumApplied'], 2),
                                'moneda'     => $pCur,
                                'tipoCambio' => round((float) ($p['DocRate'] ?? 1), 4),
                                'status'     => ($p['Canceled'] === 'Y') ? 'Cancelado' : 'Pagado',
                                'color'      => '#20c997',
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
                'error'   => true,
                'message' => $e->getMessage(),
                'token'   => csrf_hash(),
            ]);
        }
    }

    // =========================================================================
    // 9. HELPERS: RUTAS COMPARTIDAS (/mnt/sapfiles) E IMÁGENES TCPDF
    // =========================================================================

    protected function resolveSapShareFilePath(int $idEmpresa, string $rawPath): string
    {
        $rawPath = trim($rawPath);
        if ($rawPath === '' || str_ends_with($rawPath, '\\') || str_ends_with($rawPath, '/')) {
            return '';
        }

        if (is_file($rawPath) && is_readable($rawPath)) {
            return $rawPath;
        }

        $cfg = [];
        try {
            $db      = \Config\Database::connect();
            $tableSL = $this->serviceLayerModel->table ?? 'sapservicelayer';
            $builder = $this->serviceLayerModel->builder();
            if ($idEmpresa > 0) {
                $this->applyCompanyFilter($builder, $tableSL, $idEmpresa);
            }
            if ($db->fieldExists('deleted_at', $tableSL)) {
                $builder->where('deleted_at', null);
            }
            $cfg = $builder->get()->getRowArray() ?: [];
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

    private function prepararImagenTCPDF(array $rutasRelativas, string $cachePrefix): string
    {
        $archivoOrigen = '';
        foreach ($rutasRelativas as $rel) {
            $candidatoRoot = ROOTPATH . ltrim($rel, '/\\');
            $candidatoFc   = FCPATH . ltrim(preg_replace('#^public/#', '', $rel), '/\\');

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

    private function prepararFirmaTCPDF(string $archivoAbsoluto, string $cachePrefix): string
    {
        if ($archivoAbsoluto === '' || !is_file($archivoAbsoluto) || !is_readable($archivoAbsoluto)) {
            return '';
        }
        return $this->convertirImagenParaTCPDF($archivoAbsoluto, $cachePrefix);
    }

    private function convertirImagenParaTCPDF(string $archivoOrigen, string $cachePrefix): string
    {
        $publicCacheDir = rtrim(FCPATH, '/\\') . '/images/logo/';
        if (!is_dir($publicCacheDir)) {
            @mkdir($publicCacheDir, 0775, true);
        }

        $destinoJpg = $publicCacheDir . $cachePrefix . '.jpg';

        if (!is_file($destinoJpg) || @filemtime($archivoOrigen) > @filemtime($destinoJpg)) {
            if (function_exists('imagecreatefromstring')) {
                $raw    = @file_get_contents($archivoOrigen);
                $srcImg = $raw ? @imagecreatefromstring($raw) : false;
                if ($srcImg !== false) {
                    $w      = imagesx($srcImg);
                    $h      = imagesy($srcImg);
                    $canvas = imagecreatetruecolor($w, $h);
                    $white  = imagecolorallocate($canvas, 255, 255, 255);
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

    // =========================================================================
    // 10. CONEXIONES ODBC (SOLO LECTURA) Y SERVICE LAYER (ESCRITURA)
    // =========================================================================

    private function connectODBC(int $idEmpresa = 0)
    {
        $db      = \Config\Database::connect();
        $tableSL = $this->serviceLayerModel->table ?? 'sapservicelayer';
        $builder = $this->serviceLayerModel->builder();
        if ($idEmpresa > 0) {
            $this->applyCompanyFilter($builder, $tableSL, $idEmpresa);
        }
        if ($db->fieldExists('deleted_at', $tableSL)) {
            $builder->where('deleted_at', null);
        }
        $dataConect = $builder->get()->getRowArray()
            ?: $this->serviceLayerModel->where('deleted_at', null)->first();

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

    private function openServiceLayerSession(int $idEmpresa): array
    {
        $db      = \Config\Database::connect();
        $tableSL = $this->serviceLayerModel->table ?? 'sapservicelayer';
        $builder = $this->serviceLayerModel->builder();
        if ($idEmpresa > 0) {
            $this->applyCompanyFilter($builder, $tableSL, $idEmpresa);
        }
        if ($db->fieldExists('deleted_at', $tableSL)) {
            $builder->where('deleted_at', null);
        }
        $dataConect = $builder->get()->getRowArray()
            ?: $this->serviceLayerModel->where('deleted_at', null)->first();

        if (!$dataConect) {
            throw new Exception('No se encontró configuración de Service Layer.');
        }

        $baseUrl     = trim((string) ($dataConect['urlServiceLayer'] ?? $dataConect['url'] ?? ''), " \t\n\r\0\x0B/");
        $port        = trim((string) ($dataConect['port'] ?? $dataConect['portServiceLayer'] ?? ''));
        $companyDB   = trim((string) ($dataConect['companyDB'] ?? $dataConect['CompanyDB'] ?? ''));
        $userSAP     = trim((string) ($dataConect['username'] ?? $dataConect['userSAP'] ?? $dataConect['user'] ?? ''));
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
            'UserName'  => $userSAP,
            'Password'  => $passwordSAP,
        ], JSON_UNESCAPED_UNICODE);

        $chLogin = curl_init("{$baseUrl}/Login");
        curl_setopt_array($chLogin, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $loginPayload,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Content-Length: ' . strlen($loginPayload),
            ],
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
            CURLOPT_HEADER         => true,
            CURLOPT_TIMEOUT        => 30,
        ]);

        $loginResult   = curl_exec($chLogin);
        $curlErrLogin  = curl_error($chLogin);
        $httpCodeLogin = curl_getinfo($chLogin, CURLINFO_HTTP_CODE);
        $headerSize    = curl_getinfo($chLogin, CURLINFO_HEADER_SIZE);
        $headersLogin  = substr((string) $loginResult, 0, $headerSize);
        $bodyLogin     = substr((string) $loginResult, $headerSize);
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

    private function callServiceLayerWithSession(array $session, string $method, string $endpoint, array $payload = []): array
    {
        $verb    = strtoupper($method);
        $headers = ["Cookie: {$session['cookies']}"];
        $opts    = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST  => $verb,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
            CURLOPT_TIMEOUT        => 60,
        ];

        if ($verb !== 'GET' && $verb !== 'DELETE') {
            $jsonBody  = json_encode($payload, JSON_UNESCAPED_UNICODE);
            $headers[] = 'Content-Type: application/json';
            $headers[] = 'Content-Length: ' . strlen($jsonBody);
            $opts[CURLOPT_POSTFIELDS] = $jsonBody;
        }
        $opts[CURLOPT_HTTPHEADER] = $headers;

        $ch = curl_init($session['baseUrl'] . '/' . ltrim($endpoint, '/'));
        curl_setopt_array($ch, $opts);
        $result   = curl_exec($ch);
        $curlErr  = curl_error($ch);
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

    private function closeServiceLayerSession(array $session): void
    {
        if (empty($session['baseUrl']) || empty($session['cookies'])) {
            return;
        }
        $chLogout = curl_init("{$session['baseUrl']}/Logout");
        curl_setopt_array($chLogout, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_HTTPHEADER     => ["Cookie: {$session['cookies']}"],
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
            CURLOPT_TIMEOUT        => 5,
        ]);
        @curl_exec($chLogout);
        curl_close($chLogout);
    }

    private function requestServiceLayer(int $idEmpresa, string $method, string $endpoint, array $payload = []): array
    {
        $session = $this->openServiceLayerSession($idEmpresa);
        try {
            return $this->callServiceLayerWithSession($session, $method, $endpoint, $payload);
        } finally {
            $this->closeServiceLayerSession($session);
        }
    }

    private function toUtf8($value): string
    {
        if (is_null($value)) {
            return '';
        }
        if (mb_check_encoding((string) $value, 'UTF-8')) {
            return (string) $value;
        }
        return mb_convert_encoding((string) $value, 'UTF-8', 'ISO-8859-1');
    }
}
