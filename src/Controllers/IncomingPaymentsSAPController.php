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
use julio101290\boilerplateservicelayer\Models\Link_sap_branchofficeModel;
use julio101290\boilerplateservicelayer\Models\IncomingPaymentsSAPModel;
use julio101290\boilerplateservicelayer\Models\IncomingPaymentsSAPLogModel;

class IncomingPaymentsSAPController extends BaseController {

    use ResponseTrait;

    protected IncomingPaymentsSAPModel $paymentsModel;
    protected IncomingPaymentsSAPLogModel $paymentLogModel;
    protected EmpresasModel $empresa;
    protected BranchofficesModel $sucursales;
    protected UserModel $users;
    protected LogModel $log;
    protected SapservicelayerModel $serviceLayerModel;
    protected Link_sap_branchofficeModel $linkSapBranchOffice;
    protected $db;

    public function __construct() {
        helper(['menu', 'utilerias', 'auth']);

        $this->paymentsModel = new IncomingPaymentsSAPModel();
        $this->paymentLogModel = new IncomingPaymentsSAPLogModel();
        $this->empresa = new EmpresasModel();
        $this->sucursales = new BranchofficesModel();
        $this->users = new UserModel();
        $this->log = new LogModel();
        $this->serviceLayerModel = new SapservicelayerModel();
        $this->linkSapBranchOffice = new Link_sap_branchofficeModel();
        $this->db = \Config\Database::connect();
    }

    // =========================================================================
    // 1. PERMISOS, EMPRESAS AUTORIZADAS Y BITÁCORA
    // =========================================================================

    protected function isSuperAdmin(): bool {
        return in_groups('super-admin');
    }

    protected function canCreatePayment(string $docType = 'rCustomer'): bool {
        if ($this->isSuperAdmin()) {
            return true;
        }
        if ($docType === 'rAccount') {
            return has_permission('incomingPaymentsSAP-account-permission');
        }
        return has_permission('incomingPaymentsSAP-create-permission');
    }

    protected function canSendToSap(string $docType = 'rCustomer'): bool {
        if ($this->isSuperAdmin()) {
            return true;
        }
        return $this->canCreatePayment($docType) && has_permission('incomingPaymentsSAP-send-sap');
    }

    protected function canDeleteDraft(string $docType = 'rCustomer'): bool {
        if ($this->isSuperAdmin()) {
            return true;
        }
        return $this->canCreatePayment($docType) && has_permission('incomingPaymentsSAP-delete');
    }

    protected function canPrintPayment(): bool {
        if ($this->isSuperAdmin()) {
            return true;
        }
        return has_permission('incomingPaymentsSAP-print');
    }

    protected function getAuthorizedEmpresas(int $userId): array {
        $res = $this->empresa->mdlEmpresasPorUsuario($userId);
        return is_array($res) ? $res : [];
    }

    protected function resolveBplIdSAP(int $idEmpresa, int $idSucursal): int {
        if ($idEmpresa <= 0 || $idSucursal <= 0) {
            return 0;
        }

        $enlace = $this->linkSapBranchOffice
                ->where('idEmpresa', $idEmpresa)
                ->where('idBranchOffice', $idSucursal)
                ->where('deleted_at', null)
                ->first();

        if ($enlace && $enlace['idBranchOfficeSAP'] !== null && $enlace['idBranchOfficeSAP'] !== '') {
            return (int) $enlace['idBranchOfficeSAP'];
        }

        return 0;
    }

    protected function registrarBitacora(string $description, string $userName, string $module = 'INCOMING_PAYMENTS_SAP', int $idMovModule = 0): void {
        try {
            $logData = [
                'description' => $description,
                'user' => $userName,
                'module' => $module,
                'idMovModule' => $idMovModule,
            ];

            $columnasLog = $this->log->db->getFieldNames('log');
            if (!empty($columnasLog)) {
                $logData = array_intersect_key($logData, array_flip($columnasLog));
            } else {
                unset($logData['module'], $logData['idMovModule']);
            }

            $this->log->save($logData);
        } catch (Throwable $ignore) {
            log_message('error', 'IncomingPaymentsSAPController::registrarBitacora -> ' . $ignore->getMessage());
        }
    }

    // =========================================================================
    // 2. LISTADO PRINCIPAL Y DATATABLES AJAX CON ESTATUS REP EN VIVO (ORCT)
    // =========================================================================

    public function index() {
        $auth = service('authentication');
        if (!$auth->check()) {
            return redirect()->route('admin');
        }

        if ($this->request->isAJAX()) {
            return $this->getPaymentsDatatableAjax();
        }

        $uid = (int) user()->id;
        $empresas = $this->getAuthorizedEmpresas($uid);

        return view('julio101290\boilerplateservicelayer\Views\incomingPaymentsSAP', [
            'title' => 'Pagos Recibidos SAP',
            'subtitle' => 'Cobranza a Clientes, Pagos a Cuenta y Complemento de Pago (REP)',
            'empresas' => $empresas,
            'canViewAll' => has_permission('incomingPaymentsSAP-view-all') || $this->isSuperAdmin(),
            'canCreatePayment' => $this->canCreatePayment('rCustomer'),
            'canCreateAccount' => $this->canCreatePayment('rAccount'),
            'canPrint' => $this->canPrintPayment(),
        ]);
    }

    protected function getPaymentsDatatableAjax() {
        try {
            $draw = (int) ($this->request->getGet('draw') ?? 1);
            $start = max(0, (int) ($this->request->getGet('start') ?? 0));
            $length = (int) ($this->request->getGet('length') ?? 25);
            if ($length <= 0 || $length > 200) {
                $length = 25;
            }

            $searchArr = $this->request->getGet('search');
            $searchValue = is_array($searchArr) ? trim((string) ($searchArr['value'] ?? '')) : '';

            $fEmpresa = (int) ($this->request->getGet('idEmpresa') ?? 0);
            $fSucursal = (int) ($this->request->getGet('idSucursal') ?? 0);
            $fDocType = trim((string) ($this->request->getGet('docType') ?? ''));
            $fStatus = strtoupper(trim((string) ($this->request->getGet('status') ?? '')));
            $fDesde = trim((string) ($this->request->getGet('fechaDesde') ?? ''));
            $fHasta = trim((string) ($this->request->getGet('fechaHasta') ?? ''));

            $canViewAll = has_permission('incomingPaymentsSAP-view-all') || $this->isSuperAdmin();
            $currentUid = (int) user()->id;
            $authEmpresas = $this->getAuthorizedEmpresas($currentUid);
            $authEmpIds = count($authEmpresas) === 0 ? [0] : array_map('intval', array_column($authEmpresas, 'id'));

            $baseBuilder = $this->paymentsModel->builder();
            $baseBuilder->where('deleted_at IS NULL', null, false);
            $baseBuilder->whereIn('idEmpresa', $authEmpIds);

            if (!$canViewAll) {
                $baseBuilder->groupStart()
                        ->where('idUsuario', $currentUid)
                        ->orWhere('created_by', $currentUid)
                        ->groupEnd();
            }

            $totalRecords = (clone $baseBuilder)->countAllResults(false);

            if ($fEmpresa > 0) {
                $baseBuilder->where('idEmpresa', $fEmpresa);
            }
            if ($fSucursal > 0) {
                $baseBuilder->where('idSucursal', $fSucursal);
            }
            if (in_array($fDocType, ['rCustomer', 'rSupplier', 'rAccount'], true)) {
                $baseBuilder->where('docType', $fDocType);
            }
            if ($fStatus !== '' && $fStatus !== 'ALL') {
                $baseBuilder->where('status', $fStatus);
            }
            if ($fDesde !== '') {
                $baseBuilder->where('fecha >=', $fDesde);
            }
            if ($fHasta !== '') {
                $baseBuilder->where('fecha <=', $fHasta);
            }

            if ($searchValue !== '') {
                $baseBuilder->groupStart()
                        ->like('cardCode', $searchValue)
                        ->orLike('cardName', $searchValue)
                        ->orLike('rfc', $searchValue)
                        ->orLike('sapDocNum', $searchValue)
                        ->orLike('codigo', $searchValue)
                        ->orLike('seriesName', $searchValue)
                        ->orLike('folioFiscal', $searchValue)
                        ->orLike('counterReference', $searchValue)
                        ->orLike('transferReference', $searchValue)
                        ->orLike('nombreUsuario', $searchValue)
                        ->groupEnd();
            }

            $filteredRecords = (clone $baseBuilder)->countAllResults(false);

            $rows = $baseBuilder
                    ->orderBy('id', 'DESC')
                    ->limit($length, $start)
                    ->get()
                    ->getResultArray();

            $liveMap = $this->fetchLiveSapStatuses($rows);

            $branchNames = [];
            foreach ($this->sucursales->select('id, key, name')->findAll() as $b) {
                $branchNames[(int) $b['id']] = trim((string) (($b['key'] ?? '') . ' ' . ($b['name'] ?? '')));
            }

            $canPrint = $this->canPrintPayment();
            $data = [];

            foreach ($rows as $row) {
                $docType = (string) ($row['docType'] ?? 'rCustomer');
                $key = ((int) $row['idEmpresa']) . ':' . ((int) ($row['sapDocEntry'] ?? 0));

                $folioFiscal = (string) ($row['folioFiscal'] ?? '');
                $archivoXML = (string) ($row['archivoXML'] ?? '');
                $archivoPDF = (string) ($row['archivoPDF'] ?? '');
                $errorTimbrado = (string) ($row['errorTimbrado'] ?? '');
                $statusLocal = (string) ($row['status'] ?? 'BOR');
                $sapCanceled = 'N';

                if ((int) ($row['sapSynced'] ?? 0) === 1 && isset($liveMap[$key])) {
                    $live = $liveMap[$key];
                    $folioFiscal = $live['folioFiscal'];
                    $archivoXML = $live['archivoXML'];
                    $archivoPDF = $live['archivoPDF'];
                    $errorTimbrado = $live['errorTimbrado'];
                    $sapCanceled = $live['canceled'];

                    $newStatus = 'APL';
                    if ($sapCanceled === 'Y') {
                        $newStatus = 'CAN';
                    } elseif ($errorTimbrado !== '' && $folioFiscal === '') {
                        $newStatus = 'ERR';
                    } elseif ($folioFiscal !== '') {
                        $newStatus = 'TIM';
                    }

                    if (
                            $newStatus !== $statusLocal ||
                            $folioFiscal !== (string) ($row['folioFiscal'] ?? '') ||
                            $errorTimbrado !== (string) ($row['errorTimbrado'] ?? '') ||
                            $archivoXML !== (string) ($row['archivoXML'] ?? '')
                    ) {
                        $statusLocal = $newStatus;
                        $this->paymentsModel->update((int) $row['id'], [
                            'status' => $newStatus,
                            'folioFiscal' => $folioFiscal !== '' ? $folioFiscal : null,
                            'archivoXML' => $archivoXML !== '' ? $archivoXML : null,
                            'archivoPDF' => $archivoPDF !== '' ? $archivoPDF : null,
                            'errorTimbrado' => $errorTimbrado !== '' ? $errorTimbrado : null,
                        ]);
                    }
                }

                $invLines = json_decode((string) ($row['invoicesJson'] ?? '[]'), true);
                $docsCnt = is_array($invLines) ? count($invLines) : 0;

                $data[] = [
                    'id' => (int) $row['id'],
                    'UUID' => (string) $row['UUID'],
                    'codigo' => (int) $row['codigo'],
                    'docType' => $docType,
                    'seriesName' => (string) ($row['seriesName'] ?? ''),
                    'sapDocEntry' => (int) ($row['sapDocEntry'] ?? 0),
                    'sapDocNum' => (int) ($row['sapDocNum'] ?? 0),
                    'sapSynced' => (int) ($row['sapSynced'] ?? 0),
                    'sucursal' => $branchNames[(int) $row['idSucursal']] ?? ('Suc #' . $row['idSucursal']),
                    'cardCode' => (string) ($row['cardCode'] ?? ''),
                    'cardName' => (string) ($row['cardName'] ?? ''),
                    'rfc' => (string) ($row['rfc'] ?? ''),
                    'fecha' => substr((string) ($row['fecha'] ?? ''), 0, 10),
                    'fechaPago' => substr((string) ($row['fechaPago'] ?? ''), 0, 10),
                    'paymentMean' => (string) ($row['paymentMean'] ?? 'TRANSFER'),
                    'formaPagoSAT' => (string) ($row['formaPagoSAT'] ?? ''),
                    'payOnAccount' => (int) ($row['payOnAccount'] ?? 0),
                    'docsCount' => $docsCnt,
                    'totalPago' => (float) ($row['totalPago'] ?? 0),
                    'docCurrency' => (string) ($row['docCurrency'] ?? 'MXP'),
                    'timbrar' => (string) ($row['timbrar'] ?? 'N'),
                    'folioFiscal' => $folioFiscal,
                    'archivoXML' => $archivoXML,
                    'archivoPDF' => $archivoPDF,
                    'errorTimbrado' => $errorTimbrado,
                    'sapCanceled' => $sapCanceled,
                    'status' => $statusLocal,
                    'nombreUsuario' => (string) ($row['nombreUsuario'] ?? ''),
                    'canEdit' => $this->canCreatePayment($docType),
                    'canSend' => $this->canSendToSap($docType),
                    'canDelete' => $this->canDeleteDraft($docType),
                    'canPrint' => $canPrint,
                ];
            }

            return $this->response->setJSON([
                        'draw' => $draw,
                        'recordsTotal' => $totalRecords,
                        'recordsFiltered' => $filteredRecords,
                        'data' => $data,
                        'token' => csrf_hash(),
            ]);
        } catch (Throwable $e) {
            return $this->response->setJSON([
                        'draw' => (int) ($this->request->getGet('draw') ?? 1),
                        'recordsTotal' => 0,
                        'recordsFiltered' => 0,
                        'data' => [],
                        'error' => $e->getMessage(),
                        'token' => csrf_hash(),
            ]);
        }
    }

