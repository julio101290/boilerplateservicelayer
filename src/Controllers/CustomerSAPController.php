<?php

namespace julio101290\boilerplateservicelayer\Controllers;

use App\Controllers\BaseController;
use julio101290\boilerplateservicelayer\Models\SapservicelayerModel;
use julio101290\boilerplateservicelayer\Controllers\SapservicelayerController;
use CodeIgniter\API\ResponseTrait;
use julio101290\boilerplatelog\Models\LogModel;

class CustomerSAPController extends BaseController {

    use ResponseTrait;

    protected $log;
    protected $serviceLayerController;
    protected $serviceLayerModel;

    public function __construct() {
        $this->log = new LogModel();
        $this->serviceLayerController = new SapservicelayerController();
        $this->serviceLayerModel = new SapservicelayerModel();
        helper(['menu', 'utilerias']);
    }

    public function index() {
        helper('auth');

        if ($this->request->isAJAX()) {
            $request = service('request');
            $draw = (int) $request->getGet('draw');
            $start = max(0, (int) $request->getGet('start'));
            $length = (int) ($request->getGet('length') ?: 10);
            $searchValue = trim((string) ($request->getGet('search')['value'] ?? ''));
            $orderColumnIndex = (int) ($request->getGet('order')[0]['column'] ?? 1);
            $orderDir = strtolower((string) ($request->getGet('order')[0]['dir'] ?? 'asc'));

            $result = $this->getCustomersODBC($searchValue, $start, $length, $orderColumnIndex, $orderDir);

            return $this->response->setJSON([
                        'draw' => $draw,
                        'recordsTotal' => $result['recordsTotal'],
                        'recordsFiltered' => $result['recordsFiltered'],
                        'data' => $result['data'],
            ]);
        }

        $titulos['title'] = 'Clientes SAP';
        $titulos['subtitle'] = 'Catálogo de Clientes (Solo Clientes)';
        return view('julio101290\boilerplateservicelayer\Views\customerList', $titulos);
    }

