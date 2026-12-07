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
use julio101290\boilerplateservicelayer\Models\InvoicesSAPModel;
use julio101290\boilerplateservicelayer\Models\InvoicesSAPLogModel;

class InvoicesSAPController extends BaseController {

    use ResponseTrait;

    protected InvoicesSAPModel $invoicesModel;
    protected InvoicesSAPLogModel $invoiceLogModel;
    protected EmpresasModel $empresa;
    protected BranchofficesModel $sucursales;
    protected UserModel $users;
    protected LogModel $log;
    protected SapservicelayerModel $serviceLayerModel;
    protected Link_sap_branchofficeModel $linkSapBranchOffice;
    protected $db;

    public function __construct() {
        helper(['menu', 'utilerias', 'auth']);

        $this->invoicesModel = new InvoicesSAPModel();
        $this->invoiceLogModel = new InvoicesSAPLogModel();
        $this->empresa = new EmpresasModel();
        $this->sucursales = new BranchofficesModel();
        $this->users = new UserModel();
        $this->log = new LogModel();
        $this->serviceLayerModel = new SapservicelayerModel();
        $this->linkSapBranchOffice = new Link_sap_branchofficeModel();
        $this->db = \Config\Database::connect();
    }

    // =========================================================================
    // 1. MAPEO DE TIPOS DE DOCUMENTO Y EMPRESAS AUTORIZADAS
    // =========================================================================

    protected function normalizeDocCategory(?string $cat): array {
        $key = strtoupper(trim((string) $cat));

        $map = [
            'INV' => [
                'docCategory' => 'INV',
                'sapObjType' => 13,
                'isReserve' => 0,
                'sapTable' => 'OINV',
                'slEndpoint' => 'Invoices',
                'label' => 'Factura de Deudores',
                'shortLabel' => 'Factura',
                'badgeClass' => 'badge-primary',
            ],
            'RES' => [
                'docCategory' => 'RES',
                'sapObjType' => 13,
                'isReserve' => 1,
                'sapTable' => 'OINV',
                'slEndpoint' => 'Invoices',
                'label' => 'Factura de Reserva',
                'shortLabel' => 'Reserva',
                'badgeClass' => 'badge-purple',
            ],
            'DPM' => [
                'docCategory' => 'DPM',
                'sapObjType' => 203,
                'isReserve' => 0,
                'sapTable' => 'ODPI',
                'slEndpoint' => 'DownPayments',
                'label' => 'Factura de Anticipo',
                'shortLabel' => 'Anticipo',
                'badgeClass' => 'badge-info',
            ],
            'CN' => [
                'docCategory' => 'CN',
                'sapObjType' => 14,
                'isReserve' => 0,
                'sapTable' => 'ORIN',
                'slEndpoint' => 'CreditNotes',
                'label' => 'Nota de Crédito',
                'shortLabel' => 'Nota Crédito',
                'badgeClass' => 'badge-warning',
            ],
        ];

        return $map[$key] ?? $map['INV'];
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

    protected function registrarBitacora(string $description, string $userName, string $module = 'INVOICES_SAP', int $idMovModule = 0): void {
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
            log_message('error', 'InvoicesSAPController::registrarBitacora -> ' . $ignore->getMessage());
        }
    }

    // =========================================================================
    // 2. LISTADO PRINCIPAL + DATATABLES AJAX CON ESTATUS DE TIMBRADO EN VIVO
    // =========================================================================

    public function index() {
        $auth = service('authentication');
        if (!$auth->check()) {
            return redirect()->route('admin');
        }

        if ($this->request->isAJAX()) {
            return $this->getInvoicesDatatableAjax();
        }

        $uid = (int) user()->id;
        $empresas = $this->getAuthorizedEmpresas($uid);

        return view('julio101290\boilerplateservicelayer\Views\invoicesSAP', [
            'title' => 'Facturación Clientes SAP',
            'subtitle' => 'Facturas de Deudores, Reserva, Anticipos y Notas de Crédito',
            'empresas' => $empresas,
            'canViewAll' => has_permission('invoicesSAP-view-all') || in_groups('super-admin'),
        ]);
    }