    protected function fetchLiveSapStatuses(array $rows): array {
        $grouped = [];
        foreach ($rows as $r) {
            if ((int) ($r['sapSynced'] ?? 0) !== 1 || (int) ($r['sapDocEntry'] ?? 0) <= 0) {
                continue;
            }
            $emp = (int) ($r['idEmpresa'] ?? 1);
            $grouped[$emp][] = (int) $r['sapDocEntry'];
        }

        $result = [];
        foreach ($grouped as $idEmpresa => $entries) {
            $conn = null;
            try {
                $conn = $this->connectODBC((int) $idEmpresa);
                $inList = implode(',', array_unique(array_map('intval', $entries)));
                $sql = "
                    SELECT
                        \"DocEntry\",
                        IFNULL(\"Canceled\", 'N') AS \"Canceled\",
                        IFNULL(\"U_FolioFiscal\", '') AS \"U_FolioFiscal\",
                        IFNULL(\"U_ArchivoXML\", '') AS \"U_ArchivoXML\",
                        IFNULL(\"U_ArchivoPDF\", '') AS \"U_ArchivoPDF\",
                        IFNULL(\"U_Error\", '') AS \"U_Error\"
                    FROM \"ORCT\"
                    WHERE \"DocEntry\" IN ({$inList})
                ";
                $rs = @odbc_exec($conn, $sql);
                if ($rs) {
                    while ($row = odbc_fetch_array($rs)) {
                        $de = (int) ($row['DocEntry'] ?? 0);
                        $key = "{$idEmpresa}:{$de}";
                        $result[$key] = [
                            'canceled' => strtoupper(trim((string) ($row['Canceled'] ?? 'N'))),
                            'folioFiscal' => trim($this->toUtf8($row['U_FolioFiscal'] ?? '')),
                            'archivoXML' => trim($this->toUtf8($row['U_ArchivoXML'] ?? '')),
                            'archivoPDF' => trim($this->toUtf8($row['U_ArchivoPDF'] ?? '')),
                            'errorTimbrado' => trim($this->toUtf8($row['U_Error'] ?? '')),
                        ];
                    }
                    odbc_free_result($rs);
                }
            } catch (Throwable $ignore) {
                log_message('warning', 'IncomingPaymentsSAPController::fetchLiveSapStatuses -> ' . $ignore->getMessage());
            } finally {
                if ($conn) {
                    @odbc_close($conn);
                }
            }
        }

        return $result;
    }

    // =========================================================================
    // 3. FORMULARIOS: NUEVO Y EDITAR / CONSULTAR
    // =========================================================================

    public function newPayment() {
        $auth = service('authentication');
        if (!$auth->check()) {
            return redirect()->route('admin');
        }

        $uid = (int) user()->id;
        $empresas = $this->getAuthorizedEmpresas($uid);
        $defaultEmp = !empty($empresas[0]['id']) ? (int) $empresas[0]['id'] : 0;
        $today = date('Y-m-d');
        $nowTime = date('H:i:s');
        $userLabel = trim((string) ((user()->firstname ?? '') . ' ' . (user()->lastname ?? ''))) ?: (string) user()->username;

        $payment = [
            'id' => 0,
            'UUID' => '',
            'idEmpresa' => $defaultEmp,
            'idSucursal' => 0,
            'bplIdSAP' => 0,
            'codigo' => 0,
            'docType' => 'rCustomer',
            'seriesSAP' => 0,
            'seriesName' => '',
            'cardCode' => '',
            'cardName' => '',
            'rfc' => '',
            'payToCode' => '',
            'address' => '',
            'cntctCode' => '',
            'fecha' => $today,
            'fechaVencimiento' => $today,
            'fechaDocumento' => $today,
            'counterReference' => '',
            'docCurrency' => 'MXP',
            'docRate' => 1.000000,
            'payOnAccount' => 0,
            'onAccountSum' => 0.00,
            'controlAccount' => '',
            'paymentMean' => 'TRANSFER',
            'transferAccount' => '',
            'transferSum' => 0.00,
            'transferDate' => $today,
            'transferReference' => '',
            'cashAccount' => '',
            'cashSum' => 0.00,
            'checksJson' => '[]',
            'checkSum' => 0.00,
            'invoicesTotal' => 0.00,
            'totalPago' => 0.00,
            'invoicesJson' => '[]',
            'accountsJson' => '[]',
            'timbrar' => 'N',
            'fechaPago' => $today,
            'horaPago' => $nowTime,
            'formaPagoSAT' => '03',
            'pagoPesos' => 'N',
            'gloPaymentType' => '',
            'gloCodeMov' => '',
            'fzAuxiliar' => '',
            'rfcEmisorCtaOrd' => '',
            'ctaOrdenante' => '',
            'nomBancoOrdExt' => '',
            'tipoCadPago' => '',
            'certPago' => '',
            'cadPago' => '',
            'selloPago' => '',
            'tipoCanPago' => '',
            'folioFiscalCan' => '',
            'comentarios' => '',
            'comentariosDiario' => '',
            'status' => 'BOR',
            'sapSynced' => 0,
            'sapDocEntry' => 0,
            'sapDocNum' => 0,
            'folioFiscal' => '',
            'archivoXML' => '',
            'archivoPDF' => '',
            'errorTimbrado' => '',
            'idUsuario' => $uid,
            'nombreUsuario' => $userLabel,
        ];

        return view('julio101290\boilerplateservicelayer\Views\newIncomingPaymentSAP', [
            'title' => 'Nuevo Pago Recibido SAP',
            'payment' => $payment,
            'empresas' => $empresas,
            'nombreSucursal' => '',
            'isReadOnly' => false,
            'canCreateAccount' => $this->canCreatePayment('rAccount'),
            'canSendSAP' => $this->canSendToSap('rCustomer'),
            'canPrint' => $this->canPrintPayment(),
        ]);
    }

    public function editPayment(string $uuid) {
        $auth = service('authentication');
        if (!$auth->check()) {
            return redirect()->route('admin');
        }

        $uid = (int) user()->id;
        $empresas = $this->getAuthorizedEmpresas($uid);
        $empresasID = count($empresas) === 0 ? [0] : array_map('intval', array_column($empresas, 'id'));

        $payment = $this->paymentsModel
                ->whereIn('idEmpresa', $empresasID)
                ->where('UUID', $uuid)
                ->first();

        if (!$payment) {
            return redirect()->to(base_url('admin/incomingPaymentsSAP'))
                            ->with('error', 'Pago recibido no encontrado o sin acceso.');
        }

        $canViewAll = has_permission('incomingPaymentsSAP-view-all') || $this->isSuperAdmin();
        if (
                !$canViewAll &&
                (int) $payment['idUsuario'] !== $uid &&
                (int) ($payment['created_by'] ?? 0) !== $uid
        ) {
            return redirect()->to(base_url('admin/incomingPaymentsSAP'))
                            ->with('error', 'No tienes permiso para ver este pago recibido.');
        }

        $docType = (string) ($payment['docType'] ?? 'rCustomer');
        $sucursal = !empty($payment['idSucursal']) ? $this->sucursales->find((int) $payment['idSucursal']) : null;
        $nombreSucursal = $sucursal ? trim((string) (($sucursal['key'] ?? '') . ' ' . ($sucursal['name'] ?? ''))) : '';
        $isSynced = ((int) ($payment['sapSynced'] ?? 0) === 1);

        return view('julio101290\boilerplateservicelayer\Views\newIncomingPaymentSAP', [
            'title' => 'Pago Recibido #' . ($payment['sapDocNum'] ?: $payment['codigo']),
            'payment' => $payment,
            'empresas' => $empresas,
            'nombreSucursal' => $nombreSucursal,
            'isReadOnly' => $isSynced || !$this->canCreatePayment($docType),
            'canCreateAccount' => $this->canCreatePayment('rAccount'),
            'canSendSAP' => $this->canSendToSap($docType),
            'canPrint' => $this->canPrintPayment(),
        ]);
    }

    // =========================================================================
    // 4. HELPERS ODBC / SERVICE LAYER (CON PUERTO Y /b1s/v1)
    // =========================================================================

    protected function toUtf8($value): string {
        if ($value === null) {
            return '';
        }
        $str = (string) $value;
        if (!mb_check_encoding($str, 'UTF-8')) {
            return mb_convert_encoding($str, 'UTF-8', 'ISO-8859-1');
        }
        return $str;
    }

    protected function getSapConfig(int $idEmpresa): array {
        $row = null;
        if ($idEmpresa > 0 && in_array('idEmpresa', $this->serviceLayerModel->db->getFieldNames($this->serviceLayerModel->table), true)) {
            $row = $this->serviceLayerModel->where('idEmpresa', $idEmpresa)->first();
        }
        if (!$row) {
            $row = $this->serviceLayerModel->first();
        }
        if (!$row) {
            throw new Exception('No se encontró configuración en SapservicelayerModel.');
        }

        return $row;
    }

    protected function connectODBC(int $idEmpresa) {
        $cfg = $this->getSapConfig($idEmpresa);
        $conn = @odbc_connect(
                        (string) ($cfg['nameODBC'] ?? ''),
                        (string) ($cfg['userODBC'] ?? ''),
                        (string) ($cfg['passwordODBC'] ?? '')
                );

        if (!$conn) {
            throw new Exception('Error conexión ODBC: ' . odbc_errormsg());
        }

        if (!empty($cfg['companyDB'])) {
            $schema = str_replace('"', '', (string) $cfg['companyDB']);
            if (!@odbc_exec($conn, "SET SCHEMA \"{$schema}\"")) {
                throw new Exception('Error SET SCHEMA: ' . odbc_errormsg($conn));
            }
        }

        return $conn;
    }

    protected function openServiceLayerSession(int $idEmpresa): array {
        $cfg = $this->getSapConfig($idEmpresa);
        $baseUrl = rtrim(trim((string) ($cfg['urlServiceLayer'] ?? $cfg['url'] ?? '')), '/');
        $companyDB = trim((string) ($cfg['companyDB'] ?? ''));
        $userName = trim((string) ($cfg['userSAP'] ?? $cfg['user'] ?? $cfg['username'] ?? ''));
        $password = (string) ($cfg['passwordSAP'] ?? $cfg['password'] ?? '');
        $port = trim((string) ($cfg['portServiceLayer'] ?? $cfg['port'] ?? ''));

        if ($baseUrl === '' || $companyDB === '' || $userName === '') {
            throw new Exception('Configuración de SAP Service Layer incompleta.');
        }

        if ($port !== '' && strpos($baseUrl, ':' . $port) === false && strpos($baseUrl, '/b1s/') === false) {
            $baseUrl .= ':' . $port;
        }
        if (strpos($baseUrl, '/b1s/v') === false) {
            $baseUrl .= '/b1s/v1';
        }

        $cookieFile = tempnam(sys_get_temp_dir(), 'sap_sl_pay_');

        $ch = curl_init($baseUrl . '/Login');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
            CURLOPT_COOKIEJAR => $cookieFile,
            CURLOPT_COOKIEFILE => $cookieFile,
            CURLOPT_TIMEOUT => 45,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS => json_encode([
                'CompanyDB' => $companyDB,
                'UserName' => $userName,
                'Password' => $password,
            ]),
        ]);

        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($raw === false || $code < 200 || $code >= 300) {
            @unlink($cookieFile);
            $decoded = json_decode((string) $raw, true);
            $sapMsg = $decoded['error']['message']['value'] ?? ($err ?: "HTTP {$code}");
            throw new Exception("Error al iniciar sesión en SAP Service Layer ({$code}): {$sapMsg}");
        }

        return [
            'baseUrl' => $baseUrl,
            'cookieFile' => $cookieFile,
        ];
    }

    protected function callServiceLayerWithSession(array $session, string $method, string $endpoint, ?array $payload = null): array {
        $url = rtrim($session['baseUrl'], '/') . '/' . ltrim($endpoint, '/');
        $ch = curl_init($url);
        $opts = [
            CURLOPT_CUSTOMREQUEST => strtoupper($method),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
            CURLOPT_COOKIEFILE => $session['cookieFile'],
            CURLOPT_COOKIEJAR => $session['cookieFile'],
            CURLOPT_TIMEOUT => 60,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        ];

        if ($payload !== null) {
            $opts[CURLOPT_POSTFIELDS] = json_encode($payload, JSON_UNESCAPED_UNICODE);
        }

        curl_setopt_array($ch, $opts);
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            throw new Exception("Error cURL contra Service Layer ({$endpoint}): {$err}");
        }

        $decoded = json_decode($raw, true);
        if ($code < 200 || $code >= 300) {
            $sapCode = $decoded['error']['code'] ?? '';
            $sapMsg = $decoded['error']['message']['value'] ?? ($raw ?: "HTTP {$code}");
            $prefix = $sapCode !== '' ? "{$sapCode} - " : '';
            throw new Exception("SAP rechazó {$endpoint} ({$code}): {$prefix}{$sapMsg}");
        }

        return is_array($decoded) ? $decoded : [];
    }

    protected function closeServiceLayerSession(array $session): void {
        if (empty($session['cookieFile'])) {
            return;
        }
        try {
            $ch = curl_init(rtrim($session['baseUrl'], '/') . '/Logout');
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_SSL_VERIFYPEER => false,
                CURLOPT_SSL_VERIFYHOST => false,
                CURLOPT_COOKIEFILE => $session['cookieFile'],
                CURLOPT_TIMEOUT => 10,
            ]);
            @curl_exec($ch);
            curl_close($ch);
        } finally {
            @unlink($session['cookieFile']);
        }
    }

    protected function requestServiceLayer(int $idEmpresa, string $method, string $endpoint, ?array $payload = null): array {
        $session = $this->openServiceLayerSession($idEmpresa);
        try {
            return $this->callServiceLayerWithSession($session, $method, $endpoint, $payload);
        } finally {
            $this->closeServiceLayerSession($session);
        }
    }

// =========================================================================
    // 5. CONTEXTO DE USUARIO Y CATÁLOGOS SAP PARA PAGOS RECIBIDOS (ORCT / Obj 24)
    // =========================================================================