    /**
     * Listado paginado de clientes (exclusivamente CardType = 'C') vía ODBC
     */
    private function getCustomersODBC(string $search, int $start, int $length, int $orderColumnIndex, string $orderDir): array {
        $conn = null;
        try {
            list($conn) = $this->getOdbcConnection();

            $udfMap = $this->getOcrdUdfMap($conn);
            $colFiscRegime = $udfMap['u_b1sys_fiscregime'] ?? null;
            $colRegFiscal = $udfMap['u_regimenfiscal'] ?? null;

            if ($colFiscRegime && $colRegFiscal) {
                $regimenExpr = "COALESCE(NULLIF(T0.\"{$colFiscRegime}\", ''), T0.\"{$colRegFiscal}\")";
            } elseif ($colFiscRegime) {
                $regimenExpr = "T0.\"{$colFiscRegime}\"";
            } elseif ($colRegFiscal) {
                $regimenExpr = "T0.\"{$colRegFiscal}\"";
            } else {
                $regimenExpr = "''";
            }

            $columnsMap = [
                1 => 'T0."CardCode"',
                2 => 'T0."CardName"',
                3 => 'T0."LicTradNum"',
                4 => 'T0."ZipCode"',
                5 => ($colFiscRegime ? "T0.\"{$colFiscRegime}\"" : ($colRegFiscal ? "T0.\"{$colRegFiscal}\"" : 'T0."CardCode"')),
                6 => 'T1."GroupName"',
                7 => 'T0."Phone1"',
                8 => 'T2."SlpName"',
                9 => 'T0."Balance"',
                10 => 'T0."validFor"',
            ];
            $orderExpr = $columnsMap[$orderColumnIndex] ?? 'T0."CardCode"';

            $searchEsc = str_replace("'", "''", $search);
            $whereBase = "WHERE T0.\"CardType\" = 'C'";
            $whereSearch = '';

            if ($search !== '') {
                $whereSearch = " AND (
                    UPPER(COALESCE(T0.\"CardCode\", '')) LIKE UPPER('%{$searchEsc}%')
                    OR UPPER(COALESCE(T0.\"CardName\", '')) LIKE UPPER('%{$searchEsc}%')
                    OR UPPER(COALESCE(T0.\"CardFName\", '')) LIKE UPPER('%{$searchEsc}%')
                    OR UPPER(COALESCE(T0.\"LicTradNum\", '')) LIKE UPPER('%{$searchEsc}%')
                    OR UPPER(COALESCE(T0.\"ZipCode\", '')) LIKE UPPER('%{$searchEsc}%')
                    OR UPPER(COALESCE(T0.\"Phone1\", '')) LIKE UPPER('%{$searchEsc}%')
                    OR UPPER(COALESCE(T0.\"E_Mail\", '')) LIKE UPPER('%{$searchEsc}%')
                    OR UPPER(COALESCE(T1.\"GroupName\", '')) LIKE UPPER('%{$searchEsc}%')
                    OR UPPER(COALESCE(T2.\"SlpName\", '')) LIKE UPPER('%{$searchEsc}%')
                )";
            }

            $totalStmt = odbc_exec($conn, "SELECT COUNT(*) AS total FROM OCRD T0 {$whereBase}");
            if (!$totalStmt) {
                throw new \Exception('Error count total: ' . odbc_errormsg($conn));
            }
            $recordsTotal = odbc_fetch_row($totalStmt) ? (int) odbc_result($totalStmt, 1) : 0;
            odbc_free_result($totalStmt);

            if ($whereSearch !== '') {
                $filteredSql = "SELECT COUNT(*) AS total
                                FROM OCRD T0
                                LEFT JOIN OCRG T1 ON T0.\"GroupCode\" = T1.\"GroupCode\"
                                LEFT JOIN OSLP T2 ON T0.\"SlpCode\" = T2.\"SlpCode\"
                                {$whereBase} {$whereSearch}";
                $filteredStmt = odbc_exec($conn, $filteredSql);
                if (!$filteredStmt) {
                    throw new \Exception('Error count filtered: ' . odbc_errormsg($conn));
                }
                $recordsFiltered = odbc_fetch_row($filteredStmt) ? (int) odbc_result($filteredStmt, 1) : 0;
                odbc_free_result($filteredStmt);
            } else {
                $recordsFiltered = $recordsTotal;
            }

            $dir = strtoupper($orderDir) === 'DESC' ? 'DESC' : 'ASC';
            $sql = "SELECT
                        T0.\"CardCode\",
                        T0.\"CardName\",
                        T0.\"LicTradNum\",
                        T0.\"ZipCode\",
                        {$regimenExpr} AS \"Regimen\",
                        T1.\"GroupName\",
                        T0.\"Phone1\",
                        T2.\"SlpName\",
                        T0.\"Balance\",
                        T0.\"Currency\",
                        T0.\"validFor\",
                        T0.\"frozenFor\"
                    FROM OCRD T0
                    LEFT JOIN OCRG T1 ON T0.\"GroupCode\" = T1.\"GroupCode\"
                    LEFT JOIN OSLP T2 ON T0.\"SlpCode\" = T2.\"SlpCode\"
                    {$whereBase} {$whereSearch}
                    ORDER BY {$orderExpr} {$dir}
                    LIMIT {$length} OFFSET {$start}";

            $stmt = odbc_exec($conn, $sql);
            if (!$stmt) {
                throw new \Exception('Error query clientes: ' . odbc_errormsg($conn));
            }

            $data = [];
            while ($row = odbc_fetch_array($stmt)) {
                $row = $this->utf8ize($row);
                $isActive = (($row['validFor'] ?? 'Y') === 'Y' && ($row['frozenFor'] ?? 'N') !== 'Y') ? 'Y' : 'N';

                $data[] = [
                    'CardCode' => $row['CardCode'] ?? '',
                    'CardName' => $row['CardName'] ?? '',
                    'LicTradNum' => $row['LicTradNum'] ?? '',
                    'ZipCode' => $row['ZipCode'] ?? '',
                    'Regimen' => $row['Regimen'] ?? '',
                    'GroupName' => $row['GroupName'] ?? '',
                    'Phone1' => $row['Phone1'] ?? '',
                    'SlpName' => $row['SlpName'] ?? '',
                    'Balance' => number_format((float) ($row['Balance'] ?? 0), 2),
                    'Currency' => $row['Currency'] ?? '',
                    'Active' => $isActive,
                ];
            }

            odbc_free_result($stmt);
            odbc_close($conn);

            return [
                'recordsTotal' => $recordsTotal,
                'recordsFiltered' => $recordsFiltered,
                'data' => $data,
            ];
        } catch (\Throwable $e) {
            if ($conn) {
                @odbc_close($conn);
            }
            log_message('error', 'CustomerSAPController::getCustomersODBC - ' . $e->getMessage());
            return [
                'recordsTotal' => 0,
                'recordsFiltered' => 0,
                'data' => [],
                'error' => true,
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * Obtiene datos generales, fiscales CFDI 4.0 y dirección fiscal (BillTo) de un cliente
     */
    public function getCustomer() {
        $conn = null;
        try {
            $cardCode = trim((string) $this->request->getGet('cardCode'));
            if ($cardCode === '') {
                return $this->response->setJSON(['error' => true, 'message' => 'Código de cliente requerido']);
            }

            list($conn) = $this->getOdbcConnection();
            $cardCodeEsc = str_replace("'", "''", $cardCode);

            // Detectar UDFs existentes físicamente en OCRD del esquema activo
            $udfMap = $this->getOcrdUdfMap($conn);
            $udfAliases = [
                'U_B1SYS_FiscRegime',
                'U_RegimenFiscal',
                'U_B1SYS_MainUsage',
                'U_B1SYS_SubjToTax',
                'U_EMails',
            ];

            $udfSelectParts = [];
            foreach ($udfAliases as $alias) {
                $realCol = $udfMap[strtolower($alias)] ?? null;
                $udfSelectParts[] = $realCol !== null ? "COALESCE(TO_NVARCHAR(\"{$realCol}\"), '') AS \"{$alias}\"" : "'' AS \"{$alias}\"";
            }
            $udfSelectSql = implode(",\n                        ", $udfSelectParts);

            $sql = "SELECT
                        \"CardCode\",
                        \"CardName\",
                        \"CardFName\",
                        \"LicTradNum\",
                        \"CmpPrivate\",
                        \"GroupCode\",
                        \"Currency\",
                        \"Phone1\",
                        \"Phone2\",
                        \"Cellular\",
                        \"E_Mail\",
                        \"SlpCode\",
                        \"GroupNum\",
                        \"ListNum\",
                        \"CreditLine\",
                        \"PymCode\",
                        \"BillToDef\",
                        \"ZipCode\",
                        \"validFor\",
                        \"frozenFor\",
                        \"Series\",
                        {$udfSelectSql}
                    FROM OCRD
                    WHERE \"CardCode\" = '{$cardCodeEsc}' AND \"CardType\" = 'C'";

            $rs = odbc_exec($conn, $sql);
            if (!$rs) {
                throw new \Exception('Error SQL OCRD: ' . odbc_errormsg($conn));
            }
            $row = odbc_fetch_array($rs);
            odbc_free_result($rs);

            if (!$row) {
                odbc_close($conn);
                return $this->response->setJSON(['error' => true, 'message' => 'Cliente no encontrado']);
            }

            $row = $this->utf8ize($row);

            // Buscar dirección fiscal: primero BillToDef, si no la primera AdresType = 'B'
            $billToDef = trim((string) ($row['BillToDef'] ?? ''));
            $billAddr = null;

            if ($billToDef !== '') {
                $billDefEsc = str_replace("'", "''", $billToDef);
                $sqlAddr = "SELECT TOP 1 \"Address\", \"Street\", \"StreetNo\", \"Building\", \"Block\", \"ZipCode\", \"City\", \"County\", \"State\", \"Country\"
                            FROM CRD1
                            WHERE \"CardCode\" = '{$cardCodeEsc}' AND \"AdresType\" = 'B' AND \"Address\" = '{$billDefEsc}'";
                $rsAddr = @odbc_exec($conn, $sqlAddr);
                if ($rsAddr) {
                    $billAddr = odbc_fetch_array($rsAddr) ?: null;
                    odbc_free_result($rsAddr);
                }
            }

            if (!$billAddr) {
                $sqlAddrFallback = "SELECT TOP 1 \"Address\", \"Street\", \"StreetNo\", \"Building\", \"Block\", \"ZipCode\", \"City\", \"County\", \"State\", \"Country\"
                                    FROM CRD1
                                    WHERE \"CardCode\" = '{$cardCodeEsc}' AND \"AdresType\" = 'B'
                                    ORDER BY \"LineNum\" ASC";
                $rsAddr = @odbc_exec($conn, $sqlAddrFallback);
                if ($rsAddr) {
                    $billAddr = odbc_fetch_array($rsAddr) ?: null;
                    odbc_free_result($rsAddr);
                }
            }

            odbc_close($conn);

            if ($billAddr) {
                $billAddr = $this->utf8ize($billAddr);
            }

            $isActive = (($row['validFor'] ?? 'Y') === 'Y' && ($row['frozenFor'] ?? 'N') !== 'Y') ? 'Y' : 'N';
            $regimen = trim((string) ($row['U_B1SYS_FiscRegime'] ?? ''));
            if ($regimen === '') {
                $regimen = trim((string) ($row['U_RegimenFiscal'] ?? ''));
            }

            return $this->response->setJSON([
                        'CardCode' => $row['CardCode'] ?? '',
                        'CardName' => $row['CardName'] ?? '',
                        'CardFName' => $row['CardFName'] ?? '',
                        'LicTradNum' => $row['LicTradNum'] ?? '',
                        'CmpPrivate' => $row['CmpPrivate'] ?? 'C',
                        'GroupCode' => $row['GroupCode'] !== null ? (int) $row['GroupCode'] : '',
                        'Currency' => $row['Currency'] ?? '',
                        'Phone1' => $row['Phone1'] ?? '',
                        'Phone2' => $row['Phone2'] ?? '',
                        'Cellular' => $row['Cellular'] ?? '',
                        'E_Mail' => $row['E_Mail'] ?? '',
                        'SlpCode' => $row['SlpCode'] !== null ? (int) $row['SlpCode'] : '',
                        'GroupNum' => $row['GroupNum'] !== null ? (int) $row['GroupNum'] : '',
                        'ListNum' => $row['ListNum'] !== null ? (int) $row['ListNum'] : '',
                        'CreditLine' => $row['CreditLine'] !== null ? (float) $row['CreditLine'] : 0,
                        'PymCode' => $row['PymCode'] ?? '',
                        'Active' => $isActive,
                        'Series' => $row['Series'] !== null ? (int) $row['Series'] : '',
                        // Campos fiscales CFDI 4.0
                        'U_B1SYS_FiscRegime' => $regimen,
                        'U_B1SYS_MainUsage' => $row['U_B1SYS_MainUsage'] ?? '',
                        'U_B1SYS_SubjToTax' => !empty($row['U_B1SYS_SubjToTax']) ? $row['U_B1SYS_SubjToTax'] : '02',
                        'U_EMails' => $row['U_EMails'] ?? '',
                        // Dirección Fiscal (CRD1 - AdresType = 'B')
                        'BillAddressName' => $billAddr['Address'] ?? ($billToDef !== '' ? $billToDef : 'FACTURACION'),
                        'BillStreet' => $billAddr['Street'] ?? '',
                        'BillStreetNo' => $billAddr['StreetNo'] ?? '',
                        'BillBuilding' => $billAddr['Building'] ?? '',
                        'BillBlock' => $billAddr['Block'] ?? '',
                        'BillZipCode' => $billAddr['ZipCode'] ?? ($row['ZipCode'] ?? ''),
                        'BillCity' => $billAddr['City'] ?? '',
                        'BillCounty' => $billAddr['County'] ?? '',
                        'BillState' => $billAddr['State'] ?? '',
                        'BillCountry' => !empty($billAddr['Country']) ? $billAddr['Country'] : 'MX',
            ]);
        } catch (\Throwable $e) {
            if ($conn) {
                @odbc_close($conn);
            }
            return $this->response->setJSON(['error' => true, 'message' => $e->getMessage()]);
        }
    }

    /**
     * Devuelve un mapa [nombre_en_minusculas => NombreFisicoExactoEnHANA]
     * de las columnas U_* existentes en OCRD del esquema activo.
     */
    private function getOcrdUdfMap($conn): array {
        $map = [];
        $sql = "SELECT \"COLUMN_NAME\"
                FROM \"SYS\".\"TABLE_COLUMNS\"
                WHERE \"SCHEMA_NAME\" = CURRENT_SCHEMA
                  AND \"TABLE_NAME\" = 'OCRD'
                  AND LEFT(UPPER(\"COLUMN_NAME\"), 2) = 'U_'";

        $rs = @odbc_exec($conn, $sql);
        if ($rs) {
            while ($row = odbc_fetch_array($rs)) {
                $col = trim((string) ($row['COLUMN_NAME'] ?? ''));
                if ($col !== '') {
                    $map[strtolower($col)] = $col;
                }
            }
            odbc_free_result($rs);
        }
        return $map;
    }

    /**
     * Obtiene la serie activa de Clientes (ObjectCode = '2', DocSubType = 'C')
     * priorizando SeriesName = 'C' o prefijo BeginStr = 'C'.
     */
    private function getCustomerSeriesC(): ?array {
        $conn = null;
        try {
            list($conn) = $this->getOdbcConnection();

            $sql = "SELECT TOP 1 \"Series\", \"SeriesName\", \"BeginStr\", \"NextNumber\"
                    FROM NNM1
                    WHERE \"ObjectCode\" = '2'
                      AND \"DocSubType\" = 'C'
                      AND \"Locked\" = 'N'
                    ORDER BY
                        CASE
                            WHEN UPPER(TRIM(COALESCE(\"SeriesName\", ''))) = 'C' THEN 1
                            WHEN UPPER(TRIM(COALESCE(\"BeginStr\", ''))) = 'C' THEN 2
                            ELSE 3
                        END ASC,
                        \"Series\" ASC";

            $rs = odbc_exec($conn, $sql);
            $row = $rs ? odbc_fetch_array($rs) : false;
            if ($rs) {
                odbc_free_result($rs);
            }
            odbc_close($conn);

            if (!$row) {
                return null;
            }

            $row = $this->utf8ize($row);
            return [
                'Series' => (int) $row['Series'],
                'SeriesName' => trim((string) ($row['SeriesName'] ?? '')),
                'BeginStr' => trim((string) ($row['BeginStr'] ?? '')),
                'NextNumber' => $row['NextNumber'] ?? '',
            ];
        } catch (\Throwable $e) {
            if ($conn) {
                @odbc_close($conn);
            }
            log_message('error', 'CustomerSAPController::getCustomerSeriesC - ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Verifica si un código de régimen existe en la tabla de usuario @CAT_REGFISCAL
     */
    private function existsInRegFiscalTable(string $code): bool {
        if ($code === '') {
            return false;
        }
        $conn = null;
        try {
            list($conn) = $this->getOdbcConnection();
            $esc = str_replace("'", "''", $code);
            $stmt = @odbc_exec($conn, 'SELECT COUNT(*) FROM "@CAT_REGFISCAL" WHERE "Code" = \'' . $esc . '\'');
            $exists = ($stmt && odbc_fetch_row($stmt)) ? ((int) odbc_result($stmt, 1) > 0) : false;
            if ($stmt) {
                odbc_free_result($stmt);
            }
            odbc_close($conn);
            return $exists;
        } catch (\Throwable $e) {
            if ($conn) {
                @odbc_close($conn);
            }
            return false;
        }
    }

    /**
     * Alta (POST, siempre con Serie C automática) y Edición (PATCH) de Cliente vía Service Layer.
     * La modificación del Límite de Crédito está controlada por el permiso customersSAP-credit-limit.
     */
    public function save() {
        helper('auth');
        $userName = user()->username;
        $datos = $this->request->getPost();

        $toUpper = static fn($val): string => mb_strtoupper(trim((string) $val), 'UTF-8');

        $isEdit = ($datos['isEdit'] ?? '0') === '1';
        $cardCode = trim((string) ($datos['CardCode'] ?? ''));
        $cardName = $toUpper($datos['CardName'] ?? '');

        if (!$isEdit && !has_permission('customersSAP-create')) {
            return $this->respond(['status' => 403, 'message' => 'No tienes permiso para crear clientes en SAP'], 403);
        }
        if ($isEdit && !has_permission('customersSAP-edit')) {
            return $this->respond(['status' => 403, 'message' => 'No tienes permiso para editar clientes en SAP'], 403);
        }

        if ($cardName === '') {
            return $this->respond(['status' => 400, 'message' => 'La Razón Social / Nombre del cliente es obligatoria'], 400);
        }

        $seriesId = 0;
        if (!$isEdit) {
            $serieC = $this->getCustomerSeriesC();
            if (!$serieC || empty($serieC['Series'])) {
                return $this->respond([
                            'status' => 500,
                            'message' => 'No se encontró una serie activa de Clientes (C) en NNM1 de SAP.'
                                ], 500);
            }
            $seriesId = (int) $serieC['Series'];
        } elseif ($cardCode === '') {
            return $this->respond(['status' => 400, 'message' => 'Código de cliente no válido para edición'], 400);
        }

        $cmpPrivateMap = [
            'C' => 'cCompany',
            'I' => 'cPrivate',
            'E' => 'cGovernment',
            'G' => 'cGovernment',
        ];
        $cmpPrivateCode = strtoupper(trim((string) ($datos['CmpPrivate'] ?? 'C')));

        $payload = [
            'CardName' => $cardName,
            'CardForeignName' => $toUpper($datos['CardFName'] ?? ''),
            'FederalTaxID' => $toUpper($datos['LicTradNum'] ?? ''),
            'CompanyPrivate' => $cmpPrivateMap[$cmpPrivateCode] ?? 'cCompany',
            'Phone1' => trim((string) ($datos['Phone1'] ?? '')),
            'Phone2' => trim((string) ($datos['Phone2'] ?? '')),
            'Cellular' => trim((string) ($datos['Cellular'] ?? '')),
            'EmailAddress' => trim((string) ($datos['E_Mail'] ?? '')),
        ];

        // Enviar solo los UDFs que existan físicamente en OCRD del esquema activo
        $udfMap = [];
        try {
            list($connUdf) = $this->getOdbcConnection();
            $udfMap = $this->getOcrdUdfMap($connUdf);
            odbc_close($connUdf);
        } catch (\Throwable $e) {
            log_message('warning', 'CustomerSAPController::save - No se pudo inspeccionar UDFs OCRD: ' . $e->getMessage());
        }

        if (isset($udfMap['u_b1sys_mainusage'])) {
            $payload[$udfMap['u_b1sys_mainusage']] = $toUpper($datos['U_B1SYS_MainUsage'] ?? '');
        }
        if (isset($udfMap['u_b1sys_subjtotax'])) {
            $payload[$udfMap['u_b1sys_subjtotax']] = trim((string) ($datos['U_B1SYS_SubjToTax'] ?? '02')) ?: '02';
        }
        if (isset($udfMap['u_emails'])) {
            $payload[$udfMap['u_emails']] = trim((string) ($datos['U_EMails'] ?? ''));
        }

        $regimenFiscal = trim((string) ($datos['U_B1SYS_FiscRegime'] ?? ''));
        if (isset($udfMap['u_b1sys_fiscregime'])) {
            $payload[$udfMap['u_b1sys_fiscregime']] = $regimenFiscal;
        }
        if (isset($udfMap['u_regimenfiscal']) && ($regimenFiscal === '' || $this->existsInRegFiscalTable($regimenFiscal))) {
            $payload[$udfMap['u_regimenfiscal']] = $regimenFiscal;
        }

        if (!$isEdit) {
            // Siempre cliente y folio automático con Serie C (sin enviar CardCode)
            $payload['CardType'] = 'cCustomer';
            $payload['Series'] = $seriesId;
        }

        if (isset($datos['GroupCode']) && $datos['GroupCode'] !== '') {
            $payload['GroupCode'] = (int) $datos['GroupCode'];
        }
        if (isset($datos['Currency']) && $datos['Currency'] !== '') {
            $payload['Currency'] = trim((string) $datos['Currency']);
        }
        if (isset($datos['SlpCode']) && $datos['SlpCode'] !== '') {
            $payload['SalesPersonCode'] = (int) $datos['SlpCode'];
        }
        if (isset($datos['GroupNum']) && $datos['GroupNum'] !== '') {
            $payload['PayTermsGrpCode'] = (int) $datos['GroupNum'];
        }
        if (isset($datos['ListNum']) && $datos['ListNum'] !== '') {
            $payload['PriceListNum'] = (int) $datos['ListNum'];
        }

        // Control de Límite de Crédito por permiso específico
        $canEditCreditLimit = has_permission('customersSAP-credit-limit');
        if ($canEditCreditLimit && isset($datos['CreditLine']) && $datos['CreditLine'] !== '') {
            $payload['CreditLimit'] = (float) $datos['CreditLine'];
        } elseif (!$isEdit) {
            $payload['CreditLimit'] = 0.0;
        }

        if (isset($datos['Active'])) {
            $isActive = in_array($datos['Active'], [true, 1, '1', 'Y', 'tYES'], true);
            $payload['Valid'] = $isActive ? 'tYES' : 'tNO';
            $payload['Frozen'] = $isActive ? 'tNO' : 'tYES';
        }

        // Dirección Fiscal (CRD1 - bo_BillTo)
        $billAddrName = $toUpper($datos['BillAddressName'] ?? '');
        if ($billAddrName === '') {
            $billAddrName = 'FACTURACION';
        }
        $billStreet = $toUpper($datos['BillStreet'] ?? '');
        $billStreetNo = $toUpper($datos['BillStreetNo'] ?? '');
        $billBuilding = $toUpper($datos['BillBuilding'] ?? '');
        $billBlock = $toUpper($datos['BillBlock'] ?? '');
        $billZipCode = $toUpper($datos['BillZipCode'] ?? '');
        $billCity = $toUpper($datos['BillCity'] ?? '');
        $billCounty = $toUpper($datos['BillCounty'] ?? '');
        $billState = trim((string) ($datos['BillState'] ?? ''));
        $billCountry = trim((string) ($datos['BillCountry'] ?? 'MX')) ?: 'MX';

        $hasBillAddressData = ($billZipCode !== '' || $billStreet !== '' || $billBlock !== '' || $billCity !== '' || $billState !== '');
        $pymCode = trim((string) ($datos['PymCode'] ?? ''));

        try {
            if (!$isEdit) {
                if ($hasBillAddressData) {
                    $payload['BilltoDefault'] = $billAddrName;
                    $payload['BPAddresses'] = [[
                    'AddressName' => $billAddrName,
                    'AddressType' => 'bo_BillTo',
                    'Street' => $billStreet,
                    'StreetNo' => $billStreetNo,
                    'BuildingFloorRoom' => $billBuilding,
                    'Block' => $billBlock,
                    'ZipCode' => $billZipCode,
                    'City' => $billCity,
                    'County' => $billCounty,
                    'State' => $billState,
                    'Country' => $billCountry,
                    ]];
                }

                if ($pymCode !== '') {
                    $payload['BPPaymentMethods'] = [['PaymentMethodCode' => $pymCode]];
                    $payload['PeymentMethodCode'] = $pymCode;
                }

                $res = $this->slRequest('POST', '/BusinessPartners', $payload);
            } else {
                $key = $this->encodeSlKey($cardCode);
                $currentRes = $this->slRequest('GET', "/BusinessPartners('{$key}')?\$select=CardCode,BilltoDefault,BPAddresses,BPPaymentMethods");

                if ($currentRes['httpCode'] !== 200) {
                    $msg = $currentRes['body']['error']['message']['value'] ?? 'No se pudo consultar el cliente actual en SAP';
                    return $this->respond(['status' => $currentRes['httpCode'] ?: 500, 'message' => $msg], $currentRes['httpCode'] ?: 500);
                }

                $currentBP = $currentRes['body'] ?? [];
                $replaceCollections = false;

                if ($hasBillAddressData) {
                    $existingAddrs = $currentBP['BPAddresses'] ?? [];
                    $currentBillDef = trim((string) ($currentBP['BilltoDefault'] ?? ''));
                    $matchedIndex = null;

                    foreach ($existingAddrs as $idx => $addr) {
                        if (($addr['AddressType'] ?? '') !== 'bo_BillTo') {
                            continue;
                        }
                        $name = trim((string) ($addr['AddressName'] ?? ''));
                        if (strcasecmp($name, $billAddrName) === 0 || ($currentBillDef !== '' && strcasecmp($name, $currentBillDef) === 0)) {
                            $matchedIndex = $idx;
                            break;
                        }
                    }

                    if ($matchedIndex === null) {
                        foreach ($existingAddrs as $idx => $addr) {
                            if (($addr['AddressType'] ?? '') === 'bo_BillTo') {
                                $matchedIndex = $idx;
                                break;
                            }
                        }
                    }

                    $updatedAddrs = [];
                    foreach ($existingAddrs as $idx => $addr) {
                        $item = array_filter(
                                $addr,
                                static fn($v, $k) => $v !== null && !in_array($k, ['CreateDate', 'CreateTime', 'RowNum'], true),
                                ARRAY_FILTER_USE_BOTH
                        );
                        $item['BPCode'] = $cardCode;

                        if ($idx === $matchedIndex) {
                            $item['AddressType'] = 'bo_BillTo';
                            $item['Street'] = $billStreet;
                            $item['StreetNo'] = $billStreetNo;
                            $item['BuildingFloorRoom'] = $billBuilding;
                            $item['Block'] = $billBlock;
                            $item['ZipCode'] = $billZipCode;
                            $item['City'] = $billCity;
                            $item['County'] = $billCounty;
                            $item['State'] = $billState;
                            $item['Country'] = $billCountry;
                        }

                        $updatedAddrs[] = $item;
                    }

                    if ($matchedIndex !== null) {
                        if ($currentBillDef === '') {
                            $payload['BilltoDefault'] = $existingAddrs[$matchedIndex]['AddressName'];
                        }
                    } else {
                        $payload['BilltoDefault'] = $billAddrName;
                        $updatedAddrs[] = [
                            'BPCode' => $cardCode,
                            'AddressName' => $billAddrName,
                            'AddressType' => 'bo_BillTo',
                            'Street' => $billStreet,
                            'StreetNo' => $billStreetNo,
                            'BuildingFloorRoom' => $billBuilding,
                            'Block' => $billBlock,
                            'ZipCode' => $billZipCode,
                            'City' => $billCity,
                            'County' => $billCounty,
                            'State' => $billState,
                            'Country' => $billCountry,
                        ];
                    }

                    $payload['BPAddresses'] = $updatedAddrs;
                    $replaceCollections = true;
                }

                if ($pymCode !== '') {
                    $existingPym = $currentBP['BPPaymentMethods'] ?? [];
                    $hasPym = false;
                    $updatedPym = [];

                    foreach ($existingPym as $pm) {
                        $code = trim((string) ($pm['PaymentMethodCode'] ?? ''));
                        if ($code === '') {
                            continue;
                        }
                        if (strcasecmp($code, $pymCode) === 0) {
                            $hasPym = true;
                        }
                        $updatedPym[] = ['PaymentMethodCode' => $code];
                    }

                    if (!$hasPym) {
                        $updatedPym[] = ['PaymentMethodCode' => $pymCode];
                        $payload['BPPaymentMethods'] = $updatedPym;
                        $replaceCollections = true;
                    }
                    $payload['PeymentMethodCode'] = $pymCode;
                }

                $extraHeaders = $replaceCollections ? ['B1S-ReplaceCollectionsOnPatch: true'] : [];
                $res = $this->slRequest('PATCH', "/BusinessPartners('{$key}')", $payload, $extraHeaders);
            }
        } catch (\Throwable $e) {
            return $this->respond(['status' => 500, 'message' => $e->getMessage()], 500);
        }

        if ($res['httpCode'] < 200 || $res['httpCode'] >= 300) {
            $msgError = $res['body']['error']['message']['value'] ?? 'Error en Service Layer';
            return $this->respond([
                        'status' => $res['httpCode'],
                        'message' => $msgError,
                        'body' => $res['body']
                            ], $res['httpCode'] ?: 500);
        }

        $finalCardCode = !$isEdit ? ($res['body']['CardCode'] ?? $cardCode) : $cardCode;
        $creditLog = ($canEditCreditLimit && isset($payload['CreditLimit'])) ? ' | Límite de Crédito: ' . number_format((float) $payload['CreditLimit'], 2) : '';

        $this->log->save([
            'description' => (!$isEdit ? 'Creación' : 'Actualización') . " de cliente SAP ({$finalCardCode} - {$cardName}){$creditLog}",
            'user' => $userName
        ]);

        return $this->respond([
                    'status' => 200,
                    'message' => !$isEdit ? "Cliente {$finalCardCode} creado correctamente" : "Cliente {$finalCardCode} actualizado correctamente",
                    'data' => $res['body']
                        ], 200);
    }

    // =========================================================================
    // CATÁLOGOS AUXILIARES Y FISCALES (vía ODBC)
    // =========================================================================

    public function getSeriesAjax() {
        $serieC = $this->getCustomerSeriesC();
        return $this->response->setJSON($serieC ? [$serieC] : []);
    }

    public function getGroupsAjax() {
        return $this->queryCatalogJson(
                        'SELECT "GroupCode", "GroupName" FROM OCRG WHERE "GroupType" = \'C\' ORDER BY "GroupName" ASC',
                        fn($row) => ['GroupCode' => (int) $row['GroupCode'], 'GroupName' => $row['GroupName']]
                );
    }

    public function getSalesPersonsAjax() {
        return $this->queryCatalogJson(
                        'SELECT "SlpCode", "SlpName" FROM OSLP WHERE "Active" = \'Y\' ORDER BY "SlpName" ASC',
                        fn($row) => ['SlpCode' => (int) $row['SlpCode'], 'SlpName' => $row['SlpName']]
                );
    }

    public function getPaymentTermsAjax() {
        return $this->queryCatalogJson(
                        'SELECT "GroupNum", "PymntGroup" FROM OCTG ORDER BY "PymntGroup" ASC',
                        fn($row) => ['GroupNum' => (int) $row['GroupNum'], 'PymntGroup' => $row['PymntGroup']]
                );
    }

    public function getPriceListsAjax() {
        return $this->queryCatalogJson(
                        'SELECT "ListNum", "ListName" FROM OPLN ORDER BY "ListNum" ASC',
                        fn($row) => ['ListNum' => (int) $row['ListNum'], 'ListName' => $row['ListName']]
                );
    }

    public function getCurrenciesAjax() {
        $conn = null;
        try {
            list($conn) = $this->getOdbcConnection();
            $rs = @odbc_exec($conn, 'SELECT "CurrCode", "CurrName" FROM OCRN ORDER BY "CurrCode" ASC');
            $data = [['CurrCode' => '##', 'CurrName' => 'Todas las monedas (##)']];
            if ($rs) {
                while ($row = odbc_fetch_array($rs)) {
                    $row = $this->utf8ize($row);
                    $data[] = [
                        'CurrCode' => $row['CurrCode'],
                        'CurrName' => $row['CurrCode'] . ' - ' . ($row['CurrName'] ?? ''),
                    ];
                }
                odbc_free_result($rs);
            }
            odbc_close($conn);
            return $this->response->setJSON($data);
        } catch (\Throwable $e) {
            if ($conn) {
                @odbc_close($conn);
            }
            return $this->response->setStatusCode(500)->setJSON(['error' => true, 'message' => $e->getMessage()]);
        }
    }

    public function getRegimenFiscalAjax() {
        return $this->queryCatalogJson(
                        'SELECT "Code", "Name" FROM "@CAT_REGFISCAL" ORDER BY "Code" ASC',
                        fn($row) => [
                    'Code' => trim((string) $row['Code']),
                    'Name' => trim((string) $row['Code']) . ' - ' . trim((string) ($row['Name'] ?? '')),
                        ]
                );
    }

    public function getSubjectToTaxAjax() {
        return $this->queryCatalogJson(
                        "SELECT T1.\"FldValue\", T1.\"Descr\"
             FROM CUFD T0
             INNER JOIN UFD1 T1 ON T0.\"TableID\" = T1.\"TableID\" AND T0.\"FieldID\" = T1.\"FieldID\"
             WHERE T0.\"TableID\" = 'OCRD' AND T0.\"AliasID\" = 'B1SYS_SubjToTax'
             ORDER BY T1.\"IndexID\" ASC",
                        fn($row) => [
                    'Code' => trim((string) $row['FldValue']),
                    'Name' => trim((string) $row['FldValue']) . ' - ' . trim((string) ($row['Descr'] ?? '')),
                        ]
                );
    }

    public function getPaymentMethodsAjax() {
        return $this->queryCatalogJson(
                        'SELECT "PayMethCod", "Descript" FROM OPYM WHERE "Type" = \'I\' AND "Active" = \'Y\' ORDER BY "PayMethCod" ASC',
                        fn($row) => [
                    'Code' => trim((string) $row['PayMethCod']),
                    'Name' => trim((string) $row['PayMethCod']) . ' - ' . trim((string) ($row['Descript'] ?? '')),
                        ]
                );
    }

    public function getMainUsageAjax() {
        $usos = [
            ['Code' => 'G01', 'Name' => 'G01 - Adquisición de mercancías'],
            ['Code' => 'G02', 'Name' => 'G02 - Devoluciones, descuentos o bonificaciones'],
            ['Code' => 'G03', 'Name' => 'G03 - Gastos en general'],
            ['Code' => 'I01', 'Name' => 'I01 - Construcciones'],
            ['Code' => 'I02', 'Name' => 'I02 - Mobiliario y equipo de oficina'],
            ['Code' => 'I03', 'Name' => 'I03 - Equipo de transporte'],
            ['Code' => 'I04', 'Name' => 'I04 - Equipo de cómputo y accesorios'],
            ['Code' => 'I05', 'Name' => 'I05 - Dados, troqueles, moldes y herramental'],
            ['Code' => 'I06', 'Name' => 'I06 - Comunicaciones telefónicas'],
            ['Code' => 'I07', 'Name' => 'I07 - Comunicaciones satelitales'],
            ['Code' => 'I08', 'Name' => 'I08 - Otra maquinaria y equipo'],
            ['Code' => 'D01', 'Name' => 'D01 - Honorarios médicos y gastos hospitalarios'],
            ['Code' => 'D02', 'Name' => 'D02 - Gastos médicos por incapacidad'],
            ['Code' => 'D03', 'Name' => 'D03 - Gastos funerales'],
            ['Code' => 'D04', 'Name' => 'D04 - Donativos'],
            ['Code' => 'D05', 'Name' => 'D05 - Intereses reales por créditos hipotecarios'],
            ['Code' => 'D06', 'Name' => 'D06 - Aportaciones voluntarias al SAR'],
            ['Code' => 'D07', 'Name' => 'D07 - Primas por seguros de gastos médicos'],
            ['Code' => 'D08', 'Name' => 'D08 - Gastos de transportación escolar'],
            ['Code' => 'D09', 'Name' => 'D09 - Depósitos en cuentas para el ahorro'],
            ['Code' => 'D10', 'Name' => 'D10 - Pagos por servicios educativos'],
            ['Code' => 'S01', 'Name' => 'S01 - Sin efectos fiscales'],
            ['Code' => 'CP01', 'Name' => 'CP01 - Pagos'],
            ['Code' => 'CN01', 'Name' => 'CN01 - Nómina'],
        ];
        return $this->response->setJSON($usos);
    }

    public function getCountriesAjax() {
        return $this->queryCatalogJson(
                        'SELECT "Code", "Name" FROM OCRY ORDER BY "Name" ASC',
                        fn($row) => [
                    'Code' => trim((string) $row['Code']),
                    'Name' => trim((string) $row['Code']) . ' - ' . trim((string) ($row['Name'] ?? '')),
                        ]
                );
    }

    public function getStatesAjax() {
        $country = trim((string) ($this->request->getGet('country') ?: 'MX'));
        $countryEsc = str_replace("'", "''", $country);

        return $this->queryCatalogJson(
                        "SELECT \"Code\", \"Name\" FROM OCST WHERE \"Country\" = '{$countryEsc}' ORDER BY \"Name\" ASC",
                        fn($row) => [
                    'Code' => trim((string) $row['Code']),
                    'Name' => trim((string) $row['Code']) . ' - ' . trim((string) ($row['Name'] ?? '')),
                        ]
                );
    }

    public function getBranchesAjax() {
        return $this->queryCatalogJson(
                        'SELECT "BPLId", "BPLName" FROM OBPL WHERE "Disabled" = \'N\' ORDER BY "BPLId" ASC',
                        fn($row) => ['BPLId' => (int) $row['BPLId'], 'BPLName' => $row['BPLName']]
                );
    }

    // =========================================================================
    // SUCURSALES ASIGNADAS AL CLIENTE (CRD8 / BPBranchAssignment)
    // =========================================================================

    public function getCustomerBranches() {
        $conn = null;
        try {
            $cardCode = trim((string) $this->request->getGet('cardCode'));
            if ($cardCode === '') {
                return $this->response->setJSON([]);
            }

            list($conn) = $this->getOdbcConnection();
            $cardCodeEsc = str_replace("'", "''", $cardCode);

            $sql = "SELECT T1.\"BPLId\", T2.\"BPLName\"
                    FROM CRD8 T1
                    INNER JOIN OBPL T2 ON T1.\"BPLId\" = T2.\"BPLId\"
                    WHERE T1.\"CardCode\" = '{$cardCodeEsc}' AND T1.\"DisabledBP\" = 'N'
                    ORDER BY T1.\"BPLId\" ASC";

            $rs = @odbc_exec($conn, $sql);
            $branches = [];
            if ($rs) {
                while ($row = odbc_fetch_array($rs)) {
                    $row = $this->utf8ize($row);
                    $branches[] = ['BPLId' => (int) $row['BPLId'], 'BPLName' => $row['BPLName']];
                }
                odbc_free_result($rs);
            }
            odbc_close($conn);
            return $this->response->setJSON($branches);
        } catch (\Throwable $e) {
            if ($conn) {
                @odbc_close($conn);
            }
            return $this->response->setJSON([]);
        }
    }

    public function addCustomerBranch() {
        helper('auth');
        if (!has_permission('customersSAP-edit')) {
            return $this->respond(['status' => 403, 'message' => 'No tienes permiso para editar sucursales del cliente'], 403);
        }

        $userName = user()->username;
        $cardCode = trim((string) $this->request->getPost('CardCode'));
        $bplId = (int) $this->request->getPost('BPLId');

        if ($cardCode === '' || $bplId <= 0) {
            return $this->respond(['status' => 400, 'message' => 'Faltan datos requeridos'], 400);
        }

        try {
            $key = $this->encodeSlKey($cardCode);
            $getRes = $this->slRequest('GET', "/BusinessPartners('{$key}')?\$select=CardCode,BPBranchAssignment");
            if ($getRes['httpCode'] !== 200) {
                $msg = $getRes['body']['error']['message']['value'] ?? 'No se pudo consultar el cliente en SAP';
                return $this->respond(['status' => $getRes['httpCode'] ?: 500, 'message' => $msg], $getRes['httpCode'] ?: 500);
            }

            $current = $getRes['body']['BPBranchAssignment'] ?? [];
            $updated = [];
            $found = false;

            foreach ($current as $b) {
                $curBpl = (int) ($b['BPLID'] ?? $b['BPLId'] ?? 0);
                if ($curBpl <= 0) {
                    continue;
                }
                if ($curBpl === $bplId) {
                    $found = true;
                    if (($b['DisabledForBP'] ?? 'tNO') === 'tNO') {
                        return $this->respond(['status' => 400, 'message' => 'La sucursal ya está asignada a este cliente'], 400);
                    }
                    $updated[] = ['BPCode' => $cardCode, 'BPLID' => $curBpl, 'DisabledForBP' => 'tNO'];
                } else {
                    $updated[] = [
                        'BPCode' => $cardCode,
                        'BPLID' => $curBpl,
                        'DisabledForBP' => $b['DisabledForBP'] ?? 'tNO'
                    ];
                }
            }

            if (!$found) {
                $updated[] = ['BPCode' => $cardCode, 'BPLID' => $bplId, 'DisabledForBP' => 'tNO'];
            }

            $patchRes = $this->slRequest(
                    'PATCH',
                    "/BusinessPartners('{$key}')",
                    ['BPBranchAssignment' => $updated],
                    ['B1S-ReplaceCollectionsOnPatch: true']
            );

            if ($patchRes['httpCode'] < 200 || $patchRes['httpCode'] >= 300) {
                $msg = $patchRes['body']['error']['message']['value'] ?? 'Error al asignar sucursal en SAP';
                return $this->respond(['status' => $patchRes['httpCode'], 'message' => $msg], $patchRes['httpCode'] ?: 500);
            }

            $this->log->save([
                'description' => "Asignación de sucursal BPLID '{$bplId}' al cliente {$cardCode} (vía SL)",
                'user' => $userName
            ]);

            return $this->respond(['status' => 200, 'message' => 'Sucursal asignada correctamente'], 200);
        } catch (\Throwable $e) {
            return $this->respond(['status' => 500, 'message' => $e->getMessage()], 500);
        }
    }

    public function removeCustomerBranch() {
        helper('auth');
        if (!has_permission('customersSAP-edit')) {
            return $this->respond(['status' => 403, 'message' => 'No tienes permiso para editar sucursales del cliente'], 403);
        }

        $userName = user()->username;
        $cardCode = trim((string) $this->request->getPost('CardCode'));
        $bplId = (int) $this->request->getPost('BPLId');

        if ($cardCode === '' || $bplId <= 0) {
            return $this->respond(['status' => 400, 'message' => 'Faltan datos requeridos'], 400);
        }

        try {
            $key = $this->encodeSlKey($cardCode);
            $getRes = $this->slRequest('GET', "/BusinessPartners('{$key}')?\$select=CardCode,BPBranchAssignment");
            if ($getRes['httpCode'] !== 200) {
                $msg = $getRes['body']['error']['message']['value'] ?? 'No se pudo consultar el cliente en SAP';
                return $this->respond(['status' => $getRes['httpCode'] ?: 500, 'message' => $msg], $getRes['httpCode'] ?: 500);
            }

            $current = $getRes['body']['BPBranchAssignment'] ?? [];
            $updated = [];
            $found = false;

            foreach ($current as $b) {
                $curBpl = (int) ($b['BPLID'] ?? $b['BPLId'] ?? 0);
                if ($curBpl <= 0) {
                    continue;
                }
                if ($curBpl === $bplId) {
                    $found = true;
                    $updated[] = ['BPCode' => $cardCode, 'BPLID' => $curBpl, 'DisabledForBP' => 'tYES'];
                } else {
                    $updated[] = [
                        'BPCode' => $cardCode,
                        'BPLID' => $curBpl,
                        'DisabledForBP' => $b['DisabledForBP'] ?? 'tNO'
                    ];
                }
            }

            if (!$found) {
                return $this->respond(['status' => 404, 'message' => 'La sucursal no se encontraba asignada al cliente'], 404);
            }

            $patchRes = $this->slRequest(
                    'PATCH',
                    "/BusinessPartners('{$key}')",
                    ['BPBranchAssignment' => $updated],
                    ['B1S-ReplaceCollectionsOnPatch: true']
            );

            if ($patchRes['httpCode'] < 200 || $patchRes['httpCode'] >= 300) {
                $msg = $patchRes['body']['error']['message']['value'] ?? 'Error al remover sucursal en SAP';
                return $this->respond(['status' => $patchRes['httpCode'], 'message' => $msg], $patchRes['httpCode'] ?: 500);
            }

            $this->log->save([
                'description' => "Desasignación de sucursal BPLID '{$bplId}' del cliente {$cardCode} (vía SL)",
                'user' => $userName
            ]);

            return $this->respond(['status' => 200, 'message' => 'Sucursal removida correctamente'], 200);
        } catch (\Throwable $e) {
            return $this->respond(['status' => 500, 'message' => $e->getMessage()], 500);
        }
    }

    // =========================================================================
    // HELPERS PRIVADOS (ODBC + SERVICE LAYER)
    // =========================================================================

    private function queryCatalogJson(string $sql, callable $mapper) {
        $conn = null;
        try {
            list($conn) = $this->getOdbcConnection();
            $rs = @odbc_exec($conn, $sql);
            $data = [];
            if ($rs) {
                while ($row = odbc_fetch_array($rs)) {
                    $data[] = $mapper($this->utf8ize($row));
                }
                odbc_free_result($rs);
            }
            odbc_close($conn);
            return $this->response->setJSON($data);
        } catch (\Throwable $e) {
            if ($conn) {
                @odbc_close($conn);
            }
            return $this->response->setStatusCode(500)->setJSON(['error' => true, 'message' => $e->getMessage()]);
        }
    }

    protected function getOdbcConnection(): array {
        $dataConect = $this->serviceLayerModel->first();
        if (empty($dataConect) || empty($dataConect['nameODBC']) || empty($dataConect['userODBC'])) {
            throw new \Exception('No se encontró configuración ODBC completa en la base de datos.');
        }

        $conn = @odbc_connect(
                        $dataConect['nameODBC'],
                        $dataConect['userODBC'],
                        $dataConect['passwordODBC']
                );

        if (!$conn) {
            throw new \Exception('Error al conectar por ODBC: ' . odbc_errormsg());
        }

        if (!empty($dataConect['companyDB'])) {
            $setSchema = @odbc_exec($conn, 'SET SCHEMA "' . $dataConect['companyDB'] . '"');
            if (!$setSchema) {
                @odbc_exec($conn, 'USE [' . $dataConect['companyDB'] . ']');
            }
        }

        return [$conn, $dataConect];
    }

    private function slRequest(string $method, string $endpoint, ?array $payload = null, array $extraHeaders = []): array {
        $dataSL = $this->serviceLayerModel->first();
        if (empty($dataSL)) {
            throw new \Exception('No hay configuración de Service Layer');
        }

        $conexionSap = $this->serviceLayerController->login(
                $dataSL['url'],
                $dataSL['port'],
                $dataSL['password'],
                $dataSL['username'],
                $dataSL['companyDB']
        );

        if (empty($conexionSap->SessionId)) {
            throw new \Exception('No se obtuvo SessionId de Service Layer');
        }

        $cookie = 'B1SESSION=' . $conexionSap->SessionId . '; ROUTEID=.node1';
        $slRoot = rtrim($dataSL['url'], '/');
        if (stripos($slRoot, '/b1s/v1') === false) {
            $slRoot .= '/b1s/v1';
        } else {
            $pos = stripos($slRoot, '/b1s/v1');
            $slRoot = substr($slRoot, 0, $pos) . '/b1s/v1';
        }

        $headers = array_merge([
            'Accept: application/json',
            'Content-Type: application/json',
            'User-Agent: PHP',
            'B1S-CaseInsensitive: true'
                ], $extraHeaders);

        $opts = [
            CURLOPT_URL => $slRoot . '/' . ltrim($endpoint, '/'),
            CURLOPT_PORT => $dataSL['port'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => strtoupper($method),
            CURLOPT_COOKIE => $cookie,
            CURLOPT_SSL_VERIFYHOST => false,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => 60
        ];

        if ($payload !== null && in_array(strtoupper($method), ['POST', 'PATCH', 'PUT'], true)) {
            $opts[CURLOPT_POSTFIELDS] = json_encode($payload, JSON_UNESCAPED_UNICODE);
        }

        $ch = curl_init();
        curl_setopt_array($ch, $opts);
        $resp = curl_exec($ch);
        $err = curl_error($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($err) {
            throw new \Exception('cURL Error: ' . $err);
        }

        return [
            'httpCode' => $httpCode,
            'body' => json_decode((string) $resp, true)
        ];
    }

    private function encodeSlKey(string $cardCode): string {
        return rawurlencode(str_replace("'", "''", $cardCode));
    }

    private function utf8ize($mixed) {
        if (is_array($mixed)) {
            foreach ($mixed as $key => $value) {
                $mixed[$key] = $this->utf8ize($value);
            }
        } elseif (is_string($mixed)) {
            return mb_convert_encoding($mixed, 'UTF-8', 'UTF-8,ISO-8859-1,Windows-1252');
        }
        return $mixed;
    }
}