    protected function getInvoicesDatatableAjax() {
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
            $fCategory = strtoupper(trim((string) ($this->request->getGet('docCategory') ?? '')));
            $fStatus = strtoupper(trim((string) ($this->request->getGet('status') ?? '')));
            $fDesde = trim((string) ($this->request->getGet('fechaDesde') ?? ''));
            $fHasta = trim((string) ($this->request->getGet('fechaHasta') ?? ''));

            $canViewAll = has_permission('invoicesSAP-view-all') || in_groups('super-admin');
            $currentUid = (int) user()->id;
            $authEmpresas = $this->getAuthorizedEmpresas($currentUid);
            $authEmpIds = count($authEmpresas) === 0 ? [0] : array_map('intval', array_column($authEmpresas, 'id'));

            $baseBuilder = $this->invoicesModel->builder();
            $baseBuilder->where('deleted_at IS NULL', null, false);
            $baseBuilder->whereIn('idEmpresa', $authEmpIds);

            if (!$canViewAll) {
                $baseBuilder->groupStart()
                        ->where('idVendedor', $currentUid)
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
            if (in_array($fCategory, ['INV', 'RES', 'DPM', 'CN'], true)) {
                $baseBuilder->where('docCategory', $fCategory);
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
                        ->orLike('baseDocNum', $searchValue)
                        ->orLike('nombreVendedor', $searchValue)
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

            $data = [];
            foreach ($rows as $row) {
                $meta = $this->normalizeDocCategory($row['docCategory'] ?? 'INV');
                $key = ((int) $row['idEmpresa']) . ':' . ((int) $row['sapObjType']) . ':' . ((int) ($row['sapDocEntry'] ?? 0));

                $folioFiscal = (string) ($row['folioFiscal'] ?? '');
                $archivoXML = (string) ($row['archivoXML'] ?? '');
                $archivoPDF = (string) ($row['archivoPDF'] ?? '');
                $errorTimbrado = (string) ($row['errorTimbrado'] ?? '');
                $statusLocal = (string) ($row['status'] ?? 'BOR');
                $sapDocStatus = '';
                $sapCanceled = 'N';
                $paidToDate = 0.0;
                $docTotalSAP = (float) ($row['total'] ?? 0);

                if ((int) ($row['sapSynced'] ?? 0) === 1 && isset($liveMap[$key])) {
                    $live = $liveMap[$key];
                    $folioFiscal = $live['folioFiscal'];
                    $archivoXML = $live['archivoXML'];
                    $archivoPDF = $live['archivoPDF'];
                    $errorTimbrado = $live['errorTimbrado'];
                    $sapDocStatus = $live['docStatus'];
                    $sapCanceled = $live['canceled'];
                    $paidToDate = $live['paidToDate'];
                    $docTotalSAP = $live['docTotal'];

                    $newStatus = 'ABI';
                    if ($sapCanceled === 'Y') {
                        $newStatus = 'CAN';
                    } elseif ($errorTimbrado !== '' && $folioFiscal === '') {
                        $newStatus = 'ERR';
                    } elseif ($sapDocStatus === 'C') {
                        $newStatus = ($paidToDate >= ($docTotalSAP - 0.01) && $docTotalSAP > 0) ? 'PAG' : 'CER';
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
                        $this->invoicesModel->update((int) $row['id'], [
                            'status' => $newStatus,
                            'folioFiscal' => $folioFiscal !== '' ? $folioFiscal : null,
                            'archivoXML' => $archivoXML !== '' ? $archivoXML : null,
                            'archivoPDF' => $archivoPDF !== '' ? $archivoPDF : null,
                            'errorTimbrado' => $errorTimbrado !== '' ? $errorTimbrado : null,
                        ]);
                    }
                }

                $data[] = [
                    'id' => (int) $row['id'],
                    'UUID' => (string) $row['UUID'],
                    'codigo' => (int) $row['codigo'],
                    'docCategory' => $meta['docCategory'],
                    'categoryLabel' => $meta['shortLabel'],
                    'sapObjType' => $meta['sapObjType'],
                    'isReserve' => (int) ($row['isReserve'] ?? 0),
                    'seriesName' => (string) ($row['seriesName'] ?? ''),
                    'sapDocEntry' => (int) ($row['sapDocEntry'] ?? 0),
                    'sapDocNum' => (int) ($row['sapDocNum'] ?? 0),
                    'sapSynced' => (int) ($row['sapSynced'] ?? 0),
                    'baseType' => (int) ($row['baseType'] ?? 0),
                    'baseDocNum' => (string) ($row['baseDocNum'] ?? ''),
                    'sucursal' => $branchNames[(int) $row['idSucursal']] ?? ('Suc #' . $row['idSucursal']),
                    'cardCode' => (string) $row['cardCode'],
                    'cardName' => (string) ($row['cardName'] ?? ''),
                    'rfc' => (string) ($row['rfc'] ?? ''),
                    'billZipCode' => (string) ($row['billZipCode'] ?? ''),
                    'fecha' => substr((string) ($row['fecha'] ?? ''), 0, 10),
                    'neto' => (float) ($row['neto'] ?? 0),
                    'impuesto' => (float) ($row['impuesto'] ?? 0),
                    'anticipoTotal' => (float) ($row['anticipoTotal'] ?? 0),
                    'total' => (float) ($row['total'] ?? 0),
                    'moneda' => (string) ($row['moneda'] ?? 'MXP'),
                    'paidToDate' => $paidToDate,
                    'timbrar' => (string) ($row['timbrar'] ?? 'Y'),
                    'folioFiscal' => $folioFiscal,
                    'archivoXML' => $archivoXML,
                    'archivoPDF' => $archivoPDF,
                    'errorTimbrado' => $errorTimbrado,
                    'sapDocStatus' => $sapDocStatus,
                    'sapCanceled' => $sapCanceled,
                    'status' => $statusLocal,
                    'nombreVendedor' => (string) ($row['nombreVendedor'] ?? ''),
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
            $obj = (int) ($r['sapObjType'] ?? 13);
            $grouped[$emp][$obj][] = (int) $r['sapDocEntry'];
        }

        $tableByObj = [
            13 => 'OINV',
            203 => 'ODPI',
            14 => 'ORIN',
        ];

        $result = [];
        foreach ($grouped as $idEmpresa => $byObj) {
            $conn = null;
            try {
                $conn = $this->connectODBC((int) $idEmpresa);
                foreach ($byObj as $objType => $entries) {
                    $tbl = $tableByObj[$objType] ?? null;
                    if (!$tbl || empty($entries)) {
                        continue;
                    }
                    $inList = implode(',', array_unique(array_map('intval', $entries)));
                    $sql = "
                        SELECT
                            \"DocEntry\",
                            \"DocStatus\",
                            IFNULL(\"CANCELED\", 'N') AS \"CANCELED\",
                            IFNULL(\"DocTotal\", 0) AS \"DocTotal\",
                            IFNULL(\"PaidToDate\", 0) AS \"PaidToDate\",
                            IFNULL(\"U_FolioFiscal\", '') AS \"U_FolioFiscal\",
                            IFNULL(\"U_ArchivoXML\", '') AS \"U_ArchivoXML\",
                            IFNULL(\"U_ArchivoPDF\", '') AS \"U_ArchivoPDF\",
                            IFNULL(\"U_Error\", '') AS \"U_Error\"
                        FROM \"{$tbl}\"
                        WHERE \"DocEntry\" IN ({$inList})
                    ";
                    $rs = @odbc_exec($conn, $sql);
                    if ($rs) {
                        while ($row = odbc_fetch_array($rs)) {
                            $de = (int) ($row['DocEntry'] ?? 0);
                            $key = "{$idEmpresa}:{$objType}:{$de}";
                            $result[$key] = [
                                'docStatus' => trim((string) ($row['DocStatus'] ?? 'O')),
                                'canceled' => strtoupper(trim((string) ($row['CANCELED'] ?? 'N'))),
                                'docTotal' => (float) ($row['DocTotal'] ?? 0),
                                'paidToDate' => (float) ($row['PaidToDate'] ?? 0),
                                'folioFiscal' => trim($this->toUtf8($row['U_FolioFiscal'] ?? '')),
                                'archivoXML' => trim($this->toUtf8($row['U_ArchivoXML'] ?? '')),
                                'archivoPDF' => trim($this->toUtf8($row['U_ArchivoPDF'] ?? '')),
                                'errorTimbrado' => trim($this->toUtf8($row['U_Error'] ?? '')),
                            ];
                        }
                        odbc_free_result($rs);
                    }
                }
            } catch (Throwable $ignore) {
                log_message('warning', 'InvoicesSAPController::fetchLiveSapStatuses -> ' . $ignore->getMessage());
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

    public function newInvoice(string $docCategory = 'INV') {
        $auth = service('authentication');
        if (!$auth->check()) {
            return redirect()->route('admin');
        }

        $uid = (int) user()->id;
        $meta = $this->normalizeDocCategory($docCategory);
        $empresas = $this->getAuthorizedEmpresas($uid);
        $defaultEmp = !empty($empresas[0]['id']) ? (int) $empresas[0]['id'] : 0;
        $today = date('Y-m-d');

        $invoice = [
            'id' => 0,
            'UUID' => '',
            'idEmpresa' => $defaultEmp,
            'idSucursal' => 0,
            'bplIdSAP' => 0,
            'docCategory' => $meta['docCategory'],
            'sapObjType' => $meta['sapObjType'],
            'isReserve' => $meta['isReserve'],
            'seriesSAP' => 0,
            'seriesName' => '',
            'codigo' => 0,
            'tipoVenta' => 'C',
            'whsCode' => '',
            'idPriceList' => 0,
            'namePriceList' => '',
            'idVendedor' => $uid,
            'nombreVendedor' => trim((string) ((user()->firstname ?? '') . ' ' . (user()->lastname ?? ''))) ?: (string) user()->username,
            'slpCodeSAP' => '',
            'ownerCodeSAP' => '',
            'cardCode' => '',
            'cardName' => '',
            'rfc' => '',
            'cntctCode' => '',
            'numAtCard' => '',
            'moneda' => 'MXP',
            'tipoCambio' => 1.000000,
            'fecha' => $today,
            'fechaVencimiento' => $today,
            'fechaDocumento' => $today,
            'groupNum' => '',
            'groupNumName' => '',
            'paymentMethod' => '',
            'proyecto' => '',
            'payToCode' => '',
            'shipToCode' => '',
            'billStreet' => '',
            'billStreetNo' => '',
            'billBlock' => '',
            'billCity' => '',
            'billZipCode' => '',
            'billCounty' => '',
            'billState' => '',
            'billCountry' => 'MX',
            'billBuilding' => '',
            'regimenFiscal' => '601',
            'timbrar' => 'Y',
            'usoCFDI' => $meta['docCategory'] === 'CN' ? 'G02' : 'G01',
            'metodoPago' => 'PUE',
            'cfdiVersion' => '4.0',
            'cfdiTipoRel' => '',
            'cfdiRelUUID' => '',
            'cfdiPeriod' => '',
            'cfdiMonths' => '',
            'cfdiYear' => date('Y'),
            'reembolso' => 'N',
            'dpmPrcnt' => 100.0000,
            'anticipoTotal' => 0.00,
            'downPaymentsJson' => '[]',
            'baseType' => '',
            'baseEntry' => '',
            'baseDocNum' => '',
            'porcIva' => 16.00,
            'descuentoPrcnt' => 0.0000,
            'descuentoSum' => 0.00,
            'neto' => 0.00,
            'impuesto' => 0.00,
            'total' => 0.00,
            'observaciones' => '',
            'productos' => '[]',
            'status' => 'BOR',
            'sapSynced' => 0,
            'sapDocEntry' => 0,
            'sapDocNum' => 0,
            'folioFiscal' => '',
            'archivoXML' => '',
            'archivoPDF' => '',
            'errorTimbrado' => '',
        ];

        return view('julio101290\boilerplateservicelayer\Views\newInvoiceSAP', [
            'title' => 'Nueva ' . $meta['label'],
            'docMeta' => $meta,
            'invoice' => $invoice,
            'empresas' => $empresas,
            'nombreSucursal' => '',
            'isReadOnly' => false,
        ]);
    }

    public function editInvoice(string $uuid) {
        $auth = service('authentication');
        if (!$auth->check()) {
            return redirect()->route('admin');
        }

        $uid = (int) user()->id;
        $empresas = $this->getAuthorizedEmpresas($uid);
        $empresasID = count($empresas) === 0 ? [0] : array_map('intval', array_column($empresas, 'id'));

        $invoice = $this->invoicesModel
                ->whereIn('idEmpresa', $empresasID)
                ->where('UUID', $uuid)
                ->first();

        if (!$invoice) {
            return redirect()->to(base_url('admin/invoicesSAP'))->with('error', 'Documento de facturación no encontrado o sin acceso.');
        }

        $canViewAll = has_permission('invoicesSAP-view-all') || in_groups('super-admin');
        if (
                !$canViewAll &&
                (int) $invoice['idVendedor'] !== $uid &&
                (int) ($invoice['created_by'] ?? 0) !== $uid
        ) {
            return redirect()->to(base_url('admin/invoicesSAP'))->with('error', 'No tienes permiso para ver este documento.');
        }

        $meta = $this->normalizeDocCategory($invoice['docCategory'] ?? 'INV');
        $sucursal = !empty($invoice['idSucursal']) ? $this->sucursales->find((int) $invoice['idSucursal']) : null;
        $nombreSucursal = $sucursal ? trim((string) (($sucursal['key'] ?? '') . ' ' . ($sucursal['name'] ?? ''))) : '';

        return view('julio101290\boilerplateservicelayer\Views\newInvoiceSAP', [
            'title' => $meta['label'] . ' #' . ($invoice['sapDocNum'] ?: $invoice['codigo']),
            'docMeta' => $meta,
            'invoice' => $invoice,
            'empresas' => $empresas,
            'nombreSucursal' => $nombreSucursal,
            'isReadOnly' => ((int) ($invoice['sapSynced'] ?? 0) === 1),
        ]);
    }

    // =========================================================================
    // 4. HELPERS ODBC / SERVICE LAYER (CON PUERTO Y /b1s/v1) / EMPLEADO ENLAZADO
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

        $cookieFile = tempnam(sys_get_temp_dir(), 'sap_sl_inv_');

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

    protected function resolveLinkedEmployeeInfo(int $idEmpresa, int $userId): array {
        $info = ['slpCode' => null, 'ownerCode' => null];

        if ($this->db->tableExists('employes_link')) {
            $row = $this->db->table('employes_link')
                    ->where('idUser', $userId)
                    ->orderBy('id', 'DESC')
                    ->get()
                    ->getRowArray();

            if ($row) {
                $empId = (int) ($row['idEmployeSAP'] ?? $row['empID'] ?? 0);
                if ($empId > 0) {
                    $info['ownerCode'] = $empId;
                    try {
                        $conn = $this->connectODBC($idEmpresa);
                        try {
                            $rs = @odbc_exec($conn, "SELECT \"salesPrson\" FROM \"OHEM\" WHERE \"empID\" = {$empId} LIMIT 1");
                            if ($rs && ($r = odbc_fetch_array($rs))) {
                                if (!empty($r['salesPrson']) && (int) $r['salesPrson'] > 0) {
                                    $info['slpCode'] = (int) $r['salesPrson'];
                                }
                                odbc_free_result($rs);
                            }
                        } finally {
                            odbc_close($conn);
                        }
                    } catch (Throwable $ignore) {
                        
                    }
                }
            }
        }

        return $info;
    }

    // =========================================================================
    // 5. CONTEXTO DE USUARIO, CLIENTES (CRD8) Y DIRECCIONES DE LOGÍSTICA (CRD1)
    // =========================================================================

    public function getUserContextAjax() {
        try {
            $userId = (int) user()->id;
            $idEmpresa = (int) ($this->request->getPost('idEmpresa') ?? 0);
            $idSucursal = (int) ($this->request->getPost('idSucursal') ?? 0);

            // 1) Resolver BPLId de SAP usando Link_sap_branchofficeModel
            $bplIdSAP = $this->resolveBplIdSAP($idEmpresa, $idSucursal);

            // 2) Resolver listas de precios permitidas al usuario
            $allowedLists = [];
            foreach (['users_pricelist', 'user_pricelist', 'userspricelist'] as $tblPl) {
                if (!$this->db->tableExists($tblPl)) {
                    continue;
                }
                $fields = $this->db->getFieldNames($tblPl);
                $colUser = in_array('idUser', $fields, true) ? 'idUser' : (in_array('user_id', $fields, true) ? 'user_id' : null);
                $colList = in_array('listNum', $fields, true) ? 'listNum' : (in_array('idPriceList', $fields, true) ? 'idPriceList' : (in_array('priceList', $fields, true) ? 'priceList' : null));

                if ($colUser && $colList) {
                    $rowsPl = $this->db->table($tblPl)
                            ->where($colUser, $userId)
                            ->get()
                            ->getResultArray();
                    foreach ($rowsPl as $rp) {
                        if (!empty($rp[$colList])) {
                            $allowedLists[] = (int) $rp[$colList];
                        }
                    }
                    break;
                }
            }

            // 3) Empleado de ventas / propietario enlazado
            $empInfo = $idEmpresa > 0 ? $this->resolveLinkedEmployeeInfo($idEmpresa, $userId) : ['slpCode' => null, 'ownerCode' => null];

            return $this->response->setJSON([
                        'error' => false,
                        'bplIdSAP' => $bplIdSAP,
                        'allowedLists' => array_values(array_unique($allowedLists)),
                        'slpCode' => $empInfo['slpCode'],
                        'ownerCode' => $empInfo['ownerCode'],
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

    public function getClientsSAPAjax() {
        try {
            $idEmpresa = (int) ($this->request->getPost('idEmpresa') ?? 1);
            $idSucursal = (int) ($this->request->getPost('idSucursal') ?? 0);
            $bplIdSAP = (int) ($this->request->getPost('bplIdSAP') ?? 0);
            $searchTerm = trim((string) ($this->request->getPost('searchTerm') ?? ''));

            if ($bplIdSAP <= 0 && $idEmpresa > 0 && $idSucursal > 0) {
                $bplIdSAP = $this->resolveBplIdSAP($idEmpresa, $idSucursal);
            }

            $conn = $this->connectODBC($idEmpresa);
            try {
                $joinBranch = '';
                if ($bplIdSAP > 0) {
                    $joinBranch = " INNER JOIN \"CRD8\" B
                                        ON B.\"CardCode\" = T0.\"CardCode\"
                                       AND B.\"BPLId\" = {$bplIdSAP}
                                       AND IFNULL(B.\"DisabledBP\", 'N') = 'N' ";
                }

                $where = " WHERE T0.\"CardType\" = 'C' AND T0.\"validFor\" = 'Y' AND T0.\"frozenFor\" = 'N' ";
                if ($searchTerm !== '') {
                    $esc = str_replace("'", "''", $searchTerm);
                    $where .= " AND (
                        UPPER(T0.\"CardCode\") LIKE UPPER('%{$esc}%')
                        OR UPPER(T0.\"CardName\") LIKE UPPER('%{$esc}%')
                        OR UPPER(IFNULL(T0.\"LicTradNum\", '')) LIKE UPPER('%{$esc}%')
                    ) ";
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
                        $code = trim($this->toUtf8($row['CardCode'] ?? ''));
                        $name = trim($this->toUtf8($row['CardName'] ?? ''));
                        $rfc = trim($this->toUtf8($row['LicTradNum'] ?? ''));
                        $results[] = [
                            'id' => $code,
                            'text' => "{$code} - {$name}" . ($rfc !== '' ? " ({$rfc})" : ''),
                            'cardName' => $name,
                            'rfc' => $rfc,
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

    /**
     * Devuelve datos fiscales, contactos (OCPR) y direcciones completas (CRD1)
     * del cliente para poblar la cabecera y la pestaña Logística (C.P. editable).
     */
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
                'email' => '',
                'groupNum' => '',
                'paymentMethod' => '',
                'listNum' => 0,
                'listName' => '',
                'slpCode' => '',
                'currency' => 'MXP',
                'billToDef' => '',
                'shipToDef' => '',
                'regimenFiscal' => '',
                'usoCFDI' => '',
                'contacts' => [],
                'billAddresses' => [],
                'shipAddresses' => [],
            ];

            $conn = $this->connectODBC($idEmpresa);
            try {
                // 1) Datos maestros del Socio de Negocios (OCRD)
                $sql = "
                    SELECT
                        T0.\"CardName\",
                        T0.\"LicTradNum\",
                        IFNULL(T0.\"E_Mail\", '') AS \"E_Mail\",
                        T0.\"GroupNum\",
                        T0.\"PymCode\",
                        T0.\"ListNum\",
                        T0.\"SlpCode\",
                        T0.\"Currency\",
                        T0.\"BillToDef\",
                        T0.\"ShipToDef\",
                        T1.\"ListName\"
                    FROM \"OCRD\" T0
                    LEFT JOIN \"OPLN\" T1 ON T0.\"ListNum\" = T1.\"ListNum\"
                    WHERE T0.\"CardCode\" = '{$codeEsc}'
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
                    $data['email'] = trim($this->toUtf8($row['E_Mail'] ?? ''));
                    $data['groupNum'] = isset($row['GroupNum']) ? (string) $row['GroupNum'] : '';
                    $data['paymentMethod'] = trim($this->toUtf8($row['PymCode'] ?? ''));
                    $data['listNum'] = (int) ($row['ListNum'] ?? 0);
                    $data['listName'] = trim($this->toUtf8($row['ListName'] ?? ''));
                    $data['slpCode'] = !empty($row['SlpCode']) && (int) $row['SlpCode'] > 0 ? (string) $row['SlpCode'] : '';
                    $data['currency'] = $curr;
                    $data['billToDef'] = trim($this->toUtf8($row['BillToDef'] ?? ''));
                    $data['shipToDef'] = trim($this->toUtf8($row['ShipToDef'] ?? ''));
                    odbc_free_result($rs);
                }

                // 2) Régimen fiscal / Uso CFDI sugerido desde la última factura válida del cliente
                $rsUdfCli = @odbc_exec($conn, "
                    SELECT
                        IFNULL(\"U_RegimenFiscal\", '') AS \"Regimen\",
                        IFNULL(\"U_UsoCFDI\", '') AS \"Uso\"
                    FROM \"OINV\"
                    WHERE \"CardCode\" = '{$codeEsc}'
                      AND \"CANCELED\" = 'N'
                      AND IFNULL(\"U_RegimenFiscal\", '') <> ''
                    ORDER BY \"DocEntry\" DESC
                    LIMIT 1
                ");
                if ($rsUdfCli && ($rUdf = odbc_fetch_array($rsUdfCli))) {
                    $data['regimenFiscal'] = trim($this->toUtf8($rUdf['Regimen'] ?? ''));
                    $data['usoCFDI'] = trim($this->toUtf8($rUdf['Uso'] ?? ''));
                    odbc_free_result($rsUdfCli);
                }

                // 3) Personas de contacto (OCPR)
                $rsCnt = @odbc_exec($conn, "
                    SELECT \"CntctCode\", \"Name\", IFNULL(\"E_MailL\", '') AS \"E_MailL\"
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
                            'email' => trim($this->toUtf8($rc['E_MailL'] ?? '')),
                        ];
                    }
                    odbc_free_result($rsCnt);
                }

                // 4) Direcciones completas de Facturación (B) y Destino (S) desde CRD1
                $rsAddr = @odbc_exec($conn, "
                    SELECT
                        \"Address\",
                        \"AdresType\",
                        IFNULL(\"Street\", '') AS \"Street\",
                        IFNULL(\"StreetNo\", '') AS \"StreetNo\",
                        IFNULL(\"Block\", '') AS \"Block\",
                        IFNULL(\"City\", '') AS \"City\",
                        IFNULL(\"ZipCode\", '') AS \"ZipCode\",
                        IFNULL(\"County\", '') AS \"County\",
                        IFNULL(\"State\", '') AS \"State\",
                        IFNULL(\"Country\", 'MX') AS \"Country\",
                        IFNULL(\"Building\", '') AS \"Building\"
                    FROM \"CRD1\"
                    WHERE \"CardCode\" = '{$codeEsc}'
                    ORDER BY \"LineNum\" ASC
                ");
                if ($rsAddr) {
                    while ($ra = odbc_fetch_array($rsAddr)) {
                        $item = [
                            'address' => trim($this->toUtf8($ra['Address'] ?? '')),
                            'street' => trim($this->toUtf8($ra['Street'] ?? '')),
                            'streetNo' => trim($this->toUtf8($ra['StreetNo'] ?? '')),
                            'block' => trim($this->toUtf8($ra['Block'] ?? '')),
                            'city' => trim($this->toUtf8($ra['City'] ?? '')),
                            'zipCode' => trim($this->toUtf8($ra['ZipCode'] ?? '')),
                            'county' => trim($this->toUtf8($ra['County'] ?? '')),
                            'state' => trim($this->toUtf8($ra['State'] ?? '')),
                            'country' => trim($this->toUtf8($ra['Country'] ?? 'MX')) ?: 'MX',
                            'building' => trim($this->toUtf8($ra['Building'] ?? '')),
                        ];

                        if (strtoupper(trim((string) ($ra['AdresType'] ?? 'B'))) === 'S') {
                            $data['shipAddresses'][] = $item;
                        } else {
                            $data['billAddresses'][] = $item;
                        }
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
    // 6. ARTÍCULOS Y CATÁLOGOS SAP (SERIES 13/14/203, ESTADOS OCST, CFDI GLOBAL)
    // =========================================================================

    public function getProductsSAPAjax() {
        try {
            $idEmpresa = (int) ($this->request->getPost('idEmpresa') ?? 1);
            $listNum = (int) ($this->request->getPost('listNum') ?? 1);
            $whsCode = trim((string) ($this->request->getPost('whsCode') ?? ''));
            $searchTerm = trim((string) ($this->request->getPost('searchTerm') ?? ''));

            $whsEsc = str_replace("'", "''", $whsCode);
            $conn = $this->connectODBC($idEmpresa);
            try {
                $where = " WHERE T0.\"SellItem\" = 'Y' AND T0.\"validFor\" = 'Y' AND T0.\"frozenFor\" = 'N' ";
                if ($searchTerm !== '') {
                    $esc = str_replace("'", "''", $searchTerm);
                    $where .= " AND (UPPER(T0.\"ItemCode\") LIKE UPPER('%{$esc}%') OR UPPER(T0.\"ItemName\") LIKE UPPER('%{$esc}%')) ";
                }

                $joinWhs = $whsEsc !== '' ? " LEFT JOIN \"OITW\" W ON W.\"ItemCode\" = T0.\"ItemCode\" AND W.\"WhsCode\" = '{$whsEsc}' " : " LEFT JOIN \"OITW\" W ON W.\"ItemCode\" = T0.\"ItemCode\" AND W.\"WhsCode\" = T0.\"DfltWH\" ";

                $sql = "
                    SELECT
                        T0.\"ItemCode\",
                        T0.\"ItemName\",
                        COALESCE(NULLIF(T0.\"SalUnitMsr\", ''), NULLIF(T0.\"InvntryUom\", ''), 'PZA') AS \"Uom\",
                        IFNULL(P.\"Price\", 0) AS \"Price\",
                        IFNULL(P.\"Currency\", 'MXP') AS \"Currency\",
                        IFNULL(W.\"OnHand\", 0) AS \"OnHand\",
                        IFNULL(T0.\"TaxCodeAR\", '') AS \"TaxCodeAR\"
                    FROM \"OITM\" T0
                    LEFT JOIN \"ITM1\" P ON P.\"ItemCode\" = T0.\"ItemCode\" AND P.\"PriceList\" = {$listNum}
                    {$joinWhs}
                    {$where}
                    ORDER BY T0.\"ItemCode\" ASC
                    LIMIT 40
                ";

                $rs = odbc_exec($conn, $sql);
                $results = [];
                if ($rs) {
                    while ($r = odbc_fetch_array($rs)) {
                        $results[] = [
                            'itemCode' => trim($this->toUtf8($r['ItemCode'] ?? '')),
                            'itemName' => trim($this->toUtf8($r['ItemName'] ?? '')),
                            'uom' => trim($this->toUtf8($r['Uom'] ?? 'PZA')),
                            'price' => round((float) ($r['Price'] ?? 0), 4),
                            'currency' => trim($this->toUtf8($r['Currency'] ?? 'MXP')),
                            'onHand' => round((float) ($r['OnHand'] ?? 0), 4),
                            'taxCodeAR' => trim($this->toUtf8($r['TaxCodeAR'] ?? '')),
                        ];
                    }
                    odbc_free_result($rs);
                }
            } finally {
                odbc_close($conn);
            }

            return $this->response->setJSON([
                        'error' => false,
                        'results' => $results,
                        'token' => csrf_hash(),
            ]);
        } catch (Throwable $e) {
            return $this->response->setJSON([
                        'error' => true,
                        'message' => $e->getMessage(),
                        'results' => [],
                        'token' => csrf_hash(),
            ]);
        }
    }

    public function getCatalogsSAPAjax() {
        try {
            $idEmpresa = (int) ($this->request->getPost('idEmpresa') ?? 1);
            $idSucursal = (int) ($this->request->getPost('idSucursal') ?? 0);
            $bplIdSAP = (int) ($this->request->getPost('bplIdSAP') ?? 0);
            $docCategory = strtoupper(trim((string) ($this->request->getPost('docCategory') ?? 'INV')));
            $meta = $this->normalizeDocCategory($docCategory);
            $objCode = (string) $meta['sapObjType']; // 13, 14 o 203

            if ($bplIdSAP <= 0 && $idEmpresa > 0 && $idSucursal > 0) {
                $bplIdSAP = $this->resolveBplIdSAP($idEmpresa, $idSucursal);
            }

            $catalogs = [
                'series' => [],
                'warehouses' => [],
                'priceLists' => [],
                'paymentTerms' => [],
                'paymentMethods' => [],
                'taxCodes' => [],
                'projects' => [],
                'salesPersons' => [],
                'owners' => [],
                'dim1' => [],
                'dim2' => [],
                'dim3' => [],
                'states' => [],
                'regimenes' => [],
                'usosCFDI' => [],
                'cfdiPeriods' => [
                    ['code' => '01', 'name' => '01 - Diario'],
                    ['code' => '02', 'name' => '02 - Semanal'],
                    ['code' => '03', 'name' => '03 - Quincenal'],
                    ['code' => '04', 'name' => '04 - Mensual'],
                    ['code' => '05', 'name' => '05 - Bimestral'],
                ],
                'cfdiMonths' => [
                    ['code' => '01', 'name' => '01 - Enero'],
                    ['code' => '02', 'name' => '02 - Febrero'],
                    ['code' => '03', 'name' => '03 - Marzo'],
                    ['code' => '04', 'name' => '04 - Abril'],
                    ['code' => '05', 'name' => '05 - Mayo'],
                    ['code' => '06', 'name' => '06 - Junio'],
                    ['code' => '07', 'name' => '07 - Julio'],
                    ['code' => '08', 'name' => '08 - Agosto'],
                    ['code' => '09', 'name' => '09 - Septiembre'],
                    ['code' => '10', 'name' => '10 - Octubre'],
                    ['code' => '11', 'name' => '11 - Noviembre'],
                    ['code' => '12', 'name' => '12 - Diciembre'],
                    ['code' => '13', 'name' => '13 - Enero-Febrero'],
                    ['code' => '14', 'name' => '14 - Marzo-Abril'],
                    ['code' => '15', 'name' => '15 - Mayo-Junio'],
                    ['code' => '16', 'name' => '16 - Julio-Agosto'],
                    ['code' => '17', 'name' => '17 - Septiembre-Octubre'],
                    ['code' => '18', 'name' => '18 - Noviembre-Diciembre'],
                ],
            ];

            $conn = $this->connectODBC($idEmpresa);
            try {
                // 1) Series NNM1 del objeto (13=Factura/Reserva, 203=Anticipo, 14=Nota Crédito)
                $whereSer = " WHERE \"ObjectCode\" = '{$objCode}' AND \"Locked\" = 'N' ";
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

                // 2) Almacenes (OWHS) filtrados por sucursal
                $whereWhs = " WHERE \"Locked\" = 'N' " . ($bplIdSAP > 0 ? " AND \"BPLid\" = {$bplIdSAP} " : '');
                $rs = @odbc_exec($conn, "SELECT \"WhsCode\", \"WhsName\" FROM \"OWHS\" {$whereWhs} ORDER BY \"WhsCode\" ASC");
                if ($rs) {
                    while ($r = odbc_fetch_array($rs)) {
                        $catalogs['warehouses'][] = [
                            'code' => trim($this->toUtf8($r['WhsCode'] ?? '')),
                            'name' => trim($this->toUtf8($r['WhsName'] ?? '')),
                        ];
                    }
                    odbc_free_result($rs);
                }

                // 3) Listas de precios (OPLN)
                $rs = @odbc_exec($conn, "SELECT \"ListNum\", \"ListName\" FROM \"OPLN\" ORDER BY \"ListNum\" ASC");
                if ($rs) {
                    while ($r = odbc_fetch_array($rs)) {
                        $catalogs['priceLists'][] = [
                            'listNum' => (int) $r['ListNum'],
                            'listName' => trim($this->toUtf8($r['ListName'] ?? '')),
                        ];
                    }
                    odbc_free_result($rs);
                }

                // 4) Condiciones de pago (OCTG)
                $rs = @odbc_exec($conn, "SELECT \"GroupNum\", \"PymntGroup\", IFNULL(\"ExtraDays\", 0) AS \"ExtraDays\" FROM \"OCTG\" ORDER BY \"GroupNum\" ASC");
                if ($rs) {
                    while ($r = odbc_fetch_array($rs)) {
                        $catalogs['paymentTerms'][] = [
                            'code' => (int) $r['GroupNum'],
                            'name' => trim($this->toUtf8($r['PymntGroup'] ?? '')),
                            'extraDays' => (int) ($r['ExtraDays'] ?? 0),
                        ];
                    }
                    odbc_free_result($rs);
                }

                // 5) Formas de pago (OPYM - Cobro / 'I')
                $rs = @odbc_exec($conn, "SELECT \"PayMethCod\", \"Descript\" FROM \"OPYM\" WHERE \"Type\" = 'I' AND IFNULL(\"Active\", 'Y') = 'Y' ORDER BY \"PayMethCod\" ASC");
                if ($rs) {
                    while ($r = odbc_fetch_array($rs)) {
                        $catalogs['paymentMethods'][] = [
                            'code' => trim($this->toUtf8($r['PayMethCod'] ?? '')),
                            'name' => trim($this->toUtf8($r['Descript'] ?? '')),
                        ];
                    }
                    odbc_free_result($rs);
                }

                // 6) Impuestos de ventas (OSTC)
                $rs = @odbc_exec($conn, "SELECT \"Code\", \"Name\", IFNULL(\"Rate\", 0) AS \"Rate\" FROM \"OSTC\" WHERE \"ValidForAR\" = 'Y' AND IFNULL(\"Lock\", 'N') = 'N' ORDER BY \"Code\" ASC");
                if ($rs) {
                    while ($r = odbc_fetch_array($rs)) {
                        $catalogs['taxCodes'][] = [
                            'code' => trim($this->toUtf8($r['Code'] ?? '')),
                            'name' => trim($this->toUtf8($r['Name'] ?? '')),
                            'rate' => (float) ($r['Rate'] ?? 0),
                        ];
                    }
                    odbc_free_result($rs);
                }

                // 7) Proyectos (OPRJ)
                $rs = @odbc_exec($conn, "SELECT \"PrjCode\", \"PrjName\" FROM \"OPRJ\" WHERE IFNULL(\"Active\", 'Y') = 'Y' ORDER BY \"PrjCode\" ASC");
                if ($rs) {
                    while ($r = odbc_fetch_array($rs)) {
                        $catalogs['projects'][] = [
                            'code' => trim($this->toUtf8($r['PrjCode'] ?? '')),
                            'name' => trim($this->toUtf8($r['PrjName'] ?? '')),
                        ];
                    }
                    odbc_free_result($rs);
                }

                // 8) Empleados de ventas (OSLP) y Propietarios (OHEM)
                $rs = @odbc_exec($conn, "SELECT \"SlpCode\", \"SlpName\" FROM \"OSLP\" WHERE IFNULL(\"Active\", 'Y') = 'Y' ORDER BY \"SlpName\" ASC");
                if ($rs) {
                    while ($r = odbc_fetch_array($rs)) {
                        $catalogs['salesPersons'][] = [
                            'code' => (int) $r['SlpCode'],
                            'name' => trim($this->toUtf8($r['SlpName'] ?? '')),
                        ];
                    }
                    odbc_free_result($rs);
                }

                $rs = @odbc_exec($conn, "SELECT \"empID\", TRIM(IFNULL(\"firstName\", '') || ' ' || IFNULL(\"middleName\", '') || ' ' || IFNULL(\"lastName\", '')) AS \"FullName\" FROM \"OHEM\" WHERE IFNULL(\"Active\", 'Y') = 'Y' ORDER BY \"FullName\" ASC");
                if ($rs) {
                    while ($r = odbc_fetch_array($rs)) {
                        $catalogs['owners'][] = [
                            'code' => (int) $r['empID'],
                            'name' => preg_replace('/\s+/', ' ', trim($this->toUtf8($r['FullName'] ?? ''))),
                        ];
                    }
                    odbc_free_result($rs);
                }

                // 9) Dimensiones 1, 2, 3 (OOCR: Equipo AF, Departamento, SubSucursal)
                $rs = @odbc_exec($conn, "SELECT \"OcrCode\", \"OcrName\", \"DimCode\" FROM \"OOCR\" WHERE IFNULL(\"Active\", 'Y') = 'Y' AND \"DimCode\" IN (1, 2, 3) ORDER BY \"DimCode\", \"OcrCode\" ASC");
                if ($rs) {
                    while ($r = odbc_fetch_array($rs)) {
                        $dim = (int) ($r['DimCode'] ?? 0);
                        $key = 'dim' . $dim;
                        if (isset($catalogs[$key])) {
                            $catalogs[$key][] = [
                                'code' => trim($this->toUtf8($r['OcrCode'] ?? '')),
                                'name' => trim($this->toUtf8($r['OcrName'] ?? '')),
                            ];
                        }
                    }
                    odbc_free_result($rs);
                }

                // 10) Estados de México (OCST) para Logística / Dirección Fiscal
                $rs = @odbc_exec($conn, "SELECT \"Code\", \"Name\", \"Country\" FROM \"OCST\" WHERE \"Country\" = 'MX' ORDER BY \"Name\" ASC");
                if ($rs) {
                    while ($r = odbc_fetch_array($rs)) {
                        $catalogs['states'][] = [
                            'code' => trim($this->toUtf8($r['Code'] ?? '')),
                            'name' => trim($this->toUtf8($r['Name'] ?? '')),
                        ];
                    }
                    odbc_free_result($rs);
                }

                // 11) Valores válidos de RegimenFiscal y UsoCFDI desde CUFD/UFD1 en OINV
                $rs = @odbc_exec($conn, "
                    SELECT T0.\"AliasID\", T1.\"FldValue\", T1.\"Descr\"
                    FROM \"CUFD\" T0
                    INNER JOIN \"UFD1\" T1 ON T0.\"TableID\" = T1.\"TableID\" AND T0.\"FieldID\" = T1.\"FieldID\"
                    WHERE T0.\"TableID\" = 'OINV'
                      AND T0.\"AliasID\" IN ('RegimenFiscal', 'UsoCFDI', 'B1SYS_MainUsage')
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
                        if ($alias === 'RegimenFiscal') {
                            $catalogs['regimenes'][] = ['code' => $val, 'name' => "{$val} - {$desc}"];
                        } elseif ($alias === 'UsoCFDI' || ($alias === 'B1SYS_MainUsage' && empty($catalogs['usosCFDI']))) {
                            $catalogs['usosCFDI'][] = ['code' => $val, 'name' => "{$val} - {$desc}"];
                        }
                    }
                    odbc_free_result($rs);
                }
            } finally {
                odbc_close($conn);
            }

            // Respaldo estándar SAT si no vienen valores definidos en UFD1
            if (empty($catalogs['regimenes'])) {
                $catalogs['regimenes'] = [
                    ['code' => '601', 'name' => '601 - General de Ley Personas Morales'],
                    ['code' => '603', 'name' => '603 - Personas Morales con Fines no Lucrativos'],
                    ['code' => '605', 'name' => '605 - Sueldos y Salarios'],
                    ['code' => '606', 'name' => '606 - Arrendamiento'],
                    ['code' => '612', 'name' => '612 - Personas Físicas con Act. Emp. y Prof.'],
                    ['code' => '616', 'name' => '616 - Sin obligaciones fiscales'],
                    ['code' => '621', 'name' => '621 - Incorporación Fiscal'],
                    ['code' => '622', 'name' => '622 - Actividades Agrícolas, Ganaderas, Silvícolas y Pesqueras'],
                    ['code' => '625', 'name' => '625 - Régimen de las Act. Emp. con ingresos a través de Plataformas'],
                    ['code' => '626', 'name' => '626 - Régimen Simplificado de Confianza (RESICO)'],
                ];
            }
            if (empty($catalogs['usosCFDI'])) {
                $catalogs['usosCFDI'] = [
                    ['code' => 'G01', 'name' => 'G01 - Adquisición de mercancías'],
                    ['code' => 'G02', 'name' => 'G02 - Devoluciones, descuentos o bonificaciones'],
                    ['code' => 'G03', 'name' => 'G03 - Gastos en general'],
                    ['code' => 'I01', 'name' => 'I01 - Construcciones'],
                    ['code' => 'I08', 'name' => 'I08 - Otra maquinaria y equipo'],
                    ['code' => 'S01', 'name' => 'S01 - Sin efectos fiscales'],
                    ['code' => 'CP01', 'name' => 'CP01 - Pagos'],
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
    // 7. COPIAR DE (OQUT=23, ORDR=17, ODLN=15, OINV=13) Y ANTICIPOS (ODPI=203)
    // =========================================================================

    protected function resolveBaseTableMeta(int $baseType): array {
        $map = [
            23 => ['header' => 'OQUT', 'lines' => 'QUT1', 'addr' => 'QUT12', 'label' => 'Oferta de Venta'],
            17 => ['header' => 'ORDR', 'lines' => 'RDR1', 'addr' => 'RDR12', 'label' => 'Orden de Venta'],
            15 => ['header' => 'ODLN', 'lines' => 'DLN1', 'addr' => 'DLN12', 'label' => 'Entrega'],
            13 => ['header' => 'OINV', 'lines' => 'INV1', 'addr' => 'INV12', 'label' => 'Factura de Deudores'],
        ];

        if (!isset($map[$baseType])) {
            throw new Exception("Tipo de documento base ({$baseType}) no soportado.");
        }

        return $map[$baseType];
    }

    public function getOpenBaseDocsSAPAjax() {
        try {
            $idEmpresa = (int) ($this->request->getPost('idEmpresa') ?? 1);
            $idSucursal = (int) ($this->request->getPost('idSucursal') ?? 0);
            $bplIdSAP = (int) ($this->request->getPost('bplIdSAP') ?? 0);
            $cardCode = trim((string) ($this->request->getPost('cardCode') ?? ''));
            $baseType = (int) ($this->request->getPost('baseType') ?? 17);
            $searchTerm = trim((string) ($this->request->getPost('searchTerm') ?? ''));
            $docCategory = strtoupper(trim((string) ($this->request->getPost('docCategory') ?? 'INV')));

            if ($bplIdSAP <= 0 && $idEmpresa > 0 && $idSucursal > 0) {
                $bplIdSAP = $this->resolveBplIdSAP($idEmpresa, $idSucursal);
            }

            $tblMeta = $this->resolveBaseTableMeta($baseType);
            $hdr = $tblMeta['header'];

            $conn = $this->connectODBC($idEmpresa);
            try {
                // Para Nota de Crédito sobre Factura (13), se permiten abiertas o cerradas no canceladas
                $where = " WHERE T0.\"CANCELED\" = 'N' ";
                if (!($docCategory === 'CN' && $baseType === 13)) {
                    $where .= " AND T0.\"DocStatus\" = 'O' ";
                }
                if ($bplIdSAP > 0) {
                    $where .= " AND T0.\"BPLId\" = {$bplIdSAP} ";
                }
                if ($cardCode !== '') {
                    $ccEsc = str_replace("'", "''", $cardCode);
                    $where .= " AND T0.\"CardCode\" = '{$ccEsc}' ";
                }
                if ($searchTerm !== '') {
                    $esc = str_replace("'", "''", $searchTerm);
                    $where .= " AND (
                        CAST(T0.\"DocNum\" AS NVARCHAR(30)) LIKE '%{$esc}%'
                        OR UPPER(T0.\"CardCode\") LIKE UPPER('%{$esc}%')
                        OR UPPER(T0.\"CardName\") LIKE UPPER('%{$esc}%')
                        OR UPPER(IFNULL(T0.\"NumAtCard\", '')) LIKE UPPER('%{$esc}%')
                    ) ";
                }

                $extraCols = ($baseType === 13) ? ", IFNULL(T0.\"isIns\", 'N') AS \"isIns\", IFNULL(T0.\"U_FolioFiscal\", '') AS \"FolioFiscal\" " : ", 'N' AS \"isIns\", '' AS \"FolioFiscal\" ";

                $sql = "
                    SELECT
                        T0.\"DocEntry\",
                        T0.\"DocNum\",
                        TO_VARCHAR(T0.\"DocDate\", 'YYYY-MM-DD') AS \"DocDate\",
                        T0.\"CardCode\",
                        T0.\"CardName\",
                        T0.\"DocCur\",
                        T0.\"DocTotal\",
                        T0.\"DocStatus\",
                        IFNULL(T0.\"NumAtCard\", '') AS \"NumAtCard\",
                        IFNULL(T0.\"Comments\", '') AS \"Comments\",
                        IFNULL(S.\"SeriesName\", '') AS \"SeriesName\"
                        {$extraCols}
                    FROM \"{$hdr}\" T0
                    LEFT JOIN \"NNM1\" S ON S.\"Series\" = T0.\"Series\"
                    {$where}
                    ORDER BY T0.\"DocEntry\" DESC
                    LIMIT 50
                ";

                $rs = odbc_exec($conn, $sql);
                $docs = [];
                if ($rs) {
                    while ($r = odbc_fetch_array($rs)) {
                        $docs[] = [
                            'docEntry' => (int) $r['DocEntry'],
                            'docNum' => (int) $r['DocNum'],
                            'seriesName' => trim($this->toUtf8($r['SeriesName'] ?? '')),
                            'docDate' => trim((string) ($r['DocDate'] ?? '')),
                            'cardCode' => trim($this->toUtf8($r['CardCode'] ?? '')),
                            'cardName' => trim($this->toUtf8($r['CardName'] ?? '')),
                            'currency' => trim($this->toUtf8($r['DocCur'] ?? 'MXP')),
                            'docTotal' => (float) ($r['DocTotal'] ?? 0),
                            'docStatus' => trim((string) ($r['DocStatus'] ?? 'O')),
                            'isIns' => trim((string) ($r['isIns'] ?? 'N')),
                            'folioFiscal' => trim($this->toUtf8($r['FolioFiscal'] ?? '')),
                            'numAtCard' => trim($this->toUtf8($r['NumAtCard'] ?? '')),
                            'comments' => trim($this->toUtf8($r['Comments'] ?? '')),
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

    public function getBaseDocLinesSAPAjax() {
        try {
            $idEmpresa = (int) ($this->request->getPost('idEmpresa') ?? 1);
            $baseType = (int) ($this->request->getPost('baseType') ?? 17);
            $docEntry = (int) ($this->request->getPost('docEntry') ?? 0);
            $docCategory = strtoupper(trim((string) ($this->request->getPost('docCategory') ?? 'INV')));

            if ($docEntry <= 0) {
                throw new Exception('DocEntry de documento base requerido.');
            }

            $tblMeta = $this->resolveBaseTableMeta($baseType);
            $hdr = $tblMeta['header'];
            $lin = $tblMeta['lines'];
            $adr = $tblMeta['addr'];

            $header = null;
            $lines = [];

            $conn = $this->connectODBC($idEmpresa);
            try {
                $extraFolio = ($baseType === 13) ? ", IFNULL(T0.\"U_FolioFiscal\", '') AS \"FolioFiscal\" " : ", '' AS \"FolioFiscal\" ";

                $sqlHdr = "
                    SELECT
                        T0.\"DocEntry\", T0.\"DocNum\", T0.\"DocStatus\", T0.\"CANCELED\",
                        T0.\"CardCode\", T0.\"CardName\", T0.\"CntctCode\", T0.\"NumAtCard\",
                        T0.\"DocCur\", T0.\"DocRate\", T0.\"GroupNum\", T0.\"PeyMethod\",
                        T0.\"SlpCode\", T0.\"OwnerCode\", T0.\"Project\", T0.\"DiscPrcnt\",
                        T0.\"PayToCode\", T0.\"ShipToCode\", T0.\"Comments\",
                        IFNULL(T0.\"U_TipoVenta\", 'C') AS \"U_TipoVenta\",
                        IFNULL(T0.\"U_WhsCode\", '') AS \"U_WhsCode\",
                        IFNULL(T0.\"U_ListName\", '') AS \"U_ListName\",
                        IFNULL(T0.\"U_RegimenFiscal\", '') AS \"U_RegimenFiscal\",
                        IFNULL(T0.\"U_UsoCFDI\", 'G01') AS \"U_UsoCFDI\",
                        IFNULL(T0.\"U_MetodoPago\", 'PUE') AS \"U_MetodoPago\",
                        IFNULL(C.\"LicTradNum\", '') AS \"RFC\",
                        IFNULL(A.\"StreetB\", '') AS \"StreetB\",
                        IFNULL(A.\"StreetNoB\", '') AS \"StreetNoB\",
                        IFNULL(A.\"BlockB\", '') AS \"BlockB\",
                        IFNULL(A.\"CityB\", '') AS \"CityB\",
                        IFNULL(A.\"ZipCodeB\", '') AS \"ZipCodeB\",
                        IFNULL(A.\"CountyB\", '') AS \"CountyB\",
                        IFNULL(A.\"StateB\", '') AS \"StateB\",
                        IFNULL(A.\"CountryB\", 'MX') AS \"CountryB\",
                        IFNULL(A.\"BuildingB\", '') AS \"BuildingB\"
                        {$extraFolio}
                    FROM \"{$hdr}\" T0
                    LEFT JOIN \"OCRD\" C ON C.\"CardCode\" = T0.\"CardCode\"
                    LEFT JOIN \"{$adr}\" A ON A.\"DocEntry\" = T0.\"DocEntry\"
                    WHERE T0.\"DocEntry\" = {$docEntry}
                    LIMIT 1
                ";

                $rsH = odbc_exec($conn, $sqlHdr);
                $rH = $rsH ? odbc_fetch_array($rsH) : null;
                if ($rsH) {
                    odbc_free_result($rsH);
                }

                if (!$rH) {
                    throw new Exception("No se encontró el documento base #{$docEntry} en {$hdr}.");
                }
                if (strtoupper(trim((string) ($rH['CANCELED'] ?? 'N'))) === 'Y') {
                    throw new Exception("El documento base #{$rH['DocNum']} está CANCELADO en SAP.");
                }

                $docStatus = trim((string) ($rH['DocStatus'] ?? 'O'));
                if (!($docCategory === 'CN' && $baseType === 13) && $docStatus !== 'O') {
                    throw new Exception("El documento base #{$rH['DocNum']} ya está CERRADO en SAP.");
                }

                $canLinkBaseLines = ($docStatus === 'O');

                $header = [
                    'baseType' => $canLinkBaseLines ? $baseType : 0,
                    'baseEntry' => $canLinkBaseLines ? (int) $rH['DocEntry'] : 0,
                    'baseDocNum' => (string) ($rH['DocNum'] ?? ''),
                    'baseDocStatus' => $docStatus,
                    'canLinkBaseLines' => $canLinkBaseLines,
                    'cardCode' => trim($this->toUtf8($rH['CardCode'] ?? '')),
                    'cardName' => trim($this->toUtf8($rH['CardName'] ?? '')),
                    'rfc' => trim($this->toUtf8($rH['RFC'] ?? '')),
                    'cntctCode' => !empty($rH['CntctCode']) ? (int) $rH['CntctCode'] : '',
                    'numAtCard' => trim($this->toUtf8($rH['NumAtCard'] ?? '')),
                    'moneda' => trim($this->toUtf8($rH['DocCur'] ?? 'MXP')) ?: 'MXP',
                    'tipoCambio' => (float) ($rH['DocRate'] ?? 1) ?: 1.0,
                    'groupNum' => isset($rH['GroupNum']) ? (string) $rH['GroupNum'] : '',
                    'paymentMethod' => trim($this->toUtf8($rH['PeyMethod'] ?? '')),
                    'slpCode' => !empty($rH['SlpCode']) && (int) $rH['SlpCode'] > 0 ? (int) $rH['SlpCode'] : '',
                    'ownerCode' => !empty($rH['OwnerCode']) && (int) $rH['OwnerCode'] > 0 ? (int) $rH['OwnerCode'] : '',
                    'proyecto' => trim($this->toUtf8($rH['Project'] ?? '')),
                    'descuentoPrcnt' => (float) ($rH['DiscPrcnt'] ?? 0),
                    'tipoVenta' => trim($this->toUtf8($rH['U_TipoVenta'] ?? 'C')) ?: 'C',
                    'whsCode' => trim($this->toUtf8($rH['U_WhsCode'] ?? '')),
                    'namePriceList' => trim($this->toUtf8($rH['U_ListName'] ?? '')),
                    'regimenFiscal' => trim($this->toUtf8($rH['U_RegimenFiscal'] ?? '')),
                    'usoCFDI' => ($docCategory === 'CN') ? 'G02' : (trim($this->toUtf8($rH['U_UsoCFDI'] ?? 'G01')) ?: 'G01'),
                    'metodoPago' => trim($this->toUtf8($rH['U_MetodoPago'] ?? 'PUE')) ?: 'PUE',
                    'observaciones' => trim($this->toUtf8($rH['Comments'] ?? '')),
                    'cfdiTipoRel' => ($docCategory === 'CN' && !empty($rH['FolioFiscal'])) ? '01' : '',
                    'cfdiRelUUID' => ($docCategory === 'CN') ? trim($this->toUtf8($rH['FolioFiscal'] ?? '')) : '',
                    'payToCode' => trim($this->toUtf8($rH['PayToCode'] ?? '')),
                    'shipToCode' => trim($this->toUtf8($rH['ShipToCode'] ?? '')),
                    'billAddress' => [
                        'street' => trim($this->toUtf8($rH['StreetB'] ?? '')),
                        'streetNo' => trim($this->toUtf8($rH['StreetNoB'] ?? '')),
                        'block' => trim($this->toUtf8($rH['BlockB'] ?? '')),
                        'city' => trim($this->toUtf8($rH['CityB'] ?? '')),
                        'zipCode' => trim($this->toUtf8($rH['ZipCodeB'] ?? '')),
                        'county' => trim($this->toUtf8($rH['CountyB'] ?? '')),
                        'state' => trim($this->toUtf8($rH['StateB'] ?? '')),
                        'country' => trim($this->toUtf8($rH['CountryB'] ?? 'MX')) ?: 'MX',
                        'building' => trim($this->toUtf8($rH['BuildingB'] ?? '')),
                    ],
                ];

                $whereLines = ($canLinkBaseLines) ? " AND L.\"LineStatus\" = 'O' AND IFNULL(L.\"OpenQty\", 0) > 0 " : '';
                $sqlLines = "
                    SELECT
                        L.\"LineNum\",
                        L.\"ItemCode\",
                        L.\"Dscription\",
                        L.\"Quantity\",
                        IFNULL(L.\"OpenQty\", L.\"Quantity\") AS \"OpenQty\",
                        IFNULL(L.\"PriceBefDi\", L.\"Price\") AS \"PriceBefDi\",
                        L.\"Price\",
                        IFNULL(L.\"DiscPrcnt\", 0) AS \"DiscPrcnt\",
                        L.\"WhsCode\",
                        L.\"TaxCode\",
                        IFNULL(L.\"VatPrcnt\", 16) AS \"VatPrcnt\",
                        COALESCE(NULLIF(L.\"unitMsr\", ''), 'PZA') AS \"Uom\",
                        IFNULL(L.\"Project\", '') AS \"Project\",
                        IFNULL(L.\"OcrCode\", '') AS \"OcrCode\",
                        IFNULL(L.\"OcrCode2\", '') AS \"OcrCode2\",
                        IFNULL(L.\"OcrCode3\", '') AS \"OcrCode3\"
                    FROM \"{$lin}\" L
                    WHERE L.\"DocEntry\" = {$docEntry}
                      {$whereLines}
                    ORDER BY L.\"VisOrder\" ASC, L.\"LineNum\" ASC
                ";

                $rsL = odbc_exec($conn, $sqlLines);
                if ($rsL) {
                    while ($rl = odbc_fetch_array($rsL)) {
                        $qty = $canLinkBaseLines ? (float) ($rl['OpenQty'] ?? 0) : (float) ($rl['Quantity'] ?? 0);
                        $disc = (float) ($rl['DiscPrcnt'] ?? 0);
                        $priceBefDi = (float) ($rl['PriceBefDi'] ?? 0);
                        $priceAfterDi = (float) ($rl['Price'] ?? 0);

                        // En SAP B1, L."Price" ya trae el descuento aplicado; usar PriceBefDi evita doble descuento
                        if ($priceBefDi > 0) {
                            $price = $priceBefDi;
                        } elseif ($disc > 0 && $disc < 100 && $priceAfterDi > 0) {
                            $price = $priceAfterDi / (1 - ($disc / 100));
                        } else {
                            $price = $priceAfterDi;
                        }

                        $total = round($qty * $price * (1 - ($disc / 100)), 2);

                        $lines[] = [
                            'clave' => trim($this->toUtf8($rl['ItemCode'] ?? '')),
                            'descripcion' => trim($this->toUtf8($rl['Dscription'] ?? '')),
                            'uom' => trim($this->toUtf8($rl['Uom'] ?? 'PZA')),
                            'whsCode' => trim($this->toUtf8($rl['WhsCode'] ?? '')),
                            'cantidad' => round($qty, 4),
                            'maxQty' => round($qty, 4),
                            'precio' => round($price, 4),
                            'descuento' => round($disc, 4),
                            'taxCode' => trim($this->toUtf8($rl['TaxCode'] ?? '')),
                            'taxRate' => (float) ($rl['VatPrcnt'] ?? 16),
                            'proyecto' => trim($this->toUtf8($rl['Project'] ?? '')),
                            'ocrCode' => trim($this->toUtf8($rl['OcrCode'] ?? '')),
                            'ocrCode2' => trim($this->toUtf8($rl['OcrCode2'] ?? '')),
                            'ocrCode3' => trim($this->toUtf8($rl['OcrCode3'] ?? '')),
                            'total' => $total,
                            'baseType' => $canLinkBaseLines ? $baseType : null,
                            'baseEntry' => $canLinkBaseLines ? $docEntry : null,
                            'baseLine' => $canLinkBaseLines ? (int) $rl['LineNum'] : null,
                        ];
                    }
                    odbc_free_result($rsL);
                }
            } finally {
                odbc_close($conn);
            }

            if (empty($lines)) {
                throw new Exception("El documento base #{$header['baseDocNum']} no tiene partidas disponibles para copiar.");
            }

            return $this->response->setJSON([
                        'error' => false,
                        'header' => $header,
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

    /**
     * Devuelve Facturas de Anticipo (ODPI / ObjType 203) pagadas y con saldo
     * pendiente de aplicar para vincular en `DownPaymentsToDraw` de OINV.
     */
    public function getAvailableDownPaymentsAjax() {
        try {
            $idEmpresa = (int) ($this->request->getPost('idEmpresa') ?? 1);
            $idSucursal = (int) ($this->request->getPost('idSucursal') ?? 0);
            $bplIdSAP = (int) ($this->request->getPost('bplIdSAP') ?? 0);
            $cardCode = trim((string) ($this->request->getPost('cardCode') ?? ''));

            if ($cardCode === '') {
                return $this->response->setJSON(['error' => false, 'downPayments' => [], 'token' => csrf_hash()]);
            }

            if ($bplIdSAP <= 0 && $idEmpresa > 0 && $idSucursal > 0) {
                $bplIdSAP = $this->resolveBplIdSAP($idEmpresa, $idSucursal);
            }

            $ccEsc = str_replace("'", "''", $cardCode);
            $where = " WHERE T0.\"CardCode\" = '{$ccEsc}'
                         AND IFNULL(T0.\"CANCELED\", 'N') = 'N'
                         AND IFNULL(T0.\"PaidToDate\", 0) > (IFNULL(T0.\"DpmAppl\", 0) + IFNULL(T0.\"DpmApplVat\", 0) + 0.009) ";
            if ($bplIdSAP > 0) {
                $where .= " AND T0.\"BPLId\" = {$bplIdSAP} ";
            }

            $conn = $this->connectODBC($idEmpresa);
            $list = [];
            try {
                $sql = "
                    SELECT
                        T0.\"DocEntry\",
                        T0.\"DocNum\",
                        TO_VARCHAR(T0.\"DocDate\", 'YYYY-MM-DD') AS \"DocDate\",
                        IFNULL(T0.\"DocCur\", 'MXP') AS \"DocCur\",
                        IFNULL(T0.\"DocTotal\", 0) AS \"DocTotal\",
                        IFNULL(T0.\"VatSum\", 0) AS \"VatSum\",
                        IFNULL(T0.\"PaidToDate\", 0) AS \"PaidToDate\",
                        IFNULL(T0.\"DpmAppl\", 0) AS \"DpmAppl\",
                        IFNULL(T0.\"DpmApplVat\", 0) AS \"DpmApplVat\",
                        IFNULL(T0.\"U_FolioFiscal\", '') AS \"FolioFiscal\",
                        IFNULL(T0.\"Comments\", '') AS \"Comments\"
                    FROM \"ODPI\" T0
                    {$where}
                    ORDER BY T0.\"DocEntry\" DESC
                    LIMIT 50
                ";

                $rs = odbc_exec($conn, $sql);
                if ($rs) {
                    while ($r = odbc_fetch_array($rs)) {
                        $docTotal = (float) ($r['DocTotal'] ?? 0);
                        $vatSum = (float) ($r['VatSum'] ?? 0);
                        $paidToDate = (float) ($r['PaidToDate'] ?? 0);
                        $drawnGross = (float) ($r['DpmAppl'] ?? 0) + (float) ($r['DpmApplVat'] ?? 0);
                        $availableGross = round(max(0, $paidToDate - $drawnGross), 2);
                        $taxRatio = ($docTotal > 0 && $vatSum > 0) ? ($docTotal / max(0.01, ($docTotal - $vatSum))) : 1.0;
                        $availableNet = round($availableGross / $taxRatio, 2);

                        $list[] = [
                            'docEntry' => (int) $r['DocEntry'],
                            'docNum' => (int) $r['DocNum'],
                            'docDate' => trim((string) ($r['DocDate'] ?? '')),
                            'currency' => trim($this->toUtf8($r['DocCur'] ?? 'MXP')),
                            'docTotal' => round($docTotal, 2),
                            'paidToDate' => round($paidToDate, 2),
                            'drawnGross' => round($drawnGross, 2),
                            'availableGross' => $availableGross,
                            'availableNet' => $availableNet,
                            'folioFiscal' => trim($this->toUtf8($r['FolioFiscal'] ?? '')),
                            'comments' => trim($this->toUtf8($r['Comments'] ?? '')),
                        ];
                    }
                    odbc_free_result($rs);
                }
            } finally {
                odbc_close($conn);
            }

            return $this->response->setJSON([
                        'error' => false,
                        'downPayments' => $list,
                        'token' => csrf_hash(),
            ]);
        } catch (Throwable $e) {
            return $this->response->setJSON([
                        'error' => true,
                        'message' => $e->getMessage(),
                        'downPayments' => [],
                        'token' => csrf_hash(),
            ]);
        }
    }

    // =========================================================================
    // 8. GUARDADO LOCAL CON LOG DE MODIFICACIONES (DIFF), DETALLE Y ELIMINACIÓN
    // =========================================================================

    protected function generateUuidV4(): string {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }

    protected function computeInvoiceDiff(array $old, array $new): array {
        $watchFields = [
            'docCategory' => 'Tipo Documento',
            'seriesName' => 'Serie SAP',
            'cardCode' => 'Cliente',
            'fecha' => 'Fecha Contab.',
            'fechaVencimiento' => 'Fecha Venc.',
            'groupNum' => 'Cond. Pago',
            'paymentMethod' => 'Forma Pago',
            'payToCode' => 'Dir. Facturación',
            'billZipCode' => 'C.P. Fiscal (Logística)',
            'billStreet' => 'Calle Fiscal',
            'billBlock' => 'Colonia Fiscal',
            'billCity' => 'Ciudad Fiscal',
            'billState' => 'Estado Fiscal',
            'regimenFiscal' => 'Régimen Fiscal',
            'timbrar' => 'Timbrar',
            'usoCFDI' => 'Uso CFDI',
            'metodoPago' => 'Método Pago',
            'cfdiTipoRel' => 'Tipo Relación CFDI',
            'cfdiRelUUID' => 'UUID Relacionado',
            'cfdiPeriod' => 'Periodicidad Global',
            'cfdiMonths' => 'Meses Global',
            'cfdiYear' => 'Año Global',
            'dpmPrcnt' => '% Anticipo',
            'anticipoTotal' => 'Anticipo Aplicado',
            'total' => 'Total Documento',
            'observaciones' => 'Comentarios',
        ];

        $diffs = [];
        foreach ($watchFields as $field => $label) {
            $vOld = trim((string) ($old[$field] ?? ''));
            $vNew = trim((string) ($new[$field] ?? ''));
            if ($vOld !== $vNew) {
                $diffs[$label] = ['antes' => $vOld, 'despues' => $vNew];
            }
        }

        $oldLines = json_decode((string) ($old['productos'] ?? '[]'), true) ?: [];
        $newLines = json_decode((string) ($new['productos'] ?? '[]'), true) ?: [];
        if (count($oldLines) !== count($newLines)) {
            $diffs['Cantidad Partidas'] = ['antes' => count($oldLines), 'despues' => count($newLines)];
        }

        return $diffs;
    }

    public function save() {
        try {
            $id = (int) ($this->request->getPost('id') ?? 0);
            $docCategory = strtoupper(trim((string) ($this->request->getPost('docCategory') ?? 'INV')));
            $meta = $this->normalizeDocCategory($docCategory);

            $idEmpresa = (int) ($this->request->getPost('idEmpresa') ?? 0);
            $idSucursal = (int) ($this->request->getPost('idSucursal') ?? 0);
            $bplIdSAP = (int) ($this->request->getPost('bplIdSAP') ?? 0);
            $cardCode = trim((string) ($this->request->getPost('cardCode') ?? ''));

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

            if ($cardCode === '') {
                throw new Exception('Debes seleccionar un Cliente SAP.');
            }

            $productosRaw = (string) ($this->request->getPost('productos') ?? '[]');
            $productos = json_decode($productosRaw, true);
            if (!is_array($productos) || empty($productos)) {
                throw new Exception('Debes agregar al menos una partida al documento.');
            }

            // Validar código postal fiscal si el documento se va a timbrar
            $timbrar = strtoupper(trim((string) ($this->request->getPost('timbrar') ?? 'Y'))) === 'N' ? 'N' : 'Y';
            $billZipCode = trim((string) ($this->request->getPost('billZipCode') ?? ''));
            if ($timbrar === 'Y' && $billZipCode !== '' && !preg_match('/^\d{5}$/', $billZipCode)) {
                throw new Exception("El Código Postal fiscal ({$billZipCode}) en Logística debe tener exactamente 5 dígitos para timbrar CFDI 4.0.");
            }

            // Validar anticipos aplicados (solo INV / RES)
            $downPaymentsRaw = (string) ($this->request->getPost('downPaymentsJson') ?? '[]');
            $downPayments = json_decode($downPaymentsRaw, true);
            if (!is_array($downPayments) || !in_array($meta['docCategory'], ['INV', 'RES'], true)) {
                $downPayments = [];
            }

            $anticipoTotal = 0.0;
            $cleanDpms = [];
            foreach ($downPayments as $dp) {
                $de = (int) ($dp['docEntry'] ?? 0);
                $amt = round((float) ($dp['amountGross'] ?? $dp['amount'] ?? 0), 2);
                if ($de > 0 && $amt > 0) {
                    $anticipoTotal += $amt;
                    $cleanDpms[] = [
                        'docEntry' => $de,
                        'docNum' => (int) ($dp['docNum'] ?? 0),
                        'amountGross' => $amt,
                        'amountNet' => round((float) ($dp['amountNet'] ?? 0), 2),
                        'folioFiscal' => trim((string) ($dp['folioFiscal'] ?? '')),
                    ];
                }
            }
            $anticipoTotal = round($anticipoTotal, 2);

            // Recalcular totales en servidor
            $discHeaderPrcnt = max(0.0, min(100.0, (float) ($this->request->getPost('descuentoPrcnt') ?? 0)));
            $porcIvaHeader = (float) ($this->request->getPost('porcIva') ?? 16);
            $dpmPrcnt = ($meta['docCategory'] === 'DPM') ? max(0.01, min(100.0, (float) ($this->request->getPost('dpmPrcnt') ?? 100))) : 100.0;

            $sumBeforeDisc = 0.0;
            $sumTax = 0.0;
            $cleanLines = [];

            foreach ($productos as $p) {
                $itemCode = trim((string) ($p['clave'] ?? ''));
                $qty = (float) ($p['cantidad'] ?? 0);
                $price = (float) ($p['precio'] ?? 0);
                $discLine = max(0.0, min(100.0, (float) ($p['descuento'] ?? 0)));
                $taxRate = isset($p['taxRate']) ? (float) $p['taxRate'] : $porcIvaHeader;

                if ($itemCode === '' || $qty <= 0) {
                    throw new Exception('Todas las partidas deben tener clave de artículo y cantidad mayor a cero.');
                }

                $lineNet = round($qty * $price * (1 - ($discLine / 100)), 2);
                $sumBeforeDisc += $lineNet;

                $lineNetAfterHdr = $lineNet * (1 - ($discHeaderPrcnt / 100));
                if ($meta['docCategory'] === 'DPM') {
                    $lineNetAfterHdr = $lineNetAfterHdr * ($dpmPrcnt / 100);
                }
                $sumTax += ($lineNetAfterHdr * ($taxRate / 100));

                $cleanLines[] = [
                    'clave' => $itemCode,
                    'descripcion' => trim((string) ($p['descripcion'] ?? '')),
                    'uom' => trim((string) ($p['uom'] ?? 'PZA')),
                    'whsCode' => trim((string) ($p['whsCode'] ?? '')),
                    'cantidad' => round($qty, 4),
                    'precio' => round($price, 4),
                    'descuento' => round($discLine, 4),
                    'taxCode' => trim((string) ($p['taxCode'] ?? '')),
                    'taxRate' => $taxRate,
                    'proyecto' => trim((string) ($p['proyecto'] ?? '')),
                    'ocrCode' => trim((string) ($p['ocrCode'] ?? '')),
                    'ocrCode2' => trim((string) ($p['ocrCode2'] ?? '')),
                    'ocrCode3' => trim((string) ($p['ocrCode3'] ?? '')),
                    'total' => $lineNet,
                    'baseType' => !empty($p['baseType']) ? (int) $p['baseType'] : null,
                    'baseEntry' => !empty($p['baseEntry']) ? (int) $p['baseEntry'] : null,
                    'baseLine' => (isset($p['baseLine']) && $p['baseLine'] !== '') ? (int) $p['baseLine'] : null,
                ];
            }

            $descuentoSum = round($sumBeforeDisc * ($discHeaderPrcnt / 100), 2);
            $neto = round($sumBeforeDisc - $descuentoSum, 2);
            if ($meta['docCategory'] === 'DPM') {
                $neto = round($neto * ($dpmPrcnt / 100), 2);
            }
            $impuesto = round($sumTax, 2);
            $total = round($neto + $impuesto, 2);

            if ($anticipoTotal > ($total + 0.01)) {
                throw new Exception('El total de anticipos aplicados ($' . number_format($anticipoTotal, 2) . ') no puede superar el total de la factura ($' . number_format($total, 2) . ').');
            }

            $existing = null;
            if ($id > 0) {
                $existing = $this->invoicesModel->find($id);
                if (!$existing) {
                    throw new Exception('No se encontró el documento a actualizar.');
                }
                if ((int) ($existing['sapSynced'] ?? 0) === 1) {
                    throw new Exception('Este documento ya fue enviado a SAP y no puede modificarse.');
                }
            }

            $today = date('Y-m-d');
            $fecha = substr((string) ($this->request->getPost('fecha') ?: $today), 0, 10);
            $fechaVenc = substr((string) ($this->request->getPost('fechaVencimiento') ?: $fecha), 0, 10);
            $fechaDoc = substr((string) ($this->request->getPost('fechaDocumento') ?: $fecha), 0, 10);
            $nombreVendedor = trim((string) ((user()->firstname ?? '') . ' ' . (user()->lastname ?? ''))) ?: (string) user()->username;

            $data = [
                'idEmpresa' => $idEmpresa,
                'idSucursal' => $idSucursal,
                'bplIdSAP' => $bplIdSAP,
                'docCategory' => $meta['docCategory'],
                'sapObjType' => $meta['sapObjType'],
                'isReserve' => $meta['isReserve'],
                'seriesSAP' => !empty($this->request->getPost('seriesSAP')) ? (int) $this->request->getPost('seriesSAP') : null,
                'seriesName' => trim((string) ($this->request->getPost('seriesName') ?? '')),
                'tipoVenta' => trim((string) ($this->request->getPost('tipoVenta') ?: 'C')),
                'whsCode' => trim((string) ($this->request->getPost('whsCode') ?? '')),
                'idPriceList' => (int) ($this->request->getPost('idPriceList') ?? 0),
                'namePriceList' => trim((string) ($this->request->getPost('namePriceList') ?? '')),
                'slpCodeSAP' => !empty($this->request->getPost('slpCodeSAP')) ? (int) $this->request->getPost('slpCodeSAP') : null,
                'ownerCodeSAP' => !empty($this->request->getPost('ownerCodeSAP')) ? (int) $this->request->getPost('ownerCodeSAP') : null,
                'cardCode' => $cardCode,
                'cardName' => trim((string) ($this->request->getPost('cardName') ?? '')),
                'rfc' => trim((string) ($this->request->getPost('rfc') ?? '')),
                'cntctCode' => !empty($this->request->getPost('cntctCode')) ? (int) $this->request->getPost('cntctCode') : null,
                'numAtCard' => trim((string) ($this->request->getPost('numAtCard') ?? '')),
                'moneda' => trim((string) ($this->request->getPost('moneda') ?: 'MXP')),
                'tipoCambio' => (float) ($this->request->getPost('tipoCambio') ?: 1),
                'fecha' => $fecha,
                'fechaVencimiento' => $fechaVenc,
                'fechaDocumento' => $fechaDoc,
                'groupNum' => ($this->request->getPost('groupNum') !== '' && $this->request->getPost('groupNum') !== null) ? (int) $this->request->getPost('groupNum') : null,
                'groupNumName' => trim((string) ($this->request->getPost('groupNumName') ?? '')),
                'paymentMethod' => trim((string) ($this->request->getPost('paymentMethod') ?? '')),
                'proyecto' => trim((string) ($this->request->getPost('proyecto') ?? '')),
                // Logística / Dirección Fiscal
                'payToCode' => trim((string) ($this->request->getPost('payToCode') ?? '')),
                'shipToCode' => trim((string) ($this->request->getPost('shipToCode') ?? '')),
                'billStreet' => trim((string) ($this->request->getPost('billStreet') ?? '')),
                'billStreetNo' => trim((string) ($this->request->getPost('billStreetNo') ?? '')),
                'billBlock' => trim((string) ($this->request->getPost('billBlock') ?? '')),
                'billCity' => trim((string) ($this->request->getPost('billCity') ?? '')),
                'billZipCode' => $billZipCode,
                'billCounty' => trim((string) ($this->request->getPost('billCounty') ?? '')),
                'billState' => trim((string) ($this->request->getPost('billState') ?? '')),
                'billCountry' => trim((string) ($this->request->getPost('billCountry') ?: 'MX')),
                'billBuilding' => trim((string) ($this->request->getPost('billBuilding') ?? '')),
                // CFDI 4.0 + Factura Global
                'regimenFiscal' => trim((string) ($this->request->getPost('regimenFiscal') ?? '')),
                'timbrar' => $timbrar,
                'usoCFDI' => trim((string) ($this->request->getPost('usoCFDI') ?: 'G01')),
                'metodoPago' => trim((string) ($this->request->getPost('metodoPago') ?: 'PUE')),
                'cfdiVersion' => trim((string) ($this->request->getPost('cfdiVersion') ?: '4.0')),
                'cfdiTipoRel' => trim((string) ($this->request->getPost('cfdiTipoRel') ?? '')),
                'cfdiRelUUID' => trim((string) ($this->request->getPost('cfdiRelUUID') ?? '')),
                'cfdiPeriod' => trim((string) ($this->request->getPost('cfdiPeriod') ?? '')),
                'cfdiMonths' => trim((string) ($this->request->getPost('cfdiMonths') ?? '')),
                'cfdiYear' => trim((string) ($this->request->getPost('cfdiYear') ?? '')),
                'reembolso' => strtoupper(trim((string) ($this->request->getPost('reembolso') ?? 'N'))) === 'Y' ? 'Y' : 'N',
                // Anticipo y documentos base
                'dpmPrcnt' => $dpmPrcnt,
                'anticipoTotal' => $anticipoTotal,
                'downPaymentsJson' => json_encode($cleanDpms, JSON_UNESCAPED_UNICODE),
                'baseType' => !empty($this->request->getPost('baseType')) ? (int) $this->request->getPost('baseType') : null,
                'baseEntry' => !empty($this->request->getPost('baseEntry')) ? (int) $this->request->getPost('baseEntry') : null,
                'baseDocNum' => trim((string) ($this->request->getPost('baseDocNum') ?? '')),
                // Totales y partidas
                'porcIva' => $porcIvaHeader,
                'descuentoPrcnt' => $discHeaderPrcnt,
                'descuentoSum' => $descuentoSum,
                'neto' => $neto,
                'impuesto' => $impuesto,
                'total' => $total,
                'observaciones' => trim((string) ($this->request->getPost('observaciones') ?? '')),
                'productos' => json_encode($cleanLines, JSON_UNESCAPED_UNICODE),
                'updated_by' => (int) user()->id,
            ];

            if ($existing) {
                $diffs = $this->computeInvoiceDiff($existing, $data);
                $this->invoicesModel->update($id, $data);
                $savedId = $id;
                $savedUuid = (string) $existing['UUID'];
                $folioWeb = (int) $existing['codigo'];

                $this->invoiceLogModel->record([
                    'idInvoice' => $savedId,
                    'uuidInvoice' => $savedUuid,
                    'sapObjType' => $meta['sapObjType'],
                    'action' => 'UPDATE',
                    'description' => "Borrador {$meta['shortLabel']} #{$folioWeb} actualizado (" . count($diffs) . ' cambio(s)).',
                    'changes' => $diffs,
                ]);
            } else {
                $folioWeb = $this->invoicesModel->getNextFolio($idEmpresa, $idSucursal, $meta['docCategory']);
                $savedUuid = $this->generateUuidV4();
                $data['codigo'] = $folioWeb;
                $data['UUID'] = $savedUuid;
                $data['status'] = 'BOR';
                $data['sapSynced'] = 0;
                $data['idVendedor'] = (int) user()->id;
                $data['nombreVendedor'] = $nombreVendedor;
                $data['created_by'] = (int) user()->id;

                $savedId = (int) $this->invoicesModel->insert($data, true);

                $this->invoiceLogModel->record([
                    'idInvoice' => $savedId,
                    'uuidInvoice' => $savedUuid,
                    'sapObjType' => $meta['sapObjType'],
                    'action' => 'CREATE',
                    'description' => "Borrador {$meta['label']} #{$folioWeb} creado para {$cardCode} (C.P. Fiscal: {$billZipCode}, Total: \${$total}).",
                ]);
            }

            return $this->response->setJSON([
                        'error' => false,
                        'message' => "Borrador de {$meta['label']} #{$folioWeb} guardado correctamente.",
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

    public function showInvoiceDetails() {
        try {
            $idInvoice = (int) ($this->request->getPost('idInvoice') ?? 0);
            $invoice = $this->invoicesModel->find($idInvoice);

            if (!$invoice) {
                throw new Exception('Documento no encontrado.');
            }

            $meta = $this->normalizeDocCategory($invoice['docCategory'] ?? 'INV');

            return $this->response->setJSON([
                        'error' => false,
                        'invoice' => $invoice,
                        'docMeta' => $meta,
                        'productos' => json_decode((string) ($invoice['productos'] ?? '[]'), true) ?: [],
                        'downPayments' => json_decode((string) ($invoice['downPaymentsJson'] ?? '[]'), true) ?: [],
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
            $invoice = $this->invoicesModel
                    ->whereIn('idEmpresa', count($authEmpIds) === 0 ? [0] : $authEmpIds)
                    ->where('id', $id)
                    ->first();

            if (!$invoice) {
                throw new Exception('Documento no encontrado o sin acceso.');
            }
            if ((int) ($invoice['sapSynced'] ?? 0) === 1) {
                throw new Exception('No puedes eliminar un documento ya enviado a SAP.');
            }

            $this->invoicesModel->delete($id);

            $this->invoiceLogModel->record([
                'idInvoice' => $id,
                'uuidInvoice' => $invoice['UUID'] ?? null,
                'sapObjType' => (int) ($invoice['sapObjType'] ?? 13),
                'action' => 'DELETE',
                'description' => "Borrador #{$invoice['codigo']} eliminado por " . user()->username,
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
    // 9. ENVÍO A SAP SERVICE LAYER (OINV / RESERVA / ODPI / ORIN + C.P. LOGÍSTICA)
    // =========================================================================

    public function sendToSAP() {
        try {
            $idInvoice = (int) ($this->request->getPost('idInvoice') ?? 0);
            $invoice = $this->invoicesModel->find($idInvoice);

            if (!$invoice) {
                throw new Exception('No se encontró el documento de facturación.');
            }
            if ((int) ($invoice['sapSynced'] ?? 0) === 1) {
                throw new Exception("Este documento ya fue enviado a SAP (DocNum: {$invoice['sapDocNum']}).");
            }

            $meta = $this->normalizeDocCategory($invoice['docCategory'] ?? 'INV');
            $productos = json_decode((string) ($invoice['productos'] ?? '[]'), true);
            if (empty($productos) || !is_array($productos)) {
                throw new Exception('El documento no tiene partidas para enviar a SAP.');
            }

            $idEmpresa = (int) ($invoice['idEmpresa'] ?? 0);
            $idSucursal = (int) ($invoice['idSucursal'] ?? 0);
            $idVendedor = (int) ($invoice['idVendedor'] ?? user()->id);
            $bplIdSAP = (int) ($invoice['bplIdSAP'] ?? 0);

            if ($bplIdSAP <= 0) {
                $bplIdSAP = $this->resolveBplIdSAP($idEmpresa, $idSucursal);
            }
            if ($bplIdSAP <= 0) {
                throw new Exception('La sucursal seleccionada no está vinculada con SAP (BPLId). Configúrela en Enlace de Sucursales SAP.');
            }

            $whsCode = trim((string) ($invoice['whsCode'] ?? ''));
            $seriesSAP = (int) ($invoice['seriesSAP'] ?? 0);
            $porcIva = (float) ($invoice['porcIva'] ?? 16);
            $defaultTax = $porcIva == 8 ? 'V8' : ($porcIva == 0 ? 'V0' : 'V16');

            $empInfo = $this->resolveLinkedEmployeeInfo($idEmpresa, $idVendedor);
            $slpCode = !empty($invoice['slpCodeSAP']) ? (int) $invoice['slpCodeSAP'] : ($empInfo['slpCode'] ?? null);
            $ownerCode = !empty($invoice['ownerCodeSAP']) ? (int) $invoice['ownerCodeSAP'] : ($empInfo['ownerCode'] ?? null);

            if ($slpCode === null || $slpCode <= 0) {
                throw new Exception('No hay Empleado de Ventas (SlpCode) seleccionado o enlazado para el usuario.');
            }

            $downPayments = json_decode((string) ($invoice['downPaymentsJson'] ?? '[]'), true);
            if (!is_array($downPayments)) {
                $downPayments = [];
            }

            $conn = $this->connectODBC($idEmpresa);
            try {
                // 0) Validar asignación cliente -> sucursal (CRD8)
                $cardEsc = str_replace("'", "''", (string) $invoice['cardCode']);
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
                    throw new Exception("El cliente {$invoice['cardCode']} no está asignado en SAP a la sucursal seleccionada (BPLId: {$bplIdSAP}).");
                }

                // 1) Serie por defecto si no se eligió (ObjectCode: 13, 14 o 203)
                if ($seriesSAP <= 0) {
                    $objStr = (string) $meta['sapObjType'];
                    $rsSer = @odbc_exec($conn, "SELECT \"Series\" FROM \"NNM1\" WHERE \"ObjectCode\" = '{$objStr}' AND \"BPLId\" = {$bplIdSAP} AND \"Locked\" = 'N' ORDER BY \"Series\" ASC LIMIT 1");
                    if ($rsSer && ($rSer = odbc_fetch_array($rsSer))) {
                        $seriesSAP = (int) $rSer['Series'];
                        odbc_free_result($rsSer);
                    }
                }

                // 2) Almacén por defecto de la sucursal si viene vacío
                if ($whsCode === '' && $bplIdSAP > 0) {
                    $rsWhs = @odbc_exec($conn, "SELECT \"WhsCode\" FROM \"OWHS\" WHERE \"Locked\" = 'N' AND \"BPLid\" = {$bplIdSAP} ORDER BY \"WhsCode\" ASC LIMIT 1");
                    if ($rsWhs && ($rowWhs = odbc_fetch_array($rsWhs))) {
                        $whsCode = trim($this->toUtf8($rowWhs['WhsCode'] ?? ''));
                        odbc_free_result($rsWhs);
                    }
                }

                // 3) Validar código de impuesto por defecto en OSTC
                $rsTax = @odbc_exec($conn, "SELECT \"Code\" FROM \"OSTC\" WHERE \"Code\" = '{$defaultTax}' AND \"ValidForAR\" = 'Y' LIMIT 1");
                if (!$rsTax || !odbc_fetch_array($rsTax)) {
                    $rsTaxRate = @odbc_exec($conn, "SELECT \"Code\" FROM \"OSTC\" WHERE \"Rate\" = {$porcIva} AND \"ValidForAR\" = 'Y' AND IFNULL(\"Lock\", 'N') = 'N' ORDER BY \"Code\" ASC LIMIT 1");
                    if ($rsTaxRate && ($rowTax = odbc_fetch_array($rsTaxRate))) {
                        $defaultTax = trim($this->toUtf8($rowTax['Code']));
                        odbc_free_result($rsTaxRate);
                    }
                } else {
                    odbc_free_result($rsTax);
                }

                // 4) Validar documentos base (anti-robo / saldo abierto)
                $baseChecks = [];
                foreach ($productos as $prod) {
                    $bt = (int) ($prod['baseType'] ?? 0);
                    $be = (int) ($prod['baseEntry'] ?? 0);
                    $bl = (isset($prod['baseLine']) && $prod['baseLine'] !== '') ? (int) $prod['baseLine'] : null;

                    if ($bt > 0 && $be > 0) {
                        if ($meta['docCategory'] === 'RES' && $bt === 15) {
                            throw new Exception('Una Factura de Reserva no puede copiarse desde una Entrega (ODLN); solo desde Oferta u Orden de Venta.');
                        }
                        if ($meta['docCategory'] === 'DPM' && !in_array($bt, [23, 17], true)) {
                            throw new Exception('Una Factura de Anticipo solo puede copiarse desde Oferta (OQUT) u Orden de Venta (ORDR).');
                        }
                        $k = "{$bt}:{$be}";
                        if (!isset($baseChecks[$k])) {
                            $baseChecks[$k] = ['type' => $bt, 'entry' => $be, 'lines' => []];
                        }
                        if ($bl !== null) {
                            $baseChecks[$k]['lines'][$bl] = ($baseChecks[$k]['lines'][$bl] ?? 0.0) + (float) ($prod['cantidad'] ?? 0);
                        }
                    }
                }

                foreach ($baseChecks as $bc) {
                    $tMeta = $this->resolveBaseTableMeta($bc['type']);
                    $hdr = $tMeta['header'];
                    $lin = $tMeta['lines'];
                    $be = (int) $bc['entry'];

                    $rsH = @odbc_exec($conn, "SELECT \"DocNum\", \"DocStatus\", \"CANCELED\" FROM \"{$hdr}\" WHERE \"DocEntry\" = {$be} LIMIT 1");
                    $rH = $rsH ? odbc_fetch_array($rsH) : null;
                    if ($rsH) {
                        odbc_free_result($rsH);
                    }

                    if (!$rH) {
                        throw new Exception("El documento base ({$hdr} DocEntry {$be}) ya no existe en SAP.");
                    }
                    if (strtoupper(trim((string) ($rH['CANCELED'] ?? 'N'))) === 'Y') {
                        throw new Exception("El documento base {$tMeta['label']} #{$rH['DocNum']} está CANCELADO en SAP.");
                    }
                    if (trim((string) ($rH['DocStatus'] ?? 'C')) !== 'O') {
                        throw new Exception("El documento base {$tMeta['label']} #{$rH['DocNum']} ya está CERRADO en SAP.");
                    }

                    if (!empty($bc['lines'])) {
                        $inLines = implode(',', array_map('intval', array_keys($bc['lines'])));
                        $rsL = @odbc_exec($conn, "SELECT \"LineNum\", \"ItemCode\", \"LineStatus\", IFNULL(\"OpenQty\", 0) AS \"OpenQty\" FROM \"{$lin}\" WHERE \"DocEntry\" = {$be} AND \"LineNum\" IN ({$inLines})");
                        $openMap = [];
                        if ($rsL) {
                            while ($rl = odbc_fetch_array($rsL)) {
                                $openMap[(int) $rl['LineNum']] = [
                                    'item' => trim($this->toUtf8($rl['ItemCode'] ?? '')),
                                    'status' => trim((string) ($rl['LineStatus'] ?? 'C')),
                                    'open' => (float) ($rl['OpenQty'] ?? 0),
                                ];
                            }
                            odbc_free_result($rsL);
                        }

                        foreach ($bc['lines'] as $ln => $reqQty) {
                            if (!isset($openMap[$ln])) {
                                throw new Exception("La línea {$ln} de {$tMeta['label']} #{$rH['DocNum']} no existe en SAP.");
                            }
                            if ($openMap[$ln]['status'] !== 'O' || $openMap[$ln]['open'] <= 0) {
                                throw new Exception("La partida {$openMap[$ln]['item']} de {$tMeta['label']} #{$rH['DocNum']} ya fue cerrada/facturada en SAP.");
                            }
                            if ($reqQty > ($openMap[$ln]['open'] + 0.0001)) {
                                throw new Exception("Cantidad ({$reqQty}) excede saldo abierto ({$openMap[$ln]['open']}) de {$openMap[$ln]['item']} en {$tMeta['label']} #{$rH['DocNum']}.");
                            }
                        }
                    }
                }

                // 5) Validar saldo disponible de anticipos a aplicar (ODPI)
                $dpmToDrawPayload = [];
                if (in_array($meta['docCategory'], ['INV', 'RES'], true) && !empty($downPayments)) {
                    foreach ($downPayments as $dp) {
                        $dpEntry = (int) ($dp['docEntry'] ?? 0);
                        $amtG = round((float) ($dp['amountGross'] ?? 0), 2);
                        if ($dpEntry <= 0 || $amtG <= 0) {
                            continue;
                        }

                        $rsDp = @odbc_exec($conn, "
                            SELECT \"DocNum\", IFNULL(\"CANCELED\", 'N') AS \"CANCELED\",
                                   IFNULL(\"PaidToDate\", 0) AS \"PaidToDate\",
                                   IFNULL(\"DpmAppl\", 0) AS \"DpmAppl\",
                                   IFNULL(\"DpmApplVat\", 0) AS \"DpmApplVat\"
                            FROM \"ODPI\"
                            WHERE \"DocEntry\" = {$dpEntry}
                            LIMIT 1
                        ");
                        $rDp = $rsDp ? odbc_fetch_array($rsDp) : null;
                        if ($rsDp) {
                            odbc_free_result($rsDp);
                        }

                        if (!$rDp || strtoupper(trim((string) $rDp['CANCELED'])) === 'Y') {
                            throw new Exception("El anticipo (DocEntry {$dpEntry}) no existe o está cancelado en SAP.");
                        }

                        $avail = round((float) $rDp['PaidToDate'] - ((float) $rDp['DpmAppl'] + (float) $rDp['DpmApplVat']), 2);
                        if ($amtG > ($avail + 0.02)) {
                            throw new Exception("El monto a aplicar (\${$amtG}) excede el saldo disponible (\${$avail}) del Anticipo #{$rDp['DocNum']}.");
                        }

                        $dpmToDrawPayload[] = [
                            'DocEntry' => $dpEntry,
                            'GrossAmountToDraw' => $amtG,
                        ];
                    }
                }
            } finally {
                odbc_close($conn);
            }

            // 6) Armar líneas del documento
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
                if (!empty($prod['baseType']) && !empty($prod['baseEntry']) && isset($prod['baseLine']) && $prod['baseLine'] !== '') {
                    $line['BaseType'] = (int) $prod['baseType'];
                    $line['BaseEntry'] = (int) $prod['baseEntry'];
                    $line['BaseLine'] = (int) $prod['baseLine'];
                }

                $docLines[] = $line;
            }

            // 7) Armar cabecera Service Layer
            $usoCFDI = trim((string) ($invoice['usoCFDI'] ?? 'G01'));

            $payload = [
                'CardCode' => (string) $invoice['cardCode'],
                'DocDate' => substr((string) $invoice['fecha'], 0, 10),
                'DocDueDate' => substr((string) $invoice['fechaVencimiento'], 0, 10),
                'TaxDate' => substr((string) $invoice['fechaDocumento'], 0, 10),
                'BPL_IDAssignedToInvoice' => $bplIdSAP,
                'SalesPersonCode' => $slpCode,
                'Comments' => mb_substr((string) ($invoice['observaciones'] ?: "{$meta['shortLabel']} Web #{$invoice['codigo']}"), 0, 254),
                'U_TipoVenta' => (string) ($invoice['tipoVenta'] ?: 'C'),
                'U_RegimenFiscal' => (string) ($invoice['regimenFiscal'] ?? ''),
                'U_Timbrar' => (($invoice['timbrar'] ?? 'Y') === 'N') ? 'N' : 'Y',
                'U_UsoCFDI' => $usoCFDI,
                'U_B1SYS_MainUsage' => $usoCFDI,
                'U_CFDIVersion' => (string) ($invoice['cfdiVersion'] ?: '4.0'),
                'U_MetodoPago' => (string) ($invoice['metodoPago'] ?: 'PUE'),
                'U_Refund' => (($invoice['reembolso'] ?? 'N') === 'Y') ? 'Y' : 'N',
                'U_userName' => mb_substr((string) user()->username, 0, 50),
                'DocumentLines' => $docLines,
            ];

            // Reglas específicas por tipo de documento
            if ($meta['docCategory'] === 'RES') {
                $payload['ReserveInvoice'] = 'tYES';
            } elseif ($meta['docCategory'] === 'INV') {
                $payload['ReserveInvoice'] = 'tNO';
            } elseif ($meta['docCategory'] === 'DPM') {
                $payload['DownPaymentType'] = 'dptInvoice';
                $payload['DownPaymentPercentage'] = (float) ($invoice['dpmPrcnt'] ?: 100);
            }

            if ($seriesSAP > 0) {
                $payload['Series'] = $seriesSAP;
            }
            if ($whsCode !== '') {
                $payload['U_WhsCode'] = $whsCode;
            }
            if (!empty($invoice['namePriceList'])) {
                $payload['U_ListName'] = mb_substr((string) $invoice['namePriceList'], 0, 30);
            }
            if ($ownerCode !== null && $ownerCode > 0) {
                $payload['DocumentsOwner'] = $ownerCode;
            }
            if (!empty($invoice['cntctCode'])) {
                $payload['ContactPersonCode'] = (int) $invoice['cntctCode'];
            }
            if (!empty($invoice['numAtCard'])) {
                $payload['NumAtCard'] = mb_substr((string) $invoice['numAtCard'], 0, 100);
            }
            if (!empty($invoice['moneda'])) {
                $payload['DocCurrency'] = (string) $invoice['moneda'];
            }
            if ($invoice['groupNum'] !== null && $invoice['groupNum'] !== '') {
                $payload['PaymentGroupCode'] = (int) $invoice['groupNum'];
            }
            if (!empty($invoice['paymentMethod'])) {
                $payload['PaymentMethod'] = (string) $invoice['paymentMethod'];
            }
            if (!empty($invoice['proyecto'])) {
                $payload['Project'] = (string) $invoice['proyecto'];
            }
            if ((float) ($invoice['descuentoPrcnt'] ?? 0) > 0) {
                $payload['DiscountPercent'] = (float) $invoice['descuentoPrcnt'];
            }
            if (!empty($invoice['cfdiTipoRel'])) {
                $payload['U_CFDI_TipoRel'] = (string) $invoice['cfdiTipoRel'];
            }
            if (!empty($invoice['cfdiRelUUID'])) {
                $payload['U_CFDI_RelUUID'] = (string) $invoice['cfdiRelUUID'];
            }

            // Factura Global SAT (Periodicidad, Meses, Año)
            if (!empty($invoice['cfdiPeriod'])) {
                $payload['U_B1SYS_CFDiPeriod'] = (string) $invoice['cfdiPeriod'];
            }
            if (!empty($invoice['cfdiMonths'])) {
                $payload['U_B1SYS_CFDiMonths'] = (string) $invoice['cfdiMonths'];
            }
            if (!empty($invoice['cfdiYear'])) {
                $payload['U_B1SYS_CFDiYear'] = (string) $invoice['cfdiYear'];
            }

            // Logística: Destinatario de factura + AddressExtension (C.P. editable sin tocar OCRD)
            if (!empty($invoice['payToCode'])) {
                $payload['PayToCode'] = (string) $invoice['payToCode'];
            }
            if (!empty($invoice['shipToCode'])) {
                $payload['ShipToCode'] = (string) $invoice['shipToCode'];
            }

            $addrExt = [];
            $addrMap = [
                'billStreet' => 'BillToStreet',
                'billStreetNo' => 'BillToStreetNo',
                'billBlock' => 'BillToBlock',
                'billCity' => 'BillToCity',
                'billZipCode' => 'BillToZipCode',
                'billCounty' => 'BillToCounty',
                'billState' => 'BillToState',
                'billCountry' => 'BillToCountry',
                'billBuilding' => 'BillToBuilding',
            ];
            foreach ($addrMap as $localCol => $slProp) {
                $val = trim((string) ($invoice[$localCol] ?? ''));
                if ($val !== '') {
                    $addrExt[$slProp] = $val;
                }
            }
            if (!empty($addrExt)) {
                $payload['AddressExtension'] = $addrExt;
            }

            // Anticipos aplicados (DownPaymentsToDraw)
            if (!empty($dpmToDrawPayload)) {
                $payload['DownPaymentsToDraw'] = $dpmToDrawPayload;
            }

            // 8) Enviar a SAP Service Layer (Invoices / DownPayments / CreditNotes)
            $sapRes = $this->requestServiceLayer($idEmpresa, 'POST', $meta['slEndpoint'], $payload);
            $docEntry = (int) ($sapRes['DocEntry'] ?? 0);
            $docNum = (int) ($sapRes['DocNum'] ?? $docEntry);

            $this->invoicesModel->update($idInvoice, [
                'bplIdSAP' => $bplIdSAP,
                'seriesSAP' => $seriesSAP ?: ($invoice['seriesSAP'] ?? null),
                'whsCode' => $whsCode,
                'slpCodeSAP' => $slpCode,
                'ownerCodeSAP' => $ownerCode,
                'sapDocEntry' => $docEntry,
                'sapDocNum' => $docNum,
                'sapSynced' => 1,
                'status' => 'ABI',
                'updated_by' => (int) user()->id,
            ]);

            $this->invoiceLogModel->record([
                'idInvoice' => $idInvoice,
                'uuidInvoice' => $invoice['UUID'] ?? null,
                'sapObjType' => $meta['sapObjType'],
                'sapDocEntry' => $docEntry,
                'sapDocNum' => $docNum,
                'action' => 'SEND_SAP',
                'description' => "{$meta['label']} creada en SAP ({$meta['slEndpoint']} DocNum: {$docNum}, DocEntry: {$docEntry}, C.P.: {$invoice['billZipCode']})",
                'payload' => $payload,
            ]);

            $this->registrarBitacora(
                    "{$meta['label']} #{$invoice['codigo']} enviada a SAP -> DocNum {$docNum}",
                    (string) user()->username,
                    'INVOICES_SAP',
                    $idInvoice
            );

            return $this->response->setJSON([
                        'error' => false,
                        'message' => "{$meta['label']} creada en SAP exitosamente (DocNum: {$docNum}).",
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
    // 10. REFRESCO DE TIMBRADO SAT EN VIVO, LOG DE MODIFICACIONES Y MAPA RELACIONES
    // =========================================================================

    public function refreshTimbradoAjax() {
        try {
            $idInvoice = (int) ($this->request->getPost('idInvoice') ?? 0);
            $invoice = $this->invoicesModel->find($idInvoice);

            if (!$invoice) {
                throw new Exception('Documento no encontrado.');
            }
            if ((int) ($invoice['sapSynced'] ?? 0) !== 1 || (int) ($invoice['sapDocEntry'] ?? 0) <= 0) {
                throw new Exception('Este documento aún es borrador local y no ha sido enviado a SAP.');
            }

            $meta = $this->normalizeDocCategory($invoice['docCategory'] ?? 'INV');
            $idEmpresa = (int) ($invoice['idEmpresa'] ?? 1);
            $docEntry = (int) $invoice['sapDocEntry'];
            $tbl = $meta['sapTable'];
            $addrTbl = substr($tbl, 1) . '12'; // INV12, DPI12, RIN12

            $live = null;
            $conn = $this->connectODBC($idEmpresa);
            try {
                $sql = "
                    SELECT
                        T0.\"DocEntry\",
                        T0.\"DocNum\",
                        T0.\"DocStatus\",
                        IFNULL(T0.\"CANCELED\", 'N') AS \"CANCELED\",
                        IFNULL(T0.\"DocTotal\", 0) AS \"DocTotal\",
                        IFNULL(T0.\"PaidToDate\", 0) AS \"PaidToDate\",
                        IFNULL(T0.\"U_Status\", '') AS \"U_Status\",
                        IFNULL(T0.\"U_FolioFiscal\", '') AS \"U_FolioFiscal\",
                        IFNULL(T0.\"U_ArchivoXML\", '') AS \"U_ArchivoXML\",
                        IFNULL(T0.\"U_ArchivoPDF\", '') AS \"U_ArchivoPDF\",
                        IFNULL(T0.\"U_Error\", '') AS \"U_Error\",
                        IFNULL(A.\"ZipCodeB\", '') AS \"ZipCodeB\"
                    FROM \"{$tbl}\" T0
                    LEFT JOIN \"{$addrTbl}\" A ON A.\"DocEntry\" = T0.\"DocEntry\"
                    WHERE T0.\"DocEntry\" = {$docEntry}
                    LIMIT 1
                ";
                $rs = odbc_exec($conn, $sql);
                if ($rs && ($row = odbc_fetch_array($rs))) {
                    $live = [
                        'docNum' => (int) ($row['DocNum'] ?? $invoice['sapDocNum']),
                        'docStatus' => trim((string) ($row['DocStatus'] ?? 'O')),
                        'canceled' => strtoupper(trim((string) ($row['CANCELED'] ?? 'N'))),
                        'docTotal' => (float) ($row['DocTotal'] ?? 0),
                        'paidToDate' => (float) ($row['PaidToDate'] ?? 0),
                        'sapUStatus' => trim($this->toUtf8($row['U_Status'] ?? '')),
                        'folioFiscal' => trim($this->toUtf8($row['U_FolioFiscal'] ?? '')),
                        'archivoXML' => trim($this->toUtf8($row['U_ArchivoXML'] ?? '')),
                        'archivoPDF' => trim($this->toUtf8($row['U_ArchivoPDF'] ?? '')),
                        'errorTimbrado' => trim($this->toUtf8($row['U_Error'] ?? '')),
                        'zipCodeSAP' => trim($this->toUtf8($row['ZipCodeB'] ?? '')),
                    ];
                    odbc_free_result($rs);
                }
            } finally {
                odbc_close($conn);
            }

            if (!$live) {
                throw new Exception("No se encontró el registro DocEntry {$docEntry} en {$tbl} de SAP.");
            }

            $newStatus = 'ABI';
            if ($live['canceled'] === 'Y') {
                $newStatus = 'CAN';
            } elseif ($live['errorTimbrado'] !== '' && $live['folioFiscal'] === '') {
                $newStatus = 'ERR';
            } elseif ($live['docStatus'] === 'C') {
                $newStatus = ($live['paidToDate'] >= ($live['docTotal'] - 0.01) && $live['docTotal'] > 0) ? 'PAG' : 'CER';
            } elseif ($live['folioFiscal'] !== '') {
                $newStatus = 'TIM';
            }

            $prevFolio = trim((string) ($invoice['folioFiscal'] ?? ''));
            $prevError = trim((string) ($invoice['errorTimbrado'] ?? ''));

            $updateData = [
                'status' => $newStatus,
                'folioFiscal' => $live['folioFiscal'] !== '' ? $live['folioFiscal'] : null,
                'archivoXML' => $live['archivoXML'] !== '' ? $live['archivoXML'] : null,
                'archivoPDF' => $live['archivoPDF'] !== '' ? $live['archivoPDF'] : null,
                'errorTimbrado' => $live['errorTimbrado'] !== '' ? $live['errorTimbrado'] : null,
            ];
            if ($live['zipCodeSAP'] !== '') {
                $updateData['billZipCode'] = $live['zipCodeSAP'];
            }

            $this->invoicesModel->update($idInvoice, $updateData);

            if ($live['folioFiscal'] !== '' && $live['folioFiscal'] !== $prevFolio) {
                $this->invoiceLogModel->record([
                    'idInvoice' => $idInvoice,
                    'uuidInvoice' => $invoice['UUID'] ?? null,
                    'sapObjType' => $meta['sapObjType'],
                    'sapDocEntry' => $docEntry,
                    'sapDocNum' => $live['docNum'],
                    'action' => 'TIMBRADO_OK',
                    'description' => "CFDI timbrado en SAP. UUID: {$live['folioFiscal']}",
                ]);
            } elseif ($live['errorTimbrado'] !== '' && $live['errorTimbrado'] !== $prevError) {
                $this->invoiceLogModel->record([
                    'idInvoice' => $idInvoice,
                    'uuidInvoice' => $invoice['UUID'] ?? null,
                    'sapObjType' => $meta['sapObjType'],
                    'sapDocEntry' => $docEntry,
                    'sapDocNum' => $live['docNum'],
                    'action' => 'TIMBRADO_ERR',
                    'description' => "Error de timbrado reportado por SAP/PAC: {$live['errorTimbrado']}",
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

    public function getInvoiceLogsAjax() {
        try {
            $idInvoice = (int) ($this->request->getPost('idInvoice') ?? 0);
            if ($idInvoice <= 0) {
                throw new Exception('ID de documento requerido.');
            }

            $rows = $this->invoiceLogModel
                    ->where('idInvoice', $idInvoice)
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
            $idInvoice = (int) ($this->request->getPost('idInvoice') ?? 0);
            $invoice = $this->invoicesModel->find($idInvoice);

            if (!$invoice) {
                throw new Exception('Documento no encontrado.');
            }

            $meta = $this->normalizeDocCategory($invoice['docCategory'] ?? 'INV');
            $objType = (int) $meta['sapObjType'];
            $docEntry = (int) ($invoice['sapDocEntry'] ?? 0);

            $map = [
                'upstream' => [],
                'downPayments' => [],
                'current' => [
                    'objType' => $objType,
                    'label' => $meta['label'],
                    'docEntry' => $docEntry,
                    'docNum' => (int) ($invoice['sapDocNum'] ?: $invoice['codigo']),
                    'seriesName' => (string) ($invoice['seriesName'] ?? ''),
                    'docDate' => substr((string) ($invoice['fecha'] ?? ''), 0, 10),
                    'docTotal' => (float) ($invoice['total'] ?? 0),
                    'paidToDate' => 0.0,
                    'status' => (string) ($invoice['status'] ?? 'BOR'),
                    'folioFiscal' => (string) ($invoice['folioFiscal'] ?? ''),
                    'sapSynced' => (int) ($invoice['sapSynced'] ?? 0),
                ],
                'downstream' => [],
                'payments' => [],
            ];

            if ((int) ($invoice['sapSynced'] ?? 0) !== 1 || $docEntry <= 0) {
                if (!empty($invoice['baseType']) && !empty($invoice['baseEntry'])) {
                    $bMeta = $this->resolveSapDocMeta((int) $invoice['baseType']);
                    $map['upstream'][] = [
                        'objType' => (int) $invoice['baseType'],
                        'label' => $bMeta ? $bMeta['label'] : 'Documento Base',
                        'docEntry' => (int) $invoice['baseEntry'],
                        'docNum' => (string) ($invoice['baseDocNum'] ?? ''),
                        'docDate' => '',
                        'docTotal' => 0.0,
                        'status' => 'O',
                        'canceled' => 'N',
                    ];
                }

                return $this->response->setJSON([
                            'error' => false,
                            'map' => $map,
                            'token' => csrf_hash(),
                ]);
            }

            $idEmpresa = (int) ($invoice['idEmpresa'] ?? 1);
            $conn = $this->connectODBC($idEmpresa);
            try {
                // 1) Cabecera actual desde SAP
                $curRow = $this->fetchSingleSapHeader($conn, $objType, $docEntry);
                if ($curRow) {
                    $map['current']['docNum'] = $curRow['docNum'];
                    $map['current']['docDate'] = $curRow['docDate'];
                    $map['current']['docTotal'] = $curRow['docTotal'];
                    $map['current']['paidToDate'] = $curRow['paidToDate'];
                    $map['current']['status'] = $curRow['canceled'] === 'Y' ? 'CAN' : ($curRow['status'] === 'C' ? 'CER' : 'ABI');
                    $map['current']['folioFiscal'] = $curRow['folioFiscal'];
                }

                // 2) Documentos BASE hacia atrás (hasta 3 niveles)
                $visitedUp = ["{$objType}:{$docEntry}" => true];
                $queue = [['objType' => $objType, 'docEntry' => $docEntry, 'depth' => 0]];

                while (!empty($queue)) {
                    $node = array_shift($queue);
                    if ($node['depth'] >= 3) {
                        continue;
                    }
                    $nMeta = $this->resolveSapDocMeta($node['objType']);
                    if (!$nMeta || empty($nMeta['lines'])) {
                        continue;
                    }

                    $rsBase = @odbc_exec($conn, "
                        SELECT DISTINCT \"BaseType\", \"BaseEntry\"
                        FROM \"{$nMeta['lines']}\"
                        WHERE \"DocEntry\" = {$node['docEntry']}
                          AND \"BaseType\" IN (23, 17, 15, 13, 203)
                          AND IFNULL(\"BaseEntry\", 0) > 0
                    ");
                    if ($rsBase) {
                        while ($rb = odbc_fetch_array($rsBase)) {
                            $bt = (int) ($rb['BaseType'] ?? 0);
                            $be = (int) ($rb['BaseEntry'] ?? 0);
                            $key = "{$bt}:{$be}";
                            if ($bt > 0 && $be > 0 && !isset($visitedUp[$key])) {
                                $visitedUp[$key] = true;
                                $hdrBase = $this->fetchSingleSapHeader($conn, $bt, $be);
                                if ($hdrBase) {
                                    $hdrBase['depth'] = $node['depth'] + 1;
                                    $map['upstream'][] = $hdrBase;
                                    $queue[] = ['objType' => $bt, 'docEntry' => $be, 'depth' => $node['depth'] + 1];
                                }
                            }
                        }
                        odbc_free_result($rsBase);
                    }
                }
                usort($map['upstream'], fn($a, $b) => ($b['depth'] ?? 0) <=> ($a['depth'] ?? 0));

                // 3) Anticipos aplicados en esta factura (INV9 -> ODPI)
                if ($objType === 13) {
                    $rsInv9 = @odbc_exec($conn, "
                        SELECT T0.\"BaseAbs\", SUM(IFNULL(T0.\"DrawnSum\", 0) + IFNULL(T0.\"Vat\", 0)) AS \"AppliedGross\"
                        FROM \"INV9\" T0
                        WHERE T0.\"DocEntry\" = {$docEntry}
                          AND IFNULL(T0.\"BaseAbs\", 0) > 0
                        GROUP BY T0.\"BaseAbs\"
                    ");
                    if ($rsInv9) {
                        while ($r9 = odbc_fetch_array($rsInv9)) {
                            $dpEntry = (int) ($r9['BaseAbs'] ?? 0);
                            if ($dpEntry > 0) {
                                $dpHdr = $this->fetchSingleSapHeader($conn, 203, $dpEntry);
                                if ($dpHdr) {
                                    $dpHdr['appliedAmount'] = round((float) ($r9['AppliedGross'] ?? 0), 2);
                                    $map['downPayments'][] = $dpHdr;
                                }
                            }
                        }
                        odbc_free_result($rsInv9);
                    }
                }

                // 4) Documentos DESTINO hacia adelante
                $targetDefs = [];
                if ($objType === 13) {
                    $targetDefs = [
                        ['objType' => 15, 'header' => 'ODLN', 'lines' => 'DLN1', 'label' => 'Entrega'],
                        ['objType' => 14, 'header' => 'ORIN', 'lines' => 'RIN1', 'label' => 'Nota de Crédito'],
                    ];
                } elseif ($objType === 203) {
                    $targetDefs = [
                        ['objType' => 14, 'header' => 'ORIN', 'lines' => 'RIN1', 'label' => 'Nota de Crédito'],
                    ];

                    $rsDrawn = @odbc_exec($conn, "
                        SELECT DISTINCT T0.\"DocEntry\"
                        FROM \"INV9\" T0
                        WHERE T0.\"BaseAbs\" = {$docEntry}
                    ");
                    if ($rsDrawn) {
                        while ($rd = odbc_fetch_array($rsDrawn)) {
                            $invDe = (int) ($rd['DocEntry'] ?? 0);
                            if ($invDe > 0) {
                                $invHdr = $this->fetchSingleSapHeader($conn, 13, $invDe);
                                if ($invHdr) {
                                    $invHdr['relationNote'] = 'Anticipo aplicado';
                                    $map['downstream'][] = $invHdr;
                                }
                            }
                        }
                        odbc_free_result($rsDrawn);
                    }
                }

                foreach ($targetDefs as $td) {
                    $rsT = @odbc_exec($conn, "
                        SELECT DISTINCT L.\"DocEntry\"
                        FROM \"{$td['lines']}\" L
                        WHERE L.\"BaseType\" = {$objType}
                          AND L.\"BaseEntry\" = {$docEntry}
                    ");
                    if ($rsT) {
                        while ($rt = odbc_fetch_array($rsT)) {
                            $tDe = (int) ($rt['DocEntry'] ?? 0);
                            if ($tDe > 0) {
                                $tHdr = $this->fetchSingleSapHeader($conn, $td['objType'], $tDe);
                                if ($tHdr) {
                                    $map['downstream'][] = $tHdr;
                                }
                            }
                        }
                        odbc_free_result($rsT);
                    }
                }

                // 5) Pagos Recibidos ligados (ORCT / RCT2)
                $rsPay = @odbc_exec($conn, "
                    SELECT
                        H.\"DocEntry\",
                        H.\"DocNum\",
                        TO_VARCHAR(H.\"DocDate\", 'YYYY-MM-DD') AS \"DocDate\",
                        IFNULL(H.\"DocCurr\", 'MXP') AS \"DocCurr\",
                        IFNULL(H.\"Canceled\", 'N') AS \"Canceled\",
                        SUM(IFNULL(R.\"SumApplied\", 0)) AS \"SumApplied\",
                        IFNULL(H.\"U_FolioFiscal\", '') AS \"FolioFiscal\"
                    FROM \"RCT2\" R
                    INNER JOIN \"ORCT\" H ON H.\"DocEntry\" = R.\"DocNum\"
                    WHERE R.\"InvType\" = '{$objType}'
                      AND R.\"DocEntry\" = {$docEntry}
                    GROUP BY H.\"DocEntry\", H.\"DocNum\", H.\"DocDate\", H.\"DocCurr\", H.\"Canceled\", H.\"U_FolioFiscal\"
                    ORDER BY H.\"DocEntry\" ASC
                ");
                if ($rsPay) {
                    while ($rp = odbc_fetch_array($rsPay)) {
                        $map['payments'][] = [
                            'objType' => 24,
                            'label' => 'Pago Recibido (REP)',
                            'docEntry' => (int) ($rp['DocEntry'] ?? 0),
                            'docNum' => (int) ($rp['DocNum'] ?? 0),
                            'docDate' => trim((string) ($rp['DocDate'] ?? '')),
                            'currency' => trim($this->toUtf8($rp['DocCurr'] ?? 'MXP')),
                            'sumApplied' => round((float) ($rp['SumApplied'] ?? 0), 2),
                            'canceled' => strtoupper(trim((string) ($rp['Canceled'] ?? 'N'))),
                            'folioFiscal' => trim($this->toUtf8($rp['FolioFiscal'] ?? '')),
                        ];
                    }
                    odbc_free_result($rsPay);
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

    protected function resolveSapDocMeta(int $objType): ?array {
        $defs = [
            23 => ['header' => 'OQUT', 'lines' => 'QUT1', 'label' => 'Oferta de Venta', 'hasFiscal' => false],
            17 => ['header' => 'ORDR', 'lines' => 'RDR1', 'label' => 'Orden de Venta', 'hasFiscal' => false],
            15 => ['header' => 'ODLN', 'lines' => 'DLN1', 'label' => 'Entrega', 'hasFiscal' => false],
            13 => ['header' => 'OINV', 'lines' => 'INV1', 'label' => 'Factura de Deudores', 'hasFiscal' => true],
            203 => ['header' => 'ODPI', 'lines' => 'DPI1', 'label' => 'Factura de Anticipo', 'hasFiscal' => true],
            14 => ['header' => 'ORIN', 'lines' => 'RIN1', 'label' => 'Nota de Crédito', 'hasFiscal' => true],
        ];

        return $defs[$objType] ?? null;
    }

    protected function fetchSingleSapHeader($conn, int $objType, int $docEntry): ?array {
        $meta = $this->resolveSapDocMeta($objType);
        if (!$meta) {
            return null;
        }

        $hdr = $meta['header'];
        $fiscalCols = $meta['hasFiscal'] ? ", IFNULL(T0.\"PaidToDate\", 0) AS \"PaidToDate\", IFNULL(T0.\"U_FolioFiscal\", '') AS \"FolioFiscal\" " : ", 0 AS \"PaidToDate\", '' AS \"FolioFiscal\" ";
        $reserveCol = ($objType === 13) ? ", IFNULL(T0.\"isIns\", 'N') AS \"isIns\" " : ", 'N' AS \"isIns\" ";

        $rs = @odbc_exec($conn, "
            SELECT
                T0.\"DocEntry\",
                T0.\"DocNum\",
                TO_VARCHAR(T0.\"DocDate\", 'YYYY-MM-DD') AS \"DocDate\",
                T0.\"DocStatus\",
                IFNULL(T0.\"CANCELED\", 'N') AS \"CANCELED\",
                IFNULL(T0.\"DocTotal\", 0) AS \"DocTotal\",
                IFNULL(S.\"SeriesName\", '') AS \"SeriesName\"
                {$fiscalCols}
                {$reserveCol}
            FROM \"{$hdr}\" T0
            LEFT JOIN \"NNM1\" S ON S.\"Series\" = T0.\"Series\"
            WHERE T0.\"DocEntry\" = {$docEntry}
            LIMIT 1
        ");

        $r = $rs ? odbc_fetch_array($rs) : null;
        if ($rs) {
            odbc_free_result($rs);
        }
        if (!$r) {
            return null;
        }

        $label = $meta['label'];
        if ($objType === 13 && strtoupper(trim((string) ($r['isIns'] ?? 'N'))) === 'Y') {
            $label = 'Factura de Reserva';
        }

        return [
            'objType' => $objType,
            'label' => $label,
            'docEntry' => (int) ($r['DocEntry'] ?? $docEntry),
            'docNum' => (int) ($r['DocNum'] ?? 0),
            'seriesName' => trim($this->toUtf8($r['SeriesName'] ?? '')),
            'docDate' => trim((string) ($r['DocDate'] ?? '')),
            'status' => trim((string) ($r['DocStatus'] ?? 'O')),
            'canceled' => strtoupper(trim((string) ($r['CANCELED'] ?? 'N'))),
            'docTotal' => round((float) ($r['DocTotal'] ?? 0), 2),
            'paidToDate' => round((float) ($r['PaidToDate'] ?? 0), 2),
            'folioFiscal' => trim($this->toUtf8($r['FolioFiscal'] ?? '')),
        ];
    }

    // =========================================================================
    // 11. IMPRESIÓN PDF CFDI (TCPDF + PLANTILLA EN WRITABLE)
    // =========================================================================

    private function imagenParaTcpdf(string $path): string {
        $path = trim($path);
        if ($path === '') {
            return '';
        }

        if (str_starts_with($path, '@')) {
            return $path;
        }

        if (preg_match('/^data:image\/[a-zA-Z0-9.+-]+;base64,(.+)$/s', $path, $m)) {
            return '@' . trim($m[1]);
        }

        $rel = ltrim($path, '/\\');
        $candidatos = [
            $path,
            rtrim(ROOTPATH, '/\\') . DIRECTORY_SEPARATOR . $rel,
            rtrim(FCPATH, '/\\') . DIRECTORY_SEPARATOR . $rel,
            rtrim(WRITEPATH, '/\\') . DIRECTORY_SEPARATOR . $rel,
        ];

        $archivoValido = '';
        foreach ($candidatos as $candidato) {
            if (is_file($candidato) && is_readable($candidato)) {
                $archivoValido = $candidato;
                break;
            }
        }

        if ($archivoValido === '') {
            return '';
        }

        $bin = @file_get_contents($archivoValido);
        if ($bin === false || $bin === '') {
            return '';
        }

        // Aplanar imagen con GD sobre fondo blanco para máxima compatibilidad con TCPDF
        if (function_exists('imagecreatefromstring') && function_exists('imagejpeg')) {
            $img = @imagecreatefromstring($bin);
            if ($img !== false) {
                $w = imagesx($img);
                $h = imagesy($img);
                $flat = imagecreatetruecolor($w, $h);
                if ($flat !== false) {
                    $blanco = imagecolorallocate($flat, 255, 255, 255);
                    imagefilledrectangle($flat, 0, 0, $w, $h, $blanco);
                    imagecopy($flat, $img, 0, 0, 0, 0, $w, $h);

                    ob_start();
                    imagejpeg($flat, null, 92);
                    $jpgBin = ob_get_clean();

                    imagedestroy($flat);
                    imagedestroy($img);

                    if (is_string($jpgBin) && $jpgBin !== '') {
                        return '@' . base64_encode($jpgBin);
                    }
                } else {
                    imagedestroy($img);
                }
            }
        }

        return '@' . base64_encode($bin);
    }

    private function generarQrSatHtml(
            string $uuid,
            string $rfcEmisor,
            string $rfcReceptor,
            float $total,
            string $selloCFD,
            string $cacheKey
    ): string {
        $urlSat = sprintf(
                'https://verificacfdi.facturaelectronica.sat.gob.mx/default.aspx?id=%s&re=%s&rr=%s&tt=%s&fe=%s',
                rawurlencode(trim($uuid)),
                rawurlencode(trim($rfcEmisor)),
                rawurlencode(trim($rfcReceptor)),
                number_format($total, 6, '.', ''),
                rawurlencode(substr(trim($selloCFD), -8))
        );

        try {
            if (class_exists('\TCPDF2DBarcode')) {
                $barcode = new \TCPDF2DBarcode($urlSat, 'QRCODE,M');
                $pngData = $barcode->getBarcodePngData(4, 4, [0, 0, 0]);

                if ($pngData instanceof \Imagick) {
                    $pngData = $pngData->getImageBlob();
                }

                if (is_string($pngData) && $pngData !== '') {
                    return '<img src="@' . base64_encode($pngData) . '" width="96" height="96">';
                }
            }
        } catch (Throwable $e) {
            log_message('error', 'Error generando QR con TCPDF2DBarcode: ' . $e->getMessage());
        }

        if (method_exists($this, 'generarQrSatTemp')) {
            $qrPath = (string) $this->generarQrSatTemp($uuid, $rfcEmisor, $rfcReceptor, $total, $selloCFD, $cacheKey);
            $qrSrc = $this->imagenParaTcpdf($qrPath);
            if ($qrSrc !== '') {
                return '<img src="' . $qrSrc . '" width="96" height="96">';
            }
        }

        return '';
    }

    /**
     * Genera el binario PDF CFDI en memoria para reutilizar en impresión y envío por correo.
     */
    protected function buildInvoicePdfBinary(array $invoice): array {
        $templateHtml = $this->cargarPlantillaFactura('factura_cfdi.html');
        if ($templateHtml === '') {
            throw new Exception('No se encontró writable/templates/invoices_sap/factura_cfdi.html.');
        }

        $idEmpresa = (int) ($invoice['idEmpresa'] ?? 1);
        $docEntry = (int) $invoice['sapDocEntry'];
        $meta = $this->normalizeDocCategory($invoice['docCategory'] ?? 'INV');

        $printData = $this->fetchInvoicePrintData($idEmpresa, $docEntry, $meta);
        $hdr = $printData['header'];
        $lines = $printData['lines'];
        $emisor = $printData['emisor'];

        // Logo corporativo compatible con TCPDF
        $datosEmpresa = $this->empresa->find($idEmpresa) ?: $this->empresa->first();
        $rutasLogo = [
            ROOTPATH . 'writable/templates/invoices_sap/logoReportes.png',
            ROOTPATH . 'writable/templates/vales/logoReportes.png',
            ROOTPATH . 'writable/templates/quotes/logoReportes.png',
            ROOTPATH . 'public/img/logoReportes.png',
            ROOTPATH . 'public/images/logoReportes.png',
        ];
        if (!empty($datosEmpresa['logo'])) {
            array_unshift($rutasLogo, ROOTPATH . 'public/images/logo/' . ltrim((string) $datosEmpresa['logo'], '/\\'));
        }

        $logoPath = $this->prepararImagenFacturaTCPDF($rutasLogo, 'pdf_inv_logo_' . $idEmpresa);
        $logoSrc = $this->imagenParaTcpdf((string) $logoPath);

        if ($logoSrc === '') {
            foreach ($rutasLogo as $rutaCandidata) {
                $logoSrc = $this->imagenParaTcpdf($rutaCandidata);
                if ($logoSrc !== '') {
                    break;
                }
            }
        }
        $logoHtml = $logoSrc !== '' ? '<img src="' . $logoSrc . '" width="120">' : '';

        // Determinar moneda y montos (local vs extranjera)
        $isForeign = ($hdr['curSource'] === 'C' && strtoupper($hdr['docCur']) !== strtoupper($emisor['mainCurrency']));
        $monedaIso = $hdr['isoCurr'] ?: ($hdr['docCur'] ?: 'MXN');
        $docTotal = $isForeign ? $hdr['docTotalFC'] : $hdr['docTotal'];
        $wtSum = $hdr['wtSum'];

        // Construir filas de partidas
        $filasPartidas = '';
        $subTotalSum = 0.0;
        $ivaSum = 0.0;
        $proyectos = [];

        foreach ($lines as $ln) {
            $importeLinea = $isForeign ? $ln['totalFrgn'] : $ln['lineTotal'];
            $ivaLinea = $isForeign ? $ln['vatSumFrgn'] : $ln['vatSum'];
            $subTotalSum += $importeLinea;
            $ivaSum += $ivaLinea;

            if ($ln['project'] !== '' && !in_array($ln['project'], $proyectos, true)) {
                $proyectos[] = $ln['project'];
            }

            $descExtra = $ln['text'] !== '' ? '<br><span style="font-size:6.8pt; color:#444444;">' . nl2br(esc($ln['text'])) . '</span>' : '';

            $filasPartidas .= '<tr>'
                    . '<td style="width:11%; text-align:center;">' . esc($ln['ncmCode'] ?: $ln['itemCode']) . '</td>'
                    . '<td style="width:8%; text-align:right;">' . number_format($ln['quantity'], 2) . '</td>'
                    . '<td style="width:9%; text-align:center;">' . esc($ln['uomCode'] ?: 'PZA') . '</td>'
                    . '<td style="width:41%;">' . esc($ln['dscription']) . $descExtra . '</td>'
                    . '<td style="width:7%; text-align:right;">' . number_format($ln['vatPrcnt'], 0) . '%</td>'
                    . '<td style="width:11%; text-align:right;">$' . number_format($ln['price'], 2) . '</td>'
                    . '<td style="width:13%; text-align:right;">$' . number_format($importeLinea, 2) . '</td>'
                    . '</tr>';
        }

        // Totales
        $filasTotales = '<tr><td class="tot-label">Subtotal:</td><td class="text-right">$' . number_format($subTotalSum, 2) . '</td></tr>'
                . '<tr><td class="tot-label">I.V.A.:</td><td class="text-right">$' . number_format($ivaSum, 2) . '</td></tr>';

        if ($wtSum > 0) {
            $filasTotales .= '<tr><td class="tot-label">Retención:</td><td class="text-right">-$' . number_format($wtSum, 2) . '</td></tr>';
        }
        $filasTotales .= '<tr class="tot-grand"><td class="tot-label">Total (' . esc($monedaIso) . '):</td><td class="text-right">$' . number_format($docTotal, 2) . '</td></tr>';

        // Bloque CFDI Relacionados
        $bloqueDocsRel = '';
        if ($hdr['cfdiRelUUID'] !== '' || $hdr['cfdiTipoRel'] !== '') {
            $bloqueDocsRel = '<div class="docs-rel-box">'
                    . '<strong>CFDI Relacionados</strong> &nbsp;|&nbsp; '
                    . '<strong>Tipo Relación:</strong> ' . esc($hdr['cfdiTipoRel'] ?: '-')
                    . ' &nbsp;|&nbsp; <strong>UUID:</strong> ' . esc($hdr['cfdiRelUUID'] ?: '-')
                    . '</div>';
        }

        // Código QR SAT CFDI 4.0
        $qrHtml = '';
        if ($hdr['folioFiscal'] !== '') {
            $qrHtml = $this->generarQrSatHtml(
                    (string) $hdr['folioFiscal'],
                    (string) $emisor['rfc'],
                    (string) $hdr['rfcReceptor'],
                    (float) $docTotal,
                    (string) $hdr['selloCFD'],
                    'qr_inv_' . $idEmpresa . '_' . $docEntry
            );
        }

        $tituloDoc = strtoupper($meta['label']);
        if ($meta['docCategory'] === 'INV') {
            $tituloDoc = 'FACTURA';
        } elseif ($meta['docCategory'] === 'RES') {
            $tituloDoc = 'FACTURA DE RESERVA';
        } elseif ($meta['docCategory'] === 'DPM') {
            $tituloDoc = 'FACTURA DE ANTICIPO';
        } elseif ($meta['docCategory'] === 'CN') {
            $tituloDoc = 'NOTA DE CRÉDITO';
        }

        $serieFolio = ($hdr['seriesName'] !== '' ? ($hdr['seriesName'] . '-') : '') . $hdr['docNum'];

        $reemplazos = [
            '{{TOOLBAR_IMPRESION}}' => '',
            '{{LOGO_IMG}}' => $logoHtml,
            '{{EMISOR_NOMBRE}}' => esc($emisor['nombre']),
            '{{EMISOR_RFC}}' => esc($emisor['rfc']),
            '{{EMISOR_CALLE}}' => esc(trim($emisor['street'] . ' ' . $emisor['streetNo'])),
            '{{EMISOR_CIUDAD_LINEA}}' => esc(trim($emisor['city'] . ', C.P. ' . $emisor['zipCode'] . ', ' . $emisor['state'] . ', ' . $emisor['country'])),
            '{{EMISOR_TEL}}' => esc($emisor['phone']),
            '{{LUGAR_EXPEDICION}}' => esc(trim($hdr['bplCity'] . ', C.P. ' . $hdr['bplZipCode'])),
            '{{TITULO_DOC}}' => esc($tituloDoc),
            '{{FOLIO_FISCAL}}' => esc($hdr['folioFiscal'] ?: 'SIN TIMBRAR'),
            '{{FECHA_EMISION}}' => esc($hdr['taxDate']),
            '{{ETIQUETA_FOLIO}}' => esc($tituloDoc),
            '{{SERIE_FOLIO}}' => esc($serieFolio),
            '{{FECHA_VENCIMIENTO}}' => esc($hdr['docDueDate']),
            '{{RECEPTOR_CODIGO}}' => esc($hdr['cardCode']),
            '{{RECEPTOR_NOMBRE}}' => esc($hdr['cardName']),
            '{{RECEPTOR_RFC}}' => esc($hdr['rfcReceptor']),
            '{{RECEPTOR_CALLE}}' => esc(trim($hdr['streetB'] . ' ' . $hdr['streetNoB'])),
            '{{RECEPTOR_COLONIA}}' => esc($hdr['blockB']),
            '{{RECEPTOR_CIUDAD}}' => esc($hdr['cityB']),
            '{{RECEPTOR_ESTADO}}' => esc($hdr['stateNameB']),
            '{{RECEPTOR_CP}}' => esc($hdr['zipCodeB']),
            '{{USO_CFDI}}' => esc($hdr['usoCFDI']),
            '{{REGIMEN_FISCAL}}' => esc(trim($hdr['regimenFiscal'] . ($hdr['regimenNombre'] !== '' ? ' - ' . $hdr['regimenNombre'] : ''))),
            '{{FORMA_PAGO}}' => esc($hdr['peyMethod']),
            '{{METODO_PAGO}}' => esc($hdr['metodoPago'] ?: ($invoice['metodoPago'] ?? 'PUE')),
            '{{CONDICION_PAGO}}' => esc($hdr['pymntGroup']),
            '{{CERT_SAT}}' => esc($hdr['certSAT']),
            '{{CERT_EMISOR}}' => esc($hdr['certEmisor']),
            '{{FECHA_TIMBRADO}}' => esc($hdr['fechaTimbrado']),
            '{{PROYECTO}}' => esc(!empty($proyectos) ? implode(', ', $proyectos) : ($invoice['proyecto'] ?? '-')),
            '{{FILAS_PARTIDAS}}' => $filasPartidas,
            '{{OBSERVACIONES}}' => nl2br(esc($hdr['comments'])),
            '{{FILAS_TOTALES}}' => $filasTotales,
            '{{BLOQUE_DOCS_REL}}' => $bloqueDocsRel,
            '{{IMPORTE_LETRA}}' => esc($this->montoALetra($docTotal, $monedaIso)),
            '{{MONEDA_ISO}}' => esc($monedaIso),
            '{{QR_IMG}}' => $qrHtml,
            '{{SELLO_CFD}}' => esc($hdr['selloCFD']),
            '{{SELLO_SAT}}' => esc($hdr['selloSAT']),
            '{{CADENA_ORIGINAL}}' => esc($hdr['cadenaOriginal']),
            '{{LEYENDA_LEGAL}}' => 'Este documento es una representación impresa de un CFDI.',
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

        $fileName = preg_replace('/[^A-Za-z0-9_\-]/', '_', $meta['docCategory'] . '_' . $serieFolio) . '.pdf';
        $pdfBinary = $pdf->Output($fileName, 'S');

        return [
            'pdfBinary' => $pdfBinary,
            'fileName' => $fileName,
            'serieFolio' => $serieFolio,
            'tituloDoc' => $tituloDoc,
            'monedaIso' => $monedaIso,
            'docTotal' => $docTotal,
            'meta' => $meta,
            'header' => $hdr,
            'emisor' => $emisor,
            'datosEmpresa' => $datosEmpresa ?: [],
        ];
    }

    public function printInvoice(int $idInvoice) {
        $auth = service('authentication');
        if (!$auth->check()) {
            return redirect()->route('admin');
        }

        $uid = (int) user()->id;
        $empresas = $this->getAuthorizedEmpresas($uid);
        $empresasID = count($empresas) === 0 ? [0] : array_map('intval', array_column($empresas, 'id'));

        $invoice = $this->invoicesModel
                ->whereIn('idEmpresa', $empresasID)
                ->where('id', $idInvoice)
                ->first();

        if (!$invoice || (int) ($invoice['sapSynced'] ?? 0) !== 1 || (int) ($invoice['sapDocEntry'] ?? 0) <= 0) {
            return $this->response
                            ->setStatusCode(404)
                            ->setHeader('Content-Type', 'text/plain; charset=UTF-8')
                            ->setBody('Documento no encontrado o aún no sincronizado en SAP.');
        }

        try {
            $built = $this->buildInvoicePdfBinary($invoice);
        } catch (Throwable $e) {
            return $this->response
                            ->setStatusCode(500)
                            ->setHeader('Content-Type', 'text/plain; charset=UTF-8')
                            ->setBody('Error generando PDF CFDI: ' . $e->getMessage());
        }

        if (ob_get_length()) {
            ob_end_clean();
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

    protected function fetchInvoicePrintData(int $idEmpresa, int $docEntry, array $meta): array {
        $hdrTbl = $meta['sapTable'];               // OINV, ODPI, ORIN
        $prefix = substr($hdrTbl, 1);              // INV, DPI, RIN
        $linTbl = $prefix . '1';                   // INV1, DPI1, RIN1
        $addrTbl = $prefix . '12';                  // INV12, DPI12, RIN12

        $header = null;
        $lines = [];
        $emisor = [
            'nombre' => '',
            'rfc' => '',
            'phone' => '',
            'mainCurrency' => 'MXP',
            'street' => '',
            'streetNo' => '',
            'city' => '',
            'zipCode' => '',
            'state' => '',
            'country' => 'MX',
        ];

        $conn = $this->connectODBC($idEmpresa);
        try {
            // 1) Emisor (OADM + ADM1)
            $rsOadm = @odbc_exec($conn, 'SELECT "CompnyName", "TaxIdNum", "Phone1", "MainCurncy" FROM "OADM" LIMIT 1');
            if ($rsOadm && ($r = odbc_fetch_array($rsOadm))) {
                $emisor['nombre'] = trim($this->toUtf8($r['CompnyName'] ?? ''));
                $emisor['rfc'] = trim($this->toUtf8($r['TaxIdNum'] ?? ''));
                $emisor['phone'] = trim($this->toUtf8($r['Phone1'] ?? ''));
                $emisor['mainCurrency'] = trim($this->toUtf8($r['MainCurncy'] ?? 'MXP'));
                odbc_free_result($rsOadm);
            }

            $rsAdm1 = @odbc_exec($conn, 'SELECT "ZipCode", "Street", "State", "Country", "StreetNo", "City" FROM "ADM1" LIMIT 1');
            if ($rsAdm1 && ($r = odbc_fetch_array($rsAdm1))) {
                $emisor['zipCode'] = trim($this->toUtf8($r['ZipCode'] ?? ''));
                $emisor['street'] = trim($this->toUtf8($r['Street'] ?? ''));
                $emisor['state'] = trim($this->toUtf8($r['State'] ?? ''));
                $emisor['country'] = trim($this->toUtf8($r['Country'] ?? 'MX'));
                $emisor['streetNo'] = trim($this->toUtf8($r['StreetNo'] ?? ''));
                $emisor['city'] = trim($this->toUtf8($r['City'] ?? ''));
                odbc_free_result($rsAdm1);
            }

            // 2) Documento + Líneas + Dirección + Catálogos fiscales
            $sql = "
                SELECT
                    H.\"DocEntry\", H.\"DocNum\", H.\"CardCode\", H.\"CardName\", H.\"LicTradNum\",
                    H.\"DocCur\", H.\"CurSource\", IFNULL(H.\"DocTotal\", 0) AS \"DocTotal\",
                    IFNULL(H.\"DocTotalFC\", 0) AS \"DocTotalFC\", IFNULL(H.\"WTSum\", 0) AS \"WTSum\",
                    TO_VARCHAR(H.\"TaxDate\", 'YYYY-MM-DD') AS \"TaxDate\",
                    TO_VARCHAR(H.\"DocDueDate\", 'YYYY-MM-DD') AS \"DocDueDate\",
                    IFNULL(H.\"Comments\", '') AS \"Comments\",
                    IFNULL(H.\"PeyMethod\", '') AS \"PeyMethod\",
                    IFNULL(H.\"U_FolioFiscal\", '') AS \"U_FolioFiscal\",
                    IFNULL(H.\"U_CFDI_TipoRel\", '') AS \"U_CFDI_TipoRel\",
                    IFNULL(H.\"U_CFDI_RelUUID\", '') AS \"U_CFDI_RelUUID\",
                    IFNULL(H.\"U_CertEmisor\", '') AS \"U_CertEmisor\",
                    IFNULL(H.\"U_CertSAT\", '') AS \"U_CertSAT\",
                    IFNULL(H.\"U_FechaTimbrado\", '') AS \"U_FechaTimbrado\",
                    IFNULL(H.\"U_UsoCFDI\", '') AS \"U_UsoCFDI\",
                    IFNULL(H.\"U_RegimenFiscal\", '') AS \"U_RegimenFiscal\",
                    IFNULL(H.\"U_MetodoPago\", '') AS \"U_MetodoPago\",
                    IFNULL(H.\"U_SelloCFD\", '') AS \"U_SelloCFD\",
                    IFNULL(H.\"U_SelloSAT\", '') AS \"U_SelloSAT\",
                    IFNULL(H.\"U_CadenaOriginal\", '') AS \"U_CadenaOriginal\",
                    IFNULL(S.\"SeriesName\", '') AS \"SeriesName\",
                    IFNULL(CR.\"ISOCurrCod\", '') AS \"ISOCurrCod\",
                    IFNULL(TG.\"PymntGroup\", '') AS \"PymntGroup\",
                    IFNULL(B.\"City\", '') AS \"BplCity\",
                    IFNULL(B.\"ZipCode\", '') AS \"BplZipCode\",
                    IFNULL(RF.\"Name\", '') AS \"RegimenNombre\",
                    IFNULL(A.\"StreetB\", '') AS \"StreetB\",
                    IFNULL(A.\"StreetNoB\", '') AS \"StreetNoB\",
                    IFNULL(A.\"BlockB\", '') AS \"BlockB\",
                    IFNULL(A.\"CityB\", '') AS \"CityB\",
                    IFNULL(A.\"ZipCodeB\", '') AS \"ZipCodeB\",
                    IFNULL(ST.\"Name\", IFNULL(A.\"StateB\", '')) AS \"StateNameB\",
                    L.\"LineNum\", L.\"ItemCode\", IFNULL(L.\"Quantity\", 0) AS \"Quantity\",
                    IFNULL(L.\"Dscription\", '') AS \"Dscription\",
                    IFNULL(L.\"Price\", 0) AS \"Price\",
                    IFNULL(L.\"VatPrcnt\", 0) AS \"VatPrcnt\",
                    IFNULL(L.\"LineTotal\", 0) AS \"LineTotal\",
                    IFNULL(L.\"TotalFrgn\", 0) AS \"TotalFrgn\",
                    IFNULL(L.\"VatSum\", 0) AS \"VatSum\",
                    IFNULL(L.\"VatSumFrgn\", 0) AS \"VatSumFrgn\",
                    IFNULL(L.\"UomCode\", IFNULL(L.\"unitMsr\", 'PZA')) AS \"UomCode\",
                    IFNULL(L.\"Project\", '') AS \"Project\",
                    IFNULL(L.\"Text\", '') AS \"LineText\",
                    IFNULL(N.\"NcmCode\", '') AS \"NcmCode\"
                FROM \"{$hdrTbl}\" H
                INNER JOIN \"{$linTbl}\" L ON L.\"DocEntry\" = H.\"DocEntry\"
                LEFT JOIN \"NNM1\" S ON S.\"ObjectCode\" = H.\"ObjType\" AND S.\"Series\" = H.\"Series\"
                LEFT JOIN \"OCRN\" CR ON CR.\"CurrCode\" = H.\"DocCur\"
                LEFT JOIN \"OCTG\" TG ON TG.\"GroupNum\" = H.\"GroupNum\"
                LEFT JOIN \"{$addrTbl}\" A ON A.\"DocEntry\" = H.\"DocEntry\"
                LEFT JOIN \"OBPL\" B ON B.\"BPLId\" = H.\"BPLId\"
                LEFT JOIN \"@CAT_REGFISCAL\" RF ON RF.\"Code\" = H.\"U_RegimenFiscal\"
                LEFT JOIN \"OCST\" ST ON ST.\"Code\" = A.\"StateB\" AND ST.\"Country\" = IFNULL(A.\"CountryB\", 'MX')
                LEFT JOIN \"ONCM\" N ON N.\"AbsEntry\" = L.\"NCMCode\"
                WHERE H.\"DocEntry\" = {$docEntry}
                ORDER BY L.\"LineNum\" ASC
            ";

            $rs = odbc_exec($conn, $sql);
            if (!$rs) {
                throw new Exception('Error ODBC al consultar documento: ' . odbc_errormsg($conn));
            }

            while ($r = odbc_fetch_array($rs)) {
                if ($header === null) {
                    $header = [
                        'docEntry' => (int) $r['DocEntry'],
                        'docNum' => (int) $r['DocNum'],
                        'seriesName' => trim($this->toUtf8($r['SeriesName'] ?? '')),
                        'cardCode' => trim($this->toUtf8($r['CardCode'] ?? '')),
                        'cardName' => trim($this->toUtf8($r['CardName'] ?? '')),
                        'rfcReceptor' => trim($this->toUtf8($r['LicTradNum'] ?? '')),
                        'docCur' => trim($this->toUtf8($r['DocCur'] ?? 'MXP')),
                        'isoCurr' => trim($this->toUtf8($r['ISOCurrCod'] ?? 'MXN')),
                        'curSource' => trim((string) ($r['CurSource'] ?? 'L')),
                        'docTotal' => (float) ($r['DocTotal'] ?? 0),
                        'docTotalFC' => (float) ($r['DocTotalFC'] ?? 0),
                        'wtSum' => (float) ($r['WTSum'] ?? 0),
                        'taxDate' => trim((string) ($r['TaxDate'] ?? '')),
                        'docDueDate' => trim((string) ($r['DocDueDate'] ?? '')),
                        'comments' => trim($this->toUtf8($r['Comments'] ?? '')),
                        'peyMethod' => trim($this->toUtf8($r['PeyMethod'] ?? '')),
                        'pymntGroup' => trim($this->toUtf8($r['PymntGroup'] ?? '')),
                        'folioFiscal' => trim($this->toUtf8($r['U_FolioFiscal'] ?? '')),
                        'cfdiTipoRel' => trim($this->toUtf8($r['U_CFDI_TipoRel'] ?? '')),
                        'cfdiRelUUID' => trim($this->toUtf8($r['U_CFDI_RelUUID'] ?? '')),
                        'certEmisor' => trim($this->toUtf8($r['U_CertEmisor'] ?? '')),
                        'certSAT' => trim($this->toUtf8($r['U_CertSAT'] ?? '')),
                        'fechaTimbrado' => trim($this->toUtf8($r['U_FechaTimbrado'] ?? '')),
                        'usoCFDI' => trim($this->toUtf8($r['U_UsoCFDI'] ?? '')),
                        'regimenFiscal' => trim($this->toUtf8($r['U_RegimenFiscal'] ?? '')),
                        'regimenNombre' => trim($this->toUtf8($r['RegimenNombre'] ?? '')),
                        'metodoPago' => trim($this->toUtf8($r['U_MetodoPago'] ?? '')),
                        'selloCFD' => trim($this->toUtf8($r['U_SelloCFD'] ?? '')),
                        'selloSAT' => trim($this->toUtf8($r['U_SelloSAT'] ?? '')),
                        'cadenaOriginal' => trim($this->toUtf8($r['U_CadenaOriginal'] ?? '')),
                        'bplCity' => trim($this->toUtf8($r['BplCity'] ?? '')),
                        'bplZipCode' => trim($this->toUtf8($r['BplZipCode'] ?? '')),
                        'streetB' => trim($this->toUtf8($r['StreetB'] ?? '')),
                        'streetNoB' => trim($this->toUtf8($r['StreetNoB'] ?? '')),
                        'blockB' => trim($this->toUtf8($r['BlockB'] ?? '')),
                        'cityB' => trim($this->toUtf8($r['CityB'] ?? '')),
                        'zipCodeB' => trim($this->toUtf8($r['ZipCodeB'] ?? '')),
                        'stateNameB' => trim($this->toUtf8($r['StateNameB'] ?? '')),
                    ];
                }

                $lines[] = [
                    'lineNum' => (int) ($r['LineNum'] ?? 0),
                    'itemCode' => trim($this->toUtf8($r['ItemCode'] ?? '')),
                    'quantity' => (float) ($r['Quantity'] ?? 0),
                    'dscription' => trim($this->toUtf8($r['Dscription'] ?? '')),
                    'price' => (float) ($r['Price'] ?? 0),
                    'vatPrcnt' => (float) ($r['VatPrcnt'] ?? 0),
                    'lineTotal' => (float) ($r['LineTotal'] ?? 0),
                    'totalFrgn' => (float) ($r['TotalFrgn'] ?? 0),
                    'vatSum' => (float) ($r['VatSum'] ?? 0),
                    'vatSumFrgn' => (float) ($r['VatSumFrgn'] ?? 0),
                    'uomCode' => trim($this->toUtf8($r['UomCode'] ?? 'PZA')),
                    'project' => trim($this->toUtf8($r['Project'] ?? '')),
                    'text' => trim($this->toUtf8($r['LineText'] ?? '')),
                    'ncmCode' => trim($this->toUtf8($r['NcmCode'] ?? '')),
                ];
            }
            odbc_free_result($rs);
        } finally {
            odbc_close($conn);
        }

        if ($header === null) {
            throw new Exception("No se encontró el documento DocEntry {$docEntry} en {$hdrTbl}.");
        }

        return [
            'emisor' => $emisor,
            'header' => $header,
            'lines' => $lines,
        ];
    }

    protected function cargarPlantillaFactura(string $fileName): string {
        $safeName = basename($fileName);
        $fullPath = WRITEPATH . 'templates/invoices_sap/' . $safeName;

        if (!is_file($fullPath)) {
            return '';
        }

        $content = (string) file_get_contents($fullPath);
        if (stripos($content, '<?php') !== false) {
            return '';
        }

        return $content;
    }

    protected function prepararImagenFacturaTCPDF(array $rutasRelativas, string $cacheKey): string {
        $source = '';
        foreach ($rutasRelativas as $rel) {
            $candidate = is_file($rel) ? $rel : (ROOTPATH . ltrim($rel, '/'));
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

    protected function generarQrSatTemp(
            string $uuid,
            string $rfcEmisor,
            string $rfcReceptor,
            float $total,
            string $selloCfd,
            string $cacheKey
    ): string {
        if ($uuid === '' || !class_exists('\TCPDF2DBarcode')) {
            return '';
        }

        $fe = substr(trim($selloCfd), -8);
        $tt = number_format($total, 6, '.', '');
        $qrUrl = 'https://verificacfdi.facturaelectronica.sat.gob.mx/default.aspx'
                . '?id=' . rawurlencode($uuid)
                . '&re=' . rawurlencode($rfcEmisor)
                . '&rr=' . rawurlencode($rfcReceptor)
                . '&tt=' . $tt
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

    // =========================================================================
    // 12. ENVÍO DE CFDI POR CORREO ELECTRÓNICO (OCRD/OCPR + EMPRESAS)
    // =========================================================================

    /**
     * Extrae, normaliza y valida direcciones de correo desde cadenas o arreglos.
     */
    protected function extractValidEmails($input): array {
        $items = is_array($input) ? $input : [(string) $input];
        $valid = [];

        foreach ($items as $item) {
            $parts = preg_split('/[\s,;]+/', trim((string) $item)) ?: [];
            foreach ($parts as $p) {
                $mail = strtolower(trim($p));
                if ($mail !== '' && filter_var($mail, FILTER_VALIDATE_EMAIL)) {
                    $valid[$mail] = $mail;
                }
            }
        }

        return array_values($valid);
    }

    /**
     * Inicializa el servicio Email tomando los datos de EmpresasModel (si existen
     * campos SMTP en la tabla empresas) y completando con Config\Email / .env.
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
        $fromName = trim((string) ($datosEmpresa['razonSocial'] ?? $datosEmpresa['nombre'] ?? $emailConfig->fromName ?? 'Facturación'));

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

    /**
     * Obtiene los correos del cliente desde SAP (OCRD.E_Mail + OCPR.E_MailL)
     * para prellenar el modal de envío de correo.
     */
    public function getClientEmailsAjax() {
        try {
            $idInvoice = (int) ($this->request->getPost('idInvoice') ?? 0);
            $uid = (int) user()->id;
            $authEmps = $this->getAuthorizedEmpresas($uid);
            $authEmpIds = count($authEmps) === 0 ? [0] : array_map('intval', array_column($authEmps, 'id'));

            $invoice = $this->invoicesModel
                    ->whereIn('idEmpresa', $authEmpIds)
                    ->where('id', $idInvoice)
                    ->first();

            if (!$invoice) {
                throw new Exception('Documento no encontrado o sin acceso.');
            }
            if ((int) ($invoice['sapSynced'] ?? 0) !== 1 || (int) ($invoice['sapDocEntry'] ?? 0) <= 0) {
                throw new Exception('Solo se pueden enviar por correo documentos sincronizados en SAP.');
            }

            $idEmpresa = (int) ($invoice['idEmpresa'] ?? 1);
            $cardCode = trim((string) ($invoice['cardCode'] ?? ''));
            $meta = $this->normalizeDocCategory($invoice['docCategory'] ?? 'INV');

            $rawEmails = [];
            if ($cardCode !== '') {
                $codeEsc = str_replace("'", "''", $cardCode);
                $conn = $this->connectODBC($idEmpresa);
                try {
                    // Correo principal del Socio de Negocios (OCRD)
                    $rsOcrd = @odbc_exec($conn, "SELECT IFNULL(\"E_Mail\", '') AS \"E_Mail\" FROM \"OCRD\" WHERE \"CardCode\" = '{$codeEsc}' LIMIT 1");
                    if ($rsOcrd && ($r = odbc_fetch_array($rsOcrd))) {
                        $rawEmails[] = $this->toUtf8($r['E_Mail'] ?? '');
                        odbc_free_result($rsOcrd);
                    }

                    // Correos de personas de contacto activas (OCPR)
                    $rsOcpr = @odbc_exec($conn, "SELECT IFNULL(\"E_MailL\", '') AS \"E_MailL\" FROM \"OCPR\" WHERE \"CardCode\" = '{$codeEsc}' AND IFNULL(\"Active\", 'Y') = 'Y' AND IFNULL(\"E_MailL\", '') <> ''");
                    if ($rsOcpr) {
                        while ($rc = odbc_fetch_array($rsOcpr)) {
                            $rawEmails[] = $this->toUtf8($rc['E_MailL'] ?? '');
                        }
                        odbc_free_result($rsOcpr);
                    }
                } finally {
                    odbc_close($conn);
                }
            }

            $emails = $this->extractValidEmails($rawEmails);
            $serieFolio = trim((string) (($invoice['seriesName'] ?? '') !== '' ? ($invoice['seriesName'] . '-') : '') . ($invoice['sapDocNum'] ?: $invoice['codigo']));

            return $this->response->setJSON([
                        'error' => false,
                        'idInvoice' => (int) $invoice['id'],
                        'uuid' => (string) ($invoice['folioFiscal'] ?: $invoice['UUID']),
                        'folio' => $serieFolio,
                        'docLabel' => $meta['label'],
                        'cardCode' => $cardCode,
                        'cardName' => (string) ($invoice['cardName'] ?? ''),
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
     * Genera el PDF CFDI (y adjunta el XML si existe en disco) y lo envía
     * a los correos seleccionados usando los datos de la empresa emisora.
     */
    public function sendInvoiceEmailAjax() {
        $tmpPdfPath = '';

        try {
            $idInvoice = (int) ($this->request->getPost('idInvoice') ?? 0);
            $emailsInput = $this->request->getPost('emails');
            $destinatarios = $this->extractValidEmails($emailsInput);

            if (empty($destinatarios)) {
                throw new Exception('Debes ingresar al menos un correo electrónico válido.');
            }

            $uid = (int) user()->id;
            $authEmps = $this->getAuthorizedEmpresas($uid);
            $authEmpIds = count($authEmps) === 0 ? [0] : array_map('intval', array_column($authEmps, 'id'));

            $invoice = $this->invoicesModel
                    ->whereIn('idEmpresa', $authEmpIds)
                    ->where('id', $idInvoice)
                    ->first();

            if (!$invoice) {
                throw new Exception('Documento no encontrado o sin acceso.');
            }
            if ((int) ($invoice['sapSynced'] ?? 0) !== 1 || (int) ($invoice['sapDocEntry'] ?? 0) <= 0) {
                throw new Exception('Solo se pueden enviar por correo documentos sincronizados en SAP.');
            }

            $idEmpresa = (int) ($invoice['idEmpresa'] ?? 1);
            $datosEmpresa = $this->empresa->find($idEmpresa) ?: [];
            if (empty($datosEmpresa)) {
                throw new Exception('No se encontró la configuración de la empresa emisora.');
            }

            // 1) Generar PDF CFDI
            $built = $this->buildInvoicePdfBinary($invoice);
            $hdr = $built['header'];
            $emisor = $built['emisor'];
            $meta = $built['meta'];

            $cacheDir = WRITEPATH . 'cache/';
            if (!is_dir($cacheDir)) {
                @mkdir($cacheDir, 0775, true);
            }
            $tmpPdfPath = $cacheDir . 'mail_' . uniqid('inv_', true) . '_' . $built['fileName'];
            if (file_put_contents($tmpPdfPath, $built['pdfBinary']) === false) {
                throw new Exception('No se pudo preparar el archivo PDF temporal para envío.');
            }

            // 2) Configurar servicio Email desde EmpresasModel / Config\Email
            $mailCtx = $this->configureCompanyEmail($datosEmpresa);
            $email = $mailCtx['service'];

            if ($mailCtx['fromEmail'] === '' || !filter_var($mailCtx['fromEmail'], FILTER_VALIDATE_EMAIL)) {
                throw new Exception('La empresa emisora no tiene un correo electrónico válido configurado (correoElectronico).');
            }

            $emisorNombre = $emisor['nombre'] ?: ($datosEmpresa['razonSocial'] ?: ($datosEmpresa['nombre'] ?? ''));
            $asunto = sprintf('%s %s - %s', $built['tituloDoc'], $built['serieFolio'], $emisorNombre);
            $uuidFiscal = $hdr['folioFiscal'] ?: ($invoice['folioFiscal'] ?? '');

            $bodyHtml = '<div style="font-family: Arial, Helvetica, sans-serif; font-size: 14px; color: #333333; line-height: 1.5;">'
                    . '<p>Estimado cliente <strong>' . esc($hdr['cardName']) . '</strong>,</p>'
                    . '<p>Adjunto encontrará la representación impresa de su documento <strong>' . esc($built['tituloDoc']) . ' ' . esc($built['serieFolio']) . '</strong>.</p>'
                    . '<table style="border-collapse: collapse; margin: 12px 0; font-size: 13px;">'
                    . '<tr><td style="padding: 4px 12px 4px 0; font-weight: bold;">Emisor:</td><td>' . esc($emisorNombre) . ' (' . esc($emisor['rfc']) . ')</td></tr>'
                    . '<tr><td style="padding: 4px 12px 4px 0; font-weight: bold;">Folio:</td><td>' . esc($built['serieFolio']) . '</td></tr>'
                    . '<tr><td style="padding: 4px 12px 4px 0; font-weight: bold;">Fecha:</td><td>' . esc($hdr['taxDate']) . '</td></tr>'
                    . '<tr><td style="padding: 4px 12px 4px 0; font-weight: bold;">Total:</td><td>$' . number_format((float) $built['docTotal'], 2) . ' ' . esc($built['monedaIso']) . '</td></tr>'
                    . ($uuidFiscal !== '' ? '<tr><td style="padding: 4px 12px 4px 0; font-weight: bold;">Folio Fiscal (UUID):</td><td><code>' . esc($uuidFiscal) . '</code></td></tr>' : '')
                    . '</table>'
                    . '<p style="font-size: 12px; color: #666666;">Este correo fue generado automáticamente. Por favor no responda si no es requerido.</p>'
                    . '</div>';

            $email->setTo($destinatarios);
            $email->setSubject($asunto);
            $email->setMessage($bodyHtml);
            $email->attach($tmpPdfPath, 'attachment', $built['fileName']);

            // Adjuntar XML resolviendo ruta UNC de Windows -> montaje Linux (/mnt/sapfiles) con respaldo por UUID
            $xmlAttached = false;
            $xmlRawPath = trim((string) (($hdr['archivoXML'] ?? '') ?: ($invoice['archivoXML'] ?? '')));
            $xmlResolvedPath = $this->resolveXmlFilePath($idEmpresa, $xmlRawPath, (string) $uuidFiscal);

            if ($xmlResolvedPath !== '') {
                $xmlName = preg_replace('/\.pdf$/i', '.xml', $built['fileName']);
                $email->attach($xmlResolvedPath, 'attachment', $xmlName);
                $xmlAttached = true;

                // Sincronizar ruta en la tabla local si aún estaba vacía
                if ($xmlRawPath !== '' && empty($invoice['archivoXML'])) {
                    $this->invoicesModel->update($idInvoice, ['archivoXML' => $xmlRawPath]);
                }
            } else {
                log_message(
                        'warning',
                        "InvoicesSAPController::sendInvoiceEmailAjax -> XML no accesible. Ruta SAP: '{$xmlRawPath}', UUID: '{$uuidFiscal}'"
                );
            }

            if (!$email->send(false)) {
                $debugInfo = strip_tags((string) $email->printDebugger(['headers', 'subject']));
                log_message('error', 'InvoicesSAPController::sendInvoiceEmailAjax -> ' . $debugInfo);
                throw new Exception('No se pudo enviar el correo: ' . mb_substr(trim($debugInfo), 0, 300));
            }

            // 3) Registrar en historial del documento y bitácora general
            $destStr = implode(', ', $destinatarios);
            $adjuntoLabel = $xmlAttached ? 'PDF + XML' : 'PDF';

            $this->invoiceLogModel->record([
                'idInvoice' => $idInvoice,
                'uuidInvoice' => $invoice['UUID'] ?? null,
                'sapObjType' => $meta['sapObjType'],
                'sapDocEntry' => (int) $invoice['sapDocEntry'],
                'sapDocNum' => (int) ($invoice['sapDocNum'] ?? 0),
                'action' => 'SEND_EMAIL',
                'description' => "Documento {$built['serieFolio']} enviado por correo a: {$destStr} ({$adjuntoLabel})",
            ]);

            $this->registrarBitacora(
                    "{$meta['label']} {$built['serieFolio']} enviada por correo a {$destStr} ({$adjuntoLabel})",
                    (string) user()->username,
                    'INVOICES_SAP',
                    $idInvoice
            );

            return $this->response->setJSON([
                        'error' => false,
                        'message' => "Correo enviado correctamente ({$adjuntoLabel}) a: {$destStr}",
                        'xmlAttached' => $xmlAttached,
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

    public function getBranchesAjax() {
        try {
            $idEmpresa = (int) ($this->request->getPost('idEmpresa') ?? 0);
            $searchTerm = trim((string) ($this->request->getPost('searchTerm') ?? ''));
            $allowAll = ((int) ($this->request->getPost('allowAll') ?? 0)) === 1;

            $uid = (int) user()->id;
            $authEmps = $this->getAuthorizedEmpresas($uid);
            $authEmpIds = array_map('intval', array_column($authEmps, 'id'));

            if (empty($authEmpIds)) {
                return $this->response->setJSON([
                            'results' => [],
                            'data' => [],
                            'token' => csrf_hash(),
                ]);
            }

            // En formularios de alta/edición (allowAll = 0), exigir empresa seleccionada
            if ($idEmpresa <= 0 && !$allowAll) {
                return $this->response->setJSON([
                            'results' => [],
                            'data' => [],
                            'token' => csrf_hash(),
                ]);
            }

            if ($idEmpresa > 0 && !in_array($idEmpresa, $authEmpIds, true)) {
                return $this->response->setJSON([
                            'results' => [],
                            'data' => [],
                            'token' => csrf_hash(),
                ]);
            }

            $table = $this->sucursales->table;
            $fields = $this->sucursales->db->getFieldNames($table);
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
            $bplMap = [];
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
                $bid = (int) $r['id'];
                $label = trim((string) (($r['key'] ?? '') . ' ' . ($r['name'] ?? '')));
                if ($label === '') {
                    $label = 'Sucursal #' . $bid;
                }
                if (isset($bplMap[$bid]) && $bplMap[$bid] > 0) {
                    $label .= ' [BPL ' . $bplMap[$bid] . ']';
                }
                $results[] = [
                    'id' => (string) $bid,
                    'text' => $label,
                    'bplIdSAP' => $bplMap[$bid] ?? 0,
                ];
            }

            return $this->response->setJSON([
                        'results' => $results,
                        'data' => $results,
                        'token' => csrf_hash(),
            ]);
        } catch (Throwable $e) {
            return $this->response->setJSON([
                        'results' => [],
                        'data' => [],
                        'error' => $e->getMessage(),
                        'token' => csrf_hash(),
            ]);
        }
    }

    /**
     * Resuelve la ruta local del XML usando /mnt/sapfiles como punto de montaje
     * por defecto (sobreescribible por SapservicelayerModel o .env), sin IPs fijas.
     */
    protected function resolveXmlFilePath(int $idEmpresa, string $rawPath, string $folioFiscal = ''): string {
        $rawPath = trim($rawPath);

        // 1) Si ya es accesible directamente tal como viene de SAP
        if ($rawPath !== '' && is_file($rawPath) && is_readable($rawPath)) {
            return $rawPath;
        }

        // 2) Punto de montaje por defecto (/mnt/sapfiles), sobreescribible por DB o .env
        $cfg = [];
        try {
            $cfg = $this->getSapConfig($idEmpresa);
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
        $candidatos = [];

        if ($normPath !== '') {
            $rel = '';

            if ($uncPrefix !== '' && stripos($normPath, $uncPrefix . '/') === 0) {
                $rel = ltrim(substr($normPath, strlen($uncPrefix) + 1), '/');
            } elseif (preg_match('#^//[^/]+/[^/]+/(.+)$#', $normPath, $m)) {
                // Recorta dinámicamente cualquier \\servidor\recurso\ y conserva las subcarpetas (ej. Xmls/archivo.xml)
                $rel = ltrim($m[1], '/');
            } elseif (preg_match('#^[A-Za-z]:/(.+)$#', $normPath, $m)) {
                $rel = ltrim($m[1], '/');
            }

            if ($rel !== '') {
                $candidatos[] = $mountBase . '/' . $rel;
            }

            // Respaldo por si el montaje apunta directo a la carpeta de XML
            $baseName = basename($normPath);
            if ($baseName !== '' && str_ends_with(strtolower($baseName), '.xml')) {
                $candidatos[] = $mountBase . '/' . $baseName;
            }
        }

        // 3) Respaldo por Folio Fiscal (UUID) en la raíz o subcarpetas directas de /mnt/sapfiles
        $uuidClean = trim($folioFiscal);
        if ($uuidClean !== '') {
            $variantes = array_unique([
                $uuidClean . '.xml',
                strtolower($uuidClean) . '.xml',
                strtoupper($uuidClean) . '.xml',
            ]);

            foreach ($variantes as $fileXml) {
                $candidatos[] = $mountBase . '/' . $fileXml;
                $matches = @glob($mountBase . '/*/' . $fileXml);
                if (is_array($matches)) {
                    foreach ($matches as $hit) {
                        $candidatos[] = $hit;
                    }
                }
            }
        }

        foreach (array_unique($candidatos) as $cand) {
            if (is_file($cand) && is_readable($cand)) {
                return $cand;
            }
        }

        return '';
    }
}