    public function getUserContextAjax() {
        try {
            $idEmpresa = (int) ($this->request->getPost('idEmpresa') ?? 0);
            $idSucursal = (int) ($this->request->getPost('idSucursal') ?? 0);
            $bplIdSAP = $this->resolveBplIdSAP($idEmpresa, $idSucursal);

            return $this->response->setJSON([
                        'error' => false,
                        'bplIdSAP' => $bplIdSAP,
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

    public function getCatalogsSAPAjax() {
        try {
            $idEmpresa = (int) ($this->request->getPost('idEmpresa') ?? 1);
            $idSucursal = (int) ($this->request->getPost('idSucursal') ?? 0);
            $bplIdSAP = (int) ($this->request->getPost('bplIdSAP') ?? 0);

            if ($bplIdSAP <= 0 && $idEmpresa > 0 && $idSucursal > 0) {
                $bplIdSAP = $this->resolveBplIdSAP($idEmpresa, $idSucursal);
            }

            $catalogs = [
                'series' => [],
                'bankAccounts' => [],
                'glAccounts' => [],
                'banks' => [],
                'dim1' => [],
                'formasPagoSAT' => [],
                'gloPaymentTypes' => [],
                'tiposRelacion' => [
                    ['code' => '04', 'name' => '04 - Sustitución de los CFDI previos'],
                ],
                'tiposCadPago' => [
                    ['code' => '01', 'name' => '01 - SPEI'],
                ],
            ];

            $conn = $this->connectODBC($idEmpresa);
            try {
                // 1) Series NNM1 de Pagos Recibidos (ObjectCode = '24')
                $whereSer = " WHERE \"ObjectCode\" = '24' AND \"Locked\" = 'N' ";
                if ($bplIdSAP > 0) {
                    $whereSer .= " AND \"BPLId\" = {$bplIdSAP} ";
                }
                $rs = @odbc_exec($conn, "SELECT \"Series\", \"SeriesName\", \"NextNumber\" FROM \"NNM1\" {$whereSer} ORDER BY \"Series\" ASC");
                if ($rs) {
                    while ($r = odbc_fetch_array($rs)) {
                        $catalogs['series'][] = [
                            'series' => (int) $r['Series'],
                            'seriesName' => trim($this->toUtf8($r['SeriesName'] ?? '')),
                            'nextNumber' => (int) ($r['NextNumber'] ?? 0),
                        ];
                    }
                    odbc_free_result($rs);
                }

                // 2) Cuentas monetarias (Caja y Bancos: OACT.Finanse = 'Y')
                $rs = @odbc_exec($conn, "
                    SELECT \"AcctCode\", \"FormatCode\", \"AcctName\", IFNULL(\"ActCurr\", 'MXP') AS \"ActCurr\"
                    FROM \"OACT\"
                    WHERE \"Postable\" = 'Y'
                      AND IFNULL(\"FrozenFor\", 'N') = 'N'
                      AND IFNULL(\"Finanse\", 'N') = 'Y'
                    ORDER BY \"FormatCode\" ASC, \"AcctCode\" ASC
                ");
                if ($rs) {
                    while ($r = odbc_fetch_array($rs)) {
                        $code = trim($this->toUtf8($r['AcctCode'] ?? ''));
                        $format = trim($this->toUtf8($r['FormatCode'] ?? '')) ?: $code;
                        $name = trim($this->toUtf8($r['AcctName'] ?? ''));
                        $curr = trim($this->toUtf8($r['ActCurr'] ?? 'MXP'));
                        $catalogs['bankAccounts'][] = [
                            'code' => $code,
                            'formatCode' => $format,
                            'name' => $name,
                            'currency' => $curr,
                            'label' => "{$format} - {$name}" . ($curr !== '' && $curr !== '##' ? " ({$curr})" : ''),
                        ];
                    }
                    odbc_free_result($rs);
                }

                // 3) Cuentas contables afectables (para pagos de tipo Cuenta / rAccount)
                $rs = @odbc_exec($conn, "
                    SELECT \"AcctCode\", \"FormatCode\", \"AcctName\"
                    FROM \"OACT\"
                    WHERE \"Postable\" = 'Y'
                      AND IFNULL(\"FrozenFor\", 'N') = 'N'
                      AND IFNULL(\"LocManTran\", 'N') = 'N'
                    ORDER BY \"FormatCode\" ASC, \"AcctCode\" ASC
                    LIMIT 400
                ");
                if ($rs) {
                    while ($r = odbc_fetch_array($rs)) {
                        $code = trim($this->toUtf8($r['AcctCode'] ?? ''));
                        $format = trim($this->toUtf8($r['FormatCode'] ?? '')) ?: $code;
                        $name = trim($this->toUtf8($r['AcctName'] ?? ''));
                        $catalogs['glAccounts'][] = [
                            'code' => $code,
                            'formatCode' => $format,
                            'name' => $name,
                            'label' => "{$format} - {$name}",
                        ];
                    }
                    odbc_free_result($rs);
                }

                // 4) Catálogo de bancos (ODSC) para cheques
                $rs = @odbc_exec($conn, "
                    SELECT \"BankCode\", \"BankName\", IFNULL(\"CountryCod\", 'MX') AS \"CountryCod\"
                    FROM \"ODSC\"
                    ORDER BY \"BankName\" ASC
                ");
                if ($rs) {
                    while ($r = odbc_fetch_array($rs)) {
                        $catalogs['banks'][] = [
                            'code' => trim($this->toUtf8($r['BankCode'] ?? '')),
                            'name' => trim($this->toUtf8($r['BankName'] ?? '')),
                            'country' => trim($this->toUtf8($r['CountryCod'] ?? 'MX')) ?: 'MX',
                        ];
                    }
                    odbc_free_result($rs);
                }

                // 5) Dimensión 1 (OOCR - Equipo AF)
                $rs = @odbc_exec($conn, "
                    SELECT \"OcrCode\", \"OcrName\"
                    FROM \"OOCR\"
                    WHERE IFNULL(\"Active\", 'Y') = 'Y'
                      AND \"DimCode\" = 1
                    ORDER BY \"OcrCode\" ASC
                ");
                if ($rs) {
                    while ($r = odbc_fetch_array($rs)) {
                        $catalogs['dim1'][] = [
                            'code' => trim($this->toUtf8($r['OcrCode'] ?? '')),
                            'name' => trim($this->toUtf8($r['OcrName'] ?? '')),
                        ];
                    }
                    odbc_free_result($rs);
                }

                // 6) Valores válidos de UDFs en ORCT (U_PeyMethod y U_GLO_PaymentType)
                $rs = @odbc_exec($conn, "
                    SELECT T0.\"AliasID\", T1.\"FldValue\", T1.\"Descr\"
                    FROM \"CUFD\" T0
                    INNER JOIN \"UFD1\" T1 ON T0.\"TableID\" = T1.\"TableID\" AND T0.\"FieldID\" = T1.\"FieldID\"
                    WHERE T0.\"TableID\" = 'ORCT'
                      AND T0.\"AliasID\" IN ('PeyMethod', 'GLO_PaymentType')
                    ORDER BY T0.\"AliasID\", T1.\"IndexID\" ASC
                ");
                if ($rs) {
                    while ($r = odbc_fetch_array($rs)) {
                        $alias = trim((string) ($r['AliasID'] ?? ''));
                        $val = trim($this->toUtf8($r['FldValue'] ?? ''));
                        $desc = trim($this->toUtf8($r['Descr'] ?? ''));
                        if ($val === '') {
                            continue;
                        }
                        if ($alias === 'PeyMethod') {
                            $catalogs['formasPagoSAT'][] = ['code' => $val, 'name' => "{$val} - {$desc}"];
                        } elseif ($alias === 'GLO_PaymentType') {
                            $catalogs['gloPaymentTypes'][] = ['code' => $val, 'name' => "{$val} - {$desc}"];
                        }
                    }
                    odbc_free_result($rs);
                }
            } finally {
                odbc_close($conn);
            }

            // Respaldo estándar c_FormaPago SAT si UFD1 no trae valores
            if (empty($catalogs['formasPagoSAT'])) {
                $catalogs['formasPagoSAT'] = [
                    ['code' => '01', 'name' => '01 - Efectivo'],
                    ['code' => '02', 'name' => '02 - Cheque nominativo'],
                    ['code' => '03', 'name' => '03 - Transferencia electrónica de fondos'],
                    ['code' => '04', 'name' => '04 - Tarjeta de crédito'],
                    ['code' => '05', 'name' => '05 - Monedero electrónico'],
                    ['code' => '06', 'name' => '06 - Dinero electrónico'],
                    ['code' => '12', 'name' => '12 - Dación en pago'],
                    ['code' => '15', 'name' => '15 - Condonación'],
                    ['code' => '17', 'name' => '17 - Compensación'],
                    ['code' => '28', 'name' => '28 - Tarjeta de débito'],
                    ['code' => '30', 'name' => '30 - Aplicación de anticipos'],
                    ['code' => '31', 'name' => '31 - Intermediario pagos'],
                ];
            }

            return $this->response->setJSON([
                        'error' => false,
                        'catalogs' => $catalogs,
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
    // 6. CLIENTES / PROVEEDORES (OCRD + CRD8) Y DATOS DE CONTACTO / DIRECCIÓN
    // =========================================================================

    public function getClientsSAPAjax() {
        try {
            $idEmpresa = (int) ($this->request->getPost('idEmpresa') ?? 1);
            $idSucursal = (int) ($this->request->getPost('idSucursal') ?? 0);
            $bplIdSAP = (int) ($this->request->getPost('bplIdSAP') ?? 0);
            $docType = trim((string) ($this->request->getPost('docType') ?? 'rCustomer'));
            $searchTerm = trim((string) ($this->request->getPost('searchTerm') ?? ''));

            if ($bplIdSAP <= 0 && $idEmpresa > 0 && $idSucursal > 0) {
                $bplIdSAP = $this->resolveBplIdSAP($idEmpresa, $idSucursal);
            }

            $cardType = ($docType === 'rSupplier') ? 'S' : 'C';

            $conn = $this->connectODBC($idEmpresa);
            try {
                $joinBranch = '';
                if ($bplIdSAP > 0) {
                    $joinBranch = " INNER JOIN \"CRD8\" B
                                        ON B.\"CardCode\" = T0.\"CardCode\"
                                       AND B.\"BPLId\" = {$bplIdSAP}
                                       AND IFNULL(B.\"DisabledBP\", 'N') = 'N' ";
                }

                $where = " WHERE T0.\"CardType\" = '{$cardType}' AND T0.\"validFor\" = 'Y' AND T0.\"frozenFor\" = 'N' ";
                if ($searchTerm !== '') {
                    $esc = str_replace("'", "''", $searchTerm);
                    $where .= " AND (
                        UPPER(T0.\"CardCode\") LIKE UPPER('%{$esc}%')
                        OR UPPER(T0.\"CardName\") LIKE UPPER('%{$esc}%')
                        OR UPPER(IFNULL(T0.\"LicTradNum\", '')) LIKE UPPER('%{$esc}%')
                    ) ";
                }

                $sql = "
                    SELECT T0.\"CardCode\", T0.\"CardName\", T0.\"LicTradNum\", IFNULL(T0.\"Balance\", 0) AS \"Balance\"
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
                        $code = trim($this->toUtf8($row['CardCode'] ?? ''));
                        $name = trim($this->toUtf8($row['CardName'] ?? ''));
                        $rfc = trim($this->toUtf8($row['LicTradNum'] ?? ''));
                        $bal = (float) ($row['Balance'] ?? 0);
                        $results[] = [
                            'id' => $code,
                            'text' => "{$code} - {$name}" . ($rfc !== '' ? " ({$rfc})" : ''),
                            'cardName' => $name,
                            'rfc' => $rfc,
                            'balance' => round($bal, 2),
                        ];
                    }
                    odbc_free_result($rs);
                }
            } finally {
                odbc_close($conn);
            }

            return $this->response->setJSON([
                        'token' => csrf_hash(),
                        'results' => $results,
            ]);
        } catch (Throwable $e) {
            return $this->response->setJSON([
                        'token' => csrf_hash(),
                        'results' => [],
                        'error' => $e->getMessage(),
            ]);
        }
    }

    public function getClientDataSAPAjax() {
        try {
            $idEmpresa = (int) ($this->request->getPost('idEmpresa') ?? 1);
            $cardCode = trim((string) ($this->request->getPost('cardCode') ?? ''));

            if ($cardCode === '') {
                throw new Exception('CardCode requerido.');
            }

            $codeEsc = str_replace("'", "''", $cardCode);
            $data = [
                'cardCode' => $cardCode,
                'cardName' => '',
                'rfc' => '',
                'currency' => 'MXP',
                'billToDef' => '',
                'balance' => 0.0,
                'contacts' => [],
                'billAddresses' => [],
            ];

            $conn = $this->connectODBC($idEmpresa);
            try {
                $sql = "
                    SELECT
                        \"CardName\", \"LicTradNum\", \"Currency\", \"BillToDef\", IFNULL(\"Balance\", 0) AS \"Balance\"
                    FROM \"OCRD\"
                    WHERE \"CardCode\" = '{$codeEsc}'
                    LIMIT 1
                ";
                $rs = odbc_exec($conn, $sql);
                if ($rs && ($row = odbc_fetch_array($rs))) {
                    $curr = trim($this->toUtf8($row['Currency'] ?? 'MXP'));
                    if ($curr === '' || $curr === '##') {
                        $curr = 'MXP';
                    }
                    $data['cardName'] = trim($this->toUtf8($row['CardName'] ?? ''));
                    $data['rfc'] = trim($this->toUtf8($row['LicTradNum'] ?? ''));
                    $data['currency'] = $curr;
                    $data['billToDef'] = trim($this->toUtf8($row['BillToDef'] ?? ''));
                    $data['balance'] = round((float) ($row['Balance'] ?? 0), 2);
                    odbc_free_result($rs);
                }

                // Contactos (OCPR)
                $rsCnt = @odbc_exec($conn, "
                    SELECT \"CntctCode\", \"Name\"
                    FROM \"OCPR\"
                    WHERE \"CardCode\" = '{$codeEsc}'
                      AND IFNULL(\"Active\", 'Y') = 'Y'
                    ORDER BY \"Name\" ASC
                ");
                if ($rsCnt) {
                    while ($rc = odbc_fetch_array($rsCnt)) {
                        $data['contacts'][] = [
                            'code' => (int) ($rc['CntctCode'] ?? 0),
                            'name' => trim($this->toUtf8($rc['Name'] ?? '')),
                        ];
                    }
                    odbc_free_result($rsCnt);
                }

                // Direcciones de Facturación (CRD1 AdresType = 'B')
                $rsAddr = @odbc_exec($conn, "
                    SELECT
                        \"Address\",
                        IFNULL(\"Street\", '') AS \"Street\",
                        IFNULL(\"StreetNo\", '') AS \"StreetNo\",
                        IFNULL(\"Block\", '') AS \"Block\",
                        IFNULL(\"City\", '') AS \"City\",
                        IFNULL(\"ZipCode\", '') AS \"ZipCode\",
                        IFNULL(\"State\", '') AS \"State\",
                        IFNULL(\"Country\", 'MX') AS \"Country\"
                    FROM \"CRD1\"
                    WHERE \"CardCode\" = '{$codeEsc}'
                      AND \"AdresType\" = 'B'
                    ORDER BY \"LineNum\" ASC
                ");
                if ($rsAddr) {
                    while ($ra = odbc_fetch_array($rsAddr)) {
                        $parts = array_filter([
                            trim($this->toUtf8($ra['Street'] ?? '') . ' ' . $this->toUtf8($ra['StreetNo'] ?? '')),
                            trim($this->toUtf8($ra['Block'] ?? '')),
                            trim($this->toUtf8($ra['City'] ?? '')),
                            trim($this->toUtf8($ra['State'] ?? '')),
                            !empty($ra['ZipCode']) ? ('C.P. ' . trim($this->toUtf8($ra['ZipCode']))) : '',
                            trim($this->toUtf8($ra['Country'] ?? 'MX')),
                        ]);

                        $data['billAddresses'][] = [
                            'address' => trim($this->toUtf8($ra['Address'] ?? '')),
                            'fullText' => implode("\n", $parts),
                        ];
                    }
                    odbc_free_result($rsAddr);
                }
            } finally {
                odbc_close($conn);
            }

            return $this->response->setJSON([
                        'error' => false,
                        'data' => $data,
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
    // 7. DOCUMENTOS ABIERTOS POR COBRAR (OINV + ODPI + ORIN / OPCH + ODPO)
    // =========================================================================

    public function getOpenDocumentsSAPAjax() {
        try {
            $idEmpresa = (int) ($this->request->getPost('idEmpresa') ?? 1);
            $idSucursal = (int) ($this->request->getPost('idSucursal') ?? 0);
            $bplIdSAP = (int) ($this->request->getPost('bplIdSAP') ?? 0);
            $docType = trim((string) ($this->request->getPost('docType') ?? 'rCustomer'));
            $cardCode = trim((string) ($this->request->getPost('cardCode') ?? ''));

            if ($cardCode === '' || $docType === 'rAccount') {
                return $this->response->setJSON(['error' => false, 'docs' => [], 'token' => csrf_hash()]);
            }

            if ($bplIdSAP <= 0 && $idEmpresa > 0 && $idSucursal > 0) {
                $bplIdSAP = $this->resolveBplIdSAP($idEmpresa, $idSucursal);
            }

            $ccEsc = str_replace("'", "''", $cardCode);
            $branchWhere = ($bplIdSAP > 0) ? " AND T0.\"BPLId\" = {$bplIdSAP} " : '';
            $docs = [];

            $conn = $this->connectODBC($idEmpresa);
            try {
                if ($docType === 'rSupplier') {
                    // Documentos de proveedor (raro en cobros, ej. devoluciones / notas de crédito de proveedor)
                    $sql = "
                        SELECT
                            T0.\"DocEntry\", T0.\"DocNum\", T0.\"ObjType\",
                            'AP' AS \"DocClass\", 'Factura Proveedor' AS \"ClassLabel\",
                            TO_VARCHAR(T0.\"DocDate\", 'YYYY-MM-DD') AS \"DocDate\",
                            TO_VARCHAR(T0.\"DocDueDate\", 'YYYY-MM-DD') AS \"DocDueDate\",
                            IFNULL(T0.\"DocCur\", 'MXP') AS \"DocCur\",
                            IFNULL(T0.\"CurSource\", 'L') AS \"CurSource\",
                            IFNULL(T0.\"DocTotal\", 0) AS \"DocTotal\",
                            IFNULL(T0.\"PaidToDate\", 0) AS \"PaidToDate\",
                            IFNULL(T0.\"DocTotalFC\", 0) AS \"DocTotalFC\",
                            IFNULL(T0.\"PaidFC\", 0) AS \"PaidFC\",
                            IFNULL(T0.\"U_FolioFiscal\", '') AS \"FolioFiscal\",
                            IFNULL(S.\"SeriesName\", '') AS \"SeriesName\",
                            DAYS_BETWEEN(T0.\"DocDueDate\", CURRENT_DATE) AS \"DaysOverdue\",
                            (SELECT IFNULL(MAX(L.\"OcrCode\"), '') FROM \"PCH1\" L WHERE L.\"DocEntry\" = T0.\"DocEntry\") AS \"OcrCode\"
                        FROM \"OPCH\" T0
                        LEFT JOIN \"NNM1\" S ON S.\"Series\" = T0.\"Series\"
                        WHERE T0.\"CardCode\" = '{$ccEsc}'
                          AND T0.\"DocStatus\" = 'O'
                          AND IFNULL(T0.\"CANCELED\", 'N') = 'N'
                          AND (IFNULL(T0.\"DocTotal\", 0) - IFNULL(T0.\"PaidToDate\", 0)) > 0.009
                          {$branchWhere}
                        ORDER BY T0.\"DocDate\" ASC, T0.\"DocEntry\" ASC
                    ";
                } else {
                    // Clientes: Facturas de Deudores / Reserva (OINV, ObjType 13) + Facturas de Anticipo (ODPI, ObjType 203)
                    $sql = "
                        SELECT * FROM (
                            SELECT
                                T0.\"DocEntry\", T0.\"DocNum\", T0.\"ObjType\",
                                CASE WHEN IFNULL(T0.\"isIns\", 'N') = 'Y' THEN 'FR' ELSE 'RF' END AS \"DocClass\",
                                CASE WHEN IFNULL(T0.\"isIns\", 'N') = 'Y' THEN 'Factura Reserva' ELSE 'Factura Deudores' END AS \"ClassLabel\",
                                TO_VARCHAR(T0.\"DocDate\", 'YYYY-MM-DD') AS \"DocDate\",
                                TO_VARCHAR(T0.\"DocDueDate\", 'YYYY-MM-DD') AS \"DocDueDate\",
                                IFNULL(T0.\"DocCur\", 'MXP') AS \"DocCur\",
                                IFNULL(T0.\"CurSource\", 'L') AS \"CurSource\",
                                IFNULL(T0.\"DocTotal\", 0) AS \"DocTotal\",
                                IFNULL(T0.\"PaidToDate\", 0) AS \"PaidToDate\",
                                IFNULL(T0.\"DocTotalFC\", 0) AS \"DocTotalFC\",
                                IFNULL(T0.\"PaidFC\", 0) AS \"PaidFC\",
                                IFNULL(T0.\"U_FolioFiscal\", '') AS \"FolioFiscal\",
                                IFNULL(S.\"SeriesName\", '') AS \"SeriesName\",
                                DAYS_BETWEEN(T0.\"DocDueDate\", CURRENT_DATE) AS \"DaysOverdue\",
                                (SELECT IFNULL(MAX(L.\"OcrCode\"), '') FROM \"INV1\" L WHERE L.\"DocEntry\" = T0.\"DocEntry\") AS \"OcrCode\"
                            FROM \"OINV\" T0
                            LEFT JOIN \"NNM1\" S ON S.\"Series\" = T0.\"Series\"
                            WHERE T0.\"CardCode\" = '{$ccEsc}'
                              AND T0.\"DocStatus\" = 'O'
                              AND IFNULL(T0.\"CANCELED\", 'N') = 'N'
                              AND (IFNULL(T0.\"DocTotal\", 0) - IFNULL(T0.\"PaidToDate\", 0)) > 0.009
                              {$branchWhere}

                            UNION ALL

                            SELECT
                                T0.\"DocEntry\", T0.\"DocNum\", T0.\"ObjType\",
                                'FA' AS \"DocClass\",
                                'Factura Anticipo' AS \"ClassLabel\",
                                TO_VARCHAR(T0.\"DocDate\", 'YYYY-MM-DD') AS \"DocDate\",
                                TO_VARCHAR(T0.\"DocDueDate\", 'YYYY-MM-DD') AS \"DocDueDate\",
                                IFNULL(T0.\"DocCur\", 'MXP') AS \"DocCur\",
                                IFNULL(T0.\"CurSource\", 'L') AS \"CurSource\",
                                IFNULL(T0.\"DocTotal\", 0) AS \"DocTotal\",
                                IFNULL(T0.\"PaidToDate\", 0) AS \"PaidToDate\",
                                IFNULL(T0.\"DocTotalFC\", 0) AS \"DocTotalFC\",
                                IFNULL(T0.\"PaidFC\", 0) AS \"PaidFC\",
                                IFNULL(T0.\"U_FolioFiscal\", '') AS \"FolioFiscal\",
                                IFNULL(S.\"SeriesName\", '') AS \"SeriesName\",
                                DAYS_BETWEEN(T0.\"DocDueDate\", CURRENT_DATE) AS \"DaysOverdue\",
                                (SELECT IFNULL(MAX(L.\"OcrCode\"), '') FROM \"DPI1\" L WHERE L.\"DocEntry\" = T0.\"DocEntry\") AS \"OcrCode\"
                            FROM \"ODPI\" T0
                            LEFT JOIN \"NNM1\" S ON S.\"Series\" = T0.\"Series\"
                            WHERE T0.\"CardCode\" = '{$ccEsc}'
                              AND T0.\"DocStatus\" = 'O'
                              AND IFNULL(T0.\"CANCELED\", 'N') = 'N'
                              AND (IFNULL(T0.\"DocTotal\", 0) - IFNULL(T0.\"PaidToDate\", 0)) > 0.009
                              {$branchWhere}
                        ) U
                        ORDER BY U.\"DocDate\" ASC, U.\"DocEntry\" ASC
                        LIMIT 200
                    ";
                }

                $rs = odbc_exec($conn, $sql);
                if ($rs) {
                    while ($r = odbc_fetch_array($rs)) {
                        $objType = (int) ($r['ObjType'] ?? 13);
                        $curSource = trim((string) ($r['CurSource'] ?? 'L'));
                        $docCur = trim($this->toUtf8($r['DocCur'] ?? 'MXP'));
                        $isForeign = ($curSource === 'C' && strtoupper($docCur) !== 'MXP' && strtoupper($docCur) !== 'MXN');

                        $docTotal = $isForeign ? (float) ($r['DocTotalFC'] ?? 0) : (float) ($r['DocTotal'] ?? 0);
                        $paid = $isForeign ? (float) ($r['PaidFC'] ?? 0) : (float) ($r['PaidToDate'] ?? 0);
                        $balance = round(max(0, $docTotal - $paid), 2);

                        if ($balance <= 0.009) {
                            continue;
                        }

                        $slInvType = 'it_Invoice';
                        if ($objType === 203) {
                            $slInvType = 'it_DownPayment';
                        } elseif ($objType === 18) {
                            $slInvType = 'it_PurchaseInvoice';
                        }

                        $docs[] = [
                            'docEntry' => (int) $r['DocEntry'],
                            'docNum' => (int) $r['DocNum'],
                            'seriesName' => trim($this->toUtf8($r['SeriesName'] ?? '')),
                            'objType' => $objType,
                            'invoiceType' => $slInvType,
                            'docClass' => trim((string) ($r['DocClass'] ?? 'RF')),
                            'classLabel' => trim($this->toUtf8($r['ClassLabel'] ?? 'Factura')),
                            'docDate' => trim((string) ($r['DocDate'] ?? '')),
                            'docDueDate' => trim((string) ($r['DocDueDate'] ?? '')),
                            'currency' => $docCur,
                            'isForeign' => $isForeign,
                            'docTotal' => round($docTotal, 2),
                            'balanceDue' => $balance,
                            'sumApplied' => $balance,
                            'ocrCode' => trim($this->toUtf8($r['OcrCode'] ?? '')),
                            'daysOverdue' => (int) ($r['DaysOverdue'] ?? 0),
                            'folioFiscal' => trim($this->toUtf8($r['FolioFiscal'] ?? '')),
                        ];
                    }
                    odbc_free_result($rs);
                }
            } finally {
                odbc_close($conn);
            }

            return $this->response->setJSON([
                        'error' => false,
                        'docs' => $docs,
                        'token' => csrf_hash(),
            ]);
        } catch (Throwable $e) {
            return $this->response->setJSON([
                        'error' => true,
                        'message' => $e->getMessage(),
                        'docs' => [],
                        'token' => csrf_hash(),
            ]);
        }
    }

    // =========================================================================
    // 8. GUARDADO LOCAL (BORRADOR), DETALLE RÁPIDO Y ELIMINACIÓN
    // =========================================================================

    protected function generateUuidV4(): string {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }

    protected function computePaymentDiff(array $old, array $new): array {
        $watchFields = [
            'docType' => 'Tipo de Pago',
            'seriesName' => 'Serie SAP',
            'cardCode' => 'Socio de Negocios',
            'fecha' => 'Fecha Contab.',
            'paymentMean' => 'Medio de Pago',
            'transferAccount' => 'Cuenta Transferencia',
            'cashAccount' => 'Cuenta Efectivo',
            'totalPago' => 'Total Pago',
            'timbrar' => 'Timbrar REP',
            'fechaPago' => 'Fecha Pago',
            'horaPago' => 'Hora Pago',
            'formaPagoSAT' => 'Forma Pago SAT',
            'gloPaymentType' => 'Tipo Pago (UDF)',
            'gloCodeMov' => 'Código Movto',
            'fzAuxiliar' => 'Auxiliar',
            'comentarios' => 'Comentarios',
        ];

        $diffs = [];
        foreach ($watchFields as $field => $label) {
            $vOld = trim((string) ($old[$field] ?? ''));
            $vNew = trim((string) ($new[$field] ?? ''));
            if ($vOld !== $vNew) {
                $diffs[$label] = ['antes' => $vOld, 'despues' => $vNew];
            }
        }

        return $diffs;
    }

    public function save() {
        try {
            $id = (int) ($this->request->getPost('id') ?? 0);
            $docType = trim((string) ($this->request->getPost('docType') ?? 'rCustomer'));
            if (!in_array($docType, ['rCustomer', 'rSupplier', 'rAccount'], true)) {
                $docType = 'rCustomer';
            }

            if (!$this->canCreatePayment($docType)) {
                throw new Exception('No tienes permiso para guardar este tipo de Pago Recibido.');
            }

            $idEmpresa = (int) ($this->request->getPost('idEmpresa') ?? 0);
            $idSucursal = (int) ($this->request->getPost('idSucursal') ?? 0);
            $bplIdSAP = (int) ($this->request->getPost('bplIdSAP') ?? 0);

            if ($idEmpresa <= 0 || $idSucursal <= 0) {
                throw new Exception('Empresa y Sucursal son obligatorias.');
            }

            $authEmpIds = array_map('intval', array_column($this->getAuthorizedEmpresas((int) user()->id), 'id'));
            if (!in_array($idEmpresa, $authEmpIds, true)) {
                throw new Exception('No tienes acceso autorizado a la empresa seleccionada.');
            }

            if ($bplIdSAP <= 0) {
                $bplIdSAP = $this->resolveBplIdSAP($idEmpresa, $idSucursal);
            }

            $cardCode = trim((string) ($this->request->getPost('cardCode') ?? ''));
            $payOnAccount = ((int) ($this->request->getPost('payOnAccount') ?? 0)) === 1 ? 1 : 0;
            $onAccountSum = round(max(0, (float) ($this->request->getPost('onAccountSum') ?? 0)), 2);

            if ($docType !== 'rAccount' && $cardCode === '') {
                throw new Exception('Debes seleccionar un Socio de Negocios (Cliente/Proveedor).');
            }

            // Documentos seleccionados (OINV / ODPI)
            $invoicesRaw = (string) ($this->request->getPost('invoicesJson') ?? '[]');
            $invoicesArr = json_decode($invoicesRaw, true);
            $cleanInvoices = [];
            $invoicesTotal = 0.0;

            if ($docType !== 'rAccount' && is_array($invoicesArr)) {
                foreach ($invoicesArr as $inv) {
                    $de = (int) ($inv['docEntry'] ?? 0);
                    $sum = round((float) ($inv['sumApplied'] ?? 0), 2);
                    if ($de > 0 && $sum > 0) {
                        $invoicesTotal += $sum;
                        $cleanInvoices[] = [
                            'docEntry' => $de,
                            'docNum' => (int) ($inv['docNum'] ?? 0),
                            'seriesName' => trim((string) ($inv['seriesName'] ?? '')),
                            'objType' => (int) ($inv['objType'] ?? 13),
                            'invoiceType' => trim((string) ($inv['invoiceType'] ?? 'it_Invoice')),
                            'docClass' => trim((string) ($inv['docClass'] ?? 'RF')),
                            'docDate' => trim((string) ($inv['docDate'] ?? '')),
                            'docDueDate' => trim((string) ($inv['docDueDate'] ?? '')),
                            'currency' => trim((string) ($inv['currency'] ?? 'MXP')),
                            'isForeign' => !empty($inv['isForeign']),
                            'docTotal' => round((float) ($inv['docTotal'] ?? 0), 2),
                            'balanceDue' => round((float) ($inv['balanceDue'] ?? 0), 2),
                            'sumApplied' => $sum,
                            'ocrCode' => trim((string) ($inv['ocrCode'] ?? '')),
                            'folioFiscal' => trim((string) ($inv['folioFiscal'] ?? '')),
                        ];
                    }
                }
            }
            $invoicesTotal = round($invoicesTotal, 2);

            // Cuentas contables (cuando docType = rAccount)
            $accountsRaw = (string) ($this->request->getPost('accountsJson') ?? '[]');
            $accountsArr = json_decode($accountsRaw, true);
            $cleanAccounts = [];
            $accountsTotal = 0.0;

            if ($docType === 'rAccount' && is_array($accountsArr)) {
                foreach ($accountsArr as $ac) {
                    $acCode = trim((string) ($ac['accountCode'] ?? ''));
                    $sum = round((float) ($ac['sumPaid'] ?? 0), 2);
                    if ($acCode !== '' && $sum > 0) {
                        $accountsTotal += $sum;
                        $cleanAccounts[] = [
                            'accountCode' => $acCode,
                            'accountName' => trim((string) ($ac['accountName'] ?? '')),
                            'description' => trim((string) ($ac['description'] ?? '')),
                            'ocrCode' => trim((string) ($ac['ocrCode'] ?? '')),
                            'sumPaid' => $sum,
                        ];
                    }
                }
            }
            $accountsTotal = round($accountsTotal, 2);

            $totalPago = ($docType === 'rAccount') ? $accountsTotal : round($invoicesTotal + ($payOnAccount ? $onAccountSum : 0.0), 2);

            if ($totalPago <= 0) {
                throw new Exception('El importe total del pago debe ser mayor a cero (selecciona facturas, activa Pago a Cuenta o agrega cuentas).');
            }

            // Medios de pago
            $paymentMean = strtoupper(trim((string) ($this->request->getPost('paymentMean') ?? 'TRANSFER')));
            if (!in_array($paymentMean, ['TRANSFER', 'CASH', 'CHECK'], true)) {
                $paymentMean = 'TRANSFER';
            }

            $transferAccount = trim((string) ($this->request->getPost('transferAccount') ?? ''));
            $transferDate = substr((string) ($this->request->getPost('transferDate') ?: date('Y-m-d')), 0, 10);
            $transferReference = trim((string) ($this->request->getPost('transferReference') ?? ''));
            $cashAccount = trim((string) ($this->request->getPost('cashAccount') ?? ''));

            $checksRaw = (string) ($this->request->getPost('checksJson') ?? '[]');
            $checksArr = json_decode($checksRaw, true);
            $cleanChecks = [];
            $checkSum = 0.0;

            if ($paymentMean === 'CHECK' && is_array($checksArr)) {
                foreach ($checksArr as $ck) {
                    $amt = round((float) ($ck['checkSum'] ?? 0), 2);
                    if ($amt > 0) {
                        $checkSum += $amt;
                        $cleanChecks[] = [
                            'dueDate' => substr((string) ($ck['dueDate'] ?: date('Y-m-d')), 0, 10),
                            'checkNumber' => (int) ($ck['checkNumber'] ?? 0),
                            'bankCode' => trim((string) ($ck['bankCode'] ?? '')),
                            'countryCode' => trim((string) ($ck['countryCode'] ?: 'MX')),
                            'accountNum' => trim((string) ($ck['accountNum'] ?? '')),
                            'checkAccount' => trim((string) ($ck['checkAccount'] ?? '')),
                            'checkSum' => $amt,
                        ];
                    }
                }
            }
            $checkSum = round($checkSum, 2);

            $transferSum = 0.0;
            $cashSum = 0.0;
            if ($paymentMean === 'TRANSFER') {
                if ($transferAccount === '') {
                    throw new Exception('Selecciona la Cuenta de Mayor / Bancaria para la Transferencia.');
                }
                $transferSum = $totalPago;
            } elseif ($paymentMean === 'CASH') {
                if ($cashAccount === '') {
                    throw new Exception('Selecciona la Cuenta de Efectivo / Caja.');
                }
                $cashSum = $totalPago;
            } elseif ($paymentMean === 'CHECK') {
                if (empty($cleanChecks) || abs($checkSum - $totalPago) > 0.02) {
                    throw new Exception('La suma de cheques ($' . number_format($checkSum, 2) . ') debe coincidir con el total del pago ($' . number_format($totalPago, 2) . ').');
                }
            }

            $existing = null;
            if ($id > 0) {
                $existing = $this->paymentsModel->find($id);
                if (!$existing) {
                    throw new Exception('No se encontró el borrador del pago a actualizar.');
                }
                if ((int) ($existing['sapSynced'] ?? 0) === 1) {
                    throw new Exception('Este pago ya fue enviado a SAP y no puede modificarse.');
                }
            }

            $today = date('Y-m-d');
            $fecha = substr((string) ($this->request->getPost('fecha') ?: $today), 0, 10);
            $fechaVenc = substr((string) ($this->request->getPost('fechaVencimiento') ?: $fecha), 0, 10);
            $fechaDoc = substr((string) ($this->request->getPost('fechaDocumento') ?: $fecha), 0, 10);
            $fechaPago = substr((string) ($this->request->getPost('fechaPago') ?: $fecha), 0, 10);
            $horaPago = trim((string) ($this->request->getPost('horaPago') ?: date('H:i:s')));
            $userLabel = trim((string) ((user()->firstname ?? '') . ' ' . (user()->lastname ?? ''))) ?: (string) user()->username;

            $data = [
                'idEmpresa' => $idEmpresa,
                'idSucursal' => $idSucursal,
                'bplIdSAP' => $bplIdSAP,
                'docType' => $docType,
                'seriesSAP' => !empty($this->request->getPost('seriesSAP')) ? (int) $this->request->getPost('seriesSAP') : null,
                'seriesName' => trim((string) ($this->request->getPost('seriesName') ?? '')),
                'cardCode' => $docType === 'rAccount' ? null : $cardCode,
                'cardName' => trim((string) ($this->request->getPost('cardName') ?? '')),
                'rfc' => trim((string) ($this->request->getPost('rfc') ?? '')),
                'payToCode' => trim((string) ($this->request->getPost('payToCode') ?? '')),
                'address' => trim((string) ($this->request->getPost('address') ?? '')),
                'cntctCode' => !empty($this->request->getPost('cntctCode')) ? (int) $this->request->getPost('cntctCode') : null,
                'fecha' => $fecha,
                'fechaVencimiento' => $fechaVenc,
                'fechaDocumento' => $fechaDoc,
                'counterReference' => trim((string) ($this->request->getPost('counterReference') ?? '')),
                'docCurrency' => trim((string) ($this->request->getPost('docCurrency') ?: 'MXP')),
                'docRate' => (float) ($this->request->getPost('docRate') ?: 1),
                'payOnAccount' => $payOnAccount,
                'onAccountSum' => $payOnAccount ? $onAccountSum : 0.00,
                'controlAccount' => trim((string) ($this->request->getPost('controlAccount') ?? '')),
                'paymentMean' => $paymentMean,
                'transferAccount' => $transferAccount,
                'transferSum' => $transferSum,
                'transferDate' => $transferDate,
                'transferReference' => $transferReference,
                'cashAccount' => $cashAccount,
                'cashSum' => $cashSum,
                'checksJson' => json_encode($cleanChecks, JSON_UNESCAPED_UNICODE),
                'checkSum' => $checkSum,
                'invoicesTotal' => $invoicesTotal,
                'totalPago' => $totalPago,
                'invoicesJson' => json_encode($cleanInvoices, JSON_UNESCAPED_UNICODE),
                'accountsJson' => json_encode($cleanAccounts, JSON_UNESCAPED_UNICODE),
                'timbrar' => strtoupper(trim((string) ($this->request->getPost('timbrar') ?? 'N'))) === 'Y' ? 'Y' : 'N',
                'fechaPago' => $fechaPago,
                'horaPago' => $horaPago,
                'formaPagoSAT' => trim((string) ($this->request->getPost('formaPagoSAT') ?: '03')),
                'pagoPesos' => strtoupper(trim((string) ($this->request->getPost('pagoPesos') ?? 'N'))) === 'Y' ? 'Y' : 'N',
                'gloPaymentType' => trim((string) ($this->request->getPost('gloPaymentType') ?? '')),
                'gloCodeMov' => trim((string) ($this->request->getPost('gloCodeMov') ?? '')),
                'fzAuxiliar' => trim((string) ($this->request->getPost('fzAuxiliar') ?? '')),
                'rfcEmisorCtaOrd' => strtoupper(trim((string) ($this->request->getPost('rfcEmisorCtaOrd') ?? ''))),
                'ctaOrdenante' => trim((string) ($this->request->getPost('ctaOrdenante') ?? '')),
                'nomBancoOrdExt' => trim((string) ($this->request->getPost('nomBancoOrdExt') ?? '')),
                'tipoCadPago' => trim((string) ($this->request->getPost('tipoCadPago') ?? '')),
                'certPago' => trim((string) ($this->request->getPost('certPago') ?? '')),
                'cadPago' => trim((string) ($this->request->getPost('cadPago') ?? '')),
                'selloPago' => trim((string) ($this->request->getPost('selloPago') ?? '')),
                'tipoCanPago' => trim((string) ($this->request->getPost('tipoCanPago') ?? '')),
                'folioFiscalCan' => trim((string) ($this->request->getPost('folioFiscalCan') ?? '')),
                'comentarios' => mb_substr(trim((string) ($this->request->getPost('comentarios') ?? '')), 0, 254),
                'comentariosDiario' => mb_substr(trim((string) ($this->request->getPost('comentariosDiario') ?? '')), 0, 50),
                'updated_by' => (int) user()->id,
            ];

            if ($existing) {
                $diffs = $this->computePaymentDiff($existing, $data);
                $this->paymentsModel->update($id, $data);
                $savedId = $id;
                $savedUuid = (string) $existing['UUID'];
                $folioWeb = (int) $existing['codigo'];

                $this->paymentLogModel->record([
                    'idPayment' => $savedId,
                    'uuidPayment' => $savedUuid,
                    'action' => 'UPDATE',
                    'description' => "Borrador de Pago #{$folioWeb} actualizado (" . count($diffs) . ' cambio(s)).',
                    'changes' => $diffs,
                ]);
            } else {
                $folioWeb = $this->paymentsModel->getNextFolio($idEmpresa, $idSucursal);
                $savedUuid = $this->generateUuidV4();
                $data['codigo'] = $folioWeb;
                $data['UUID'] = $savedUuid;
                $data['status'] = 'BOR';
                $data['sapSynced'] = 0;
                $data['idUsuario'] = (int) user()->id;
                $data['nombreUsuario'] = $userLabel;
                $data['created_by'] = (int) user()->id;

                $savedId = (int) $this->paymentsModel->insert($data, true);

                $this->paymentLogModel->record([
                    'idPayment' => $savedId,
                    'uuidPayment' => $savedUuid,
                    'action' => 'CREATE',
                    'description' => "Borrador de Pago Recibido #{$folioWeb} creado ({$docType}, Total: \${$totalPago}).",
                ]);
            }

            return $this->response->setJSON([
                        'error' => false,
                        'message' => "Borrador de Pago Recibido #{$folioWeb} guardado correctamente.",
                        'id' => $savedId,
                        'UUID' => $savedUuid,
                        'codigo' => $folioWeb,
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

    public function showPaymentDetails() {
        try {
            $idPayment = (int) ($this->request->getPost('idPayment') ?? 0);
            $payment = $this->paymentsModel->find($idPayment);

            if (!$payment) {
                throw new Exception('Pago recibido no encontrado.');
            }

            return $this->response->setJSON([
                        'error' => false,
                        'payment' => $payment,
                        'invoices' => json_decode((string) ($payment['invoicesJson'] ?? '[]'), true) ?: [],
                        'accounts' => json_decode((string) ($payment['accountsJson'] ?? '[]'), true) ?: [],
                        'checks' => json_decode((string) ($payment['checksJson'] ?? '[]'), true) ?: [],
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

    public function delete(int $id) {
        try {
            $authEmpIds = array_map('intval', array_column($this->getAuthorizedEmpresas((int) user()->id), 'id'));
            $payment = $this->paymentsModel
                    ->whereIn('idEmpresa', count($authEmpIds) === 0 ? [0] : $authEmpIds)
                    ->where('id', $id)
                    ->first();

            if (!$payment) {
                throw new Exception('Pago recibido no encontrado o sin acceso.');
            }
            if ((int) ($payment['sapSynced'] ?? 0) === 1) {
                throw new Exception('No puedes eliminar un pago ya enviado a SAP.');
            }
            if (!$this->canDeleteDraft((string) ($payment['docType'] ?? 'rCustomer'))) {
                throw new Exception('No tienes permiso para eliminar borradores de Pagos Recibidos (incomingPaymentsSAP-delete).');
            }

            $this->paymentsModel->delete($id);

            $this->paymentLogModel->record([
                'idPayment' => $id,
                'uuidPayment' => $payment['UUID'] ?? null,
                'action' => 'DELETE',
                'description' => "Borrador de Pago #{$payment['codigo']} eliminado por " . user()->username,
            ]);

            return $this->response->setJSON([
                        'error' => false,
                        'message' => 'Borrador eliminado correctamente.',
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
    // 9. ENVÍO A SAP SERVICE LAYER (IncomingPayments / ORCT)
    // =========================================================================

    public function sendToSAP() {
        try {
            $idPayment = (int) ($this->request->getPost('idPayment') ?? 0);
            $payment = $this->paymentsModel->find($idPayment);

            if (!$payment) {
                throw new Exception('No se encontró el Pago Recibido.');
            }
            if ((int) ($payment['sapSynced'] ?? 0) === 1) {
                throw new Exception("Este pago ya fue enviado a SAP (DocNum: {$payment['sapDocNum']}).");
            }

            $docType = (string) ($payment['docType'] ?? 'rCustomer');
            if (!$this->canSendToSap($docType)) {
                throw new Exception('No tienes permiso para enviar Pagos Recibidos a SAP (incomingPaymentsSAP-send-sap).');
            }

            $idEmpresa = (int) ($payment['idEmpresa'] ?? 0);
            $idSucursal = (int) ($payment['idSucursal'] ?? 0);
            $bplIdSAP = (int) ($payment['bplIdSAP'] ?? 0);

            if ($bplIdSAP <= 0) {
                $bplIdSAP = $this->resolveBplIdSAP($idEmpresa, $idSucursal);
            }
            if ($bplIdSAP <= 0) {
                throw new Exception('La sucursal seleccionada no está vinculada con SAP (BPLId). Configúrela en Enlace de Sucursales SAP.');
            }

            $invoices = json_decode((string) ($payment['invoicesJson'] ?? '[]'), true) ?: [];
            $accounts = json_decode((string) ($payment['accountsJson'] ?? '[]'), true) ?: [];
            $checks = json_decode((string) ($payment['checksJson'] ?? '[]'), true) ?: [];
            $seriesSAP = (int) ($payment['seriesSAP'] ?? 0);
            $totalPago = round((float) ($payment['totalPago'] ?? 0), 2);

            if ($totalPago <= 0) {
                throw new Exception('El importe total del pago debe ser mayor a cero.');
            }

            // Validaciones previas en SAP vía ODBC (solo lectura)
            $conn = $this->connectODBC($idEmpresa);
            try {
                // 1) Validar socio asignado a sucursal (CRD8) si no es pago a cuenta contable
                if ($docType !== 'rAccount') {
                    $cardEsc = str_replace("'", "''", (string) ($payment['cardCode'] ?? ''));
                    if ($cardEsc === '') {
                        throw new Exception('El pago no tiene un Socio de Negocios (CardCode) seleccionado.');
                    }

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
                        throw new Exception("El socio {$payment['cardCode']} no está asignado en SAP a la sucursal seleccionada (BPLId: {$bplIdSAP}).");
                    }
                }

                // 2) Serie por defecto (NNM1 ObjectCode = 24)
                if ($seriesSAP <= 0) {
                    $rsSer = @odbc_exec($conn, "SELECT \"Series\" FROM \"NNM1\" WHERE \"ObjectCode\" = '24' AND \"BPLId\" = {$bplIdSAP} AND \"Locked\" = 'N' ORDER BY \"Series\" ASC LIMIT 1");
                    if ($rsSer && ($rSer = odbc_fetch_array($rsSer))) {
                        $seriesSAP = (int) $rSer['Series'];
                        odbc_free_result($rsSer);
                    }
                }

                // 3) Validar saldo abierto vigente de cada documento en PaymentInvoices
                if ($docType !== 'rAccount' && !empty($invoices)) {
                    $tblMap = [13 => 'OINV', 203 => 'ODPI', 18 => 'OPCH'];
                    foreach ($invoices as $inv) {
                        $obj = (int) ($inv['objType'] ?? 13);
                        $de = (int) ($inv['docEntry'] ?? 0);
                        $amt = round((float) ($inv['sumApplied'] ?? 0), 2);
                        $tbl = $tblMap[$obj] ?? 'OINV';

                        if ($de <= 0 || $amt <= 0) {
                            continue;
                        }

                        $rsDoc = @odbc_exec($conn, "
                            SELECT \"DocNum\", \"DocStatus\", IFNULL(\"CANCELED\", 'N') AS \"CANCELED\",
                                   IFNULL(\"DocCur\", 'MXP') AS \"DocCur\", IFNULL(\"CurSource\", 'L') AS \"CurSource\",
                                   IFNULL(\"DocTotal\", 0) AS \"DocTotal\", IFNULL(\"PaidToDate\", 0) AS \"PaidToDate\",
                                   IFNULL(\"DocTotalFC\", 0) AS \"DocTotalFC\", IFNULL(\"PaidFC\", 0) AS \"PaidFC\"
                            FROM \"{$tbl}\"
                            WHERE \"DocEntry\" = {$de}
                            LIMIT 1
                        ");
                        $rDoc = $rsDoc ? odbc_fetch_array($rsDoc) : null;
                        if ($rsDoc) {
                            odbc_free_result($rsDoc);
                        }

                        if (!$rDoc) {
                            throw new Exception("El documento {$tbl} (DocEntry {$de}) ya no existe en SAP.");
                        }
                        if (strtoupper(trim((string) $rDoc['CANCELED'])) === 'Y') {
                            throw new Exception("El documento #{$rDoc['DocNum']} está CANCELADO en SAP.");
                        }
                        if (trim((string) $rDoc['DocStatus']) !== 'O') {
                            throw new Exception("El documento #{$rDoc['DocNum']} ya está CERRADO/PAGADO en SAP.");
                        }

                        $isFc = (trim((string) $rDoc['CurSource']) === 'C' && !in_array(strtoupper(trim((string) $rDoc['DocCur'])), ['MXP', 'MXN'], true));
                        $saldo = $isFc ? round((float) $rDoc['DocTotalFC'] - (float) $rDoc['PaidFC'], 2) : round((float) $rDoc['DocTotal'] - (float) $rDoc['PaidToDate'], 2);

                        if ($amt > ($saldo + 0.02)) {
                            throw new Exception("El monto a aplicar (\${$amt}) excede el saldo pendiente (\${$saldo}) del documento #{$rDoc['DocNum']}.");
                        }
                    }
                }
            } finally {
                odbc_close($conn);
            }

            // 4) Construir payload de IncomingPayments (ORCT)
            $payload = [
                'DocType' => $docType,
                'DocDate' => substr((string) $payment['fecha'], 0, 10),
                'DueDate' => substr((string) ($payment['fechaVencimiento'] ?: $payment['fecha']), 0, 10),
                'TaxDate' => substr((string) ($payment['fechaDocumento'] ?: $payment['fecha']), 0, 10),
                'BPLID' => $bplIdSAP,
                'DocCurrency' => (string) ($payment['docCurrency'] ?: 'MXP'),
                'Remarks' => mb_substr((string) ($payment['comentarios'] ?: "Pago Recibido Web #{$payment['codigo']}"), 0, 254),
                'U_Timbrar' => (($payment['timbrar'] ?? 'N') === 'Y') ? 'Y' : 'N',
            ];

            if ($seriesSAP > 0) {
                $payload['Series'] = $seriesSAP;
            }
            if (!empty($payment['counterReference'])) {
                $payload['CounterReference'] = mb_substr((string) $payment['counterReference'], 0, 8);
            }
            if (!empty($payment['comentariosDiario'])) {
                $payload['JournalRemarks'] = mb_substr((string) $payment['comentariosDiario'], 0, 50);
            }
            if (strtoupper((string) ($payment['docCurrency'] ?? 'MXP')) !== 'MXP' && (float) ($payment['docRate'] ?? 1) > 0) {
                $payload['DocRate'] = (float) $payment['docRate'];
            }

            if ($docType !== 'rAccount') {
                $payload['CardCode'] = (string) $payment['cardCode'];
                if (!empty($payment['cntctCode'])) {
                    $payload['ContactPersonCode'] = (int) $payment['cntctCode'];
                }
                if (!empty($payment['payToCode'])) {
                    $payload['PayToCode'] = (string) $payment['payToCode'];
                }
                if (!empty($payment['address'])) {
                    $payload['Address'] = (string) $payment['address'];
                }
                if (!empty($payment['controlAccount'])) {
                    $payload['ControlAccount'] = (string) $payment['controlAccount'];
                }
            }

            // UDFs de Timbrado REP y control interno
            if (!empty($payment['fechaPago'])) {
                $payload['U_FechaPago'] = substr((string) $payment['fechaPago'], 0, 10);
            }
            if (!empty($payment['horaPago'])) {
                $payload['U_HoraPago'] = (string) $payment['horaPago'];
            }
            if (!empty($payment['formaPagoSAT'])) {
                $payload['U_PeyMethod'] = (string) $payment['formaPagoSAT'];
            }
            if (($payment['pagoPesos'] ?? 'N') === 'Y') {
                $payload['U_PagoPesos'] = 'Y';
            }
            if (!empty($payment['gloPaymentType'])) {
                $payload['U_GLO_PaymentType'] = (string) $payment['gloPaymentType'];
            }
            if (!empty($payment['gloCodeMov'])) {
                $payload['U_GLO_CodeMov'] = (string) $payment['gloCodeMov'];
            }
            if (!empty($payment['fzAuxiliar'])) {
                $payload['U_FZ_Auxiliar'] = (string) $payment['fzAuxiliar'];
            }
            if (!empty($payment['rfcEmisorCtaOrd'])) {
                $payload['U_RfcEmisorCtaOrd'] = (string) $payment['rfcEmisorCtaOrd'];
            }
            if (!empty($payment['ctaOrdenante'])) {
                $payload['U_CtaOrdenante'] = (string) $payment['ctaOrdenante'];
            }
            if (!empty($payment['nomBancoOrdExt'])) {
                $payload['U_NomBancoOrdExt'] = (string) $payment['nomBancoOrdExt'];
            }
            if (!empty($payment['tipoCadPago'])) {
                $payload['U_TipoCadPago'] = (string) $payment['tipoCadPago'];
            }
            if (!empty($payment['certPago'])) {
                $payload['U_CertPago'] = (string) $payment['certPago'];
            }
            if (!empty($payment['cadPago'])) {
                $payload['U_CadPago'] = (string) $payment['cadPago'];
            }
            if (!empty($payment['selloPago'])) {
                $payload['U_SelloPago'] = (string) $payment['selloPago'];
            }
            if (!empty($payment['tipoCanPago'])) {
                $payload['U_TipoCanPago'] = (string) $payment['tipoCanPago'];
            }
            if (!empty($payment['folioFiscalCan'])) {
                $payload['U_FolioFiscalCan'] = (string) $payment['folioFiscalCan'];
            }

            // Medios de pago (Transferencia / Efectivo / Cheque)
            $paymentMean = strtoupper((string) ($payment['paymentMean'] ?? 'TRANSFER'));
            if ($paymentMean === 'TRANSFER') {
                $payload['TransferAccount'] = (string) $payment['transferAccount'];
                $payload['TransferSum'] = $totalPago;
                $payload['TransferDate'] = substr((string) ($payment['transferDate'] ?: $payment['fecha']), 0, 10);
                if (!empty($payment['transferReference'])) {
                    $payload['TransferReference'] = mb_substr((string) $payment['transferReference'], 0, 27);
                }
            } elseif ($paymentMean === 'CASH') {
                $payload['CashAccount'] = (string) $payment['cashAccount'];
                $payload['CashSum'] = $totalPago;
            } elseif ($paymentMean === 'CHECK') {
                $slChecks = [];
                foreach ($checks as $ck) {
                    $ckRow = [
                        'DueDate' => substr((string) ($ck['dueDate'] ?: $payment['fecha']), 0, 10),
                        'CheckNumber' => (int) ($ck['checkNumber'] ?? 0),
                        'BankCode' => (string) ($ck['bankCode'] ?? ''),
                        'CountryCode' => (string) ($ck['countryCode'] ?: 'MX'),
                        'CheckSum' => round((float) ($ck['checkSum'] ?? 0), 2),
                    ];
                    if (!empty($ck['accountNum'])) {
                        $ckRow['AccounttNum'] = (string) $ck['accountNum'];
                    }
                    if (!empty($ck['checkAccount'])) {
                        $ckRow['CheckAccount'] = (string) $ck['checkAccount'];
                    }
                    $slChecks[] = $ckRow;
                }
                $payload['PaymentChecks'] = $slChecks;
            }

            // Líneas de documentos o cuentas contables
            if ($docType === 'rAccount') {
                $slAccounts = [];
                foreach ($accounts as $ac) {
                    $rowAcc = [
                        'AccountCode' => (string) $ac['accountCode'],
                        'SumPaid' => round((float) $ac['sumPaid'], 2),
                        'Decription' => mb_substr((string) ($ac['description'] ?: ($ac['accountName'] ?? '')), 0, 50),
                    ];
                    if (!empty($ac['ocrCode'])) {
                        $rowAcc['ProfitCenter'] = (string) $ac['ocrCode'];
                    }
                    $slAccounts[] = $rowAcc;
                }
                $payload['PaymentAccounts'] = $slAccounts;
            } elseif (!empty($invoices)) {
                $slInvoices = [];
                $lineIdx = 0;
                foreach ($invoices as $inv) {
                    $rowInv = [
                        'LineNum' => $lineIdx++,
                        'DocEntry' => (int) $inv['docEntry'],
                        'InvoiceType' => (string) ($inv['invoiceType'] ?: 'it_Invoice'),
                    ];
                    if (!empty($inv['isForeign']) && strtoupper((string) ($payment['docCurrency'] ?? 'MXP')) !== 'MXP') {
                        $rowInv['AppliedFC'] = round((float) $inv['sumApplied'], 2);
                    } else {
                        $rowInv['SumApplied'] = round((float) $inv['sumApplied'], 2);
                    }
                    if (!empty($inv['ocrCode'])) {
                        $rowInv['DistributionRule'] = (string) $inv['ocrCode'];
                    }
                    $slInvoices[] = $rowInv;
                }
                $payload['PaymentInvoices'] = $slInvoices;
            }

            // 5) POST a SAP Service Layer -> IncomingPayments
            $sapRes = $this->requestServiceLayer($idEmpresa, 'POST', 'IncomingPayments', $payload);
            $docEntry = (int) ($sapRes['DocEntry'] ?? 0);
            $docNum = (int) ($sapRes['DocNum'] ?? $docEntry);

            $this->paymentsModel->update($idPayment, [
                'bplIdSAP' => $bplIdSAP,
                'seriesSAP' => $seriesSAP ?: ($payment['seriesSAP'] ?? null),
                'sapDocEntry' => $docEntry,
                'sapDocNum' => $docNum,
                'sapSynced' => 1,
                'status' => 'APL',
                'updated_by' => (int) user()->id,
            ]);

            $this->paymentLogModel->record([
                'idPayment' => $idPayment,
                'uuidPayment' => $payment['UUID'] ?? null,
                'sapDocEntry' => $docEntry,
                'sapDocNum' => $docNum,
                'action' => 'SEND_SAP',
                'description' => "Pago Recibido creado en SAP (IncomingPayments DocNum: {$docNum}, DocEntry: {$docEntry}, Total: \${$totalPago})",
                'payload' => $payload,
            ]);

            $this->registrarBitacora(
                    "Pago Recibido #{$payment['codigo']} enviado a SAP -> DocNum {$docNum}",
                    (string) user()->username,
                    'INCOMING_PAYMENTS_SAP',
                    $idPayment
            );

            return $this->response->setJSON([
                        'error' => false,
                        'message' => "Pago Recibido creado en SAP exitosamente (DocNum: {$docNum}).",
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
    // 10. REFRESCO DE TIMBRADO REP, LOG DE MODIFICACIONES Y MAPA DE RELACIONES
    // =========================================================================

    public function refreshTimbradoAjax() {
        try {
            $idPayment = (int) ($this->request->getPost('idPayment') ?? 0);
            $payment = $this->paymentsModel->find($idPayment);

            if (!$payment) {
                throw new Exception('Pago recibido no encontrado.');
            }
            if ((int) ($payment['sapSynced'] ?? 0) !== 1 || (int) ($payment['sapDocEntry'] ?? 0) <= 0) {
                throw new Exception('Este pago aún es borrador local y no ha sido enviado a SAP.');
            }

            $idEmpresa = (int) ($payment['idEmpresa'] ?? 1);
            $docEntry = (int) $payment['sapDocEntry'];
            $live = null;

            $conn = $this->connectODBC($idEmpresa);
            try {
                $sql = "
                    SELECT
                        \"DocEntry\", \"DocNum\",
                        IFNULL(\"Canceled\", 'N') AS \"Canceled\",
                        IFNULL(\"DocTotal\", 0) AS \"DocTotal\",
                        IFNULL(\"U_FolioFiscal\", '') AS \"U_FolioFiscal\",
                        IFNULL(\"U_ArchivoXML\", '') AS \"U_ArchivoXML\",
                        IFNULL(\"U_ArchivoPDF\", '') AS \"U_ArchivoPDF\",
                        IFNULL(\"U_Error\", '') AS \"U_Error\",
                        IFNULL(\"U_FechaTimbrado\", '') AS \"U_FechaTimbrado\"
                    FROM \"ORCT\"
                    WHERE \"DocEntry\" = {$docEntry}
                    LIMIT 1
                ";
                $rs = odbc_exec($conn, $sql);
                if ($rs && ($row = odbc_fetch_array($rs))) {
                    $live = [
                        'docNum' => (int) ($row['DocNum'] ?? $payment['sapDocNum']),
                        'canceled' => strtoupper(trim((string) ($row['Canceled'] ?? 'N'))),
                        'docTotal' => (float) ($row['DocTotal'] ?? 0),
                        'folioFiscal' => trim($this->toUtf8($row['U_FolioFiscal'] ?? '')),
                        'archivoXML' => trim($this->toUtf8($row['U_ArchivoXML'] ?? '')),
                        'archivoPDF' => trim($this->toUtf8($row['U_ArchivoPDF'] ?? '')),
                        'errorTimbrado' => trim($this->toUtf8($row['U_Error'] ?? '')),
                        'fechaTimbrado' => trim($this->toUtf8($row['U_FechaTimbrado'] ?? '')),
                    ];
                    odbc_free_result($rs);
                }
            } finally {
                odbc_close($conn);
            }

            if (!$live) {
                throw new Exception("No se encontró el pago DocEntry {$docEntry} en ORCT de SAP.");
            }

            $newStatus = 'APL';
            if ($live['canceled'] === 'Y') {
                $newStatus = 'CAN';
            } elseif ($live['errorTimbrado'] !== '' && $live['folioFiscal'] === '') {
                $newStatus = 'ERR';
            } elseif ($live['folioFiscal'] !== '') {
                $newStatus = 'TIM';
            }

            $prevFolio = trim((string) ($payment['folioFiscal'] ?? ''));
            $prevError = trim((string) ($payment['errorTimbrado'] ?? ''));

            $this->paymentsModel->update($idPayment, [
                'status' => $newStatus,
                'folioFiscal' => $live['folioFiscal'] !== '' ? $live['folioFiscal'] : null,
                'archivoXML' => $live['archivoXML'] !== '' ? $live['archivoXML'] : null,
                'archivoPDF' => $live['archivoPDF'] !== '' ? $live['archivoPDF'] : null,
                'errorTimbrado' => $live['errorTimbrado'] !== '' ? $live['errorTimbrado'] : null,
            ]);

            if ($live['folioFiscal'] !== '' && $live['folioFiscal'] !== $prevFolio) {
                $this->paymentLogModel->record([
                    'idPayment' => $idPayment,
                    'uuidPayment' => $payment['UUID'] ?? null,
                    'sapDocEntry' => $docEntry,
                    'sapDocNum' => $live['docNum'],
                    'action' => 'TIMBRADO_OK',
                    'description' => "Complemento de Pago (REP) timbrado en SAP. UUID: {$live['folioFiscal']}",
                ]);
            } elseif ($live['errorTimbrado'] !== '' && $live['errorTimbrado'] !== $prevError) {
                $this->paymentLogModel->record([
                    'idPayment' => $idPayment,
                    'uuidPayment' => $payment['UUID'] ?? null,
                    'sapDocEntry' => $docEntry,
                    'sapDocNum' => $live['docNum'],
                    'action' => 'TIMBRADO_ERR',
                    'description' => "Error de timbrado REP reportado por SAP/PAC: {$live['errorTimbrado']}",
                ]);
            }

            return $this->response->setJSON([
                        'error' => false,
                        'status' => $newStatus,
                        'live' => $live,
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

    public function getPaymentLogsAjax() {
        try {
            $idPayment = (int) ($this->request->getPost('idPayment') ?? 0);
            if ($idPayment <= 0) {
                throw new Exception('ID de pago requerido.');
            }

            $rows = $this->paymentLogModel
                    ->where('idPayment', $idPayment)
                    ->orderBy('id', 'DESC')
                    ->findAll(100);

            $logs = [];
            foreach ($rows as $r) {
                $logs[] = [
                    'id' => (int) $r['id'],
                    'action' => (string) ($r['action'] ?? ''),
                    'description' => (string) ($r['description'] ?? ''),
                    'changes' => !empty($r['changes_json']) ? (json_decode((string) $r['changes_json'], true) ?: []) : [],
                    'username' => (string) ($r['username'] ?? ''),
                    'ip_address' => (string) ($r['ip_address'] ?? ''),
                    'created_at' => (string) ($r['created_at'] ?? ''),
                ];
            }

            return $this->response->setJSON([
                        'error' => false,
                        'logs' => $logs,
                        'token' => csrf_hash(),
            ]);
        } catch (Throwable $e) {
            return $this->response->setJSON([
                        'error' => true,
                        'message' => $e->getMessage(),
                        'logs' => [],
                        'token' => csrf_hash(),
            ]);
        }
    }

    public function getRelationshipMapAjax() {
        try {
            $idPayment = (int) ($this->request->getPost('idPayment') ?? 0);
            $payment = $this->paymentsModel->find($idPayment);

            if (!$payment) {
                throw new Exception('Pago recibido no encontrado.');
            }

            $docEntry = (int) ($payment['sapDocEntry'] ?? 0);
            $map = [
                'current' => [
                    'docEntry' => $docEntry,
                    'docNum' => (int) ($payment['sapDocNum'] ?: $payment['codigo']),
                    'seriesName' => (string) ($payment['seriesName'] ?? ''),
                    'docDate' => substr((string) ($payment['fecha'] ?? ''), 0, 10),
                    'docTotal' => (float) ($payment['totalPago'] ?? 0),
                    'currency' => (string) ($payment['docCurrency'] ?? 'MXP'),
                    'status' => (string) ($payment['status'] ?? 'BOR'),
                    'folioFiscal' => (string) ($payment['folioFiscal'] ?? ''),
                    'sapSynced' => (int) ($payment['sapSynced'] ?? 0),
                ],
                'documents' => [],
            ];

            if ((int) ($payment['sapSynced'] ?? 0) !== 1 || $docEntry <= 0) {
                $localInv = json_decode((string) ($payment['invoicesJson'] ?? '[]'), true) ?: [];
                foreach ($localInv as $li) {
                    $map['documents'][] = [
                        'label' => ((int) ($li['objType'] ?? 13) === 203) ? 'Factura Anticipo' : 'Factura Deudores',
                        'docNum' => (string) ($li['docNum'] ?? ''),
                        'docDate' => (string) ($li['docDate'] ?? ''),
                        'currency' => (string) ($li['currency'] ?? 'MXP'),
                        'docTotal' => (float) ($li['docTotal'] ?? 0),
                        'sumApplied' => (float) ($li['sumApplied'] ?? 0),
                        'folioFiscal' => (string) ($li['folioFiscal'] ?? ''),
                    ];
                }
                return $this->response->setJSON(['error' => false, 'map' => $map, 'token' => csrf_hash()]);
            }

            $conn = $this->connectODBC((int) ($payment['idEmpresa'] ?? 1));
            try {
                $rs = @odbc_exec($conn, "
                    SELECT
                        R0.\"InvType\",
                        R0.\"DocEntry\",
                        CASE WHEN R0.\"AppliedFC\" > 0 THEN R0.\"AppliedFC\" ELSE R0.\"SumApplied\" END AS \"Pagado\",
                        COALESCE(R1.\"DocNum\", R2.\"DocNum\", 0) AS \"FolioDoc\",
                        COALESCE(TO_VARCHAR(R1.\"DocDate\", 'YYYY-MM-DD'), TO_VARCHAR(R2.\"DocDate\", 'YYYY-MM-DD'), '') AS \"DocDate\",
                        COALESCE(R1.\"DocCur\", R2.\"DocCur\", 'MXP') AS \"DocCur\",
                        COALESCE(R1.\"DocTotal\", R2.\"DocTotal\", 0) AS \"DocTotal\",
                        COALESCE(R1.\"U_FolioFiscal\", R2.\"U_FolioFiscal\", '') AS \"FolioFiscal\"
                    FROM \"RCT2\" R0
                    LEFT JOIN \"OINV\" R1 ON R0.\"DocEntry\" = R1.\"DocEntry\" AND R0.\"InvType\" = R1.\"ObjType\"
                    LEFT JOIN \"ODPI\" R2 ON R0.\"DocEntry\" = R2.\"DocEntry\" AND R0.\"InvType\" = R2.\"ObjType\"
                    WHERE R0.\"DocNum\" = {$docEntry}
                    ORDER BY R0.\"InvoiceId\" ASC
                ");
                if ($rs) {
                    while ($r = odbc_fetch_array($rs)) {
                        $invType = (int) ($r['InvType'] ?? 13);
                        $map['documents'][] = [
                            'label' => ($invType === 203) ? 'Factura Anticipo (ODPI)' : 'Factura Deudores (OINV)',
                            'docNum' => (string) ($r['FolioDoc'] ?? $r['DocEntry']),
                            'docDate' => trim((string) ($r['DocDate'] ?? '')),
                            'currency' => trim($this->toUtf8($r['DocCur'] ?? 'MXP')),
                            'docTotal' => round((float) ($r['DocTotal'] ?? 0), 2),
                            'sumApplied' => round((float) ($r['Pagado'] ?? 0), 2),
                            'folioFiscal' => trim($this->toUtf8($r['FolioFiscal'] ?? '')),
                        ];
                    }
                    odbc_free_result($rs);
                }
            } finally {
                odbc_close($conn);
            }

            return $this->response->setJSON([
                        'error' => false,
                        'map' => $map,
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
    // 11. IMPRESIÓN PDF DEL RECIBO / COMPLEMENTO DE PAGO (TCPDF + WRITABLE)
    // =========================================================================

    public function printPayment(int $idPayment) {
        $auth = service('authentication');
        if (!$auth->check()) {
            return redirect()->route('admin');
        }

        if (!$this->canPrintPayment()) {
            return $this->response->setStatusCode(403)->setBody('Sin permiso para imprimir Recibos de Pago.');
        }

        $uid = (int) user()->id;
        $empresas = $this->getAuthorizedEmpresas($uid);
        $empresasID = count($empresas) === 0 ? [0] : array_map('intval', array_column($empresas, 'id'));

        $payment = $this->paymentsModel
                ->whereIn('idEmpresa', $empresasID)
                ->where('id', $idPayment)
                ->first();

        if (!$payment || (int) ($payment['sapSynced'] ?? 0) !== 1 || (int) ($payment['sapDocEntry'] ?? 0) <= 0) {
            return $this->response
                            ->setStatusCode(404)
                            ->setHeader('Content-Type', 'text/plain; charset=UTF-8')
                            ->setBody('Pago Recibido no encontrado o aún no sincronizado en SAP.');
        }

        $templateHtml = $this->cargarPlantillaPago('complemento_pago.html');
        if ($templateHtml === '') {
            return $this->response
                            ->setStatusCode(500)
                            ->setHeader('Content-Type', 'text/plain; charset=UTF-8')
                            ->setBody('No se encontró writable/templates/incoming_payments_sap/complemento_pago.html.');
        }

        $idEmpresa = (int) ($payment['idEmpresa'] ?? 1);
        $docEntry = (int) $payment['sapDocEntry'];

        try {
            $printData = $this->fetchPaymentPrintData($idEmpresa, $docEntry);
        } catch (Throwable $e) {
            return $this->response
                            ->setStatusCode(500)
                            ->setHeader('Content-Type', 'text/plain; charset=UTF-8')
                            ->setBody('Error consultando datos del Complemento de Pago en SAP: ' . $e->getMessage());
        }

        $hdr = $printData['header'];
        $docs = $printData['docs'];
        $emisor = $printData['emisor'];

        // Logo corporativo compatible con TCPDF
        $datosEmpresa = $this->empresa->find($idEmpresa) ?: $this->empresa->first();
        $rutasLogo = [
            'writable/templates/incoming_payments_sap/logoReportes.png',
            'writable/templates/invoices_sap/logoReportes.png',
            'writable/templates/vales/logoReportes.png',
            'public/img/logoReportes.png',
            'public/images/logoReportes.png',
        ];
        if (!empty($datosEmpresa['logo'])) {
            array_unshift($rutasLogo, 'public/images/logo/' . $datosEmpresa['logo']);
        }
        $logoPath = $this->prepararImagenPagoTCPDF($rutasLogo, 'pdf_pay_logo_' . $idEmpresa);
        $logoHtml = $logoPath ? '<img src="' . $logoPath . '" style="width:120px;">' : '';

        // Moneda e importe del pago
        $isForeign = (strtoupper($hdr['docCurr']) !== strtoupper($emisor['mainCurrency']) && strtoupper($hdr['docCurr']) !== 'MXN' && $hdr['pagoPesos'] !== 'Y');
        $monedaPago = $isForeign ? strtoupper($hdr['docCurr']) : 'MXN';
        $importePago = ($isForeign && $hdr['docTotalFC'] > 0) ? $hdr['docTotalFC'] : $hdr['docTotal'];
        $tipoCambio = ($monedaPago === 'MXN') ? '1.0000' : number_format($hdr['docRate'] ?: 1, 4);

        // Tabla de CFDI Relacionados (RCT2 -> OINV / ODPI)
        $filasDocs = '';
        foreach ($docs as $d) {
            $filasDocs .= '<tr>'
                    . '<td style="font-family:courier; font-size:6.6pt;">' . esc($d['folioFiscal'] ?: '-') . '</td>'
                    . '<td style="text-align:center;">' . esc($d['folioDoc']) . '</td>'
                    . '<td style="text-align:center;">' . esc($d['moneda']) . '</td>'
                    . '<td style="text-align:right;">$' . number_format($d['importeCFDI'], 2) . '</td>'
                    . '<td style="text-align:right;">$' . number_format($d['importeAnterior'], 2) . '</td>'
                    . '<td style="text-align:right;">$' . number_format($d['importePendiente'], 2) . '</td>'
                    . '<td style="text-align:right; font-weight:bold;">$' . number_format($d['importePagado'], 2) . '</td>'
                    . '</tr>';
        }
        if ($filasDocs === '') {
            $filasDocs = '<tr><td colspan="7" style="text-align:center; color:#666666;">Pago a cuenta / Sin CFDI relacionados</td></tr>';
        }

        // Bloque opcional Banco Ordenante
        $bloqueBanco = '';
        if ($hdr['nomBancoOrdExt'] !== '' || $hdr['rfcEmisorCtaOrd'] !== '' || $hdr['ctaOrdenante'] !== '') {
            $bloqueBanco = '<table class="tbl-grid" style="margin-top:4px;">'
                    . '<tr>'
                    . '<td class="lbl" style="width:20%;">Nom. Banco Extr.</td><td style="width:30%;">' . esc($hdr['nomBancoOrdExt']) . '</td>'
                    . '<td class="lbl" style="width:20%;">RFC del Banco</td><td style="width:30%;">' . esc($hdr['rfcEmisorCtaOrd']) . '</td>'
                    . '</tr>'
                    . '<tr>'
                    . '<td class="lbl">Cuenta Ordenante</td><td colspan="3">' . esc($hdr['ctaOrdenante']) . '</td>'
                    . '</tr>'
                    . '</table>';
        }

        // Bloque opcional Cadena de Pago (SPEI)
        $bloqueCadPago = '';
        if ($hdr['tipoCadPago'] !== '' || $hdr['certPago'] !== '' || $hdr['cadPago'] !== '' || $hdr['selloPago'] !== '') {
            $bloqueCadPago = '<table class="tbl-grid" style="margin-top:4px;">'
                    . '<tr>'
                    . '<td class="lbl" style="width:20%;">Tipo Cadena Pago</td><td style="width:30%;">' . esc($hdr['tipoCadPago']) . '</td>'
                    . '<td class="lbl" style="width:20%;">Certificado Pago</td><td style="width:30%; word-break:break-all;">' . esc($hdr['certPago']) . '</td>'
                    . '</tr>'
                    . '<tr>'
                    . '<td class="lbl">Cadena Pago</td><td style="word-break:break-all;">' . esc($hdr['cadPago']) . '</td>'
                    . '<td class="lbl">Sello Pago</td><td style="word-break:break-all;">' . esc($hdr['selloPago']) . '</td>'
                    . '</tr>'
                    . '</table>';
        }

        // Bloque opcional Sustitución / Cancelación
        $bloqueRelCan = '';
        if ($hdr['tipoCanPago'] !== '' || $hdr['folioFiscalCan'] !== '') {
            $bloqueRelCan = '<div style="margin-bottom:3px;">'
                    . '<strong>Tipo de Relación:</strong> ' . esc($hdr['tipoCanPago']) . '<br>'
                    . '<strong>CFDI relacionados:</strong> ' . esc($hdr['folioFiscalCan'])
                    . '</div>';
        }

        // QR Oficial SAT (para REP tt siempre es 0.000000 en CFDI P)
        $qrHtml = '';
        if ($hdr['folioFiscal'] !== '') {
            $qrPath = $this->generarQrRepTemp(
                    $hdr['folioFiscal'],
                    $emisor['rfc'],
                    $hdr['rfcReceptor'],
                    $hdr['selloCFD'],
                    'qr_rep_' . $idEmpresa . '_' . $docEntry
            );
            if ($qrPath !== '') {
                $qrHtml = '<img src="' . $qrPath . '" style="width:95px; height:95px;">';
            }
        }

        $fechaHoraPago = trim($hdr['fechaPago'] . ' ' . $hdr['horaPago']);
        $formaPagoTxt = $this->describeFormaPagoSAT($hdr['peyMethod']);

        $reemplazos = [
            '{{LOGO_IMG}}' => $logoHtml,
            '{{EMISOR_NOMBRE}}' => esc($emisor['nombre']),
            '{{EMISOR_CALLE}}' => esc($emisor['street']),
            '{{EMISOR_COLONIA}}' => esc($emisor['block']),
            '{{EMISOR_CP}}' => esc($emisor['zipCode']),
            '{{EMISOR_CIUDAD}}' => esc($emisor['city']),
            '{{EMISOR_ESTADO}}' => esc($emisor['state']),
            '{{EMISOR_PAIS}}' => esc($emisor['country']),
            '{{EMISOR_RFC}}' => esc($emisor['rfc']),
            '{{LUGAR_EXPEDICION}}' => esc(trim($hdr['bplCity'] . ', ' . $hdr['bplZipCode'])),
            '{{SERIE}}' => esc($hdr['seriesName']),
            '{{FOLIO}}' => esc((string) $hdr['docNum']),
            '{{FECHA_PAGO}}' => esc($fechaHoraPago ?: substr((string) ($payment['fecha'] ?? ''), 0, 10)),
            '{{USO_CFDI}}' => 'CP01',
            '{{MONEDA}}' => esc($monedaPago),
            '{{RECEPTOR_NOMBRE}}' => esc($hdr['cardName']),
            '{{RECEPTOR_RFC}}' => esc($hdr['rfcReceptor']),
            '{{FILAS_DOCS_REL}}' => $filasDocs,
            '{{FECHA_TIMBRADO}}' => esc($hdr['fechaTimbrado']),
            '{{FORMA_PAGO}}' => esc($formaPagoTxt),
            '{{TOTAL_PAGO}}' => '$' . number_format($importePago, 2),
            '{{TIPO_CAMBIO}}' => esc($tipoCambio),
            '{{IMPORTE_LETRA}}' => esc($this->montoALetra($importePago, $monedaPago)),
            '{{BLOQUE_BANCO_ORD}}' => $bloqueBanco,
            '{{BLOQUE_CADENA_PAGO}}' => $bloqueCadPago,
            '{{BLOQUE_REL_CAN}}' => $bloqueRelCan,
            '{{QR_IMG}}' => $qrHtml,
            '{{FOLIO_FISCAL}}' => esc($hdr['folioFiscal'] ?: 'SIN TIMBRAR'),
            '{{CERT_SAT}}' => esc($hdr['certSAT']),
            '{{CADENA_ORIGINAL}}' => esc($hdr['cadenaOriginal']),
            '{{SELLO_CFD}}' => esc($hdr['selloCFD']),
            '{{SELLO_SAT}}' => esc($hdr['selloSAT']),
        ];

        $htmlFinal = strtr($templateHtml, $reemplazos);

        $pdf = new \TCPDF('P', 'mm', 'LETTER', true, 'UTF-8', false);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(9, 9, 9);
        $pdf->SetAutoPageBreak(true, 10);
        $pdf->SetFont('helvetica', '', 8);
        $pdf->AddPage();
        $pdf->writeHTML($htmlFinal, true, false, true, false, '');

        if (ob_get_length()) {
            ob_end_clean();
        }

        $serieFolio = ($hdr['seriesName'] !== '' ? ($hdr['seriesName'] . '_') : '') . $hdr['docNum'];
        $fileName = preg_replace('/[^A-Za-z0-9_\-]/', '_', 'REP_' . $serieFolio) . '.pdf';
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

    protected function fetchPaymentPrintData(int $idEmpresa, int $docEntry): array {
        $header = null;
        $docs = [];
        $emisor = [
            'nombre' => '',
            'rfc' => '',
            'mainCurrency' => 'MXP',
            'street' => '',
            'block' => '',
            'city' => '',
            'zipCode' => '',
            'state' => '',
            'country' => 'MX',
        ];

        $conn = $this->connectODBC($idEmpresa);
        try {
            // 1) Emisor (OADM + ADM1)
            $rsOadm = @odbc_exec($conn, 'SELECT "TaxIdNum", "MainCurncy", "CompnyName" FROM "OADM" LIMIT 1');
            if ($rsOadm && ($r = odbc_fetch_array($rsOadm))) {
                $emisor['rfc'] = trim($this->toUtf8($r['TaxIdNum'] ?? ''));
                $emisor['mainCurrency'] = trim($this->toUtf8($r['MainCurncy'] ?? 'MXP'));
                $emisor['nombre'] = trim($this->toUtf8($r['CompnyName'] ?? ''));
                odbc_free_result($rsOadm);
            }

            $rsAdm1 = @odbc_exec($conn, 'SELECT "Street", "Block", "City", "ZipCode", "State", "Country" FROM "ADM1" LIMIT 1');
            if ($rsAdm1 && ($r = odbc_fetch_array($rsAdm1))) {
                $emisor['street'] = trim($this->toUtf8($r['Street'] ?? ''));
                $emisor['block'] = trim($this->toUtf8($r['Block'] ?? ''));
                $emisor['city'] = trim($this->toUtf8($r['City'] ?? ''));
                $emisor['zipCode'] = trim($this->toUtf8($r['ZipCode'] ?? ''));
                $emisor['state'] = trim($this->toUtf8($r['State'] ?? ''));
                $emisor['country'] = trim($this->toUtf8($r['Country'] ?? 'MX'));
                odbc_free_result($rsAdm1);
            }

            // 2) Cabecera ORCT + NNM1 + OCRD + OBPL
            $sqlHdr = "
                SELECT
                    IFNULL(C.\"CardName\", IFNULL(P.\"CardName\", '')) AS \"CardName\",
                    IFNULL(C.\"LicTradNum\", '') AS \"LicTradNum\",
                    P.\"DocEntry\", P.\"DocNum\",
                    IFNULL(P.\"DocCurr\", 'MXP') AS \"DocCurr\",
                    IFNULL(P.\"DocTotal\", 0) AS \"DocTotal\",
                    IFNULL(P.\"DocTotalFC\", 0) AS \"DocTotalFC\",
                    IFNULL(P.\"DocRate\", 1) AS \"DocRate\",
                    IFNULL(P.\"U_FolioFiscal\", '') AS \"U_FolioFiscal\",
                    IFNULL(P.\"U_RfcEmisorCtaOrd\", '') AS \"U_RfcEmisorCtaOrd\",
                    IFNULL(P.\"U_CtaOrdenante\", '') AS \"U_CtaOrdenante\",
                    IFNULL(P.\"U_NomBancoOrdExt\", '') AS \"U_NomBancoOrdExt\",
                    IFNULL(P.\"U_TipoCadPago\", '') AS \"U_TipoCadPago\",
                    IFNULL(P.\"U_CertSAT\", '') AS \"U_CertSAT\",
                    IFNULL(P.\"U_TipoCanPago\", '') AS \"U_TipoCanPago\",
                    IFNULL(P.\"U_FolioFiscalCan\", '') AS \"U_FolioFiscalCan\",
                    IFNULL(P.\"U_FechaTimbrado\", '') AS \"U_FechaTimbrado\",
                    IFNULL(S.\"SeriesName\", '') AS \"SeriesName\",
                    IFNULL(P.\"U_HoraPago\", '') AS \"U_HoraPago\",
                    IFNULL(TO_VARCHAR(P.\"U_FechaPago\", 'YYYY-MM-DD'), TO_VARCHAR(P.\"DocDate\", 'YYYY-MM-DD')) AS \"U_FechaPago\",
                    IFNULL(P.\"U_PagoPesos\", 'N') AS \"U_PagoPesos\",
                    IFNULL(B.\"ZipCode\", '') AS \"BplZipCode\",
                    IFNULL(B.\"City\", '') AS \"BplCity\",
                    IFNULL(P.\"U_PeyMethod\", '') AS \"U_PeyMethod\",
                    IFNULL(P.\"U_CadPago\", '') AS \"U_CadPago\",
                    IFNULL(P.\"U_CertPago\", '') AS \"U_CertPago\",
                    IFNULL(P.\"U_SelloPago\", '') AS \"U_SelloPago\",
                    IFNULL(P.\"U_CadenaOriginal\", '') AS \"U_CadenaOriginal\",
                    IFNULL(P.\"U_SelloCFD\", '') AS \"U_SelloCFD\",
                    IFNULL(P.\"U_SelloSAT\", '') AS \"U_SelloSAT\"
                FROM \"ORCT\" P
                LEFT JOIN \"NNM1\" S ON P.\"Series\" = S.\"Series\"
                LEFT JOIN \"OCRD\" C ON P.\"CardCode\" = C.\"CardCode\"
                LEFT JOIN \"OBPL\" B ON P.\"BPLId\" = B.\"BPLId\"
                WHERE P.\"DocEntry\" = {$docEntry}
                LIMIT 1
            ";
            $rsH = odbc_exec($conn, $sqlHdr);
            if ($rsH && ($r = odbc_fetch_array($rsH))) {
                $header = [
                    'docEntry' => (int) $r['DocEntry'],
                    'docNum' => (int) $r['DocNum'],
                    'seriesName' => trim($this->toUtf8($r['SeriesName'] ?? '')),
                    'cardName' => trim($this->toUtf8($r['CardName'] ?? '')),
                    'rfcReceptor' => trim($this->toUtf8($r['LicTradNum'] ?? '')),
                    'docCurr' => trim($this->toUtf8($r['DocCurr'] ?? 'MXP')),
                    'docTotal' => (float) ($r['DocTotal'] ?? 0),
                    'docTotalFC' => (float) ($r['DocTotalFC'] ?? 0),
                    'docRate' => (float) ($r['DocRate'] ?? 1),
                    'folioFiscal' => trim($this->toUtf8($r['U_FolioFiscal'] ?? '')),
                    'rfcEmisorCtaOrd' => trim($this->toUtf8($r['U_RfcEmisorCtaOrd'] ?? '')),
                    'ctaOrdenante' => trim($this->toUtf8($r['U_CtaOrdenante'] ?? '')),
                    'nomBancoOrdExt' => trim($this->toUtf8($r['U_NomBancoOrdExt'] ?? '')),
                    'tipoCadPago' => trim($this->toUtf8($r['U_TipoCadPago'] ?? '')),
                    'certSAT' => trim($this->toUtf8($r['U_CertSAT'] ?? '')),
                    'tipoCanPago' => trim($this->toUtf8($r['U_TipoCanPago'] ?? '')),
                    'folioFiscalCan' => trim($this->toUtf8($r['U_FolioFiscalCan'] ?? '')),
                    'fechaTimbrado' => trim($this->toUtf8($r['U_FechaTimbrado'] ?? '')),
                    'horaPago' => trim($this->toUtf8($r['U_HoraPago'] ?? '')),
                    'fechaPago' => trim((string) ($r['U_FechaPago'] ?? '')),
                    'pagoPesos' => strtoupper(trim((string) ($r['U_PagoPesos'] ?? 'N'))),
                    'bplZipCode' => trim($this->toUtf8($r['BplZipCode'] ?? '')),
                    'bplCity' => trim($this->toUtf8($r['BplCity'] ?? '')),
                    'peyMethod' => trim($this->toUtf8($r['U_PeyMethod'] ?? '')),
                    'cadPago' => trim($this->toUtf8($r['U_CadPago'] ?? '')),
                    'certPago' => trim($this->toUtf8($r['U_CertPago'] ?? '')),
                    'selloPago' => trim($this->toUtf8($r['U_SelloPago'] ?? '')),
                    'cadenaOriginal' => trim($this->toUtf8($r['U_CadenaOriginal'] ?? '')),
                    'selloCFD' => trim($this->toUtf8($r['U_SelloCFD'] ?? '')),
                    'selloSAT' => trim($this->toUtf8($r['U_SelloSAT'] ?? '')),
                ];
                odbc_free_result($rsH);
            }

            if ($header === null) {
                throw new Exception("No se encontró el pago DocEntry {$docEntry} en ORCT.");
            }

            // 3) CFDI Relacionados (RCT2 -> OINV / ODPI con cálculo de saldos)
            $sqlDocs = "
                SELECT
                    CASE WHEN IFNULL(R1.\"DocEntry\", 0) <> 0 THEN IFNULL(R1.\"U_FolioFiscal\", '') ELSE IFNULL(R2.\"U_FolioFiscal\", '') END AS \"FolioFiscal\",
                    CASE WHEN IFNULL(R1.\"DocEntry\", 0) <> 0 THEN CAST(R1.\"DocNum\" AS NVARCHAR(20)) ELSE CAST(R2.\"DocNum\" AS NVARCHAR(20)) END AS \"FolioDoc\",
                    CASE
                        WHEN IFNULL(R1.\"DocEntry\", 0) <> 0 THEN
                            CASE WHEN IFNULL(R1.\"U_ImporteFactura\", 0) = 0
                                THEN CASE WHEN R1.\"CurSource\" = 'C' AND R1.\"DocCur\" = 'USD'
                                    THEN IFNULL(R1.\"DocTotalFC\", 0) - IFNULL(R1.\"WTSumFC\", 0)
                                    ELSE IFNULL(R1.\"DocTotal\", 0) - IFNULL(R1.\"WTSum\", 0)
                                END
                                ELSE IFNULL(R1.\"U_ImporteFactura\", 0)
                            END
                        ELSE
                            CASE WHEN IFNULL(R2.\"U_ImporteFactura\", 0) = 0
                                THEN CASE WHEN R2.\"CurSource\" = 'C' AND R2.\"DocCur\" = 'USD'
                                    THEN IFNULL(R2.\"DocTotalFC\", 0) - IFNULL(R2.\"WTSumFC\", 0)
                                    ELSE IFNULL(R2.\"DocTotal\", 0) - IFNULL(R2.\"WTSum\", 0)
                                END
                                ELSE IFNULL(R2.\"U_ImporteFactura\", 0)
                            END
                    END AS \"ImporteCFDI\",
                    CASE WHEN IFNULL(R1.\"DocEntry\", 0) <> 0
                        THEN CASE WHEN R1.\"CurSource\" = 'C' THEN R1.\"DocCur\" ELSE 'MXN' END
                        ELSE CASE WHEN R2.\"CurSource\" = 'C' THEN R2.\"DocCur\" ELSE 'MXN' END
                    END AS \"Moneda\",
                    (
                        CASE
                            WHEN IFNULL(R1.\"DocEntry\", 0) <> 0 THEN
                                CASE WHEN IFNULL(R1.\"U_ImporteFactura\", 0) = 0
                                    THEN CASE WHEN R1.\"CurSource\" = 'C' AND R1.\"DocCur\" = 'USD'
                                        THEN IFNULL(R1.\"DocTotalFC\", 0) - IFNULL(R1.\"WTSumFC\", 0)
                                        ELSE IFNULL(R1.\"DocTotal\", 0) - IFNULL(R1.\"WTSum\", 0)
                                    END
                                    ELSE CASE WHEN R1.\"CurSource\" = 'C' AND R1.\"DocCur\" = 'USD'
                                        THEN IFNULL(R1.\"U_ImporteFactura\", 0) - IFNULL(R1.\"DpmAmntFC\", 0) - IFNULL(R1.\"DpmVatFc\", 0)
                                        ELSE IFNULL(R1.\"U_ImporteFactura\", 0) - IFNULL(R1.\"DpmAmnt\", 0) - IFNULL(R1.\"DpmVat\", 0)
                                    END
                                END
                            ELSE
                                CASE WHEN IFNULL(R2.\"U_ImporteFactura\", 0) = 0
                                    THEN CASE WHEN R2.\"CurSource\" = 'C' AND R2.\"DocCur\" = 'USD'
                                        THEN IFNULL(R2.\"DocTotalFC\", 0) - IFNULL(R2.\"WTSumFC\", 0)
                                        ELSE IFNULL(R2.\"DocTotal\", 0) - IFNULL(R2.\"WTSum\", 0)
                                    END
                                    ELSE IFNULL(R2.\"U_ImporteFactura\", 0)
                                END
                        END
                        + CASE WHEN IFNULL(R0.\"AppliedFC\", 0) > 0 THEN R0.\"AppliedFC\" ELSE IFNULL(R0.\"SumApplied\", 0) END
                        - IFNULL(
                            CASE WHEN IFNULL(R1.\"DocEntry\", 0) <> 0
                                THEN CASE WHEN IFNULL(R1.\"PaidSumFc\", 0) > 0 THEN R1.\"PaidSumFc\" - IFNULL(R1.\"WTSumFC\", 0) ELSE IFNULL(R1.\"PaidSum\", 0) - IFNULL(R1.\"WTSum\", 0) END
                                ELSE CASE WHEN IFNULL(R2.\"PaidSumFc\", 0) > 0 THEN R2.\"PaidSumFc\" - IFNULL(R2.\"WTSumFC\", 0) ELSE IFNULL(R2.\"PaidSum\", 0) - IFNULL(R2.\"WTSum\", 0) END
                            END, 0)
                    ) AS \"ImporteAnterior\",
                    (
                        CASE
                            WHEN IFNULL(R1.\"DocEntry\", 0) <> 0 THEN
                                CASE WHEN IFNULL(R1.\"U_ImporteFactura\", 0) = 0
                                    THEN CASE WHEN R1.\"CurSource\" = 'C' AND R1.\"DocCur\" = 'USD'
                                        THEN IFNULL(R1.\"DocTotalFC\", 0) - IFNULL(R1.\"WTSumFC\", 0)
                                        ELSE IFNULL(R1.\"DocTotal\", 0) - IFNULL(R1.\"WTSum\", 0)
                                    END
                                    ELSE CASE WHEN R1.\"CurSource\" = 'C' AND R1.\"DocCur\" = 'USD'
                                        THEN IFNULL(R1.\"U_ImporteFactura\", 0) - IFNULL(R1.\"DpmAmntFC\", 0) - IFNULL(R1.\"DpmVatFc\", 0)
                                        ELSE IFNULL(R1.\"U_ImporteFactura\", 0) - IFNULL(R1.\"DpmAmnt\", 0) - IFNULL(R1.\"DpmVat\", 0)
                                    END
                                END
                            ELSE
                                CASE WHEN IFNULL(R2.\"U_ImporteFactura\", 0) = 0
                                    THEN CASE WHEN R2.\"CurSource\" = 'C' AND R2.\"DocCur\" = 'USD'
                                        THEN IFNULL(R2.\"DocTotalFC\", 0) - IFNULL(R2.\"WTSumFC\", 0)
                                        ELSE IFNULL(R2.\"DocTotal\", 0) - IFNULL(R2.\"WTSum\", 0)
                                    END
                                    ELSE IFNULL(R2.\"U_ImporteFactura\", 0)
                                END
                        END
                        - IFNULL(
                            CASE WHEN IFNULL(R1.\"DocEntry\", 0) <> 0
                                THEN CASE WHEN IFNULL(R1.\"PaidSumFc\", 0) > 0 THEN R1.\"PaidSumFc\" - IFNULL(R1.\"WTSumFC\", 0) ELSE IFNULL(R1.\"PaidSum\", 0) - IFNULL(R1.\"WTSum\", 0) END
                                ELSE CASE WHEN IFNULL(R2.\"PaidSumFc\", 0) > 0 THEN R2.\"PaidSumFc\" - IFNULL(R2.\"WTSumFC\", 0) ELSE IFNULL(R2.\"PaidSum\", 0) - IFNULL(R2.\"WTSum\", 0) END
                            END, 0)
                    ) AS \"ImportePendiente\",
                    CASE WHEN IFNULL(R0.\"AppliedFC\", 0) > 0 THEN R0.\"AppliedFC\" ELSE IFNULL(R0.\"SumApplied\", 0) END AS \"ImportePagado\"
                FROM \"RCT2\" R0
                INNER JOIN \"ORCT\" R3 ON R0.\"DocNum\" = R3.\"DocEntry\"
                LEFT OUTER JOIN \"OINV\" R1 ON R0.\"DocEntry\" = R1.\"DocEntry\" AND R0.\"InvType\" = R1.\"ObjType\"
                LEFT OUTER JOIN \"ODPI\" R2 ON R0.\"DocEntry\" = R2.\"DocEntry\" AND R0.\"InvType\" = R2.\"ObjType\"
                WHERE R0.\"DocNum\" = {$docEntry}
                ORDER BY R0.\"InvoiceId\" ASC
            ";

            $rsD = @odbc_exec($conn, $sqlDocs);
            if ($rsD) {
                while ($rd = odbc_fetch_array($rsD)) {
                    $docs[] = [
                        'folioFiscal' => trim($this->toUtf8($rd['FolioFiscal'] ?? '')),
                        'folioDoc' => trim($this->toUtf8($rd['FolioDoc'] ?? '')),
                        'moneda' => trim($this->toUtf8($rd['Moneda'] ?? 'MXN')),
                        'importeCFDI' => round((float) ($rd['ImporteCFDI'] ?? 0), 2),
                        'importeAnterior' => round(max(0, (float) ($rd['ImporteAnterior'] ?? 0)), 2),
                        'importePendiente' => round(max(0, (float) ($rd['ImportePendiente'] ?? 0)), 2),
                        'importePagado' => round((float) ($rd['ImportePagado'] ?? 0), 2),
                    ];
                }
                odbc_free_result($rsD);
            }
        } finally {
            odbc_close($conn);
        }

        return [
            'emisor' => $emisor,
            'header' => $header,
            'docs' => $docs,
        ];
    }

    protected function describeFormaPagoSAT(string $code): string {
        $map = [
            '01' => '01 - Efectivo',
            '02' => '02 - Cheque nominativo',
            '03' => '03 - Transferencia electrónica de fondos',
            '04' => '04 - Tarjeta de crédito',
            '05' => '05 - Monedero electrónico',
            '06' => '06 - Dinero electrónico',
            '12' => '12 - Dación en pago',
            '15' => '15 - Condonación',
            '17' => '17 - Compensación',
            '28' => '28 - Tarjeta de débito',
            '30' => '30 - Aplicación de anticipos',
            '31' => '31 - Intermediario pagos',
        ];
        $k = trim($code);
        return $map[$k] ?? ($k !== '' ? $k : '03 - Transferencia electrónica de fondos');
    }

    protected function cargarPlantillaPago(string $fileName): string {
        $safeName = basename($fileName);
        $fullPath = WRITEPATH . 'templates/incoming_payments_sap/' . $safeName;
        if (!is_file($fullPath)) {
            return '';
        }
        $content = (string) file_get_contents($fullPath);
        if (stripos($content, '<?php') !== false) {
            return '';
        }
        return $content;
    }

    protected function prepararImagenPagoTCPDF(array $rutasRelativas, string $cacheKey): string {
        $source = '';
        foreach ($rutasRelativas as $rel) {
            $candidate = ROOTPATH . ltrim($rel, '/');
            if (is_file($candidate)) {
                $source = $candidate;
                break;
            }
        }
        if ($source === '') {
            return '';
        }

        if (function_exists('imagecreatefrompng') && strtolower(pathinfo($source, PATHINFO_EXTENSION)) === 'png') {
            $cacheDir = WRITEPATH . 'cache/';
            if (!is_dir($cacheDir)) {
                @mkdir($cacheDir, 0775, true);
            }
            $outFile = $cacheDir . $cacheKey . '.jpg';
            $img = @imagecreatefrompng($source);
            if ($img) {
                $w = imagesx($img);
                $h = imagesy($img);
                $bg = imagecreatetruecolor($w, $h);
                imagefill($bg, 0, 0, imagecolorallocate($bg, 255, 255, 255));
                imagecopy($bg, $img, 0, 0, 0, 0, $w, $h);
                imagejpeg($bg, $outFile, 92);
                imagedestroy($img);
                imagedestroy($bg);
                return $outFile;
            }
        }

        return $source;
    }

    protected function generarQrRepTemp(
            string $uuid,
            string $rfcEmisor,
            string $rfcReceptor,
            string $selloCfd,
            string $cacheKey
    ): string {
        if ($uuid === '' || !class_exists('\TCPDF2DBarcode')) {
            return '';
        }

        $fe = substr(trim($selloCfd), -8);
        $qrUrl = 'https://verificacfdi.facturaelectronica.sat.gob.mx/default.aspx'
                . '?id=' . rawurlencode($uuid)
                . '&re=' . rawurlencode($rfcEmisor)
                . '&rr=' . rawurlencode($rfcReceptor)
                . '&tt=0.000000'
                . '&fe=' . rawurlencode($fe);

        try {
            $barcode = new \TCPDF2DBarcode($qrUrl, 'QRCODE,M');
            $pngData = $barcode->getBarcodePngData(4, 4, [0, 0, 0]);
            if (empty($pngData)) {
                return '';
            }
            $cacheDir = WRITEPATH . 'cache/';
            if (!is_dir($cacheDir)) {
                @mkdir($cacheDir, 0775, true);
            }
            $outFile = $cacheDir . $cacheKey . '.png';
            file_put_contents($outFile, $pngData);
            return $outFile;
        } catch (Throwable $ignore) {
            return '';
        }
    }

    protected function montoALetra(float $monto, string $monedaIso = 'MXN'): string {
        $entero = (int) floor($monto);
        $centavos = str_pad((string) round(($monto - $entero) * 100), 2, '0', STR_PAD_LEFT);
        $moneda = strtoupper(trim($monedaIso));
        $nombreMoneda = ($moneda === 'USD') ? 'DÓLARES' : 'PESOS';
        $sufijo = ($moneda === 'USD') ? 'USD' : 'M.N.';

        if (class_exists('\NumberFormatter')) {
            $fmt = new \NumberFormatter('es_MX', \NumberFormatter::SPELLOUT);
            $texto = mb_strtoupper((string) $fmt->format($entero), 'UTF-8');
            return "{$texto} {$nombreMoneda} {$centavos}/100 {$sufijo}";
        }

        return number_format($monto, 2) . " {$nombreMoneda} {$sufijo}";
    }
    
    public function getBranchesAjax()
    {
        try {
            $idEmpresa  = (int) ($this->request->getPost('idEmpresa') ?? 0);
            $searchTerm = trim((string) ($this->request->getPost('searchTerm') ?? ''));
            $allowAll   = ((int) ($this->request->getPost('allowAll') ?? 0)) === 1;

            $uid        = (int) user()->id;
            $authEmps   = $this->getAuthorizedEmpresas($uid);
            $authEmpIds = array_map('intval', array_column($authEmps, 'id'));

            if (empty($authEmpIds)) {
                return $this->response->setJSON([
                    'results' => [],
                    'data'    => [],
                    'token'   => csrf_hash(),
                ]);
            }

            // En formularios de alta/edición (allowAll = 0), exigir empresa seleccionada
            if ($idEmpresa <= 0 && !$allowAll) {
                return $this->response->setJSON([
                    'results' => [],
                    'data'    => [],
                    'token'   => csrf_hash(),
                ]);
            }

            if ($idEmpresa > 0 && !in_array($idEmpresa, $authEmpIds, true)) {
                return $this->response->setJSON([
                    'results' => [],
                    'data'    => [],
                    'token'   => csrf_hash(),
                ]);
            }

            $table   = $this->sucursales->table;
            $fields  = $this->sucursales->db->getFieldNames($table);
            $compCol = null;

            foreach (['compania', 'idEmpresa', 'id_empresa', 'empresa_id'] as $candidate) {
                if (in_array($candidate, $fields, true)) {
                    $compCol = $candidate;
                    break;
                }
            }

            $builder = $this->sucursales->builder();
            if (in_array('deleted_at', $fields, true)) {
                $builder->where('deleted_at IS NULL', null, false);
            }

            if ($compCol !== null) {
                if ($idEmpresa > 0) {
                    $builder->where($compCol, $idEmpresa);
                } else {
                    $builder->whereIn($compCol, $authEmpIds);
                }
            }

            if ($searchTerm !== '') {
                $builder->groupStart()
                    ->like('name', $searchTerm);
                if (in_array('key', $fields, true)) {
                    $builder->orLike('key', $searchTerm);
                }
                $builder->groupEnd();
            }

            $rows = $builder
                ->orderBy('name', 'ASC')
                ->limit(100)
                ->get()
                ->getResultArray();

            // Mapa de BPLId enlazados en SAP para la empresa seleccionada
            $bplMap    = [];
            $linkQuery = $this->linkSapBranchOffice->where('deleted_at', null);
            if ($idEmpresa > 0) {
                $linkQuery->where('idEmpresa', $idEmpresa);
            } else {
                $linkQuery->whereIn('idEmpresa', $authEmpIds);
            }
            foreach ($linkQuery->findAll() as $lk) {
                $bplMap[(int) $lk['idBranchOffice']] = (int) $lk['idBranchOfficeSAP'];
            }

            $results = [];
            foreach ($rows as $r) {
                $bid   = (int) $r['id'];
                $label = trim((string) (($r['key'] ?? '') . ' ' . ($r['name'] ?? '')));
                if ($label === '') {
                    $label = 'Sucursal #' . $bid;
                }
                if (isset($bplMap[$bid]) && $bplMap[$bid] > 0) {
                    $label .= ' [BPL ' . $bplMap[$bid] . ']';
                }
                $results[] = [
                    'id'       => (string) $bid,
                    'text'     => $label,
                    'bplIdSAP' => $bplMap[$bid] ?? 0,
                ];
            }

            return $this->response->setJSON([
                'results' => $results,
                'data'    => $results,
                'token'   => csrf_hash(),
            ]);
        } catch (Throwable $e) {
            return $this->response->setJSON([
                'results' => [],
                'data'    => [],
                'error'   => $e->getMessage(),
                'token'   => csrf_hash(),
            ]);
        }
    }
}
