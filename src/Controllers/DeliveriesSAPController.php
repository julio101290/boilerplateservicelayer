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
use julio101290\boilerplatebranchoffice\Models\UsuariosSucursalModel;
use julio101290\boilerplateservicelayer\Models\SapservicelayerModel;
use julio101290\boilerplateservicelayer\Models\Link_sap_branchofficeModel;
use julio101290\boilerplateservicelayer\Models\DeliveriesSAPModel;
use julio101290\boilerplateservicelayer\Models\DeliveriesSAPLogModel;

class DeliveriesSAPController extends BaseController
{
    use ResponseTrait;

    protected DeliveriesSAPModel $deliveriesModel;
    protected DeliveriesSAPLogModel $deliveryLogModel;
    protected EmpresasModel $empresa;
    protected BranchofficesModel $sucursales;
    protected UsuariosSucursalModel $usuariosPorSucursal;
    protected UserModel $users;
    protected LogModel $log;
    protected SapservicelayerModel $serviceLayerModel;
    protected Link_sap_branchofficeModel $linkSapBranchOffice;
    protected $db;

    public function __construct()
    {
        helper(['menu', 'utilerias', 'auth']);

        $this->deliveriesModel     = new DeliveriesSAPModel();
        $this->deliveryLogModel    = new DeliveriesSAPLogModel();
        $this->empresa             = new EmpresasModel();
        $this->sucursales          = new BranchofficesModel();
        $this->usuariosPorSucursal = new UsuariosSucursalModel();
        $this->users               = new UserModel();
        $this->log                 = new LogModel();
        $this->serviceLayerModel   = new SapservicelayerModel();
        $this->linkSapBranchOffice = new Link_sap_branchofficeModel();
        $this->db                  = \Config\Database::connect();
    }

    // =========================================================================
    // 1. EMPRESAS, SUCURSALES AUTORIZADAS POR USUARIO, BPLId Y BITÁCORA
    // =========================================================================

    protected function getAuthorizedEmpresas(int $userId): array
    {
        $res = $this->empresa->mdlEmpresasPorUsuario($userId);
        return is_array($res) ? $res : [];
    }

    /**
     * Detecta la columna de empresa en `branchoffices` (`companie`).
     */
    protected function resolveBranchCompanyColumn(): ?string
    {
        $fields = $this->sucursales->db->getFieldNames($this->sucursales->table);
        foreach (['companie', 'compania', 'idEmpresa', 'id_empresa', 'empresa_id'] as $candidate) {
            if (in_array($candidate, $fields, true)) {
                return $candidate;
            }
        }
        return null;
    }

    /**
     * Devuelve los IDs de sucursales a las que el usuario tiene acceso activo
     * (`UsuariosSucursalModel.status = 'on'`) y que pertenecen a la empresa seleccionada.
     */
    protected function getAuthorizedSucursalIds(int $userId, int $idEmpresa = 0): array
    {
        $authEmpIds = array_map('intval', array_column($this->getAuthorizedEmpresas($userId), 'id'));
        if (empty($authEmpIds)) {
            return [];
        }
        if ($idEmpresa > 0 && !in_array($idEmpresa, $authEmpIds, true)) {
            return [];
        }

        $usrFields  = $this->usuariosPorSucursal->db->getFieldNames($this->usuariosPorSucursal->table);
        $usrBuilder = $this->usuariosPorSucursal->builder();
        $usrBuilder->select('idSucursal')
            ->where('idUsuario', $userId)
            ->where('status', 'on');

        if (in_array('deleted_at', $usrFields, true)) {
            $usrBuilder->where('deleted_at IS NULL', null, false);
        }

        $rows      = $usrBuilder->get()->getResultArray();
        $rawSucIds = array_values(array_unique(array_filter(array_map(static fn($r) => (int) ($r['idSucursal'] ?? 0), $rows))));
        if (empty($rawSucIds)) {
            return [];
        }

        $sucFields = $this->sucursales->db->getFieldNames($this->sucursales->table);
        $compCol   = $this->resolveBranchCompanyColumn();

        $b = $this->sucursales->builder();
        $b->select('id')->whereIn('id', $rawSucIds);
        if (in_array('deleted_at', $sucFields, true)) {
            $b->where('deleted_at IS NULL', null, false);
        }
        if ($compCol !== null) {
            if ($idEmpresa > 0) {
                $b->where($compCol, $idEmpresa);
            } else {
                $b->whereIn($compCol, $authEmpIds);
            }
        }

        $valid = $b->get()->getResultArray();
        return array_values(array_unique(array_map(static fn($r) => (int) $r['id'], $valid)));
    }

    /**
     * Devuelve los BPLId de SAP enlazados a las sucursales autorizadas del usuario para una empresa.
     */
    protected function getAuthorizedBplIds(int $userId, int $idEmpresa): array
    {
        $sucIds = $this->getAuthorizedSucursalIds($userId, $idEmpresa);
        if (empty($sucIds)) {
            return [];
        }

        $links = $this->linkSapBranchOffice
            ->where('deleted_at', null)
            ->where('idEmpresa', $idEmpresa)
            ->whereIn('idBranchOffice', $sucIds)
            ->findAll();

        $bplIds = [];
        foreach ($links as $lk) {
            $bpl = (int) ($lk['idBranchOfficeSAP'] ?? 0);
            if ($bpl > 0) {
                $bplIds[] = $bpl;
            }
        }

        return array_values(array_unique($bplIds));
    }

    protected function resolveBplIdSAP(int $idEmpresa, int $idSucursal): int
    {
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

    protected function registrarBitacora(string $description, string $userName, string $module = 'DELIVERIES_SAP', int $idMovModule = 0): void
    {
        try {
            $logData = [
                'description' => $description,
                'user'        => $userName,
                'module'      => $module,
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
            log_message('error', 'DeliveriesSAPController::registrarBitacora -> ' . $ignore->getMessage());
        }
    }

    // =========================================================================
    // 2. LISTADO HÍBRIDO (WEB + SAP), REFERENCIA, PAGO/CONCILIACIÓN Y EXCEL
    // =========================================================================

    public function index()
    {
        $auth = service('authentication');
        if (!$auth->check()) {
            return redirect()->route('admin');
        }

        if ($this->request->isAJAX()) {
            return $this->getDeliveriesDatatableAjax();
        }

        $uid      = (int) user()->id;
        $empresas = $this->getAuthorizedEmpresas($uid);

        return view('julio101290\boilerplateservicelayer\Views\deliveriesSAP', [
            'title'      => 'Entregas de Mercancía SAP',
            'subtitle'   => 'Remisiones de Concreto (Fabricación OWOR) y Base Triturada (Vales)',
            'empresas'   => $empresas,
            'canViewAll' => has_permission('deliveriesSAP-view-all') || in_groups('super-admin'),
            'canCreate'  => has_permission('deliveriesSAP-create') || in_groups('super-admin'),
            'canReprint' => has_permission('deliveriesSAP-reprint') || in_groups('super-admin'),
        ]);
    }

    protected function defaultPaymentFields(bool $isDraftOrCanceled = false): array
    {
        return [
            'paymentStatus'      => $isDraftOrCanceled ? 'NA' : 'UNPAID',
            'paymentStatusLabel' => $isDraftOrCanceled ? 'N/A' : 'Pendiente',
            'paymentSource'      => 'NONE',
            'paymentSourceLabel' => '',
            'paymentMethod'      => '',
            'paymentDate'        => '',
            'paymentDocs'        => '',
            'invoiceDocs'        => '',
            'paidAmount'         => 0.0,
            'reconciledStatus'   => 'NA',
            'reconciledLabel'    => '-',
            'reconciledDate'     => '',
            'reconciledNum'      => '',
            'bankReconciled'     => null,
        ];
    }

    protected function matchesPaymentFilter(array $row, string $filter): bool
    {
        $filter = strtoupper(trim($filter));
        if ($filter === '' || $filter === 'ALL') {
            return true;
        }

        $pSt   = strtoupper((string) ($row['paymentStatus'] ?? 'UNPAID'));
        $pSrc  = strtoupper((string) ($row['paymentSource'] ?? 'NONE'));
        $rSt   = strtoupper((string) ($row['reconciledStatus'] ?? 'NA'));
        $bRec  = $row['bankReconciled'] ?? null;

        switch ($filter) {
            case 'PAID':
                return $pSt === 'PAID';
            case 'PAID_PAYMENT':
                return in_array($pSt, ['PAID', 'PARTIAL'], true) && in_array($pSrc, ['PAGO', 'PAGO_ANTICIPO'], true);
            case 'PAID_ADVANCE':
                return in_array($pSt, ['PAID', 'PARTIAL'], true) && in_array($pSrc, ['ANTICIPO', 'PAGO_ANTICIPO'], true);
            case 'PARTIAL':
                return $pSt === 'PARTIAL';
            case 'UNPAID':
                return $pSt === 'UNPAID';
            case 'RECONCILED':
                return $rSt === 'SI';
            case 'UNRECONCILED':
                return in_array($pSt, ['PAID', 'PARTIAL'], true) && in_array($rSt, ['NO', 'PARCIAL'], true);
            case 'BANK_RECONCILED':
                return $bRec === true;
            default:
                return true;
        }
    }

    /**
     * Consulta unificada (borradores Web + entregas SAP ODLN) reutilizada por
     * el DataTable y por la exportación a Excel.
     */
    protected function collectHybridDeliveries(array $params, int $sapLimit = 500): array
    {
        $fEmpresa    = (int) ($params['idEmpresa'] ?? 0);
        $fSucursal   = (int) ($params['idSucursal'] ?? 0);
        $fType       = strtoupper(trim((string) ($params['deliveryType'] ?? '')));
        $fStatus     = strtoupper(trim((string) ($params['status'] ?? 'ALL')));
        $fOrigin     = strtoupper(trim((string) ($params['origin'] ?? 'ALL')));
        $fDesde      = trim((string) ($params['fechaDesde'] ?? ''));
        $fHasta      = trim((string) ($params['fechaHasta'] ?? ''));
        $searchValue = trim((string) ($params['search'] ?? ''));

        $canViewAll   = has_permission('deliveriesSAP-view-all') || in_groups('super-admin');
        $canReprint   = has_permission('deliveriesSAP-reprint') || in_groups('super-admin');
        $currentUid   = (int) user()->id;
        $currentUname = (string) user()->username;

        $authEmpresas = $this->getAuthorizedEmpresas($currentUid);
        $authEmpIds   = count($authEmpresas) === 0 ? [0] : array_map('intval', array_column($authEmpresas, 'id'));
        $targetEmpIds = ($fEmpresa > 0 && in_array($fEmpresa, $authEmpIds, true)) ? [$fEmpresa] : $authEmpIds;

        $authSucIds = $this->getAuthorizedSucursalIds($currentUid, $fEmpresa);
        if (empty($authSucIds) || ($fSucursal > 0 && !in_array($fSucursal, $authSucIds, true))) {
            return [];
        }

        $branchNames = [];
        foreach ($this->sucursales->select('id, key, name')->findAll() as $b) {
            $branchNames[(int) $b['id']] = trim((string) (($b['key'] ?? '') . ' ' . ($b['name'] ?? '')));
        }

        $bplToBranchName = [];
        foreach ($this->linkSapBranchOffice->where('deleted_at', null)->whereIn('idEmpresa', $targetEmpIds)->findAll() as $lk) {
            $empId = (int) $lk['idEmpresa'];
            $bplId = (int) $lk['idBranchOfficeSAP'];
            $bid   = (int) $lk['idBranchOffice'];
            if ($bplId > 0 && isset($branchNames[$bid])) {
                $bplToBranchName["{$empId}:{$bplId}"] = $branchNames[$bid];
            }
        }

        $combined = [];

        // 1) BORRADORES LOCALES (sapSynced = 0)
        $includeDrafts = ($fOrigin !== 'SAP') && ($fStatus === '' || $fStatus === 'ALL' || $fStatus === 'BOR');
        if ($includeDrafts) {
            $draftBuilder = $this->deliveriesModel->builder();
            $draftBuilder->where('deleted_at IS NULL', null, false);
            $draftBuilder->where('sapSynced', 0);
            $draftBuilder->whereIn('idEmpresa', $targetEmpIds);
            $draftBuilder->whereIn('idSucursal', $authSucIds);

            if (!$canViewAll) {
                $draftBuilder->groupStart()
                    ->where('idVendedor', $currentUid)
                    ->orWhere('created_by', $currentUid)
                    ->groupEnd();
            }
            if ($fSucursal > 0) {
                $draftBuilder->where('idSucursal', $fSucursal);
            }
            if (in_array($fType, ['CONCRETO', 'BASE', 'GENERAL'], true)) {
                $draftBuilder->where('deliveryType', $fType);
            }
            if ($fDesde !== '') {
                $draftBuilder->where('fecha >=', $fDesde);
            }
            if ($fHasta !== '') {
                $draftBuilder->where('fecha <=', $fHasta);
            }
            if ($searchValue !== '') {
                $draftBuilder->groupStart()
                    ->like('cardCode', $searchValue)
                    ->orLike('cardName', $searchValue)
                    ->orLike('numAtCard', $searchValue)
                    ->orLike('codigo', $searchValue)
                    ->orLike('folioInterno', $searchValue)
                    ->orLike('baseDocNum', $searchValue)
                    ->orLike('docEntryOF', $searchValue)
                    ->orLike('docNumOF', $searchValue)
                    ->orLike('activoF', $searchValue)
                    ->orLike('nombreVendedor', $searchValue)
                    ->groupEnd();
            }

            $draftRows = $draftBuilder->orderBy('id', 'DESC')->limit(500)->get()->getResultArray();
            foreach ($draftRows as $row) {
                $valesArr = json_decode((string) ($row['jsonVales'] ?? '[]'), true);
                $combined[] = array_merge([
                    'id'             => (int) $row['id'],
                    'idEmpresa'      => (int) $row['idEmpresa'],
                    'UUID'           => (string) $row['UUID'],
                    'origin'         => 'WEB',
                    'codigo'         => (int) $row['codigo'],
                    'deliveryType'   => (string) ($row['deliveryType'] ?? 'GENERAL'),
                    'seriesName'     => (string) ($row['seriesName'] ?? ''),
                    'sapDocEntry'    => 0,
                    'sapDocNum'      => 0,
                    'sapSynced'      => 0,
                    'folioInterno'   => (string) ($row['folioInterno'] ?? '0'),
                    'numAtCard'      => (string) ($row['numAtCard'] ?? ''),
                    'baseType'       => (int) ($row['baseType'] ?? 0),
                    'baseDocNum'     => (string) ($row['baseDocNum'] ?? ''),
                    'sucursal'       => $branchNames[(int) $row['idSucursal']] ?? ('Suc #' . $row['idSucursal']),
                    'whsCode'        => (string) ($row['whsCode'] ?? ''),
                    'cardCode'       => (string) $row['cardCode'],
                    'cardName'       => (string) ($row['cardName'] ?? ''),
                    'fecha'          => substr((string) ($row['fecha'] ?? ''), 0, 10),
                    'total'          => (float) ($row['total'] ?? 0),
                    'moneda'         => (string) ($row['moneda'] ?? 'MXP'),
                    'activoF'        => (string) ($row['activoF'] ?? ''),
                    'docEntryOF'     => (int) ($row['docEntryOF'] ?? 0),
                    'docNumOF'       => (int) ($row['docNumOF'] ?? 0),
                    'ofStatus'       => (string) ($row['ofStatus'] ?? ''),
                    'valesCount'     => is_array($valesArr) ? count($valesArr) : 0,
                    'numImpresion'   => 0,
                    'canPrint'       => false,
                    'status'         => 'BOR',
                    'nombreVendedor' => (string) ($row['nombreVendedor'] ?? ''),
                    '_sortDate'      => substr((string) ($row['fecha'] ?? '1970-01-01'), 0, 10),
                    '_sortId'        => 900000000 + (int) $row['id'],
                ], $this->defaultPaymentFields(true));
            }
        }

        // 2) ENTREGAS REALES EN SAP (ODLN vía ODBC solo lectura)
        if ($fStatus !== 'BOR') {
            $sapRows = [];
            foreach ($targetEmpIds as $empId) {
                if ($empId <= 0) {
                    continue;
                }

                if ($fSucursal > 0) {
                    $bplOne       = $this->resolveBplIdSAP($empId, $fSucursal);
                    $bplFilterIds = $bplOne > 0 ? [$bplOne] : [];
                } else {
                    $bplFilterIds = $this->getAuthorizedBplIds($currentUid, $empId);
                }

                if (empty($bplFilterIds)) {
                    continue;
                }

                $empSapRows = $this->querySapDeliveriesForList($empId, [
                    'bplIds'     => $bplFilterIds,
                    'type'       => $fType,
                    'status'     => $fStatus,
                    'fechaDesde' => $fDesde,
                    'fechaHasta' => $fHasta,
                    'search'     => $searchValue,
                    'canViewAll' => $canViewAll,
                    'userId'     => $currentUid,
                    'username'   => $currentUname,
                    'limit'      => $sapLimit,
                ]);

                foreach ($empSapRows as $sr) {
                    $sapRows[] = $sr;
                }
            }

            $localMap = [];
            if (!empty($sapRows)) {
                $byEmpEntries = [];
                foreach ($sapRows as $sr) {
                    $byEmpEntries[$sr['idEmpresa']][] = (int) $sr['sapDocEntry'];
                }

                foreach ($byEmpEntries as $empId => $entries) {
                    foreach (array_chunk(array_unique($entries), 500) as $chunk) {
                        $matched = $this->deliveriesModel
                            ->where('deleted_at', null)
                            ->where('idEmpresa', $empId)
                            ->where('sapSynced', 1)
                            ->whereIn('sapDocEntry', $chunk)
                            ->findAll();

                        foreach ($matched as $m) {
                            $localMap["{$empId}:" . ((int) $m['sapDocEntry'])] = $m;
                        }
                    }
                }
            }

            foreach ($sapRows as $sr) {
                $k        = $sr['idEmpresa'] . ':' . $sr['sapDocEntry'];
                $localRow = $localMap[$k] ?? null;
                $origin   = $localRow ? 'WEB' : 'SAP';

                if ($fOrigin === 'WEB' && $origin !== 'WEB') {
                    continue;
                }
                if ($fOrigin === 'SAP' && $origin !== 'SAP') {
                    continue;
                }

                $numImp = (int) $sr['numImpresion'];
                if ($localRow) {
                    $numImp = max($numImp, (int) ($localRow['numImpresion'] ?? 0));
                    if (
                        (string) ($localRow['status'] ?? '') !== $sr['status'] ||
                        (int) ($localRow['numImpresion'] ?? 0) !== $numImp ||
                        (int) ($localRow['docEntryOF'] ?? 0) !== (int) $sr['docEntryOF']
                    ) {
                        $this->deliveriesModel->update((int) $localRow['id'], [
                            'status'       => $sr['status'],
                            'numImpresion' => $numImp,
                            'docEntryOF'   => $sr['docEntryOF'] > 0 ? $sr['docEntryOF'] : null,
                            'docNumOF'     => $sr['docNumOF'] > 0 ? $sr['docNumOF'] : null,
                            'ofStatus'     => $sr['ofStatus'] !== '' ? $sr['ofStatus'] : null,
                            'folioInterno' => $sr['folioInterno'],
                        ]);
                    }
                }

                $bplKey   = $sr['idEmpresa'] . ':' . $sr['bplId'];
                $sucLabel = $bplToBranchName[$bplKey] ?? ($sr['bplName'] !== '' ? $sr['bplName'] : ('BPL #' . $sr['bplId']));
                $isCan    = ($sr['status'] === 'CAN');

                $combined[] = array_merge([
                    'id'             => $localRow ? (int) $localRow['id'] : 0,
                    'idEmpresa'      => (int) $sr['idEmpresa'],
                    'UUID'           => $localRow ? (string) $localRow['UUID'] : '',
                    'origin'         => $origin,
                    'codigo'         => $localRow ? (int) $localRow['codigo'] : 0,
                    'deliveryType'   => $localRow ? (string) ($localRow['deliveryType'] ?? 'GENERAL') : ($sr['docEntryOF'] > 0 ? 'CONCRETO' : 'GENERAL'),
                    'seriesName'     => $sr['seriesName'],
                    'sapDocEntry'    => (int) $sr['sapDocEntry'],
                    'sapDocNum'      => (int) $sr['sapDocNum'],
                    'sapSynced'      => 1,
                    'folioInterno'   => $sr['folioInterno'],
                    'numAtCard'      => $sr['numAtCard'],
                    'baseType'       => $localRow ? (int) ($localRow['baseType'] ?? 0) : 0,
                    'baseDocNum'     => $localRow ? (string) ($localRow['baseDocNum'] ?? '') : '',
                    'sucursal'       => $sucLabel,
                    'whsCode'        => $sr['whsCode'],
                    'cardCode'       => $sr['cardCode'],
                    'cardName'       => $sr['cardName'],
                    'fecha'          => $sr['fecha'],
                    'total'          => (float) $sr['total'],
                    'moneda'         => $sr['moneda'],
                    'activoF'        => $sr['activoF'],
                    'docEntryOF'     => (int) $sr['docEntryOF'],
                    'docNumOF'       => (int) $sr['docNumOF'],
                    'ofStatus'       => $sr['ofStatus'],
                    'valesCount'     => 0,
                    'numImpresion'   => $numImp,
                    'canPrint'       => (!$isCan) && ($numImp === 0 || $canReprint),
                    'status'         => $sr['status'],
                    'nombreVendedor' => $localRow
                        ? (string) ($localRow['nombreVendedor'] ?? '')
                        : ($sr['uUserName'] !== '' ? $sr['uUserName'] : $sr['sapUserName']),
                    '_sortDate'      => $sr['fecha'],
                    '_sortId'        => (int) $sr['sapDocEntry'],
                ], $this->defaultPaymentFields($isCan));
            }
        }

        usort($combined, static function ($a, $b) {
            $cmp = strcmp((string) $b['_sortDate'], (string) $a['_sortDate']);
            if ($cmp !== 0) {
                return $cmp;
            }
            return ((int) $b['_sortId']) <=> ((int) $a['_sortId']);
        });

        return $combined;
    }

    protected function getDeliveriesDatatableAjax()
    {
        try {
            $draw   = (int) ($this->request->getGet('draw') ?? 1);
            $start  = max(0, (int) ($this->request->getGet('start') ?? 0));
            $length = (int) ($this->request->getGet('length') ?? 25);
            if ($length <= 0 || $length > 200) {
                $length = 25;
            }

            $searchArr   = $this->request->getGet('search');
            $searchValue = is_array($searchArr) ? trim((string) ($searchArr['value'] ?? '')) : '';
            $fPayment    = strtoupper(trim((string) ($this->request->getGet('paymentStatus') ?? 'ALL')));
            $canReprint  = has_permission('deliveriesSAP-reprint') || in_groups('super-admin');

            $combined = $this->collectHybridDeliveries([
                'idEmpresa'    => $this->request->getGet('idEmpresa'),
                'idSucursal'   => $this->request->getGet('idSucursal'),
                'deliveryType' => $this->request->getGet('deliveryType'),
                'status'       => $this->request->getGet('status'),
                'origin'       => $this->request->getGet('origin'),
                'fechaDesde'   => $this->request->getGet('fechaDesde'),
                'fechaHasta'   => $this->request->getGet('fechaHasta'),
                'search'       => $searchValue,
            ], 500);

            $needsFullPaymentFilter = ($fPayment !== '' && $fPayment !== 'ALL');
            if ($needsFullPaymentFilter) {
                $combined = $this->attachPaymentInfoBatch($combined);
                $combined = array_values(array_filter($combined, fn($row) => $this->matchesPaymentFilter($row, $fPayment)));
            }

            $totalFiltered = count($combined);
            $pageSlice     = array_slice($combined, $start, $length);
            $pageSlice     = $this->enrichSapDeliveryRows($pageSlice, $canReprint, !$needsFullPaymentFilter);

            foreach ($pageSlice as &$item) {
                unset($item['_sortDate'], $item['_sortId']);
            }
            unset($item);

            return $this->response->setJSON([
                'draw'            => $draw,
                'recordsTotal'    => $totalFiltered,
                'recordsFiltered' => $totalFiltered,
                'data'            => $pageSlice,
                'token'           => csrf_hash(),
            ]);
        } catch (Throwable $e) {
            return $this->response->setJSON([
                'draw'            => (int) ($this->request->getGet('draw') ?? 1),
                'recordsTotal'    => 0,
                'recordsFiltered' => 0,
                'data'            => [],
                'error'           => $e->getMessage(),
                'token'           => csrf_hash(),
            ]);
        }
    }

    /**
     * Exporta el listado filtrado (Web + SAP, Referencia, Pago/Anticipo y Conciliación) a Excel.
     */
    public function exportExcel()
    {
        $auth = service('authentication');
        if (!$auth->check()) {
            return redirect()->route('admin');
        }

        try {
            $canReprint = has_permission('deliveriesSAP-reprint') || in_groups('super-admin');
            $fPayment   = strtoupper(trim((string) ($this->request->getGet('paymentStatus') ?? 'ALL')));

            $rows = $this->collectHybridDeliveries([
                'idEmpresa'    => $this->request->getGet('idEmpresa'),
                'idSucursal'   => $this->request->getGet('idSucursal'),
                'deliveryType' => $this->request->getGet('deliveryType'),
                'status'       => $this->request->getGet('status'),
                'origin'       => $this->request->getGet('origin'),
                'fechaDesde'   => $this->request->getGet('fechaDesde'),
                'fechaHasta'   => $this->request->getGet('fechaHasta'),
                'search'       => $this->request->getGet('search'),
            ], 5000);

            $rows = $this->attachPaymentInfoBatch($rows);
            if ($fPayment !== '' && $fPayment !== 'ALL') {
                $rows = array_values(array_filter($rows, fn($row) => $this->matchesPaymentFilter($row, $fPayment)));
            }
            $rows = $this->enrichSapDeliveryRows($rows, $canReprint, false);

            $headers = [
                'Origen',
                'Web #',
                'Tipo Material',
                'Folio SAP',
                'Folio Interno',
                'Referencia (NumAtCard)',
                'Doc. Base',
                'Sucursal',
                'Almacén',
                'Código Cliente',
                'Nombre Cliente',
                'Unidad / Equipo',
                'Fecha',
                'Moneda',
                'Total',
                'Estatus Pago',
                'Origen Pago',
                'Forma de Pago',
                'Fecha Pago / Anticipo',
                'Folio Pago / Anticipo',
                'Factura(s)',
                'Conciliado',
                'Concil. Banco',
                'Fecha Conciliación',
                'FolioProd (DocEntry OF)',
                'Folio OF',
                'Vales',
                'Impresiones',
                'Estatus',
                'Usuario',
            ];

            $statusLabels = [
                'BOR' => 'Borrador',
                'ABI' => 'Abierta SAP',
                'CER' => 'Cerrada',
                'CAN' => 'Cancelada',
            ];

            $exportRows = [];
            foreach ($rows as $r) {
                $folioSap = ((int) ($r['sapSynced'] ?? 0) === 1 && (int) ($r['sapDocNum'] ?? 0) > 0)
                    ? (($r['seriesName'] !== '' ? ($r['seriesName'] . '-') : '') . $r['sapDocNum'])
                    : 'Borrador';

                $bankLbl = ($r['bankReconciled'] === true)
                    ? 'Sí'
                    : (($r['bankReconciled'] === false) ? 'Pendiente' : '-');

                $exportRows[] = [
                    (string) ($r['origin'] ?? 'SAP'),
                    (int) ($r['codigo'] ?? 0) > 0 ? ('#' . $r['codigo']) : '-',
                    (string) ($r['deliveryType'] ?? 'GENERAL'),
                    $folioSap,
                    (string) ($r['folioInterno'] ?? '0'),
                    (string) ($r['numAtCard'] ?? ''),
                    (string) ($r['baseDocNum'] ?? ''),
                    (string) ($r['sucursal'] ?? ''),
                    (string) ($r['whsCode'] ?? ''),
                    (string) ($r['cardCode'] ?? ''),
                    (string) ($r['cardName'] ?? ''),
                    (string) ($r['activoF'] ?? ''),
                    (string) ($r['fecha'] ?? ''),
                    (string) ($r['moneda'] ?? 'MXP'),
                    round((float) ($r['total'] ?? 0), 2),
                    (string) ($r['paymentStatusLabel'] ?? 'Pendiente'),
                    (string) ($r['paymentSourceLabel'] ?? ''),
                    (string) ($r['paymentMethod'] ?? ''),
                    (string) ($r['paymentDate'] ?? ''),
                    (string) ($r['paymentDocs'] ?? ''),
                    (string) ($r['invoiceDocs'] ?? ''),
                    (string) ($r['reconciledLabel'] ?? '-'),
                    $bankLbl,
                    (string) ($r['reconciledDate'] ?? ''),
                    (int) ($r['docEntryOF'] ?? 0) > 0 ? (int) $r['docEntryOF'] : '',
                    (int) ($r['docNumOF'] ?? 0) > 0 ? (int) $r['docNumOF'] : '',
                    (int) ($r['valesCount'] ?? 0),
                    (int) ($r['numImpresion'] ?? 0),
                    $statusLabels[$r['status'] ?? ''] ?? (string) ($r['status'] ?? ''),
                    (string) ($r['nombreVendedor'] ?? ''),
                ];
            }

            $stamp = date('Ymd_His');

            if (class_exists('\PhpOffice\PhpSpreadsheet\Spreadsheet')) {
                $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
                $sheet       = $spreadsheet->getActiveSheet();
                $sheet->setTitle('Entregas SAP');

                $sheet->fromArray($headers, null, 'A1');
                if (!empty($exportRows)) {
                    $sheet->fromArray($exportRows, null, 'A2');
                }

                $lastCol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($headers));
                $sheet->getStyle("A1:{$lastCol}1")->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
                $sheet->getStyle("A1:{$lastCol}1")->getFill()
                    ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
                    ->getStartColor()->setRGB('1F6F50');

                if (!empty($exportRows)) {
                    $lastRow = count($exportRows) + 1;
                    $sheet->getStyle("O2:O{$lastRow}")->getNumberFormat()->setFormatCode('#,##0.00');
                }

                for ($c = 1; $c <= count($headers); $c++) {
                    $colStr = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($c);
                    $sheet->getColumnDimension($colStr)->setAutoSize(true);
                }

                ob_start();
                $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
                $writer->save('php://output');
                $binary = (string) ob_get_clean();

                return $this->response
                    ->setStatusCode(200)
                    ->setHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
                    ->setHeader('Content-Disposition', "attachment; filename=\"Entregas_SAP_{$stamp}.xlsx\"")
                    ->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
                    ->setBody($binary);
            }

            $html  = '<html><head><meta charset="UTF-8"></head><body><table border="1">';
            $html .= '<thead><tr style="background:#1f6f50;color:#ffffff;font-weight:bold;">';
            foreach ($headers as $h) {
                $html .= '<th>' . esc($h) . '</th>';
            }
            $html .= '</tr></thead><tbody>';
            foreach ($exportRows as $er) {
                $html .= '<tr>';
                foreach ($er as $idx => $val) {
                    $style = ($idx === 14) ? ' style="mso-number-format:\'#,##0.00\';text-align:right;"' : ' style="mso-number-format:\'@\';"';
                    $html .= '<td' . $style . '>' . esc((string) $val) . '</td>';
                }
                $html .= '</tr>';
            }
            $html .= '</tbody></table></body></html>';

            return $this->response
                ->setStatusCode(200)
                ->setHeader('Content-Type', 'application/vnd.ms-excel; charset=UTF-8')
                ->setHeader('Content-Disposition', "attachment; filename=\"Entregas_SAP_{$stamp}.xls\"")
                ->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
                ->setBody("\xEF\xBB\xBF" . $html);
        } catch (Throwable $e) {
            return $this->response
                ->setStatusCode(500)
                ->setHeader('Content-Type', 'text/plain; charset=UTF-8')
                ->setBody('Error al exportar a Excel: ' . $e->getMessage());
        }
    }

    protected function querySapDeliveriesForList(int $idEmpresa, array $filters): array
    {
        $rows = [];
        $conn = null;
        try {
            $conn  = $this->connectODBC($idEmpresa);
            $where = ' WHERE 1=1 ';
            $limit = max(50, min(5000, (int) ($filters['limit'] ?? 500)));

            if (!empty($filters['bplIds']) && is_array($filters['bplIds'])) {
                $bplList = implode(',', array_unique(array_map('intval', $filters['bplIds'])));
                $where  .= " AND T0.\"BPLId\" IN ({$bplList}) ";
            }
            if (!empty($filters['fechaDesde'])) {
                $dEsc   = str_replace("'", "''", substr((string) $filters['fechaDesde'], 0, 10));
                $where .= " AND T0.\"DocDate\" >= '{$dEsc}' ";
            }
            if (!empty($filters['fechaHasta'])) {
                $hEsc   = str_replace("'", "''", substr((string) $filters['fechaHasta'], 0, 10));
                $where .= " AND T0.\"DocDate\" <= '{$hEsc}' ";
            }

            $st = strtoupper((string) ($filters['status'] ?? 'ALL'));
            if ($st === 'ABI') {
                $where .= " AND IFNULL(T0.\"CANCELED\", 'N') = 'N' AND T0.\"DocStatus\" = 'O' ";
            } elseif ($st === 'CER') {
                $where .= " AND IFNULL(T0.\"CANCELED\", 'N') = 'N' AND T0.\"DocStatus\" = 'C' ";
            } elseif ($st === 'CAN') {
                $where .= " AND IFNULL(T0.\"CANCELED\", 'N') = 'Y' ";
            }

            $tp           = strtoupper((string) ($filters['type'] ?? ''));
            $condConcreto = "(IFNULL(T0.\"U_DocEntryOF\", 0) > 0 OR EXISTS (SELECT 1 FROM \"DLN1\" L INNER JOIN \"OITM\" I ON I.\"ItemCode\" = L.\"ItemCode\" WHERE L.\"DocEntry\" = T0.\"DocEntry\" AND (I.\"ItmsGrpCod\" = 107 OR IFNULL(I.\"QryGroup12\", 'N') = 'Y')))";
            $condBase     = "(EXISTS (SELECT 1 FROM \"@VALESINFO\" V WHERE V.\"U_DOCENTRYUSO\" = T0.\"DocEntry\" AND IFNULL(V.\"U_OBJTYPEUSO\", 15) IN (0, 15)) OR EXISTS (SELECT 1 FROM \"DLN1\" L INNER JOIN \"OITM\" I ON I.\"ItemCode\" = L.\"ItemCode\" WHERE L.\"DocEntry\" = T0.\"DocEntry\" AND IFNULL(I.\"QryGroup4\", 'N') = 'Y'))";

            if ($tp === 'CONCRETO') {
                $where .= " AND {$condConcreto} ";
            } elseif ($tp === 'BASE') {
                $where .= " AND NOT {$condConcreto} AND {$condBase} ";
            } elseif ($tp === 'GENERAL') {
                $where .= " AND NOT {$condConcreto} AND NOT {$condBase} ";
            }

            if (empty($filters['canViewAll'])) {
                $empInfo = $this->resolveLinkedEmployeeInfo($idEmpresa, (int) ($filters['userId'] ?? 0));
                $uEsc    = str_replace("'", "''", (string) ($filters['username'] ?? ''));
                $conds   = ["UPPER(IFNULL(T0.\"U_userName\", '')) = UPPER('{$uEsc}')"];
                if (!empty($empInfo['slpCode'])) {
                    $conds[] = 'T0."SlpCode" = ' . ((int) $empInfo['slpCode']);
                }
                if (!empty($empInfo['ownerCode'])) {
                    $conds[] = 'T0."OwnerCode" = ' . ((int) $empInfo['ownerCode']);
                }
                $where .= ' AND (' . implode(' OR ', $conds) . ') ';
            }

            $search = trim((string) ($filters['search'] ?? ''));
            if ($search !== '') {
                $esc    = str_replace("'", "''", $search);
                $where .= " AND (
                    CAST(T0.\"DocNum\" AS NVARCHAR(30)) LIKE '%{$esc}%'
                    OR UPPER(T0.\"CardCode\") LIKE UPPER('%{$esc}%')
                    OR UPPER(IFNULL(T0.\"CardName\", '')) LIKE UPPER('%{$esc}%')
                    OR UPPER(IFNULL(T0.\"NumAtCard\", '')) LIKE UPPER('%{$esc}%')
                    OR UPPER(IFNULL(T0.\"U_FolioInterno\", '')) LIKE UPPER('%{$esc}%')
                    OR UPPER(IFNULL(T0.\"U_ActivoF\", '')) LIKE UPPER('%{$esc}%')
                    OR CAST(IFNULL(T0.\"U_DocEntryOF\", 0) AS NVARCHAR(30)) LIKE '%{$esc}%'
                    OR CAST(IFNULL(W.\"DocNum\", 0) AS NVARCHAR(30)) LIKE '%{$esc}%'
                    OR UPPER(IFNULL(T0.\"U_userName\", '')) LIKE UPPER('%{$esc}%')
                    OR UPPER(IFNULL(U.\"U_NAME\", '')) LIKE UPPER('%{$esc}%')
                ) ";
            }

            $sql = "
                SELECT
                    T0.\"DocEntry\", T0.\"DocNum\",
                    TO_VARCHAR(T0.\"DocDate\", 'YYYY-MM-DD') AS \"DocDate\",
                    T0.\"DocStatus\", IFNULL(T0.\"CANCELED\", 'N') AS \"CANCELED\",
                    T0.\"CardCode\", IFNULL(T0.\"CardName\", '') AS \"CardName\",
                    IFNULL(T0.\"NumAtCard\", '') AS \"NumAtCard\",
                    IFNULL(T0.\"DocTotal\", 0) AS \"DocTotal\",
                    IFNULL(T0.\"DocCur\", 'MXP') AS \"DocCur\",
                    IFNULL(T0.\"BPLId\", 0) AS \"BPLId\",
                    IFNULL(T0.\"BPLName\", '') AS \"BPLName\",
                    IFNULL(S.\"SeriesName\", '') AS \"SeriesName\",
                    IFNULL(T0.\"U_WhsCode\", '') AS \"U_WhsCode\",
                    IFNULL(T0.\"U_FolioInterno\", '0') AS \"U_FolioInterno\",
                    IFNULL(T0.\"U_ActivoF\", '') AS \"U_ActivoF\",
                    IFNULL(T0.\"U_NumImpresion\", 0) AS \"U_NumImpresion\",
                    IFNULL(T0.\"U_DocEntryOF\", 0) AS \"U_DocEntryOF\",
                    IFNULL(W.\"DocNum\", 0) AS \"OFDocNum\",
                    IFNULL(W.\"Status\", '') AS \"OFStatus\",
                    IFNULL(T0.\"U_userName\", '') AS \"U_userName\",
                    IFNULL(U.\"U_NAME\", '') AS \"SapUserName\"
                FROM \"ODLN\" T0
                LEFT JOIN \"NNM1\" S ON S.\"Series\" = T0.\"Series\"
                LEFT JOIN \"OWOR\" W ON W.\"DocEntry\" = T0.\"U_DocEntryOF\"
                LEFT JOIN \"OUSR\" U ON U.\"USERID\" = T0.\"UserSign\"
                {$where}
                ORDER BY T0.\"DocDate\" DESC, T0.\"DocEntry\" DESC
                LIMIT {$limit}
            ";

            $rs = @odbc_exec($conn, $sql);
            if ($rs) {
                while ($r = odbc_fetch_array($rs)) {
                    $canceled = strtoupper(trim((string) ($r['CANCELED'] ?? 'N')));
                    $docSt    = strtoupper(trim((string) ($r['DocStatus'] ?? 'O')));
                    $status   = $canceled === 'Y' ? 'CAN' : ($docSt === 'C' ? 'CER' : 'ABI');

                    $rows[] = [
                        'idEmpresa'    => $idEmpresa,
                        'sapDocEntry'  => (int) ($r['DocEntry'] ?? 0),
                        'sapDocNum'    => (int) ($r['DocNum'] ?? 0),
                        'fecha'        => trim((string) ($r['DocDate'] ?? '')),
                        'status'       => $status,
                        'cardCode'     => trim($this->toUtf8($r['CardCode'] ?? '')),
                        'cardName'     => trim($this->toUtf8($r['CardName'] ?? '')),
                        'numAtCard'    => trim($this->toUtf8($r['NumAtCard'] ?? '')),
                        'total'        => (float) ($r['DocTotal'] ?? 0),
                        'moneda'       => trim($this->toUtf8($r['DocCur'] ?? 'MXP')) ?: 'MXP',
                        'bplId'        => (int) ($r['BPLId'] ?? 0),
                        'bplName'      => trim($this->toUtf8($r['BPLName'] ?? '')),
                        'seriesName'   => trim($this->toUtf8($r['SeriesName'] ?? '')),
                        'whsCode'      => trim($this->toUtf8($r['U_WhsCode'] ?? '')),
                        'folioInterno' => trim($this->toUtf8($r['U_FolioInterno'] ?? '0')),
                        'activoF'      => trim($this->toUtf8($r['U_ActivoF'] ?? '')),
                        'numImpresion' => (int) ($r['U_NumImpresion'] ?? 0),
                        'docEntryOF'   => (int) ($r['U_DocEntryOF'] ?? 0),
                        'docNumOF'     => (int) ($r['OFDocNum'] ?? 0),
                        'ofStatus'     => trim((string) ($r['OFStatus'] ?? '')),
                        'uUserName'    => trim($this->toUtf8($r['U_userName'] ?? '')),
                        'sapUserName'  => trim($this->toUtf8($r['SapUserName'] ?? '')),
                    ];
                }
                odbc_free_result($rs);
            }
        } catch (Throwable $e) {
            log_message('warning', "DeliveriesSAPController::querySapDeliveriesForList (Emp {$idEmpresa}) -> " . $e->getMessage());
        } finally {
            if ($conn) {
                @odbc_close($conn);
            }
        }

        return $rows;
    }

    protected function enrichSapDeliveryRows(array $pageRows, bool $canReprint, bool $includePayments = true): array
    {
        $byEmp = [];
        foreach ($pageRows as $row) {
            if ((int) ($row['sapSynced'] ?? 0) === 1 && (int) ($row['sapDocEntry'] ?? 0) > 0) {
                $byEmp[(int) $row['idEmpresa']][] = (int) $row['sapDocEntry'];
            }
        }

        if (empty($byEmp)) {
            return $pageRows;
        }

        $lineMeta   = [];
        $valesMeta  = [];
        $localImp   = [];
        $allEntries = [];

        foreach ($byEmp as $entries) {
            foreach ($entries as $e) {
                $allEntries[] = $e;
            }
        }
        if (!empty($allEntries)) {
            foreach (array_chunk(array_unique($allEntries), 500) as $chunk) {
                $logRows = $this->deliveryLogModel->builder()
                    ->select('sapDocEntry, COUNT(*) AS cnt')
                    ->where('sapObjType', 15)
                    ->whereIn('action', ['PRINT', 'REPRINT'])
                    ->whereIn('sapDocEntry', $chunk)
                    ->groupBy('sapDocEntry')
                    ->get()
                    ->getResultArray();
                foreach ($logRows as $lr) {
                    $localImp[(int) $lr['sapDocEntry']] = (int) $lr['cnt'];
                }
            }
        }

        foreach ($byEmp as $empId => $entries) {
            $conn = null;
            try {
                $conn = $this->connectODBC($empId);

                foreach (array_chunk(array_unique(array_map('intval', $entries)), 300) as $chunk) {
                    $inList = implode(',', $chunk);

                    $rsL = @odbc_exec($conn, "
                        SELECT
                            L.\"DocEntry\",
                            MAX(CASE WHEN I.\"ItmsGrpCod\" = 107 OR IFNULL(I.\"QryGroup12\", 'N') = 'Y' THEN 1 ELSE 0 END) AS \"HasConcreto\",
                            MAX(CASE WHEN IFNULL(I.\"QryGroup4\", 'N') = 'Y' THEN 1 ELSE 0 END) AS \"HasVales\",
                            MAX(CASE WHEN IFNULL(L.\"BaseType\", -1) IN (17, 13, 23) THEN L.\"BaseType\" ELSE 0 END) AS \"BaseType\",
                            MAX(CASE WHEN IFNULL(L.\"BaseRef\", '') <> '' THEN L.\"BaseRef\" ELSE '' END) AS \"BaseRef\",
                            MAX(IFNULL(L.\"WhsCode\", '')) AS \"LineWhs\"
                        FROM \"DLN1\" L
                        LEFT JOIN \"OITM\" I ON I.\"ItemCode\" = L.\"ItemCode\"
                        WHERE L.\"DocEntry\" IN ({$inList})
                        GROUP BY L.\"DocEntry\"
                    ");
                    if ($rsL) {
                        while ($rl = odbc_fetch_array($rsL)) {
                            $lineMeta["{$empId}:" . ((int) $rl['DocEntry'])] = [
                                'hasConcreto' => ((int) ($rl['HasConcreto'] ?? 0)) === 1,
                                'hasVales'    => ((int) ($rl['HasVales'] ?? 0)) === 1,
                                'baseType'    => (int) ($rl['BaseType'] ?? 0),
                                'baseRef'     => trim($this->toUtf8($rl['BaseRef'] ?? '')),
                                'lineWhs'     => trim($this->toUtf8($rl['LineWhs'] ?? '')),
                            ];
                        }
                        odbc_free_result($rsL);
                    }

                    $rsV = @odbc_exec($conn, "
                        SELECT \"U_DOCENTRYUSO\" AS \"DocEntry\", COUNT(*) AS \"Cnt\"
                        FROM \"@VALESINFO\"
                        WHERE \"U_DOCENTRYUSO\" IN ({$inList})
                          AND IFNULL(\"U_OBJTYPEUSO\", 15) IN (0, 15)
                        GROUP BY \"U_DOCENTRYUSO\"
                    ");
                    if ($rsV) {
                        while ($rv = odbc_fetch_array($rsV)) {
                            $valesMeta["{$empId}:" . ((int) $rv['DocEntry'])] = (int) ($rv['Cnt'] ?? 0);
                        }
                        odbc_free_result($rsV);
                    }
                }
            } catch (Throwable $ignore) {
            } finally {
                if ($conn) {
                    @odbc_close($conn);
                }
            }
        }

        foreach ($pageRows as &$row) {
            if ((int) ($row['sapSynced'] ?? 0) !== 1) {
                continue;
            }
            $de  = (int) $row['sapDocEntry'];
            $key = ((int) $row['idEmpresa']) . ':' . $de;
            $lm  = $lineMeta[$key] ?? null;
            $vc  = $valesMeta[$key] ?? 0;

            $row['valesCount'] = $vc;

            if ($lm) {
                if ($row['whsCode'] === '' && $lm['lineWhs'] !== '') {
                    $row['whsCode'] = $lm['lineWhs'];
                }
                if ((int) $row['baseType'] === 0 && $lm['baseType'] > 0) {
                    $row['baseType'] = $lm['baseType'];
                }
                if ($row['baseDocNum'] === '' && $lm['baseRef'] !== '') {
                    $row['baseDocNum'] = $lm['baseRef'];
                }

                if ($lm['hasConcreto'] || (int) $row['docEntryOF'] > 0) {
                    $row['deliveryType'] = 'CONCRETO';
                } elseif ($lm['hasVales'] || $vc > 0) {
                    $row['deliveryType'] = 'BASE';
                } else {
                    $row['deliveryType'] = 'GENERAL';
                }
            }

            $impTotal = max((int) $row['numImpresion'], (int) ($localImp[$de] ?? 0));
            $row['numImpresion'] = $impTotal;
            $row['canPrint']     = ($row['status'] !== 'CAN') && ($impTotal === 0 || $canReprint);
        }
        unset($row);

        if ($includePayments) {
            $pageRows = $this->attachPaymentInfoBatch($pageRows);
        }

        return $pageRows;
    }

    // =========================================================================
    // 2B. RESOLUCIÓN EN LOTE DE PAGOS, ANTICIPOS, FORMA/FECHA Y CONCILIACIÓN
    // =========================================================================

    /**
     * Determina la forma de pago legible a partir de los importes registrados en ORCT.
     */
    protected function resolveOrctPaymentMethods(array $orctRow): array
    {
        $methods = [];
        if ((float) ($orctRow['CashSum'] ?? 0) > 0.0001) {
            $methods[] = 'Efectivo';
        }
        if ((float) ($orctRow['TrsfrSum'] ?? 0) > 0.0001) {
            $methods[] = 'Transferencia';
        }
        if ((float) ($orctRow['CheckSum'] ?? 0) > 0.0001) {
            $methods[] = 'Cheque';
        }
        if ((float) ($orctRow['CreditSum'] ?? 0) > 0.0001) {
            $methods[] = 'Tarjeta';
        }
        if ((float) ($orctRow['BoeSum'] ?? 0) > 0.0001) {
            $methods[] = 'Letra/Pagaré';
        }

        if (empty($methods)) {
            $payMth = trim($this->toUtf8($orctRow['PayMth'] ?? ''));
            if ($payMth !== '') {
                $methods[] = $payMth;
            }
        }

        return $methods;
    }

    /**
     * Adjunta en lote (solo lectura por ODBC) el estado de pago, origen (Pago / Anticipo),
     * forma de pago, fecha y estado de conciliación interna (OITR/ITR1) + bancaria (JDT1.ExtrMatch)
     * para cada entrega sincronizada en SAP.
     */
    protected function attachPaymentInfoBatch(array $rows): array
    {
        $byEmp = [];
        foreach ($rows as $idx => $row) {
            if (
                (int) ($row['sapSynced'] ?? 0) === 1
                && (int) ($row['sapDocEntry'] ?? 0) > 0
                && strtoupper((string) ($row['status'] ?? '')) !== 'CAN'
            ) {
                $empId = (int) ($row['idEmpresa'] ?? 0);
                if ($empId > 0) {
                    $byEmp[$empId][$idx] = (int) $row['sapDocEntry'];
                }
            }
        }

        if (empty($byEmp)) {
            return $rows;
        }

        foreach ($byEmp as $empId => $idxToDln) {
            $uniqueDlns = array_values(array_unique(array_values($idxToDln)));
            $conn       = null;

            try {
                $conn = $this->connectODBC($empId);

                // Estructuras en memoria para esta empresa
                $dlnToInvEntries = []; // dlnEntry => [invEntry => true]
                $dlnToOvEntries  = []; // dlnEntry => [ovEntry => true]
                $invoices        = []; // invEntry => [...]
                $invToDpEntries  = []; // invEntry => [dpEntry => true]
                $ovToDpEntries   = []; // ovEntry  => [dpEntry => true]
                $downPayments    = []; // dpEntry  => [...]

                // -------------------------------------------------------------
                // PASO 1: Vincular Entregas (ODLN) <-> Facturas (OINV) y OV (ORDR)
                // -------------------------------------------------------------
                foreach (array_chunk($uniqueDlns, 250) as $chunk) {
                    $inList = implode(',', $chunk);

                    // 1A) Entregas facturadas posteriormente: INV1.BaseType = 15
                    $rsInv1 = @odbc_exec($conn, "
                        SELECT DISTINCT
                            L.\"BaseEntry\" AS \"DlnEntry\",
                            H.\"DocEntry\"  AS \"InvEntry\",
                            H.\"DocNum\"    AS \"InvNum\",
                            IFNULL(S.\"SeriesName\", '') AS \"SeriesName\",
                            TO_VARCHAR(H.\"DocDate\", 'YYYY-MM-DD') AS \"DocDate\",
                            H.\"DocStatus\",
                            IFNULL(H.\"isIns\", 'N')      AS \"isIns\",
                            IFNULL(H.\"DocTotal\", 0)     AS \"DocTotal\",
                            IFNULL(H.\"PaidToDate\", 0)   AS \"PaidToDate\",
                            IFNULL(H.\"DpmAmnt\", 0)      AS \"DpmAmnt\",
                            IFNULL(H.\"DpmVat\", 0)       AS \"DpmVat\",
                            IFNULL(H.\"TransId\", 0)      AS \"TransId\"
                        FROM \"INV1\" L
                        INNER JOIN \"OINV\" H ON H.\"DocEntry\" = L.\"DocEntry\"
                        LEFT JOIN \"NNM1\" S ON S.\"Series\" = H.\"Series\"
                        WHERE L.\"BaseType\" = 15
                          AND L.\"BaseEntry\" IN ({$inList})
                          AND IFNULL(H.\"CANCELED\", 'N') = 'N'
                    ");
                    if ($rsInv1) {
                        while ($r = odbc_fetch_array($rsInv1)) {
                            $dln = (int) $r['DlnEntry'];
                            $inv = (int) $r['InvEntry'];
                            $dlnToInvEntries[$dln][$inv] = true;
                            $invoices[$inv] = [
                                'docEntry'   => $inv,
                                'docNum'     => (int) $r['InvNum'],
                                'seriesName' => trim($this->toUtf8($r['SeriesName'] ?? '')),
                                'docDate'    => trim((string) ($r['DocDate'] ?? '')),
                                'docStatus'  => strtoupper(trim((string) ($r['DocStatus'] ?? 'O'))),
                                'isIns'      => strtoupper(trim((string) ($r['isIns'] ?? 'N'))),
                                'docTotal'   => (float) ($r['DocTotal'] ?? 0),
                                'paidToDate' => (float) ($r['PaidToDate'] ?? 0),
                                'dpmGross'   => (float) ($r['DpmAmnt'] ?? 0) + (float) ($r['DpmVat'] ?? 0),
                                'transId'    => (int) ($r['TransId'] ?? 0),
                            ];
                        }
                        odbc_free_result($rsInv1);
                    }

                    // 1B) Entregas copiadas desde Factura de Reserva (BaseType = 13)
                    $rsRes = @odbc_exec($conn, "
                        SELECT DISTINCT
                            L.\"DocEntry\"  AS \"DlnEntry\",
                            H.\"DocEntry\"  AS \"InvEntry\",
                            H.\"DocNum\"    AS \"InvNum\",
                            IFNULL(S.\"SeriesName\", '') AS \"SeriesName\",
                            TO_VARCHAR(H.\"DocDate\", 'YYYY-MM-DD') AS \"DocDate\",
                            H.\"DocStatus\",
                            IFNULL(H.\"isIns\", 'N')      AS \"isIns\",
                            IFNULL(H.\"DocTotal\", 0)     AS \"DocTotal\",
                            IFNULL(H.\"PaidToDate\", 0)   AS \"PaidToDate\",
                            IFNULL(H.\"DpmAmnt\", 0)      AS \"DpmAmnt\",
                            IFNULL(H.\"DpmVat\", 0)       AS \"DpmVat\",
                            IFNULL(H.\"TransId\", 0)      AS \"TransId\"
                        FROM \"DLN1\" L
                        INNER JOIN \"OINV\" H ON H.\"DocEntry\" = L.\"BaseEntry\"
                        LEFT JOIN \"NNM1\" S ON S.\"Series\" = H.\"Series\"
                        WHERE L.\"DocEntry\" IN ({$inList})
                          AND L.\"BaseType\" = 13
                          AND IFNULL(H.\"CANCELED\", 'N') = 'N'
                    ");
                    if ($rsRes) {
                        while ($r = odbc_fetch_array($rsRes)) {
                            $dln = (int) $r['DlnEntry'];
                            $inv = (int) $r['InvEntry'];
                            $dlnToInvEntries[$dln][$inv] = true;
                            if (!isset($invoices[$inv])) {
                                $invoices[$inv] = [
                                    'docEntry'   => $inv,
                                    'docNum'     => (int) $r['InvNum'],
                                    'seriesName' => trim($this->toUtf8($r['SeriesName'] ?? '')),
                                    'docDate'    => trim((string) ($r['DocDate'] ?? '')),
                                    'docStatus'  => strtoupper(trim((string) ($r['DocStatus'] ?? 'O'))),
                                    'isIns'      => strtoupper(trim((string) ($r['isIns'] ?? 'N'))),
                                    'docTotal'   => (float) ($r['DocTotal'] ?? 0),
                                    'paidToDate' => (float) ($r['PaidToDate'] ?? 0),
                                    'dpmGross'   => (float) ($r['DpmAmnt'] ?? 0) + (float) ($r['DpmVat'] ?? 0),
                                    'transId'    => (int) ($r['TransId'] ?? 0),
                                ];
                            }
                        }
                        odbc_free_result($rsRes);
                    }

                    // 1C) Órdenes de Venta origen (DLN1.BaseType = 17 o ODLN.U_DocEntryOV) para detectar Anticipos en OV
                    $rsOv = @odbc_exec($conn, "
                        SELECT DISTINCT \"DocEntry\" AS \"DlnEntry\", \"BaseEntry\" AS \"OvEntry\"
                        FROM \"DLN1\"
                        WHERE \"DocEntry\" IN ({$inList})
                          AND \"BaseType\" = 17
                          AND IFNULL(\"BaseEntry\", 0) > 0
                        UNION
                        SELECT DISTINCT \"DocEntry\" AS \"DlnEntry\", \"U_DocEntryOV\" AS \"OvEntry\"
                        FROM \"ODLN\"
                        WHERE \"DocEntry\" IN ({$inList})
                          AND IFNULL(\"U_DocEntryOV\", 0) > 0
                    ");
                    if ($rsOv) {
                        while ($r = odbc_fetch_array($rsOv)) {
                            $dlnToOvEntries[(int) $r['DlnEntry']][(int) $r['OvEntry']] = true;
                        }
                        odbc_free_result($rsOv);
                    }
                }

                // -------------------------------------------------------------
                // PASO 2: Anticipos (ODPI) ligados a Facturas (INV9) o a OV (DPI1)
                // -------------------------------------------------------------
                $allInvEntries = array_keys($invoices);
                if (!empty($allInvEntries)) {
                    foreach (array_chunk($allInvEntries, 250) as $chunk) {
                        $inList = implode(',', $chunk);
                        $rsInv9 = @odbc_exec($conn, "
                            SELECT DISTINCT
                                I9.\"DocEntry\"  AS \"InvEntry\",
                                D.\"DocEntry\"   AS \"DpEntry\",
                                D.\"DocNum\"     AS \"DpNum\",
                                IFNULL(S.\"SeriesName\", '') AS \"SeriesName\",
                                TO_VARCHAR(D.\"DocDate\", 'YYYY-MM-DD') AS \"DocDate\",
                                D.\"DocStatus\",
                                IFNULL(D.\"DocTotal\", 0)   AS \"DocTotal\",
                                IFNULL(D.\"PaidToDate\", 0) AS \"PaidToDate\",
                                IFNULL(I9.\"DrawnSum\", 0) + IFNULL(I9.\"Vat\", 0) AS \"DrawnGross\",
                                IFNULL(D.\"TransId\", 0)    AS \"TransId\"
                            FROM \"INV9\" I9
                            INNER JOIN \"ODPI\" D ON D.\"DocEntry\" = I9.\"BaseAbs\"
                            LEFT JOIN \"NNM1\" S ON S.\"Series\" = D.\"Series\"
                            WHERE I9.\"DocEntry\" IN ({$inList})
                              AND IFNULL(I9.\"ObjType\", 203) = 203
                              AND IFNULL(D.\"CANCELED\", 'N') = 'N'
                        ");
                        if ($rsInv9) {
                            while ($r = odbc_fetch_array($rsInv9)) {
                                $inv = (int) $r['InvEntry'];
                                $dp  = (int) $r['DpEntry'];
                                $invToDpEntries[$inv][$dp] = (float) ($r['DrawnGross'] ?? 0);
                                $downPayments[$dp] = [
                                    'docEntry'   => $dp,
                                    'docNum'     => (int) $r['DpNum'],
                                    'seriesName' => trim($this->toUtf8($r['SeriesName'] ?? '')),
                                    'docDate'    => trim((string) ($r['DocDate'] ?? '')),
                                    'docStatus'  => strtoupper(trim((string) ($r['DocStatus'] ?? 'O'))),
                                    'docTotal'   => (float) ($r['DocTotal'] ?? 0),
                                    'paidToDate' => (float) ($r['PaidToDate'] ?? 0),
                                    'transId'    => (int) ($r['TransId'] ?? 0),
                                ];
                            }
                            odbc_free_result($rsInv9);
                        }
                    }
                }

                $allOvEntries = [];
                foreach ($dlnToOvEntries as $ovSet) {
                    foreach (array_keys($ovSet) as $ovId) {
                        $allOvEntries[$ovId] = true;
                    }
                }
                if (!empty($allOvEntries)) {
                    foreach (array_chunk(array_keys($allOvEntries), 250) as $chunk) {
                        $inList = implode(',', $chunk);
                        $rsDpi  = @odbc_exec($conn, "
                            SELECT DISTINCT
                                L.\"BaseEntry\" AS \"OvEntry\",
                                D.\"DocEntry\"  AS \"DpEntry\",
                                D.\"DocNum\"    AS \"DpNum\",
                                IFNULL(S.\"SeriesName\", '') AS \"SeriesName\",
                                TO_VARCHAR(D.\"DocDate\", 'YYYY-MM-DD') AS \"DocDate\",
                                D.\"DocStatus\",
                                IFNULL(D.\"DocTotal\", 0)   AS \"DocTotal\",
                                IFNULL(D.\"PaidToDate\", 0) AS \"PaidToDate\",
                                IFNULL(D.\"TransId\", 0)    AS \"TransId\"
                            FROM \"DPI1\" L
                            INNER JOIN \"ODPI\" D ON D.\"DocEntry\" = L.\"DocEntry\"
                            LEFT JOIN \"NNM1\" S ON S.\"Series\" = D.\"Series\"
                            WHERE L.\"BaseType\" = 17
                              AND L.\"BaseEntry\" IN ({$inList})
                              AND IFNULL(D.\"CANCELED\", 'N') = 'N'
                        ");
                        if ($rsDpi) {
                            while ($r = odbc_fetch_array($rsDpi)) {
                                $ov = (int) $r['OvEntry'];
                                $dp = (int) $r['DpEntry'];
                                $ovToDpEntries[$ov][$dp] = true;
                                if (!isset($downPayments[$dp])) {
                                    $downPayments[$dp] = [
                                        'docEntry'   => $dp,
                                        'docNum'     => (int) $r['DpNum'],
                                        'seriesName' => trim($this->toUtf8($r['SeriesName'] ?? '')),
                                        'docDate'    => trim((string) ($r['DocDate'] ?? '')),
                                        'docStatus'  => strtoupper(trim((string) ($r['DocStatus'] ?? 'O'))),
                                        'docTotal'   => (float) ($r['DocTotal'] ?? 0),
                                        'paidToDate' => (float) ($r['PaidToDate'] ?? 0),
                                        'transId'    => (int) ($r['TransId'] ?? 0),
                                    ];
                                }
                            }
                            odbc_free_result($rsDpi);
                        }
                    }
                }

                // -------------------------------------------------------------
                // PASO 3: Pagos Recibidos (ORCT / RCT2) contra Facturas (13) y Anticipos (203)
                // -------------------------------------------------------------
                $invPayments = []; // invEntry => [rctEntry => [...]]
                $dpPayments  = []; // dpEntry  => [rctEntry => [...]]
                $allOrcts    = []; // rctEntry => ['transId' => int, 'docNum' => int, ...]

                if (!empty($allInvEntries)) {
                    foreach (array_chunk($allInvEntries, 250) as $chunk) {
                        $inList = implode(',', $chunk);
                        $rsRct  = @odbc_exec($conn, "
                            SELECT
                                R2.\"DocEntry\"  AS \"TargetEntry\",
                                R2.\"SumApplied\" AS \"SumApplied\",
                                P.\"DocEntry\"   AS \"RctEntry\",
                                P.\"DocNum\"     AS \"RctNum\",
                                TO_VARCHAR(P.\"DocDate\", 'YYYY-MM-DD') AS \"DocDate\",
                                IFNULL(P.\"TransId\", 0)   AS \"TransId\",
                                IFNULL(P.\"CashSum\", 0)   AS \"CashSum\",
                                IFNULL(P.\"TrsfrSum\", 0)  AS \"TrsfrSum\",
                                IFNULL(P.\"CheckSum\", 0)  AS \"CheckSum\",
                                IFNULL(P.\"CreditSum\", 0) AS \"CreditSum\",
                                IFNULL(P.\"BoeSum\", 0)    AS \"BoeSum\",
                                IFNULL(P.\"PayMth\", '')   AS \"PayMth\"
                            FROM \"RCT2\" R2
                            INNER JOIN \"ORCT\" P ON P.\"DocEntry\" = R2.\"DocNum\"
                            WHERE R2.\"InvType\" = 13
                              AND R2.\"DocEntry\" IN ({$inList})
                              AND IFNULL(P.\"Canceled\", 'N') = 'N'
                        ");
                        if ($rsRct) {
                            while ($r = odbc_fetch_array($rsRct)) {
                                $inv  = (int) $r['TargetEntry'];
                                $rct  = (int) $r['RctEntry'];
                                $item = [
                                    'rctEntry'   => $rct,
                                    'rctNum'     => (int) $r['RctNum'],
                                    'docDate'    => trim((string) ($r['DocDate'] ?? '')),
                                    'sumApplied' => (float) ($r['SumApplied'] ?? 0),
                                    'transId'    => (int) ($r['TransId'] ?? 0),
                                    'methods'    => $this->resolveOrctPaymentMethods($r),
                                    'isAdvance'  => false,
                                ];
                                $invPayments[$inv][$rct] = $item;
                                $allOrcts[$rct]          = $item;
                            }
                            odbc_free_result($rsRct);
                        }
                    }
                }

                $allDpEntries = array_keys($downPayments);
                if (!empty($allDpEntries)) {
                    foreach (array_chunk($allDpEntries, 250) as $chunk) {
                        $inList = implode(',', $chunk);
                        $rsRctD = @odbc_exec($conn, "
                            SELECT
                                R2.\"DocEntry\"  AS \"TargetEntry\",
                                R2.\"SumApplied\" AS \"SumApplied\",
                                P.\"DocEntry\"   AS \"RctEntry\",
                                P.\"DocNum\"     AS \"RctNum\",
                                TO_VARCHAR(P.\"DocDate\", 'YYYY-MM-DD') AS \"DocDate\",
                                IFNULL(P.\"TransId\", 0)   AS \"TransId\",
                                IFNULL(P.\"CashSum\", 0)   AS \"CashSum\",
                                IFNULL(P.\"TrsfrSum\", 0)  AS \"TrsfrSum\",
                                IFNULL(P.\"CheckSum\", 0)  AS \"CheckSum\",
                                IFNULL(P.\"CreditSum\", 0) AS \"CreditSum\",
                                IFNULL(P.\"BoeSum\", 0)    AS \"BoeSum\",
                                IFNULL(P.\"PayMth\", '')   AS \"PayMth\"
                            FROM \"RCT2\" R2
                            INNER JOIN \"ORCT\" P ON P.\"DocEntry\" = R2.\"DocNum\"
                            WHERE R2.\"InvType\" = 203
                              AND R2.\"DocEntry\" IN ({$inList})
                              AND IFNULL(P.\"Canceled\", 'N') = 'N'
                        ");
                        if ($rsRctD) {
                            while ($r = odbc_fetch_array($rsRctD)) {
                                $dp   = (int) $r['TargetEntry'];
                                $rct  = (int) $r['RctEntry'];
                                $item = [
                                    'rctEntry'   => $rct,
                                    'rctNum'     => (int) $r['RctNum'],
                                    'docDate'    => trim((string) ($r['DocDate'] ?? '')),
                                    'sumApplied' => (float) ($r['SumApplied'] ?? 0),
                                    'transId'    => (int) ($r['TransId'] ?? 0),
                                    'methods'    => $this->resolveOrctPaymentMethods($r),
                                    'isAdvance'  => true,
                                ];
                                $dpPayments[$dp][$rct] = $item;
                                $allOrcts[$rct]        = $item;
                            }
                            odbc_free_result($rsRctD);
                        }
                    }
                }

                // -------------------------------------------------------------
                // PASO 4: Conciliación interna (OITR / ITR1) para Facturas (13) y Anticipos (203)
                // También recupera Pagos a Cuenta (ORCT SrcObjTyp=24) aplicados por reconciliación manual
                // -------------------------------------------------------------
                $docRecons       = []; // "13:invEntry" o "203:dpEntry" => ['reconNums' => [...], 'maxDate' => 'YYYY-MM-DD']
                $reconToTargets  = []; // reconNum => [['type' => 13|203, 'entry' => int], ...]

                foreach ([13 => $allInvEntries, 203 => $allDpEntries] as $srcType => $docList) {
                    if (empty($docList)) {
                        continue;
                    }
                    foreach (array_chunk($docList, 250) as $chunk) {
                        $inList = implode(',', $chunk);
                        $rsRec  = @odbc_exec($conn, "
                            SELECT DISTINCT
                                I1.\"SrcObjAbs\" AS \"TargetEntry\",
                                R.\"ReconNum\",
                                TO_VARCHAR(R.\"ReconDate\", 'YYYY-MM-DD') AS \"ReconDate\"
                            FROM \"ITR1\" I1
                            INNER JOIN \"OITR\" R ON R.\"ReconNum\" = I1.\"ReconNum\"
                            WHERE I1.\"SrcObjTyp\" = '{$srcType}'
                              AND I1.\"SrcObjAbs\" IN ({$inList})
                              AND IFNULL(R.\"Canceled\", 'N') = 'N'
                        ");
                        if ($rsRec) {
                            while ($r = odbc_fetch_array($rsRec)) {
                                $tEnt   = (int) $r['TargetEntry'];
                                $recNum = (int) $r['ReconNum'];
                                $recDt  = trim((string) ($r['ReconDate'] ?? ''));
                                $k      = "{$srcType}:{$tEnt}";

                                if (!isset($docRecons[$k])) {
                                    $docRecons[$k] = ['reconNums' => [], 'maxDate' => ''];
                                }
                                $docRecons[$k]['reconNums'][$recNum] = true;
                                if ($recDt !== '' && $recDt > $docRecons[$k]['maxDate']) {
                                    $docRecons[$k]['maxDate'] = $recDt;
                                }
                                $reconToTargets[$recNum][] = ['type' => $srcType, 'entry' => $tEnt];
                            }
                            odbc_free_result($rsRec);
                        }
                    }
                }

                // Buscar contrapartidas ORCT (SrcObjTyp = '24') en las reconciliaciones encontradas (pagos a cuenta / anticipos en cuenta)
                $allReconNums = array_keys($reconToTargets);
                if (!empty($allReconNums)) {
                    foreach (array_chunk($allReconNums, 250) as $chunk) {
                        $inList = implode(',', $chunk);
                        $rsRecP = @odbc_exec($conn, "
                            SELECT DISTINCT
                                I1.\"ReconNum\",
                                I1.\"ReconSum\",
                                P.\"DocEntry\"   AS \"RctEntry\",
                                P.\"DocNum\"     AS \"RctNum\",
                                TO_VARCHAR(P.\"DocDate\", 'YYYY-MM-DD') AS \"DocDate\",
                                IFNULL(P.\"TransId\", 0)   AS \"TransId\",
                                IFNULL(P.\"CashSum\", 0)   AS \"CashSum\",
                                IFNULL(P.\"TrsfrSum\", 0)  AS \"TrsfrSum\",
                                IFNULL(P.\"CheckSum\", 0)  AS \"CheckSum\",
                                IFNULL(P.\"CreditSum\", 0) AS \"CreditSum\",
                                IFNULL(P.\"BoeSum\", 0)    AS \"BoeSum\",
                                IFNULL(P.\"PayMth\", '')   AS \"PayMth\",
                                IFNULL(P.\"NoDocSum\", 0)  AS \"NoDocSum\"
                            FROM \"ITR1\" I1
                            INNER JOIN \"ORCT\" P ON P.\"DocEntry\" = I1.\"SrcObjAbs\"
                            WHERE I1.\"ReconNum\" IN ({$inList})
                              AND I1.\"SrcObjTyp\" = '24'
                              AND IFNULL(P.\"Canceled\", 'N') = 'N'
                        ");
                        if ($rsRecP) {
                            while ($r = odbc_fetch_array($rsRecP)) {
                                $recNum   = (int) $r['ReconNum'];
                                $rct      = (int) $r['RctEntry'];
                                $onAcct   = ((float) ($r['NoDocSum'] ?? 0)) > 0.0001;
                                $itemBase = [
                                    'rctEntry'   => $rct,
                                    'rctNum'     => (int) $r['RctNum'],
                                    'docDate'    => trim((string) ($r['DocDate'] ?? '')),
                                    'sumApplied' => (float) ($r['ReconSum'] ?? 0),
                                    'transId'    => (int) ($r['TransId'] ?? 0),
                                    'methods'    => $this->resolveOrctPaymentMethods($r),
                                    'isAdvance'  => $onAcct,
                                ];
                                $allOrcts[$rct] = $itemBase;

                                foreach (($reconToTargets[$recNum] ?? []) as $tgt) {
                                    if ($tgt['type'] === 13 && !isset($invPayments[$tgt['entry']][$rct])) {
                                        $invPayments[$tgt['entry']][$rct] = $itemBase;
                                    } elseif ($tgt['type'] === 203 && !isset($dpPayments[$tgt['entry']][$rct])) {
                                        $itemAdv = $itemBase;
                                        $itemAdv['isAdvance'] = true;
                                        $dpPayments[$tgt['entry']][$rct] = $itemAdv;
                                    }
                                }
                            }
                            odbc_free_result($rsRecP);
                        }
                    }
                }

                // -------------------------------------------------------------
                // PASO 5: Conciliación bancaria / externa de los pagos (JDT1.ExtrMatch > 0)
                // -------------------------------------------------------------
                $transIdsToCheck = [];
                foreach ($allOrcts as $p) {
                    if (!empty($p['transId'])) {
                        $transIdsToCheck[(int) $p['transId']] = true;
                    }
                }

                $transBankRec = []; // transId => bool (true si tiene línea contable/banco con ExtrMatch > 0)
                if (!empty($transIdsToCheck)) {
                    foreach (array_chunk(array_keys($transIdsToCheck), 250) as $chunk) {
                        $inList = implode(',', $chunk);
                        $rsJdt  = @odbc_exec($conn, "
                            SELECT
                                J.\"TransId\",
                                MAX(CASE WHEN IFNULL(J.\"ExtrMatch\", 0) > 0 THEN 1 ELSE 0 END) AS \"HasBankRec\"
                            FROM \"JDT1\" J
                            WHERE J.\"TransId\" IN ({$inList})
                              AND J.\"Account\" = J.\"ShortName\"
                              AND IFNULL(J.\"Debit\", 0) > 0
                            GROUP BY J.\"TransId\"
                        ");
                        if ($rsJdt) {
                            while ($r = odbc_fetch_array($rsJdt)) {
                                $transBankRec[(int) $r['TransId']] = ((int) ($r['HasBankRec'] ?? 0)) === 1;
                            }
                            odbc_free_result($rsJdt);
                        }
                    }
                }

                // -------------------------------------------------------------
                // PASO 6: Consolidar estado final por cada entrega
                // -------------------------------------------------------------
                foreach ($idxToDln as $rowIdx => $dlnEntry) {
                    $invIds = array_keys($dlnToInvEntries[$dlnEntry] ?? []);
                    $ovIds  = array_keys($dlnToOvEntries[$dlnEntry] ?? []);

                    // Reunir anticipos de las facturas (INV9) + anticipos de la OV origen (DPI1)
                    $dpIdsMap = [];
                    foreach ($invIds as $invId) {
                        foreach (array_keys($invToDpEntries[$invId] ?? []) as $dpId) {
                            $dpIdsMap[$dpId] = true;
                        }
                    }
                    foreach ($ovIds as $ovId) {
                        foreach (array_keys($ovToDpEntries[$ovId] ?? []) as $dpId) {
                            $dpIdsMap[$dpId] = true;
                        }
                    }
                    $dpIds = array_keys($dpIdsMap);

                    $invDocLabels  = [];
                    $payDocLabels  = [];
                    $methodsSet    = [];
                    $paymentDates  = [];
                    $reconNumsSet  = [];
                    $reconDates    = [];
                    $bankRecFlags  = [];

                    $hasDirectPay  = false;
                    $hasAdvancePay = false;
                    $paidTotal     = 0.0;
                    $invTotalGross = 0.0;
                    $invOpenTotal  = 0.0;
                    $reconciledCnt = 0;
                    $reconcilable  = 0;

                    foreach ($invIds as $invId) {
                        $inv = $invoices[$invId] ?? null;
                        if (!$inv) {
                            continue;
                        }
                        $pref           = $inv['isIns'] === 'Y' ? 'Res ' : 'Fac ';
                        $invDocLabels[] = $pref . ($inv['seriesName'] !== '' ? ($inv['seriesName'] . '-') : '#') . $inv['docNum'];

                        $openAmt        = max(0.0, $inv['docTotal'] - $inv['paidToDate']);
                        $invTotalGross += ($inv['docTotal'] + $inv['dpmGross']);
                        $invOpenTotal  += $openAmt;
                        $paidTotal     += ($inv['paidToDate'] + $inv['dpmGross']);

                        if ($inv['dpmGross'] > 0.0001) {
                            $hasAdvancePay = true;
                        }

                        if (!empty($invPayments[$invId])) {
                            foreach ($invPayments[$invId] as $p) {
                                if ($p['isAdvance']) {
                                    $hasAdvancePay  = true;
                                    $payDocLabels['PA-' . $p['rctNum']] = 'Pag.Cta #' . $p['rctNum'];
                                } else {
                                    $hasDirectPay   = true;
                                    $payDocLabels['P-' . $p['rctNum']]  = 'Pago #' . $p['rctNum'];
                                }
                                foreach ($p['methods'] as $m) {
                                    $methodsSet[$m] = true;
                                }
                                if ($p['docDate'] !== '') {
                                    $paymentDates[] = $p['docDate'];
                                }
                                if (!empty($p['transId']) && array_key_exists($p['transId'], $transBankRec)) {
                                    $bankRecFlags[] = $transBankRec[$p['transId']];
                                }
                            }
                        }

                        if ($inv['paidToDate'] > 0.0001 || $inv['dpmGross'] > 0.0001 || $inv['docStatus'] === 'C') {
                            $reconcilable++;
                            $rk = "13:{$invId}";
                            if (!empty($docRecons[$rk])) {
                                $reconciledCnt++;
                                foreach (array_keys($docRecons[$rk]['reconNums']) as $rn) {
                                    $reconNumsSet[$rn] = true;
                                }
                                if ($docRecons[$rk]['maxDate'] !== '') {
                                    $reconDates[] = $docRecons[$rk]['maxDate'];
                                }
                            }
                        }
                    }

                    // Procesar Anticipos (ODPI) y sus pagos
                    $dpPaidOnly = 0.0;
                    foreach ($dpIds as $dpId) {
                        $dp = $downPayments[$dpId] ?? null;
                        if (!$dp) {
                            continue;
                        }
                        if ($dp['paidToDate'] > 0.0001 || !empty($dpPayments[$dpId])) {
                            $hasAdvancePay = true;
                            $dpPaidOnly   += $dp['paidToDate'];
                            $payDocLabels['A-' . $dp['docNum']] = 'Ant #' . $dp['docNum'];

                            if (!empty($dpPayments[$dpId])) {
                                foreach ($dpPayments[$dpId] as $p) {
                                    $payDocLabels['P-' . $p['rctNum']] = 'Pago #' . $p['rctNum'];
                                    foreach ($p['methods'] as $m) {
                                        $methodsSet[$m] = true;
                                    }
                                    if ($p['docDate'] !== '') {
                                        $paymentDates[] = $p['docDate'];
                                    }
                                    if (!empty($p['transId']) && array_key_exists($p['transId'], $transBankRec)) {
                                        $bankRecFlags[] = $transBankRec[$p['transId']];
                                    }
                                }
                            } elseif ($dp['docDate'] !== '') {
                                $paymentDates[] = $dp['docDate'];
                            }

                            $reconcilable++;
                            $rk = "203:{$dpId}";
                            if (!empty($docRecons[$rk])) {
                                $reconciledCnt++;
                                foreach (array_keys($docRecons[$rk]['reconNums']) as $rn) {
                                    $reconNumsSet[$rn] = true;
                                }
                                if ($docRecons[$rk]['maxDate'] !== '') {
                                    $reconDates[] = $docRecons[$rk]['maxDate'];
                                }
                            }
                        }
                    }

                    // Determinar estatus de pago de la entrega
                    $deliveryTotal = (float) ($rows[$rowIdx]['total'] ?? 0);
                    $payStatus     = 'UNPAID';
                    $payStatusLbl  = 'Pendiente';

                    if (!empty($invIds)) {
                        if ($invOpenTotal <= 0.01 && ($paidTotal > 0.0001 || $reconciledCnt > 0)) {
                            $payStatus    = 'PAID';
                            $payStatusLbl = 'Pagada';
                        } elseif ($paidTotal > 0.0001) {
                            $payStatus    = 'PARTIAL';
                            $payStatusLbl = 'Parcial';
                        } elseif ($dpPaidOnly > 0.0001) {
                            $paidTotal    = $dpPaidOnly;
                            $payStatus    = ($deliveryTotal > 0 && $dpPaidOnly >= ($deliveryTotal - 0.01)) ? 'PAID' : 'PARTIAL';
                            $payStatusLbl = $payStatus === 'PAID' ? 'Pagada' : 'Parcial';
                        }
                    } elseif ($dpPaidOnly > 0.0001) {
                        // Entrega aún sin factura pero cubierta por Anticipo pagado en la OV
                        $paidTotal    = $dpPaidOnly;
                        $payStatus    = ($deliveryTotal > 0 && $dpPaidOnly >= ($deliveryTotal - 0.01)) ? 'PAID' : 'PARTIAL';
                        $payStatusLbl = $payStatus === 'PAID' ? 'Pagada' : 'Parcial';
                    }

                    // Origen del pago
                    $paySource    = 'NONE';
                    $paySourceLbl = '';
                    if ($payStatus !== 'UNPAID') {
                        if ($hasDirectPay && $hasAdvancePay) {
                            $paySource    = 'PAGO_ANTICIPO';
                            $paySourceLbl = 'Pago + Anticipo';
                        } elseif ($hasAdvancePay) {
                            $paySource    = 'ANTICIPO';
                            $paySourceLbl = 'Anticipo';
                        } elseif ($hasDirectPay) {
                            $paySource    = 'PAGO';
                            $paySourceLbl = 'Pago Cliente';
                        } else {
                            $paySource    = 'CONCILIACION';
                            $paySourceLbl = 'Conciliación / NC';
                        }
                    }

                    // Conciliación interna y bancaria
                    $recStatus = 'NA';
                    $recLabel  = '-';
                    if ($payStatus !== 'UNPAID') {
                        if ($reconciledCnt > 0 && $reconciledCnt >= $reconcilable) {
                            $recStatus = 'SI';
                            $recLabel  = 'Conciliado';
                        } elseif ($reconciledCnt > 0) {
                            $recStatus = 'PARCIAL';
                            $recLabel  = 'Parcial';
                        } else {
                            $recStatus = 'NO';
                            $recLabel  = 'Sin conciliar';
                        }
                    }

                    $bankRec = null;
                    if (!empty($bankRecFlags)) {
                        $bankRec = !in_array(false, $bankRecFlags, true);
                    }

                    $latestPayDate = '';
                    if (!empty($paymentDates)) {
                        rsort($paymentDates);
                        $latestPayDate = $paymentDates[0];
                    }

                    $latestRecDate = '';
                    if (!empty($reconDates)) {
                        rsort($reconDates);
                        $latestRecDate = $reconDates[0];
                    }

                    $rows[$rowIdx]['paymentStatus']      = $payStatus;
                    $rows[$rowIdx]['paymentStatusLabel'] = $payStatusLbl;
                    $rows[$rowIdx]['paymentSource']      = $paySource;
                    $rows[$rowIdx]['paymentSourceLabel'] = $paySourceLbl;
                    $rows[$rowIdx]['paymentMethod']      = implode(' / ', array_keys($methodsSet));
                    $rows[$rowIdx]['paymentDate']        = $latestPayDate;
                    $rows[$rowIdx]['paymentDocs']        = implode(', ', array_values($payDocLabels));
                    $rows[$rowIdx]['invoiceDocs']        = implode(', ', array_unique($invDocLabels));
                    $rows[$rowIdx]['paidAmount']         = round($paidTotal, 2);
                    $rows[$rowIdx]['reconciledStatus']   = $recStatus;
                    $rows[$rowIdx]['reconciledLabel']    = $recLabel;
                    $rows[$rowIdx]['reconciledDate']     = $latestRecDate;
                    $rows[$rowIdx]['reconciledNum']      = implode(', ', array_keys($reconNumsSet));
                    $rows[$rowIdx]['bankReconciled']     = $bankRec;
                }
            } catch (Throwable $e) {
                log_message('warning', "DeliveriesSAPController::attachPaymentInfoBatch (Emp {$empId}) -> " . $e->getMessage());
            } finally {
                if ($conn) {
                    @odbc_close($conn);
                }
            }
        }

        return $rows;
    }

    // =========================================================================
    // 3. FORMULARIOS: NUEVA ENTREGA, EDITAR Y CONSULTA HISTÓRICA SAP
    // =========================================================================

    public function newDelivery()
    {
        $auth = service('authentication');
        if (!$auth->check()) {
            return redirect()->route('admin');
        }

        $uid        = (int) user()->id;
        $empresas   = $this->getAuthorizedEmpresas($uid);
        $defaultEmp = !empty($empresas[0]['id']) ? (int) $empresas[0]['id'] : 0;
        $today      = date('Y-m-d');

        $delivery = [
            'id'                => 0,
            'UUID'              => '',
            'idEmpresa'         => $defaultEmp,
            'idSucursal'        => 0,
            'bplIdSAP'          => 0,
            'deliveryType'      => 'GENERAL',
            'sapObjType'        => 15,
            'seriesSAP'         => 0,
            'seriesName'        => '',
            'codigo'            => 0,
            'folioInterno'      => '0',
            'tipoVenta'         => 'C',
            'whsCode'           => '',
            'idPriceList'       => 0,
            'namePriceList'     => '',
            'idVendedor'        => $uid,
            'nombreVendedor'    => trim((string) ((user()->firstname ?? '') . ' ' . (user()->lastname ?? ''))) ?: (string) user()->username,
            'slpCodeSAP'        => '',
            'ownerCodeSAP'      => '',
            'cardCode'          => '',
            'cardName'          => '',
            'rfc'               => '',
            'cntctCode'         => '',
            'numAtCard'         => '',
            'moneda'            => 'MXP',
            'tipoCambio'        => 1.000000,
            'fecha'             => $today,
            'fechaEntrega'      => $today,
            'fechaDocumento'    => $today,
            'horaSalida'        => date('Hi'),
            'proyecto'          => '',
            'payToCode'         => '',
            'shipToCode'        => '',
            'activoF'           => '',
            'nombreOlla'        => '',
            'chofer'            => '',
            'nombreChofer'      => '',
            'bomba'             => '',
            'empBomba'          => '',
            'empBombaName'      => '',
            'autorizador'       => '',
            'nombreAutorizador' => '',
            'authorized'        => 'U',
            'placa'             => '',
            'vehiculo'          => '',
            'conductor'         => '',
            'reveni'            => '',
            'gravaMM'           => '',
            'resistencia'       => '',
            'quantityC'         => '',
            'aceptaDesv'        => 'N',
            'cancelarFlag'      => 'N',
            'docEntryOF'        => '',
            'docNumOF'          => '',
            'ofStatus'          => '',
            'jsonVales'         => '[]',
            'vale'              => '',
            'valeUsado'         => '',
            'docEntryOV'        => '',
            'baseType'          => '',
            'baseEntry'         => '',
            'baseDocNum'        => '',
            'porcIva'           => 16.00,
            'descuentoPrcnt'    => 0.0000,
            'descuentoSum'      => 0.00,
            'neto'              => 0.00,
            'impuesto'          => 0.00,
            'total'             => 0.00,
            'observaciones'     => '',
            'productos'         => '[]',
            'numImpresion'      => 0,
            'status'            => 'BOR',
            'sapSynced'         => 0,
            'sapDocEntry'       => 0,
            'sapDocNum'         => 0,
        ];

        return view('julio101290\boilerplateservicelayer\Views\newDeliverySAP', [
            'title'          => 'Nueva Entrega de Mercancía SAP',
            'delivery'       => $delivery,
            'empresas'       => $empresas,
            'nombreSucursal' => '',
            'isReadOnly'     => false,
            'canProduction'  => has_permission('deliveriesSAP-production') || in_groups('super-admin'),
            'canVouchers'    => has_permission('deliveriesSAP-vouchers') || in_groups('super-admin'),
            'canSendSap'     => has_permission('deliveriesSAP-send-sap') || in_groups('super-admin'),
            'canReprint'     => has_permission('deliveriesSAP-reprint') || in_groups('super-admin'),
        ]);
    }

    public function editDelivery(string $uuid)
    {
        $auth = service('authentication');
        if (!$auth->check()) {
            return redirect()->route('admin');
        }

        $uid        = (int) user()->id;
        $empresas   = $this->getAuthorizedEmpresas($uid);
        $empresasID = count($empresas) === 0 ? [0] : array_map('intval', array_column($empresas, 'id'));

        $delivery = $this->deliveriesModel
            ->whereIn('idEmpresa', $empresasID)
            ->where('UUID', $uuid)
            ->first();

        if (!$delivery) {
            return redirect()->to(base_url('admin/deliveriesSAP'))->with('error', 'Entrega no encontrada o sin acceso.');
        }

        $authSucIds = $this->getAuthorizedSucursalIds($uid, (int) $delivery['idEmpresa']);
        if (!in_array((int) $delivery['idSucursal'], $authSucIds, true)) {
            return redirect()->to(base_url('admin/deliveriesSAP'))->with('error', 'No tienes acceso autorizado a la sucursal de esta entrega.');
        }

        $canViewAll = has_permission('deliveriesSAP-view-all') || in_groups('super-admin');
        if (
            !$canViewAll &&
            (int) $delivery['idVendedor'] !== $uid &&
            (int) ($delivery['created_by'] ?? 0) !== $uid
        ) {
            return redirect()->to(base_url('admin/deliveriesSAP'))->with('error', 'No tienes permiso para ver esta entrega.');
        }

        $sucursal       = !empty($delivery['idSucursal']) ? $this->sucursales->find((int) $delivery['idSucursal']) : null;
        $nombreSucursal = $sucursal ? trim((string) (($sucursal['key'] ?? '') . ' ' . ($sucursal['name'] ?? ''))) : '';

        return view('julio101290\boilerplateservicelayer\Views\newDeliverySAP', [
            'title'          => 'Entrega SAP #' . ($delivery['sapDocNum'] ?: $delivery['codigo']),
            'delivery'       => $delivery,
            'empresas'       => $empresas,
            'nombreSucursal' => $nombreSucursal,
            'isReadOnly'     => ((int) ($delivery['sapSynced'] ?? 0) === 1),
            'canProduction'  => has_permission('deliveriesSAP-production') || in_groups('super-admin'),
            'canVouchers'    => has_permission('deliveriesSAP-vouchers') || in_groups('super-admin'),
            'canSendSap'     => has_permission('deliveriesSAP-send-sap') || in_groups('super-admin'),
            'canReprint'     => has_permission('deliveriesSAP-reprint') || in_groups('super-admin'),
        ]);
    }

    public function viewSapDelivery(int $idEmpresa, int $docEntry)
    {
        $auth = service('authentication');
        if (!$auth->check()) {
            return redirect()->route('admin');
        }

        $uid        = (int) user()->id;
        $empresas   = $this->getAuthorizedEmpresas($uid);
        $empresasID = count($empresas) === 0 ? [0] : array_map('intval', array_column($empresas, 'id'));

        if (!in_array($idEmpresa, $empresasID, true) || $docEntry <= 0) {
            return redirect()->to(base_url('admin/deliveriesSAP'))->with('error', 'Sin acceso a la entrega solicitada.');
        }

        $existing = $this->deliveriesModel
            ->where('idEmpresa', $idEmpresa)
            ->where('sapSynced', 1)
            ->where('sapDocEntry', $docEntry)
            ->first();
        if ($existing && !empty($existing['UUID'])) {
            return redirect()->to(base_url('admin/deliveriesSAP/edit/' . $existing['UUID']));
        }

        try {
            $snap = $this->loadDeliverySnapshotFromSAP($idEmpresa, $docEntry);
        } catch (Throwable $e) {
            return redirect()->to(base_url('admin/deliveriesSAP'))->with('error', $e->getMessage());
        }

        $authBpls = $this->getAuthorizedBplIds($uid, $idEmpresa);
        $docBpl   = (int) ($snap['delivery']['bplIdSAP'] ?? 0);
        if ($docBpl > 0 && !in_array($docBpl, $authBpls, true)) {
            return redirect()->to(base_url('admin/deliveriesSAP'))->with('error', 'No tienes acceso autorizado a la sucursal de esta entrega SAP.');
        }

        return view('julio101290\boilerplateservicelayer\Views\newDeliverySAP', [
            'title'          => 'Entrega SAP #' . $snap['delivery']['sapDocNum'] . ' (Origen SAP)',
            'delivery'       => $snap['delivery'],
            'empresas'       => $empresas,
            'nombreSucursal' => $snap['nombreSucursal'],
            'isReadOnly'     => true,
            'canProduction'  => false,
            'canVouchers'    => true,
            'canSendSap'     => false,
            'canReprint'     => has_permission('deliveriesSAP-reprint') || in_groups('super-admin'),
        ]);
    }

    protected function loadDeliverySnapshotFromSAP(int $idEmpresa, int $docEntry): array
    {
        $conn = $this->connectODBC($idEmpresa);
        try {
            $sqlHdr = "
                SELECT
                    T0.\"DocEntry\", T0.\"DocNum\", T0.\"Series\", T0.\"DocStatus\",
                    IFNULL(T0.\"CANCELED\", 'N') AS \"CANCELED\",
                    TO_VARCHAR(T0.\"DocDate\", 'YYYY-MM-DD') AS \"DocDate\",
                    TO_VARCHAR(T0.\"DocDueDate\", 'YYYY-MM-DD') AS \"DocDueDate\",
                    TO_VARCHAR(T0.\"TaxDate\", 'YYYY-MM-DD') AS \"TaxDate\",
                    T0.\"CardCode\", IFNULL(T0.\"CardName\", '') AS \"CardName\",
                    IFNULL(T0.\"LicTradNum\", '') AS \"RFC\",
                    T0.\"CntctCode\", IFNULL(T0.\"NumAtCard\", '') AS \"NumAtCard\",
                    IFNULL(T0.\"DocCur\", 'MXP') AS \"DocCur\",
                    IFNULL(T0.\"DocRate\", 1) AS \"DocRate\",
                    IFNULL(T0.\"BPLId\", 0) AS \"BPLId\",
                    IFNULL(T0.\"BPLName\", '') AS \"BPLName\",
                    T0.\"SlpCode\", T0.\"OwnerCode\", IFNULL(T0.\"Project\", '') AS \"Project\",
                    IFNULL(T0.\"DiscPrcnt\", 0) AS \"DiscPrcnt\",
                    IFNULL(T0.\"DiscSum\", 0) AS \"DiscSum\",
                    IFNULL(T0.\"VatSum\", 0) AS \"VatSum\",
                    IFNULL(T0.\"DocTotal\", 0) AS \"DocTotal\",
                    IFNULL(T0.\"PayToCode\", '') AS \"PayToCode\",
                    IFNULL(T0.\"ShipToCode\", '') AS \"ShipToCode\",
                    IFNULL(T0.\"Comments\", '') AS \"Comments\",
                    IFNULL(S.\"SeriesName\", '') AS \"SeriesName\",
                    IFNULL(T0.\"U_FolioInterno\", '0') AS \"U_FolioInterno\",
                    IFNULL(T0.\"U_TipoVenta\", 'C') AS \"U_TipoVenta\",
                    IFNULL(T0.\"U_WhsCode\", '') AS \"U_WhsCode\",
                    IFNULL(T0.\"U_ListName\", '') AS \"U_ListName\",
                    IFNULL(T0.\"U_HoraSalida\", 0) AS \"U_HoraSalida\",
                    IFNULL(T0.\"U_ActivoF\", '') AS \"U_ActivoF\",
                    IFNULL(T0.\"U_NombreOlla\", '') AS \"U_NombreOlla\",
                    T0.\"U_Chofer\",
                    TRIM(IFNULL(CH.\"firstName\", '') || ' ' || IFNULL(CH.\"middleName\", '') || ' ' || IFNULL(CH.\"lastName\", '')) AS \"NombreChofer\",
                    IFNULL(T0.\"U_Bomba\", '') AS \"U_Bomba\",
                    T0.\"U_EmpBomba\", IFNULL(T0.\"U_EmpBombaName\", '') AS \"U_EmpBombaName\",
                    T0.\"U_Autorizador\", IFNULL(T0.\"U_NombreEmpleado\", '') AS \"U_NombreEmpleado\",
                    IFNULL(T0.\"U_Authorized\", 'U') AS \"U_Authorized\",
                    IFNULL(T0.\"U_Placa\", '') AS \"U_Placa\",
                    IFNULL(T0.\"U_Vehiculo\", '') AS \"U_Vehiculo\",
                    IFNULL(T0.\"U_Conductor\", '') AS \"U_Conductor\",
                    IFNULL(T0.\"U_Reveni\", '') AS \"U_Reveni\",
                    IFNULL(T0.\"U_GravaMM\", '') AS \"U_GravaMM\",
                    IFNULL(T0.\"U_Resistencia\", '') AS \"U_Resistencia\",
                    T0.\"U_QuantityC\",
                    IFNULL(T0.\"U_AceptaDesv\", 'N') AS \"U_AceptaDesv\",
                    IFNULL(T0.\"U_Cancelar\", 'N') AS \"U_Cancelar\",
                    IFNULL(T0.\"U_DocEntryOF\", 0) AS \"U_DocEntryOF\",
                    IFNULL(W.\"DocNum\", 0) AS \"OFDocNum\",
                    IFNULL(W.\"Status\", '') AS \"OFStatus\",
                    IFNULL(T0.\"U_DocEntryOV\", 0) AS \"U_DocEntryOV\",
                    IFNULL(T0.\"U_NumImpresion\", 0) AS \"U_NumImpresion\",
                    IFNULL(T0.\"U_userName\", IFNULL(U.\"U_NAME\", '')) AS \"CreatorName\"
                FROM \"ODLN\" T0
                LEFT JOIN \"NNM1\" S ON S.\"Series\" = T0.\"Series\"
                LEFT JOIN \"OWOR\" W ON W.\"DocEntry\" = T0.\"U_DocEntryOF\"
                LEFT JOIN \"OHEM\" CH ON CH.\"empID\" = T0.\"U_Chofer\"
                LEFT JOIN \"OUSR\" U ON U.\"USERID\" = T0.\"UserSign\"
                WHERE T0.\"DocEntry\" = {$docEntry}
                LIMIT 1
            ";

            $rsH = odbc_exec($conn, $sqlHdr);
            $rH  = $rsH ? odbc_fetch_array($rsH) : null;
            if ($rsH) {
                odbc_free_result($rsH);
            }
            if (!$rH) {
                throw new Exception("No se encontró la Entrega DocEntry {$docEntry} en SAP (ODLN).");
            }

            $lines    = [];
            $baseType = 0;
            $baseEnt  = 0;
            $baseNum  = '';
            $rsL      = odbc_exec($conn, "
                SELECT
                    L.\"LineNum\", L.\"ItemCode\", IFNULL(L.\"Dscription\", '') AS \"Dscription\",
                    IFNULL(L.\"Quantity\", 0) AS \"Quantity\",
                    IFNULL(L.\"PriceBefDi\", L.\"Price\") AS \"Price\",
                    IFNULL(L.\"DiscPrcnt\", 0) AS \"DiscPrcnt\",
                    IFNULL(L.\"WhsCode\", '') AS \"WhsCode\",
                    IFNULL(L.\"TaxCode\", '') AS \"TaxCode\",
                    IFNULL(L.\"VatPrcnt\", 16) AS \"VatPrcnt\",
                    IFNULL(L.\"LineTotal\", 0) AS \"LineTotal\",
                    COALESCE(NULLIF(L.\"unitMsr\", ''), 'PZA') AS \"Uom\",
                    IFNULL(L.\"Project\", '') AS \"Project\",
                    IFNULL(L.\"OcrCode\", '') AS \"OcrCode\",
                    IFNULL(L.\"OcrCode2\", '') AS \"OcrCode2\",
                    IFNULL(L.\"OcrCode3\", '') AS \"OcrCode3\",
                    IFNULL(L.\"BaseType\", -1) AS \"BaseType\",
                    IFNULL(L.\"BaseEntry\", 0) AS \"BaseEntry\",
                    IFNULL(L.\"BaseLine\", -1) AS \"BaseLine\",
                    IFNULL(L.\"BaseRef\", '') AS \"BaseRef\",
                    IFNULL(I.\"ItmsGrpCod\", 0) AS \"ItmsGrpCod\",
                    IFNULL(I.\"QryGroup4\", 'N') AS \"QryGroup4\",
                    IFNULL(I.\"QryGroup12\", 'N') AS \"QryGroup12\"
                FROM \"DLN1\" L
                LEFT JOIN \"OITM\" I ON I.\"ItemCode\" = L.\"ItemCode\"
                WHERE L.\"DocEntry\" = {$docEntry}
                ORDER BY L.\"VisOrder\" ASC, L.\"LineNum\" ASC
            ");
            if ($rsL) {
                while ($rl = odbc_fetch_array($rsL)) {
                    $bt = (int) ($rl['BaseType'] ?? -1);
                    if ($baseType === 0 && in_array($bt, [17, 13, 23], true)) {
                        $baseType = $bt;
                        $baseEnt  = (int) ($rl['BaseEntry'] ?? 0);
                        $baseNum  = trim($this->toUtf8($rl['BaseRef'] ?? ''));
                    }
                    $grp = (int) ($rl['ItmsGrpCod'] ?? 0);
                    $lines[] = [
                        'clave'       => trim($this->toUtf8($rl['ItemCode'] ?? '')),
                        'descripcion' => trim($this->toUtf8($rl['Dscription'] ?? '')),
                        'uom'         => trim($this->toUtf8($rl['Uom'] ?? 'PZA')),
                        'whsCode'     => trim($this->toUtf8($rl['WhsCode'] ?? '')),
                        'cantidad'    => round((float) ($rl['Quantity'] ?? 0), 4),
                        'precio'      => round((float) ($rl['Price'] ?? 0), 4),
                        'descuento'   => round((float) ($rl['DiscPrcnt'] ?? 0), 4),
                        'taxCode'     => trim($this->toUtf8($rl['TaxCode'] ?? '')),
                        'taxRate'     => (float) ($rl['VatPrcnt'] ?? 16),
                        'proyecto'    => trim($this->toUtf8($rl['Project'] ?? '')),
                        'ocrCode'     => trim($this->toUtf8($rl['OcrCode'] ?? '')),
                        'ocrCode2'    => trim($this->toUtf8($rl['OcrCode2'] ?? '')),
                        'ocrCode3'    => trim($this->toUtf8($rl['OcrCode3'] ?? '')),
                        'itmsGrpCod'  => $grp,
                        'isConcreto'  => ($grp === 107 || strtoupper(trim((string) ($rl['QryGroup12'] ?? 'N'))) === 'Y'),
                        'usesVales'   => (strtoupper(trim((string) ($rl['QryGroup4'] ?? 'N'))) === 'Y'),
                        'total'       => round((float) ($rl['LineTotal'] ?? 0), 2),
                        'baseType'    => $bt > 0 ? $bt : null,
                        'baseEntry'   => (int) ($rl['BaseEntry'] ?? 0) ?: null,
                        'baseLine'    => ((int) ($rl['BaseLine'] ?? -1) >= 0) ? (int) $rl['BaseLine'] : null,
                    ];
                }
                odbc_free_result($rsL);
            }

            $valesCodes = [];
            $rsV = @odbc_exec($conn, "
                SELECT \"Code\" FROM \"@VALESINFO\"
                WHERE \"U_DOCENTRYUSO\" = {$docEntry}
                  AND IFNULL(\"U_OBJTYPEUSO\", 15) IN (0, 15)
                ORDER BY TO_INT(\"U_VALE\") ASC
            ");
            if ($rsV) {
                while ($rv = odbc_fetch_array($rsV)) {
                    $valesCodes[] = trim($this->toUtf8($rv['Code'] ?? ''));
                }
                odbc_free_result($rsV);
            }
        } finally {
            odbc_close($conn);
        }

        $bplId          = (int) ($rH['BPLId'] ?? 0);
        $idSucursal     = 0;
        $nombreSucursal = trim($this->toUtf8($rH['BPLName'] ?? ''));
        if ($bplId > 0) {
            $lk = $this->linkSapBranchOffice
                ->where('deleted_at', null)
                ->where('idEmpresa', $idEmpresa)
                ->where('idBranchOfficeSAP', $bplId)
                ->first();
            if ($lk && !empty($lk['idBranchOffice'])) {
                $idSucursal = (int) $lk['idBranchOffice'];
                $suc        = $this->sucursales->find($idSucursal);
                if ($suc) {
                    $nombreSucursal = trim((string) (($suc['key'] ?? '') . ' ' . ($suc['name'] ?? '')));
                }
            }
        }

        $localPrintCnt = (int) $this->deliveryLogModel->builder()
            ->where('sapObjType', 15)
            ->where('sapDocEntry', $docEntry)
            ->whereIn('action', ['PRINT', 'REPRINT'])
            ->countAllResults();

        $docTotal     = (float) ($rH['DocTotal'] ?? 0);
        $vatSum       = (float) ($rH['VatSum'] ?? 0);
        $neto         = round($docTotal - $vatSum, 2);
        $docEntryOF   = (int) ($rH['U_DocEntryOF'] ?? 0);
        $canceled     = strtoupper(trim((string) ($rH['CANCELED'] ?? 'N')));
        $docSt        = strtoupper(trim((string) ($rH['DocStatus'] ?? 'O')));
        $status       = $canceled === 'Y' ? 'CAN' : ($docSt === 'C' ? 'CER' : 'ABI');
        $deliveryType = $this->detectDeliveryType($lines, $docEntryOF, $valesCodes);

        $delivery = [
            'id'                => 0,
            'UUID'              => '',
            'idEmpresa'         => $idEmpresa,
            'idSucursal'        => $idSucursal,
            'bplIdSAP'          => $bplId,
            'deliveryType'      => $deliveryType,
            'sapObjType'        => 15,
            'seriesSAP'         => (int) ($rH['Series'] ?? 0),
            'seriesName'        => trim($this->toUtf8($rH['SeriesName'] ?? '')),
            'codigo'            => 0,
            'folioInterno'      => trim($this->toUtf8($rH['U_FolioInterno'] ?? '0')),
            'tipoVenta'         => trim($this->toUtf8($rH['U_TipoVenta'] ?? 'C')) ?: 'C',
            'whsCode'           => trim($this->toUtf8($rH['U_WhsCode'] ?? '')) ?: ($lines[0]['whsCode'] ?? ''),
            'idPriceList'       => 0,
            'namePriceList'     => trim($this->toUtf8($rH['U_ListName'] ?? '')),
            'idVendedor'        => 0,
            'nombreVendedor'    => trim($this->toUtf8($rH['CreatorName'] ?? '')),
            'slpCodeSAP'        => !empty($rH['SlpCode']) ? (int) $rH['SlpCode'] : '',
            'ownerCodeSAP'      => !empty($rH['OwnerCode']) ? (int) $rH['OwnerCode'] : '',
            'cardCode'          => trim($this->toUtf8($rH['CardCode'] ?? '')),
            'cardName'          => trim($this->toUtf8($rH['CardName'] ?? '')),
            'rfc'               => trim($this->toUtf8($rH['RFC'] ?? '')),
            'cntctCode'         => !empty($rH['CntctCode']) ? (int) $rH['CntctCode'] : '',
            'numAtCard'         => trim($this->toUtf8($rH['NumAtCard'] ?? '')),
            'moneda'            => trim($this->toUtf8($rH['DocCur'] ?? 'MXP')) ?: 'MXP',
            'tipoCambio'        => (float) ($rH['DocRate'] ?? 1) ?: 1.0,
            'fecha'             => trim((string) ($rH['DocDate'] ?? '')),
            'fechaEntrega'      => trim((string) ($rH['DocDueDate'] ?? '')),
            'fechaDocumento'    => trim((string) ($rH['TaxDate'] ?? '')),
            'horaSalida'        => !empty($rH['U_HoraSalida']) ? (string) $rH['U_HoraSalida'] : '',
            'proyecto'          => trim($this->toUtf8($rH['Project'] ?? '')),
            'payToCode'         => trim($this->toUtf8($rH['PayToCode'] ?? '')),
            'shipToCode'        => trim($this->toUtf8($rH['ShipToCode'] ?? '')),
            'activoF'           => trim($this->toUtf8($rH['U_ActivoF'] ?? '')),
            'nombreOlla'        => trim($this->toUtf8($rH['U_NombreOlla'] ?? '')),
            'chofer'            => !empty($rH['U_Chofer']) ? (int) $rH['U_Chofer'] : '',
            'nombreChofer'      => preg_replace('/\s+/', ' ', trim($this->toUtf8($rH['NombreChofer'] ?? ''))),
            'bomba'             => trim($this->toUtf8($rH['U_Bomba'] ?? '')),
            'empBomba'          => !empty($rH['U_EmpBomba']) ? (int) $rH['U_EmpBomba'] : '',
            'empBombaName'      => trim($this->toUtf8($rH['U_EmpBombaName'] ?? '')),
            'autorizador'       => !empty($rH['U_Autorizador']) ? (int) $rH['U_Autorizador'] : '',
            'nombreAutorizador' => trim($this->toUtf8($rH['U_NombreEmpleado'] ?? '')),
            'authorized'        => trim((string) ($rH['U_Authorized'] ?? 'U')),
            'placa'             => trim($this->toUtf8($rH['U_Placa'] ?? '')),
            'vehiculo'          => trim($this->toUtf8($rH['U_Vehiculo'] ?? '')),
            'conductor'         => trim($this->toUtf8($rH['U_Conductor'] ?? '')),
            'reveni'            => trim($this->toUtf8($rH['U_Reveni'] ?? '')),
            'gravaMM'           => trim($this->toUtf8($rH['U_GravaMM'] ?? '')),
            'resistencia'       => trim($this->toUtf8($rH['U_Resistencia'] ?? '')),
            'quantityC'         => $rH['U_QuantityC'] ?? '',
            'aceptaDesv'        => trim((string) ($rH['U_AceptaDesv'] ?? 'N')),
            'cancelarFlag'      => trim((string) ($rH['U_Cancelar'] ?? 'N')),
            'docEntryOF'        => $docEntryOF > 0 ? $docEntryOF : '',
            'docNumOF'          => (int) ($rH['OFDocNum'] ?? 0) ?: '',
            'ofStatus'          => trim((string) ($rH['OFStatus'] ?? '')),
            'jsonVales'         => json_encode($valesCodes, JSON_UNESCAPED_UNICODE),
            'docEntryOV'        => (int) ($rH['U_DocEntryOV'] ?? 0) ?: '',
            'baseType'          => $baseType ?: '',
            'baseEntry'         => $baseEnt ?: '',
            'baseDocNum'        => $baseNum,
            'porcIva'           => 16.00,
            'descuentoPrcnt'    => (float) ($rH['DiscPrcnt'] ?? 0),
            'descuentoSum'      => (float) ($rH['DiscSum'] ?? 0),
            'neto'              => $neto,
            'impuesto'          => round($vatSum, 2),
            'total'             => round($docTotal, 2),
            'observaciones'     => trim($this->toUtf8($rH['Comments'] ?? '')),
            'productos'         => json_encode($lines, JSON_UNESCAPED_UNICODE),
            'numImpresion'      => max((int) ($rH['U_NumImpresion'] ?? 0), $localPrintCnt),
            'status'            => $status,
            'sapSynced'         => 1,
            'sapDocEntry'       => $docEntry,
            'sapDocNum'         => (int) ($rH['DocNum'] ?? 0),
        ];

        return [
            'delivery'       => $delivery,
            'productos'      => $lines,
            'vales'          => $valesCodes,
            'nombreSucursal' => $nombreSucursal,
        ];
    }

    // =========================================================================
    // 4. HELPERS ODBC (SOLO LECTURA) / SERVICE LAYER (ESCRITURA)
    // =========================================================================

    protected function toUtf8($value): string
    {
        if ($value === null) {
            return '';
        }
        $str = (string) $value;
        if (!mb_check_encoding($str, 'UTF-8')) {
            return mb_convert_encoding($str, 'UTF-8', 'ISO-8859-1');
        }
        return $str;
    }

    protected function getSapConfig(int $idEmpresa): array
    {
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

    protected function connectODBC(int $idEmpresa)
    {
        $cfg  = $this->getSapConfig($idEmpresa);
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

    protected function openServiceLayerSession(int $idEmpresa): array
    {
        $cfg       = $this->getSapConfig($idEmpresa);
        $baseUrl   = rtrim(trim((string) ($cfg['urlServiceLayer'] ?? $cfg['url'] ?? '')), '/');
        $companyDB = trim((string) ($cfg['companyDB'] ?? ''));
        $userName  = trim((string) ($cfg['userSAP'] ?? $cfg['user'] ?? $cfg['username'] ?? ''));
        $password  = (string) ($cfg['passwordSAP'] ?? $cfg['password'] ?? '');
        $port      = trim((string) ($cfg['portServiceLayer'] ?? $cfg['port'] ?? ''));

        if ($baseUrl === '' || $companyDB === '' || $userName === '') {
            throw new Exception('Configuración de SAP Service Layer incompleta.');
        }

        if ($port !== '' && strpos($baseUrl, ':' . $port) === false && strpos($baseUrl, '/b1s/') === false) {
            $baseUrl .= ':' . $port;
        }
        if (strpos($baseUrl, '/b1s/v') === false) {
            $baseUrl .= '/b1s/v1';
        }

        $cookieFile = tempnam(sys_get_temp_dir(), 'sap_sl_dln_');

        $ch = curl_init($baseUrl . '/Login');
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
            CURLOPT_COOKIEJAR      => $cookieFile,
            CURLOPT_COOKIEFILE     => $cookieFile,
            CURLOPT_TIMEOUT        => 45,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS     => json_encode([
                'CompanyDB' => $companyDB,
                'UserName'  => $userName,
                'Password'  => $password,
            ]),
        ]);

        $raw  = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);

        if ($raw === false || $code < 200 || $code >= 300) {
            @unlink($cookieFile);
            $decoded = json_decode((string) $raw, true);
            $sapMsg  = $decoded['error']['message']['value'] ?? ($err ?: "HTTP {$code}");
            throw new Exception("Error al iniciar sesión en SAP Service Layer ({$code}): {$sapMsg}");
        }

        return [
            'baseUrl'    => $baseUrl,
            'cookieFile' => $cookieFile,
        ];
    }

    protected function callServiceLayerWithSession(array $session, string $method, string $endpoint, ?array $payload = null): array
    {
        $url  = rtrim($session['baseUrl'], '/') . '/' . ltrim($endpoint, '/');
        $ch   = curl_init($url);
        $opts = [
            CURLOPT_CUSTOMREQUEST  => strtoupper($method),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
            CURLOPT_COOKIEFILE     => $session['cookieFile'],
            CURLOPT_COOKIEJAR      => $session['cookieFile'],
            CURLOPT_TIMEOUT        => 90,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        ];

        if ($payload !== null) {
            $opts[CURLOPT_POSTFIELDS] = json_encode($payload, JSON_UNESCAPED_UNICODE);
        }

        curl_setopt_array($ch, $opts);
        $raw  = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            throw new Exception("Error cURL contra Service Layer ({$endpoint}): {$err}");
        }

        $decoded = json_decode($raw, true);
        if ($code < 200 || $code >= 300) {
            $sapCode = $decoded['error']['code'] ?? '';
            $sapMsg  = $decoded['error']['message']['value'] ?? ($raw ?: "HTTP {$code}");
            $prefix  = $sapCode !== '' ? "{$sapCode} - " : '';
            throw new Exception("SAP rechazó {$method} {$endpoint} ({$code}): {$prefix}{$sapMsg}");
        }

        return is_array($decoded) ? $decoded : [];
    }

    protected function closeServiceLayerSession(array $session): void
    {
        if (empty($session['cookieFile'])) {
            return;
        }
        try {
            $ch = curl_init(rtrim($session['baseUrl'], '/') . '/Logout');
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_SSL_VERIFYPEER => false,
                CURLOPT_SSL_VERIFYHOST => false,
                CURLOPT_COOKIEFILE     => $session['cookieFile'],
                CURLOPT_TIMEOUT        => 10,
            ]);
            @curl_exec($ch);
            curl_close($ch);
        } finally {
            @unlink($session['cookieFile']);
        }
    }

    protected function requestServiceLayer(int $idEmpresa, string $method, string $endpoint, ?array $payload = null): array
    {
        $session = $this->openServiceLayerSession($idEmpresa);
        try {
            return $this->callServiceLayerWithSession($session, $method, $endpoint, $payload);
        } finally {
            $this->closeServiceLayerSession($session);
        }
    }

    protected function resolveLinkedEmployeeInfo(int $idEmpresa, int $userId): array
    {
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

    protected function generateUuidV4(): string
    {
        $bytes    = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }

// =========================================================================
    // 5. SUCURSALES (EMPRESA + USUARIO), CONTEXTO, CLIENTES, ARTÍCULOS, CHOFERES Y BOMBAS
    // =========================================================================

    /**
     * Devuelve únicamente las sucursales de la empresa seleccionada (`companie`)
     * a las que el usuario logueado tiene acceso activo (`UsuariosSucursalModel.status = 'on'`).
     */
    public function getBranchesAjax()
    {
        try {
            $idEmpresa  = (int) ($this->request->getPost('idEmpresa') ?? 0);
            $searchTerm = trim((string) ($this->request->getPost('searchTerm') ?? ''));
            $allowAll   = ((int) ($this->request->getPost('allowAll') ?? 0)) === 1;

            $uid        = (int) user()->id;
            $authEmps   = $this->getAuthorizedEmpresas($uid);
            $authEmpIds = array_map('intval', array_column($authEmps, 'id'));

            if (empty($authEmpIds) || ($idEmpresa <= 0 && !$allowAll) || ($idEmpresa > 0 && !in_array($idEmpresa, $authEmpIds, true))) {
                return $this->response->setJSON(['results' => [], 'token' => csrf_hash()]);
            }

            $allowedSucIds = $this->getAuthorizedSucursalIds($uid, $idEmpresa);
            if (empty($allowedSucIds)) {
                return $this->response->setJSON(['results' => [], 'token' => csrf_hash()]);
            }

            $fields  = $this->sucursales->db->getFieldNames($this->sucursales->table);
            $compCol = $this->resolveBranchCompanyColumn();

            $builder = $this->sucursales->builder();
            $builder->whereIn('id', $allowedSucIds);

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
                if (is_numeric($searchTerm)) {
                    $builder->orLike('id', $searchTerm);
                }
                $builder->groupEnd();
            }

            $rows = $builder
                ->orderBy('key', 'ASC')
                ->orderBy('name', 'ASC')
                ->limit(100)
                ->get()
                ->getResultArray();

            $bplMap    = [];
            $linkQuery = $this->linkSapBranchOffice->where('deleted_at', null);
            $idEmpresa > 0 ? $linkQuery->where('idEmpresa', $idEmpresa) : $linkQuery->whereIn('idEmpresa', $authEmpIds);
            foreach ($linkQuery->findAll() as $lk) {
                $bplMap[(int) $lk['idBranchOffice']] = (int) $lk['idBranchOfficeSAP'];
            }

            $results = [];
            foreach ($rows as $r) {
                $bid   = (int) $r['id'];
                $label = trim((string) (($r['key'] ?? '') . ' ' . ($r['name'] ?? ''))) ?: ('Sucursal #' . $bid);
                if (!empty($bplMap[$bid])) {
                    $label .= ' [BPL ' . $bplMap[$bid] . ']';
                }
                $results[] = [
                    'id'       => (string) $bid,
                    'text'     => $label,
                    'bplIdSAP' => $bplMap[$bid] ?? 0,
                ];
            }

            return $this->response->setJSON(['results' => $results, 'token' => csrf_hash()]);
        } catch (Throwable $e) {
            return $this->response->setJSON(['results' => [], 'error' => $e->getMessage(), 'token' => csrf_hash()]);
        }
    }

    public function getUserContextAjax()
    {
        try {
            $userId     = (int) user()->id;
            $idEmpresa  = (int) ($this->request->getPost('idEmpresa') ?? 0);
            $idSucursal = (int) ($this->request->getPost('idSucursal') ?? 0);
            $bplIdSAP   = $this->resolveBplIdSAP($idEmpresa, $idSucursal);
            $empInfo    = $idEmpresa > 0 ? $this->resolveLinkedEmployeeInfo($idEmpresa, $userId) : ['slpCode' => null, 'ownerCode' => null];

            return $this->response->setJSON([
                'error'     => false,
                'bplIdSAP'  => $bplIdSAP,
                'slpCode'   => $empInfo['slpCode'],
                'ownerCode' => $empInfo['ownerCode'],
                'token'     => csrf_hash(),
            ]);
        } catch (Throwable $e) {
            return $this->response->setJSON(['error' => true, 'message' => $e->getMessage(), 'token' => csrf_hash()]);
        }
    }

    public function getClientsSAPAjax()
    {
        try {
            $idEmpresa  = (int) ($this->request->getPost('idEmpresa') ?? 1);
            $idSucursal = (int) ($this->request->getPost('idSucursal') ?? 0);
            $bplIdSAP   = (int) ($this->request->getPost('bplIdSAP') ?? 0);
            $searchTerm = trim((string) ($this->request->getPost('searchTerm') ?? ''));

            if ($bplIdSAP <= 0 && $idEmpresa > 0 && $idSucursal > 0) {
                $bplIdSAP = $this->resolveBplIdSAP($idEmpresa, $idSucursal);
            }

            $conn = $this->connectODBC($idEmpresa);
            try {
                $joinBranch = $bplIdSAP > 0
                    ? " INNER JOIN \"CRD8\" B ON B.\"CardCode\" = T0.\"CardCode\" AND B.\"BPLId\" = {$bplIdSAP} AND IFNULL(B.\"DisabledBP\", 'N') = 'N' "
                    : '';

                $where = " WHERE T0.\"CardType\" = 'C' AND T0.\"validFor\" = 'Y' AND T0.\"frozenFor\" = 'N' ";
                if ($searchTerm !== '') {
                    $esc    = str_replace("'", "''", $searchTerm);
                    $where .= " AND (UPPER(T0.\"CardCode\") LIKE UPPER('%{$esc}%') OR UPPER(T0.\"CardName\") LIKE UPPER('%{$esc}%') OR UPPER(IFNULL(T0.\"LicTradNum\", '')) LIKE UPPER('%{$esc}%')) ";
                }

                $sql = "
                    SELECT T0.\"CardCode\", T0.\"CardName\", T0.\"LicTradNum\"
                    FROM \"OCRD\" T0
                    {$joinBranch}
                    {$where}
                    ORDER BY T0.\"CardName\" ASC
                    LIMIT 30
                ";

                $rs      = odbc_exec($conn, $sql);
                $results = [];
                if ($rs) {
                    while ($row = odbc_fetch_array($rs)) {
                        $code = trim($this->toUtf8($row['CardCode'] ?? ''));
                        $name = trim($this->toUtf8($row['CardName'] ?? ''));
                        $rfc  = trim($this->toUtf8($row['LicTradNum'] ?? ''));
                        $results[] = [
                            'id'       => $code,
                            'text'     => "{$code} - {$name}" . ($rfc !== '' ? " ({$rfc})" : ''),
                            'cardName' => $name,
                            'rfc'      => $rfc,
                        ];
                    }
                    odbc_free_result($rs);
                }
            } finally {
                odbc_close($conn);
            }

            return $this->response->setJSON(['results' => $results, 'token' => csrf_hash()]);
        } catch (Throwable $e) {
            return $this->response->setJSON(['results' => [], 'error' => $e->getMessage(), 'token' => csrf_hash()]);
        }
    }

    public function getClientDataSAPAjax()
    {
        try {
            $idEmpresa = (int) ($this->request->getPost('idEmpresa') ?? 1);
            $cardCode  = trim((string) ($this->request->getPost('cardCode') ?? ''));
            if ($cardCode === '') {
                throw new Exception('CardCode requerido.');
            }

            $codeEsc = str_replace("'", "''", $cardCode);
            $data    = [
                'cardCode'      => $cardCode,
                'cardName'      => '',
                'rfc'           => '',
                'listNum'       => 0,
                'listName'      => '',
                'slpCode'       => '',
                'currency'      => 'MXP',
                'billToDef'     => '',
                'shipToDef'     => '',
                'contacts'      => [],
                'billAddresses' => [],
                'shipAddresses' => [],
            ];

            $conn = $this->connectODBC($idEmpresa);
            try {
                $rs = odbc_exec($conn, "
                    SELECT T0.\"CardName\", T0.\"LicTradNum\", T0.\"ListNum\", T0.\"SlpCode\",
                           T0.\"Currency\", T0.\"BillToDef\", T0.\"ShipToDef\", T1.\"ListName\"
                    FROM \"OCRD\" T0
                    LEFT JOIN \"OPLN\" T1 ON T0.\"ListNum\" = T1.\"ListNum\"
                    WHERE T0.\"CardCode\" = '{$codeEsc}'
                    LIMIT 1
                ");
                if ($rs && ($row = odbc_fetch_array($rs))) {
                    $curr = trim($this->toUtf8($row['Currency'] ?? 'MXP'));
                    $data['cardName']  = trim($this->toUtf8($row['CardName'] ?? ''));
                    $data['rfc']       = trim($this->toUtf8($row['LicTradNum'] ?? ''));
                    $data['listNum']   = (int) ($row['ListNum'] ?? 0);
                    $data['listName']  = trim($this->toUtf8($row['ListName'] ?? ''));
                    $data['slpCode']   = !empty($row['SlpCode']) && (int) $row['SlpCode'] > 0 ? (string) $row['SlpCode'] : '';
                    $data['currency']  = ($curr === '' || $curr === '##') ? 'MXP' : $curr;
                    $data['billToDef'] = trim($this->toUtf8($row['BillToDef'] ?? ''));
                    $data['shipToDef'] = trim($this->toUtf8($row['ShipToDef'] ?? ''));
                    odbc_free_result($rs);
                }

                $rsCnt = @odbc_exec($conn, "SELECT \"CntctCode\", \"Name\" FROM \"OCPR\" WHERE \"CardCode\" = '{$codeEsc}' AND IFNULL(\"Active\", 'Y') = 'Y' ORDER BY \"Name\" ASC");
                if ($rsCnt) {
                    while ($rc = odbc_fetch_array($rsCnt)) {
                        $data['contacts'][] = [
                            'code' => (int) ($rc['CntctCode'] ?? 0),
                            'name' => trim($this->toUtf8($rc['Name'] ?? '')),
                        ];
                    }
                    odbc_free_result($rsCnt);
                }

                $rsAddr = @odbc_exec($conn, "SELECT \"Address\", \"AdresType\" FROM \"CRD1\" WHERE \"CardCode\" = '{$codeEsc}' ORDER BY \"LineNum\" ASC");
                if ($rsAddr) {
                    while ($ra = odbc_fetch_array($rsAddr)) {
                        $addr = trim($this->toUtf8($ra['Address'] ?? ''));
                        if (strtoupper(trim((string) ($ra['AdresType'] ?? 'B'))) === 'S') {
                            $data['shipAddresses'][] = $addr;
                        } else {
                            $data['billAddresses'][] = $addr;
                        }
                    }
                    odbc_free_result($rsAddr);
                }
            } finally {
                odbc_close($conn);
            }

            return $this->response->setJSON(['error' => false, 'data' => $data, 'token' => csrf_hash()]);
        } catch (Throwable $e) {
            return $this->response->setJSON(['error' => true, 'message' => $e->getMessage(), 'token' => csrf_hash()]);
        }
    }

    public function getProductsSAPAjax()
    {
        try {
            $idEmpresa  = (int) ($this->request->getPost('idEmpresa') ?? 1);
            $listNum    = (int) ($this->request->getPost('listNum') ?? 1);
            $whsCode    = trim((string) ($this->request->getPost('whsCode') ?? ''));
            $searchTerm = trim((string) ($this->request->getPost('searchTerm') ?? ''));

            $whsEsc = str_replace("'", "''", $whsCode);
            $conn   = $this->connectODBC($idEmpresa);
            try {
                $where = " WHERE T0.\"SellItem\" = 'Y' AND T0.\"validFor\" = 'Y' AND T0.\"frozenFor\" = 'N' ";
                if ($searchTerm !== '') {
                    $esc    = str_replace("'", "''", $searchTerm);
                    $where .= " AND (UPPER(T0.\"ItemCode\") LIKE UPPER('%{$esc}%') OR UPPER(T0.\"ItemName\") LIKE UPPER('%{$esc}%')) ";
                }

                $joinWhs = $whsEsc !== ''
                    ? " LEFT JOIN \"OITW\" W ON W.\"ItemCode\" = T0.\"ItemCode\" AND W.\"WhsCode\" = '{$whsEsc}' "
                    : " LEFT JOIN \"OITW\" W ON W.\"ItemCode\" = T0.\"ItemCode\" AND W.\"WhsCode\" = T0.\"DfltWH\" ";

                $sql = "
                    SELECT
                        T0.\"ItemCode\", T0.\"ItemName\", T0.\"ItmsGrpCod\",
                        IFNULL(T0.\"QryGroup4\", 'N') AS \"QryGroup4\",
                        IFNULL(T0.\"QryGroup12\", 'N') AS \"QryGroup12\",
                        IFNULL(T0.\"U_Reveni\", '') AS \"U_Reveni\",
                        IFNULL(T0.\"U_GravaMM\", '') AS \"U_GravaMM\",
                        IFNULL(T0.\"U_Resistencia\", '') AS \"U_Resistencia\",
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

                $rs      = odbc_exec($conn, $sql);
                $results = [];
                if ($rs) {
                    while ($r = odbc_fetch_array($rs)) {
                        $grpCode    = (int) ($r['ItmsGrpCod'] ?? 0);
                        $qg12       = strtoupper(trim((string) ($r['QryGroup12'] ?? 'N')));
                        $qg4        = strtoupper(trim((string) ($r['QryGroup4'] ?? 'N')));
                        $isConcreto = ($grpCode === 107 || $qg12 === 'Y');

                        $results[] = [
                            'itemCode'    => trim($this->toUtf8($r['ItemCode'] ?? '')),
                            'itemName'    => trim($this->toUtf8($r['ItemName'] ?? '')),
                            'itmsGrpCod'  => $grpCode,
                            'isConcreto'  => $isConcreto,
                            'usesVales'   => ($qg4 === 'Y'),
                            'reveni'      => trim($this->toUtf8($r['U_Reveni'] ?? '')),
                            'gravaMM'     => trim($this->toUtf8($r['U_GravaMM'] ?? '')),
                            'resistencia' => trim($this->toUtf8($r['U_Resistencia'] ?? '')),
                            'uom'         => trim($this->toUtf8($r['Uom'] ?? 'PZA')),
                            'price'       => round((float) ($r['Price'] ?? 0), 4),
                            'currency'    => trim($this->toUtf8($r['Currency'] ?? 'MXP')),
                            'onHand'      => round((float) ($r['OnHand'] ?? 0), 4),
                            'taxCodeAR'   => trim($this->toUtf8($r['TaxCodeAR'] ?? '')),
                        ];
                    }
                    odbc_free_result($rs);
                }
            } finally {
                odbc_close($conn);
            }

            return $this->response->setJSON(['error' => false, 'results' => $results, 'token' => csrf_hash()]);
        } catch (Throwable $e) {
            return $this->response->setJSON(['error' => true, 'message' => $e->getMessage(), 'results' => [], 'token' => csrf_hash()]);
        }
    }

    /**
     * Consulta bombas asignadas al almacén en @MAQUINARIAXALMACEN / @MAQUINARIAXALMACEND.
     */
    protected function fetchPumpsByWarehouse($conn, string $whsCode): array
    {
        $pumps   = [];
        $whsCode = trim($whsCode);
        if ($whsCode === '') {
            return $pumps;
        }

        $whsEsc = str_replace("'", "''", $whsCode);
        $sql    = "
            SELECT DISTINCT
                T0.\"ItemCode\",
                T0.\"ItemName\"
            FROM \"OITM\" T0
            INNER JOIN \"@MAQUINARIAXALMACEN\" T1 ON T1.\"U_PrcCode\" = T0.\"ItemCode\"
            INNER JOIN \"@MAQUINARIAXALMACEND\" T2 ON T2.\"DocEntry\" = T1.\"DocEntry\"
            WHERE T2.\"U_WhsCode\" = '{$whsEsc}'
              AND UPPER(IFNULL(T0.\"U_TipoEquipo\", '')) LIKE '%BOMBA%'
            ORDER BY T0.\"ItemCode\" ASC
        ";

        $rs = @odbc_exec($conn, $sql);
        if ($rs) {
            while ($r = odbc_fetch_array($rs)) {
                $code = trim($this->toUtf8($r['ItemCode'] ?? ''));
                $name = trim($this->toUtf8($r['ItemName'] ?? ''));
                if ($code !== '') {
                    $pumps[] = ['code' => $code, 'name' => $name];
                }
            }
            odbc_free_result($rs);
        }

        return $pumps;
    }

    public function getPumpsByWarehouseAjax()
    {
        try {
            $idEmpresa = (int) ($this->request->getPost('idEmpresa') ?? 0);
            $whsCode   = trim((string) ($this->request->getPost('whsCode') ?? ''));

            if ($idEmpresa <= 0 || $whsCode === '') {
                return $this->response->setJSON(['error' => false, 'pumps' => [], 'token' => csrf_hash()]);
            }

            $conn = $this->connectODBC($idEmpresa);
            try {
                $pumps = $this->fetchPumpsByWarehouse($conn, $whsCode);
            } finally {
                odbc_close($conn);
            }

            return $this->response->setJSON(['error' => false, 'pumps' => $pumps, 'token' => csrf_hash()]);
        } catch (Throwable $e) {
            return $this->response->setJSON(['error' => true, 'message' => $e->getMessage(), 'pumps' => [], 'token' => csrf_hash()]);
        }
    }

    public function getCatalogsSAPAjax()
    {
        try {
            $idEmpresa  = (int) ($this->request->getPost('idEmpresa') ?? 1);
            $idSucursal = (int) ($this->request->getPost('idSucursal') ?? 0);
            $bplIdSAP   = (int) ($this->request->getPost('bplIdSAP') ?? 0);
            $whsCode    = trim((string) ($this->request->getPost('whsCode') ?? ''));

            if ($bplIdSAP <= 0 && $idEmpresa > 0 && $idSucursal > 0) {
                $bplIdSAP = $this->resolveBplIdSAP($idEmpresa, $idSucursal);
            }

            $catalogs = [
                'series'       => [],
                'seriesOF'     => [],
                'warehouses'   => [],
                'priceLists'   => [],
                'taxCodes'     => [],
                'projects'     => [],
                'salesPersons' => [],
                'employees'    => [],
                'drivers'      => [],
                'pumps'        => [],
                'dim1'         => [],
                'dim2'         => [],
                'dim3'         => [],
            ];

            $conn = $this->connectODBC($idEmpresa);
            try {
                $whereSer = " WHERE \"ObjectCode\" = '15' AND \"Locked\" = 'N' " . ($bplIdSAP > 0 ? " AND \"BPLId\" = {$bplIdSAP} " : '');
                $rs = @odbc_exec($conn, "SELECT \"Series\", \"SeriesName\", \"NextNumber\" FROM \"NNM1\" {$whereSer} ORDER BY \"Series\" ASC");
                if ($rs) {
                    while ($r = odbc_fetch_array($rs)) {
                        $catalogs['series'][] = [
                            'series'     => (int) $r['Series'],
                            'seriesName' => trim($this->toUtf8($r['SeriesName'] ?? '')),
                            'nextNumber' => (int) ($r['NextNumber'] ?? 0),
                        ];
                    }
                    odbc_free_result($rs);
                }

                $whereSerOF = " WHERE \"ObjectCode\" = '202' AND \"Locked\" = 'N' " . ($bplIdSAP > 0 ? " AND (\"BPLId\" = {$bplIdSAP} OR IFNULL(\"BPLId\", 0) = 0) " : '');
                $rs = @odbc_exec($conn, "SELECT \"Series\", \"SeriesName\", \"NextNumber\" FROM \"NNM1\" {$whereSerOF} ORDER BY \"Series\" ASC");
                if ($rs) {
                    while ($r = odbc_fetch_array($rs)) {
                        $catalogs['seriesOF'][] = [
                            'series'     => (int) $r['Series'],
                            'seriesName' => trim($this->toUtf8($r['SeriesName'] ?? '')),
                            'nextNumber' => (int) ($r['NextNumber'] ?? 0),
                        ];
                    }
                    odbc_free_result($rs);
                }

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

                $rs = @odbc_exec($conn, 'SELECT "ListNum", "ListName" FROM "OPLN" ORDER BY "ListNum" ASC');
                if ($rs) {
                    while ($r = odbc_fetch_array($rs)) {
                        $catalogs['priceLists'][] = [
                            'listNum'  => (int) $r['ListNum'],
                            'listName' => trim($this->toUtf8($r['ListName'] ?? '')),
                        ];
                    }
                    odbc_free_result($rs);
                }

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
                        $catalogs['employees'][] = [
                            'code' => (int) $r['empID'],
                            'name' => preg_replace('/\s+/', ' ', trim($this->toUtf8($r['FullName'] ?? ''))),
                        ];
                    }
                    odbc_free_result($rs);
                }

                // Choferes filtrados por puesto posID = 77 y BPLId de la sucursal
                if ($bplIdSAP > 0) {
                    $rsDrv = @odbc_exec($conn, "
                        SELECT DISTINCT
                            T0.\"empID\", T0.\"firstName\", T0.\"middleName\", T0.\"lastName\",
                            IFNULL(T2.\"descriptio\", '') AS \"descriptio\"
                        FROM \"OHEM\" T0
                        INNER JOIN \"HEM10\" T1 ON T0.\"empID\" = T1.\"empID\"
                        INNER JOIN \"OHPS\" T2 ON T0.\"position\" = T2.\"posID\"
                        WHERE T2.\"posID\" = 77
                          AND T1.\"BPLId\" = {$bplIdSAP}
                        ORDER BY T0.\"firstName\" ASC
                    ");
                    if ($rsDrv) {
                        while ($rd = odbc_fetch_array($rsDrv)) {
                            $fullName = preg_replace('/\s+/', ' ', trim(
                                $this->toUtf8($rd['firstName'] ?? '') . ' ' .
                                $this->toUtf8($rd['middleName'] ?? '') . ' ' .
                                $this->toUtf8($rd['lastName'] ?? '')
                            ));
                            $catalogs['drivers'][] = [
                                'code'       => (int) ($rd['empID'] ?? 0),
                                'name'       => $fullName,
                                'descriptio' => trim($this->toUtf8($rd['descriptio'] ?? '')),
                            ];
                        }
                        odbc_free_result($rsDrv);
                    }
                }

                if ($whsCode !== '') {
                    $catalogs['pumps'] = $this->fetchPumpsByWarehouse($conn, $whsCode);
                }

                $rs = @odbc_exec($conn, "SELECT \"OcrCode\", \"OcrName\", \"DimCode\" FROM \"OOCR\" WHERE IFNULL(\"Active\", 'Y') = 'Y' AND \"DimCode\" IN (1, 2, 3) ORDER BY \"DimCode\", \"OcrCode\" ASC");
                if ($rs) {
                    while ($r = odbc_fetch_array($rs)) {
                        $key = 'dim' . ((int) ($r['DimCode'] ?? 0));
                        if (isset($catalogs[$key])) {
                            $catalogs[$key][] = [
                                'code' => trim($this->toUtf8($r['OcrCode'] ?? '')),
                                'name' => trim($this->toUtf8($r['OcrName'] ?? '')),
                            ];
                        }
                    }
                    odbc_free_result($rs);
                }
            } finally {
                odbc_close($conn);
            }

            return $this->response->setJSON(['error' => false, 'catalogs' => $catalogs, 'token' => csrf_hash()]);
        } catch (Throwable $e) {
            return $this->response->setJSON(['error' => true, 'message' => $e->getMessage(), 'token' => csrf_hash()]);
        }
    }

    // =========================================================================
    // 6. COPIAR DE: ORDEN DE VENTA (17), FACTURA RESERVA (13) Y OFERTA (23)
    // =========================================================================

    protected function resolveBaseTableMeta(int $baseType): array
    {
        $map = [
            17 => ['header' => 'ORDR', 'lines' => 'RDR1', 'label' => 'Orden de Venta'],
            13 => ['header' => 'OINV', 'lines' => 'INV1', 'label' => 'Factura de Reserva'],
            23 => ['header' => 'OQUT', 'lines' => 'QUT1', 'label' => 'Oferta de Venta'],
        ];

        if (!isset($map[$baseType])) {
            throw new Exception("Tipo de documento base ({$baseType}) no soportado para Entregas.");
        }

        return $map[$baseType];
    }

    public function getOpenBaseDocsSAPAjax()
    {
        try {
            $idEmpresa  = (int) ($this->request->getPost('idEmpresa') ?? 1);
            $idSucursal = (int) ($this->request->getPost('idSucursal') ?? 0);
            $bplIdSAP   = (int) ($this->request->getPost('bplIdSAP') ?? 0);
            $cardCode   = trim((string) ($this->request->getPost('cardCode') ?? ''));
            $baseType   = (int) ($this->request->getPost('baseType') ?? 17);
            $searchTerm = trim((string) ($this->request->getPost('searchTerm') ?? ''));

            if ($bplIdSAP <= 0 && $idEmpresa > 0 && $idSucursal > 0) {
                $bplIdSAP = $this->resolveBplIdSAP($idEmpresa, $idSucursal);
            }

            $tblMeta = $this->resolveBaseTableMeta($baseType);
            $hdr     = $tblMeta['header'];
            $lin     = $tblMeta['lines'];

            $conn = $this->connectODBC($idEmpresa);
            try {
                $where = " WHERE T0.\"CANCELED\" = 'N' ";
                if ($baseType === 13) {
                    $where .= " AND IFNULL(T0.\"isIns\", 'N') = 'Y'
                                AND EXISTS (
                                    SELECT 1 FROM \"{$lin}\" L
                                    WHERE L.\"DocEntry\" = T0.\"DocEntry\"
                                      AND L.\"LineStatus\" = 'O'
                                      AND IFNULL(L.\"OpenQty\", 0) > 0
                                ) ";
                } else {
                    $where .= " AND T0.\"DocStatus\" = 'O' ";
                }

                if ($bplIdSAP > 0) {
                    $where .= " AND T0.\"BPLId\" = {$bplIdSAP} ";
                }
                if ($cardCode !== '') {
                    $ccEsc  = str_replace("'", "''", $cardCode);
                    $where .= " AND T0.\"CardCode\" = '{$ccEsc}' ";
                }
                if ($searchTerm !== '') {
                    $esc    = str_replace("'", "''", $searchTerm);
                    $where .= " AND (
                        CAST(T0.\"DocNum\" AS NVARCHAR(30)) LIKE '%{$esc}%'
                        OR UPPER(T0.\"CardCode\") LIKE UPPER('%{$esc}%')
                        OR UPPER(T0.\"CardName\") LIKE UPPER('%{$esc}%')
                        OR UPPER(IFNULL(T0.\"NumAtCard\", '')) LIKE UPPER('%{$esc}%')
                    ) ";
                }

                $sql = "
                    SELECT
                        T0.\"DocEntry\", T0.\"DocNum\",
                        TO_VARCHAR(T0.\"DocDate\", 'YYYY-MM-DD') AS \"DocDate\",
                        T0.\"CardCode\", T0.\"CardName\", T0.\"DocCur\", T0.\"DocTotal\", T0.\"DocStatus\",
                        IFNULL(T0.\"U_WhsCode\", '') AS \"U_WhsCode\",
                        IFNULL(T0.\"NumAtCard\", '') AS \"NumAtCard\",
                        IFNULL(T0.\"Comments\", '') AS \"Comments\",
                        IFNULL(S.\"SeriesName\", '') AS \"SeriesName\"
                    FROM \"{$hdr}\" T0
                    LEFT JOIN \"NNM1\" S ON S.\"Series\" = T0.\"Series\"
                    {$where}
                    ORDER BY T0.\"DocEntry\" DESC
                    LIMIT 50
                ";

                $rs   = odbc_exec($conn, $sql);
                $docs = [];
                if ($rs) {
                    while ($r = odbc_fetch_array($rs)) {
                        $docs[] = [
                            'docEntry'   => (int) $r['DocEntry'],
                            'docNum'     => (int) $r['DocNum'],
                            'seriesName' => trim($this->toUtf8($r['SeriesName'] ?? '')),
                            'docDate'    => trim((string) ($r['DocDate'] ?? '')),
                            'cardCode'   => trim($this->toUtf8($r['CardCode'] ?? '')),
                            'cardName'   => trim($this->toUtf8($r['CardName'] ?? '')),
                            'currency'   => trim($this->toUtf8($r['DocCur'] ?? 'MXP')),
                            'docTotal'   => (float) ($r['DocTotal'] ?? 0),
                            'whsCode'    => trim($this->toUtf8($r['U_WhsCode'] ?? '')),
                            'numAtCard'  => trim($this->toUtf8($r['NumAtCard'] ?? '')),
                            'comments'   => trim($this->toUtf8($r['Comments'] ?? '')),
                        ];
                    }
                    odbc_free_result($rs);
                }
            } finally {
                odbc_close($conn);
            }

            return $this->response->setJSON(['error' => false, 'docs' => $docs, 'token' => csrf_hash()]);
        } catch (Throwable $e) {
            return $this->response->setJSON(['error' => true, 'message' => $e->getMessage(), 'docs' => [], 'token' => csrf_hash()]);
        }
    }

    public function getBaseDocLinesSAPAjax()
    {
        try {
            $idEmpresa = (int) ($this->request->getPost('idEmpresa') ?? 1);
            $baseType  = (int) ($this->request->getPost('baseType') ?? 17);
            $docEntry  = (int) ($this->request->getPost('docEntry') ?? 0);

            if ($docEntry <= 0) {
                throw new Exception('DocEntry de documento base requerido.');
            }

            $tblMeta = $this->resolveBaseTableMeta($baseType);
            $hdr     = $tblMeta['header'];
            $lin     = $tblMeta['lines'];

            $header = null;
            $lines  = [];

            $conn = $this->connectODBC($idEmpresa);
            try {
                $isInsCol = ($baseType === 13) ? ", IFNULL(T0.\"isIns\", 'N') AS \"isIns\" " : ", 'N' AS \"isIns\" ";
                $sqlHdr   = "
                    SELECT
                        T0.\"DocEntry\", T0.\"DocNum\", T0.\"DocStatus\", T0.\"CANCELED\",
                        T0.\"CardCode\", T0.\"CardName\", T0.\"CntctCode\", T0.\"NumAtCard\",
                        T0.\"DocCur\", T0.\"DocRate\", T0.\"SlpCode\", T0.\"OwnerCode\",
                        T0.\"Project\", T0.\"DiscPrcnt\", T0.\"PayToCode\", T0.\"ShipToCode\",
                        T0.\"Comments\",
                        IFNULL(T0.\"U_TipoVenta\", 'C') AS \"U_TipoVenta\",
                        IFNULL(T0.\"U_WhsCode\", '') AS \"U_WhsCode\",
                        IFNULL(T0.\"U_ListName\", '') AS \"U_ListName\",
                        IFNULL(T0.\"U_Reveni\", '') AS \"U_Reveni\",
                        IFNULL(T0.\"U_GravaMM\", '') AS \"U_GravaMM\",
                        IFNULL(T0.\"U_Resistencia\", '') AS \"U_Resistencia\",
                        IFNULL(C.\"LicTradNum\", '') AS \"RFC\"
                        {$isInsCol}
                    FROM \"{$hdr}\" T0
                    LEFT JOIN \"OCRD\" C ON C.\"CardCode\" = T0.\"CardCode\"
                    WHERE T0.\"DocEntry\" = {$docEntry}
                    LIMIT 1
                ";

                $rsH = odbc_exec($conn, $sqlHdr);
                $rH  = $rsH ? odbc_fetch_array($rsH) : null;
                if ($rsH) {
                    odbc_free_result($rsH);
                }

                if (!$rH) {
                    throw new Exception("No se encontró el documento base #{$docEntry} en {$hdr}.");
                }
                if (strtoupper(trim((string) ($rH['CANCELED'] ?? 'N'))) === 'Y') {
                    throw new Exception("El documento base #{$rH['DocNum']} está CANCELADO en SAP.");
                }
                if ($baseType === 13 && strtoupper(trim((string) ($rH['isIns'] ?? 'N'))) !== 'Y') {
                    throw new Exception("La factura #{$rH['DocNum']} no es una Factura de Reserva.");
                }
                if ($baseType !== 13 && trim((string) ($rH['DocStatus'] ?? 'C')) !== 'O') {
                    throw new Exception("El documento base #{$rH['DocNum']} ya está CERRADO en SAP.");
                }

                $originOvEntry = ($baseType === 17) ? (int) $rH['DocEntry'] : 0;
                $originOvNum   = ($baseType === 17) ? (string) $rH['DocNum'] : '';

                if ($baseType === 13) {
                    $rsOv = @odbc_exec($conn, "
                        SELECT TOP 1 O.\"DocEntry\", O.\"DocNum\"
                        FROM \"INV1\" L
                        INNER JOIN \"ORDR\" O ON O.\"DocEntry\" = L.\"BaseEntry\"
                        WHERE L.\"DocEntry\" = {$docEntry}
                          AND L.\"BaseType\" = 17
                    ");
                    if ($rsOv && ($rOv = odbc_fetch_array($rsOv))) {
                        $originOvEntry = (int) ($rOv['DocEntry'] ?? 0);
                        $originOvNum   = trim((string) ($rOv['DocNum'] ?? ''));
                        odbc_free_result($rsOv);
                    }
                }

                $header = [
                    'baseType'       => $baseType,
                    'baseEntry'      => (int) $rH['DocEntry'],
                    'baseDocNum'     => (string) ($rH['DocNum'] ?? ''),
                    'docEntryOV'     => $originOvEntry,
                    'docNumOV'       => $originOvNum,
                    'cardCode'       => trim($this->toUtf8($rH['CardCode'] ?? '')),
                    'cardName'       => trim($this->toUtf8($rH['CardName'] ?? '')),
                    'rfc'            => trim($this->toUtf8($rH['RFC'] ?? '')),
                    'cntctCode'      => !empty($rH['CntctCode']) ? (int) $rH['CntctCode'] : '',
                    'numAtCard'      => trim($this->toUtf8($rH['NumAtCard'] ?? '')),
                    'moneda'         => trim($this->toUtf8($rH['DocCur'] ?? 'MXP')) ?: 'MXP',
                    'tipoCambio'     => (float) ($rH['DocRate'] ?? 1) ?: 1.0,
                    'slpCode'        => !empty($rH['SlpCode']) && (int) $rH['SlpCode'] > 0 ? (int) $rH['SlpCode'] : '',
                    'ownerCode'      => !empty($rH['OwnerCode']) && (int) $rH['OwnerCode'] > 0 ? (int) $rH['OwnerCode'] : '',
                    'proyecto'       => trim($this->toUtf8($rH['Project'] ?? '')),
                    'descuentoPrcnt' => (float) ($rH['DiscPrcnt'] ?? 0),
                    'tipoVenta'      => trim($this->toUtf8($rH['U_TipoVenta'] ?? 'C')) ?: 'C',
                    'whsCode'        => trim($this->toUtf8($rH['U_WhsCode'] ?? '')),
                    'namePriceList'  => trim($this->toUtf8($rH['U_ListName'] ?? '')),
                    'reveni'         => trim($this->toUtf8($rH['U_Reveni'] ?? '')),
                    'gravaMM'        => trim($this->toUtf8($rH['U_GravaMM'] ?? '')),
                    'resistencia'    => trim($this->toUtf8($rH['U_Resistencia'] ?? '')),
                    'payToCode'      => trim($this->toUtf8($rH['PayToCode'] ?? '')),
                    'shipToCode'     => trim($this->toUtf8($rH['ShipToCode'] ?? '')),
                    'observaciones'  => trim($this->toUtf8($rH['Comments'] ?? '')),
                ];

                $sqlLines = "
                    SELECT
                        L.\"LineNum\", L.\"ItemCode\", L.\"Dscription\", L.\"Quantity\",
                        IFNULL(L.\"OpenQty\", L.\"Quantity\") AS \"OpenQty\",
                        IFNULL(L.\"PriceBefDi\", L.\"Price\") AS \"PriceBefDi\",
                        L.\"Price\", IFNULL(L.\"DiscPrcnt\", 0) AS \"DiscPrcnt\",
                        L.\"WhsCode\", L.\"TaxCode\", IFNULL(L.\"VatPrcnt\", 16) AS \"VatPrcnt\",
                        COALESCE(NULLIF(L.\"unitMsr\", ''), 'PZA') AS \"Uom\",
                        IFNULL(L.\"Project\", '') AS \"Project\",
                        IFNULL(L.\"OcrCode\", '') AS \"OcrCode\",
                        IFNULL(L.\"OcrCode2\", '') AS \"OcrCode2\",
                        IFNULL(L.\"OcrCode3\", '') AS \"OcrCode3\",
                        IFNULL(I.\"ItmsGrpCod\", 0) AS \"ItmsGrpCod\",
                        IFNULL(I.\"QryGroup4\", 'N') AS \"QryGroup4\",
                        IFNULL(I.\"QryGroup12\", 'N') AS \"QryGroup12\",
                        IFNULL(I.\"U_Reveni\", '') AS \"ItemReveni\",
                        IFNULL(I.\"U_GravaMM\", '') AS \"ItemGravaMM\",
                        IFNULL(I.\"U_Resistencia\", '') AS \"ItemResistencia\"
                    FROM \"{$lin}\" L
                    LEFT JOIN \"OITM\" I ON I.\"ItemCode\" = L.\"ItemCode\"
                    WHERE L.\"DocEntry\" = {$docEntry}
                      AND L.\"LineStatus\" = 'O'
                      AND IFNULL(L.\"OpenQty\", 0) > 0
                    ORDER BY L.\"VisOrder\" ASC, L.\"LineNum\" ASC
                ";

                $rsL = odbc_exec($conn, $sqlLines);
                if ($rsL) {
                    while ($rl = odbc_fetch_array($rsL)) {
                        $qty          = (float) ($rl['OpenQty'] ?? 0);
                        $disc         = (float) ($rl['DiscPrcnt'] ?? 0);
                        $priceBefDi   = (float) ($rl['PriceBefDi'] ?? 0);
                        $priceAfterDi = (float) ($rl['Price'] ?? 0);

                        if ($priceBefDi > 0) {
                            $price = $priceBefDi;
                        } elseif ($disc > 0 && $disc < 100 && $priceAfterDi > 0) {
                            $price = $priceAfterDi / (1 - ($disc / 100));
                        } else {
                            $price = $priceAfterDi;
                        }

                        $grpCode    = (int) ($rl['ItmsGrpCod'] ?? 0);
                        $isConcreto = ($grpCode === 107 || strtoupper(trim((string) ($rl['QryGroup12'] ?? 'N'))) === 'Y');
                        $usesVales  = (strtoupper(trim((string) ($rl['QryGroup4'] ?? 'N'))) === 'Y');
                        $total      = round($qty * $price * (1 - ($disc / 100)), 2);

                        if ($isConcreto) {
                            if ($header['reveni'] === '' && !empty($rl['ItemReveni'])) {
                                $header['reveni'] = trim($this->toUtf8($rl['ItemReveni']));
                            }
                            if ($header['gravaMM'] === '' && !empty($rl['ItemGravaMM'])) {
                                $header['gravaMM'] = trim($this->toUtf8($rl['ItemGravaMM']));
                            }
                            if ($header['resistencia'] === '' && !empty($rl['ItemResistencia'])) {
                                $header['resistencia'] = trim($this->toUtf8($rl['ItemResistencia']));
                            }
                        }

                        $lines[] = [
                            'clave'       => trim($this->toUtf8($rl['ItemCode'] ?? '')),
                            'descripcion' => trim($this->toUtf8($rl['Dscription'] ?? '')),
                            'uom'         => trim($this->toUtf8($rl['Uom'] ?? 'PZA')),
                            'whsCode'     => trim($this->toUtf8($rl['WhsCode'] ?? '')),
                            'cantidad'    => round($qty, 4),
                            'maxQty'      => round($qty, 4),
                            'precio'      => round($price, 4),
                            'descuento'   => round($disc, 4),
                            'taxCode'     => trim($this->toUtf8($rl['TaxCode'] ?? '')),
                            'taxRate'     => (float) ($rl['VatPrcnt'] ?? 16),
                            'proyecto'    => trim($this->toUtf8($rl['Project'] ?? '')),
                            'ocrCode'     => trim($this->toUtf8($rl['OcrCode'] ?? '')),
                            'ocrCode2'    => trim($this->toUtf8($rl['OcrCode2'] ?? '')),
                            'ocrCode3'    => trim($this->toUtf8($rl['OcrCode3'] ?? '')),
                            'itmsGrpCod'  => $grpCode,
                            'isConcreto'  => $isConcreto,
                            'usesVales'   => $usesVales,
                            'total'       => $total,
                            'baseType'    => $baseType,
                            'baseEntry'   => $docEntry,
                            'baseLine'    => (int) $rl['LineNum'],
                        ];
                    }
                    odbc_free_result($rsL);
                }
            } finally {
                odbc_close($conn);
            }

            if (empty($lines)) {
                throw new Exception("El documento base #{$header['baseDocNum']} no tiene partidas abiertas para entregar.");
            }

            return $this->response->setJSON([
                'error'  => false,
                'header' => $header,
                'lines'  => $lines,
                'token'  => csrf_hash(),
            ]);
        } catch (Throwable $e) {
            return $this->response->setJSON(['error' => true, 'message' => $e->getMessage(), 'token' => csrf_hash()]);
        }
    }

    // =========================================================================
    // 7. CRUD LOCAL, DETALLE (CON PAGO/CONCILIACIÓN), LOGS Y MAPA DE RELACIONES
    // =========================================================================

    protected function detectDeliveryType(array $lines, int $docEntryOF, array $vales): string
    {
        $hasConcreto = false;
        $hasVales    = false;

        foreach ($lines as $ln) {
            if (!empty($ln['isConcreto']) || (int) ($ln['itmsGrpCod'] ?? 0) === 107) {
                $hasConcreto = true;
            }
            if (!empty($ln['usesVales'])) {
                $hasVales = true;
            }
        }

        if ($hasConcreto || $docEntryOF > 0) {
            return 'CONCRETO';
        }
        if ($hasVales || !empty($vales)) {
            return 'BASE';
        }

        return 'GENERAL';
    }

    protected function computeDeliveryDiff(array $old, array $new): array
    {
        $watchFields = [
            'deliveryType'  => 'Tipo Entrega',
            'seriesName'    => 'Serie SAP',
            'cardCode'      => 'Cliente',
            'numAtCard'     => 'Referencia',
            'whsCode'       => 'Almacén',
            'fecha'         => 'Fecha Contab.',
            'fechaEntrega'  => 'Fecha Entrega',
            'horaSalida'    => 'Hora Salida',
            'activoF'       => 'Equipo Remi',
            'nombreOlla'    => 'Nombre Olla',
            'chofer'        => 'Chofer',
            'bomba'         => 'Bomba',
            'docEntryOF'    => 'FolioProd (U_DocEntryOF)',
            'jsonVales'     => 'Vales (U_JsonVales)',
            'aceptaDesv'    => 'Acepta Desviación',
            'total'         => 'Total',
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

    public function save()
    {
        try {
            if (!has_permission('deliveriesSAP-create') && !in_groups('super-admin')) {
                throw new Exception('No tienes permiso para crear o editar Entregas SAP.');
            }

            $uid        = (int) user()->id;
            $id         = (int) ($this->request->getPost('id') ?? 0);
            $idEmpresa  = (int) ($this->request->getPost('idEmpresa') ?? 0);
            $idSucursal = (int) ($this->request->getPost('idSucursal') ?? 0);
            $bplIdSAP   = (int) ($this->request->getPost('bplIdSAP') ?? 0);
            $cardCode   = trim((string) ($this->request->getPost('cardCode') ?? ''));

            if ($idEmpresa <= 0 || $idSucursal <= 0) {
                throw new Exception('Empresa y Sucursal son obligatorias.');
            }

            $authEmpIds = array_map('intval', array_column($this->getAuthorizedEmpresas($uid), 'id'));
            if (!in_array($idEmpresa, $authEmpIds, true)) {
                throw new Exception('No tienes acceso autorizado a la empresa seleccionada.');
            }

            $authSucIds = $this->getAuthorizedSucursalIds($uid, $idEmpresa);
            if (!in_array($idSucursal, $authSucIds, true)) {
                throw new Exception('No tienes acceso autorizado a la sucursal seleccionada para esta empresa.');
            }

            if ($bplIdSAP <= 0) {
                $bplIdSAP = $this->resolveBplIdSAP($idEmpresa, $idSucursal);
            }
            if ($cardCode === '') {
                throw new Exception('Debes seleccionar un Cliente SAP.');
            }

            $productos = json_decode((string) ($this->request->getPost('productos') ?? '[]'), true);
            if (!is_array($productos) || empty($productos)) {
                throw new Exception('Debes agregar al menos una partida a la entrega.');
            }

            $discHeaderPrcnt = max(0.0, min(100.0, (float) ($this->request->getPost('descuentoPrcnt') ?? 0)));
            $porcIvaHeader   = (float) ($this->request->getPost('porcIva') ?? 16);

            $sumBeforeDisc = 0.0;
            $sumTax        = 0.0;
            $cleanLines    = [];

            foreach ($productos as $p) {
                $itemCode = trim((string) ($p['clave'] ?? ''));
                $qty      = (float) ($p['cantidad'] ?? 0);
                $price    = (float) ($p['precio'] ?? 0);
                $discLine = max(0.0, min(100.0, (float) ($p['descuento'] ?? 0)));
                $taxRate  = isset($p['taxRate']) ? (float) $p['taxRate'] : $porcIvaHeader;

                if ($itemCode === '' || $qty <= 0) {
                    throw new Exception('Todas las partidas deben tener artículo y cantidad mayor a cero.');
                }

                $lineNet = round($qty * $price * (1 - ($discLine / 100)), 2);
                $sumBeforeDisc += $lineNet;
                $sumTax += ($lineNet * (1 - ($discHeaderPrcnt / 100)) * ($taxRate / 100));

                $cleanLines[] = [
                    'clave'       => $itemCode,
                    'descripcion' => trim((string) ($p['descripcion'] ?? '')),
                    'uom'         => trim((string) ($p['uom'] ?? 'PZA')),
                    'whsCode'     => trim((string) ($p['whsCode'] ?? '')),
                    'cantidad'    => round($qty, 4),
                    'maxQty'      => isset($p['maxQty']) ? round((float) $p['maxQty'], 4) : null,
                    'precio'      => round($price, 4),
                    'descuento'   => round($discLine, 4),
                    'taxCode'     => trim((string) ($p['taxCode'] ?? '')),
                    'taxRate'     => $taxRate,
                    'proyecto'    => trim((string) ($p['proyecto'] ?? '')),
                    'ocrCode'     => trim((string) ($p['ocrCode'] ?? '')),
                    'ocrCode2'    => trim((string) ($p['ocrCode2'] ?? '')),
                    'ocrCode3'    => trim((string) ($p['ocrCode3'] ?? '')),
                    'itmsGrpCod'  => (int) ($p['itmsGrpCod'] ?? 0),
                    'isConcreto'  => !empty($p['isConcreto']),
                    'usesVales'   => !empty($p['usesVales']),
                    'total'       => $lineNet,
                    'baseType'    => !empty($p['baseType']) ? (int) $p['baseType'] : null,
                    'baseEntry'   => !empty($p['baseEntry']) ? (int) $p['baseEntry'] : null,
                    'baseLine'    => (isset($p['baseLine']) && $p['baseLine'] !== '') ? (int) $p['baseLine'] : null,
                ];
            }

            $descuentoSum = round($sumBeforeDisc * ($discHeaderPrcnt / 100), 2);
            $neto         = round($sumBeforeDisc - $descuentoSum, 2);
            $impuesto     = round($sumTax, 2);
            $total        = round($neto + $impuesto, 2);

            $existing = null;
            if ($id > 0) {
                $existing = $this->deliveriesModel->find($id);
                if (!$existing) {
                    throw new Exception('No se encontró la entrega a actualizar.');
                }
                if ((int) ($existing['sapSynced'] ?? 0) === 1) {
                    throw new Exception('Esta entrega ya fue enviada a SAP y no puede modificarse.');
                }
            }

            $valesRaw   = json_decode((string) ($this->request->getPost('jsonVales') ?? '[]'), true);
            $valesClean = [];
            if (is_array($valesRaw)) {
                foreach ($valesRaw as $vCode) {
                    $c = trim((string) $vCode);
                    if ($c !== '') {
                        $valesClean[] = $c;
                    }
                }
                $valesClean = array_values(array_unique($valesClean));
            }

            $docEntryOF   = !empty($this->request->getPost('docEntryOF')) ? (int) $this->request->getPost('docEntryOF') : 0;
            $docNumOF     = !empty($this->request->getPost('docNumOF')) ? (int) $this->request->getPost('docNumOF') : 0;
            $deliveryType = $this->detectDeliveryType($cleanLines, $docEntryOF, $valesClean);

            $today          = date('Y-m-d');
            $fecha          = substr((string) ($this->request->getPost('fecha') ?: $today), 0, 10);
            $fechaEntrega   = substr((string) ($this->request->getPost('fechaEntrega') ?: $fecha), 0, 10);
            $fechaDocumento = substr((string) ($this->request->getPost('fechaDocumento') ?: $fecha), 0, 10);
            $nombreVendedor = trim((string) ((user()->firstname ?? '') . ' ' . (user()->lastname ?? ''))) ?: (string) user()->username;

            $data = [
                'idEmpresa'         => $idEmpresa,
                'idSucursal'        => $idSucursal,
                'bplIdSAP'          => $bplIdSAP,
                'deliveryType'      => $deliveryType,
                'sapObjType'        => 15,
                'seriesSAP'         => !empty($this->request->getPost('seriesSAP')) ? (int) $this->request->getPost('seriesSAP') : null,
                'seriesName'        => trim((string) ($this->request->getPost('seriesName') ?? '')),
                'folioInterno'      => trim((string) ($this->request->getPost('folioInterno') ?? '0')) ?: '0',
                'tipoVenta'         => trim((string) ($this->request->getPost('tipoVenta') ?: 'C')),
                'whsCode'           => trim((string) ($this->request->getPost('whsCode') ?? '')),
                'idPriceList'       => (int) ($this->request->getPost('idPriceList') ?? 0),
                'namePriceList'     => trim((string) ($this->request->getPost('namePriceList') ?? '')),
                'slpCodeSAP'        => !empty($this->request->getPost('slpCodeSAP')) ? (int) $this->request->getPost('slpCodeSAP') : null,
                'ownerCodeSAP'      => !empty($this->request->getPost('ownerCodeSAP')) ? (int) $this->request->getPost('ownerCodeSAP') : null,
                'cardCode'          => $cardCode,
                'cardName'          => trim((string) ($this->request->getPost('cardName') ?? '')),
                'rfc'               => trim((string) ($this->request->getPost('rfc') ?? '')),
                'cntctCode'         => !empty($this->request->getPost('cntctCode')) ? (int) $this->request->getPost('cntctCode') : null,
                'numAtCard'         => trim((string) ($this->request->getPost('numAtCard') ?? '')),
                'moneda'            => trim((string) ($this->request->getPost('moneda') ?: 'MXP')),
                'tipoCambio'        => (float) ($this->request->getPost('tipoCambio') ?: 1),
                'fecha'             => $fecha,
                'fechaEntrega'      => $fechaEntrega,
                'fechaDocumento'    => $fechaDocumento,
                'horaSalida'        => preg_replace('/[^0-9]/', '', (string) ($this->request->getPost('horaSalida') ?? '')),
                'proyecto'          => trim((string) ($this->request->getPost('proyecto') ?? '')),
                'payToCode'         => trim((string) ($this->request->getPost('payToCode') ?? '')),
                'shipToCode'        => trim((string) ($this->request->getPost('shipToCode') ?? '')),
                'activoF'           => trim((string) ($this->request->getPost('activoF') ?? '')),
                'nombreOlla'        => trim((string) ($this->request->getPost('nombreOlla') ?? '')),
                'chofer'            => !empty($this->request->getPost('chofer')) ? (int) $this->request->getPost('chofer') : null,
                'nombreChofer'      => trim((string) ($this->request->getPost('nombreChofer') ?? '')),
                'bomba'             => trim((string) ($this->request->getPost('bomba') ?? '')),
                'empBomba'          => !empty($this->request->getPost('empBomba')) ? (int) $this->request->getPost('empBomba') : null,
                'empBombaName'      => trim((string) ($this->request->getPost('empBombaName') ?? '')),
                'autorizador'       => !empty($this->request->getPost('autorizador')) ? (int) $this->request->getPost('autorizador') : null,
                'nombreAutorizador' => trim((string) ($this->request->getPost('nombreAutorizador') ?? '')),
                'authorized'        => in_array((string) ($this->request->getPost('authorized') ?? 'U'), ['U', 'Y', 'N'], true) ? (string) $this->request->getPost('authorized') : 'U',
                'placa'             => trim((string) ($this->request->getPost('placa') ?? '')),
                'vehiculo'          => trim((string) ($this->request->getPost('vehiculo') ?? '')),
                'conductor'         => trim((string) ($this->request->getPost('conductor') ?? '')),
                'reveni'            => trim((string) ($this->request->getPost('reveni') ?? '')),
                'gravaMM'           => trim((string) ($this->request->getPost('gravaMM') ?? '')),
                'resistencia'       => trim((string) ($this->request->getPost('resistencia') ?? '')),
                'quantityC'         => $this->request->getPost('quantityC') !== '' && $this->request->getPost('quantityC') !== null ? (float) $this->request->getPost('quantityC') : null,
                'aceptaDesv'        => strtoupper((string) ($this->request->getPost('aceptaDesv') ?? 'N')) === 'Y' ? 'Y' : 'N',
                'cancelarFlag'      => strtoupper((string) ($this->request->getPost('cancelarFlag') ?? 'N')) === 'Y' ? 'Y' : 'N',
                'docEntryOF'        => $docEntryOF > 0 ? $docEntryOF : null,
                'docNumOF'          => $docNumOF > 0 ? $docNumOF : null,
                'ofStatus'          => trim((string) ($this->request->getPost('ofStatus') ?? '')) ?: null,
                'jsonVales'         => !empty($valesClean) ? json_encode($valesClean, JSON_UNESCAPED_UNICODE) : null,
                'docEntryOV'        => !empty($this->request->getPost('docEntryOV')) ? (int) $this->request->getPost('docEntryOV') : null,
                'baseType'          => !empty($this->request->getPost('baseType')) ? (int) $this->request->getPost('baseType') : null,
                'baseEntry'         => !empty($this->request->getPost('baseEntry')) ? (int) $this->request->getPost('baseEntry') : null,
                'baseDocNum'        => trim((string) ($this->request->getPost('baseDocNum') ?? '')),
                'porcIva'           => $porcIvaHeader,
                'descuentoPrcnt'    => $discHeaderPrcnt,
                'descuentoSum'      => $descuentoSum,
                'neto'              => $neto,
                'impuesto'          => $impuesto,
                'total'             => $total,
                'observaciones'     => trim((string) ($this->request->getPost('observaciones') ?? '')),
                'productos'         => json_encode($cleanLines, JSON_UNESCAPED_UNICODE),
                'updated_by'        => $uid,
            ];

            if ($existing) {
                $diffs = $this->computeDeliveryDiff($existing, $data);
                $this->deliveriesModel->update($id, $data);
                $savedId   = $id;
                $savedUuid = (string) $existing['UUID'];
                $folioWeb  = (int) $existing['codigo'];

                $this->deliveryLogModel->record([
                    'idDelivery'   => $savedId,
                    'uuidDelivery' => $savedUuid,
                    'action'       => 'UPDATE',
                    'description'  => "Borrador Entrega #{$folioWeb} actualizado (" . count($diffs) . ' cambio(s)).',
                    'changes'      => $diffs,
                ]);
            } else {
                $folioWeb  = $this->deliveriesModel->getNextFolio($idEmpresa, $idSucursal);
                $savedUuid = $this->generateUuidV4();
                $data['codigo']         = $folioWeb;
                $data['UUID']           = $savedUuid;
                $data['status']         = 'BOR';
                $data['sapSynced']      = 0;
                $data['idVendedor']     = $uid;
                $data['nombreVendedor'] = $nombreVendedor;
                $data['created_by']     = $uid;

                $savedId = (int) $this->deliveriesModel->insert($data, true);

                $this->deliveryLogModel->record([
                    'idDelivery'   => $savedId,
                    'uuidDelivery' => $savedUuid,
                    'action'       => 'CREATE',
                    'description'  => "Borrador Entrega ({$deliveryType}) #{$folioWeb} creado para {$cardCode} (Total: \${$total}).",
                ]);
            }

            return $this->response->setJSON([
                'error'        => false,
                'message'      => "Borrador de Entrega #{$folioWeb} guardado correctamente.",
                'id'           => $savedId,
                'UUID'         => $savedUuid,
                'codigo'       => $folioWeb,
                'deliveryType' => $deliveryType,
                'token'        => csrf_hash(),
            ]);
        } catch (Throwable $e) {
            return $this->response->setJSON(['error' => true, 'message' => $e->getMessage(), 'token' => csrf_hash()]);
        }
    }

    public function showDeliveryDetails()
    {
        try {
            $idDelivery  = (int) ($this->request->getPost('idDelivery') ?? 0);
            $idEmpresa   = (int) ($this->request->getPost('idEmpresa') ?? 0);
            $sapDocEntry = (int) ($this->request->getPost('sapDocEntry') ?? 0);

            $delivery  = null;
            $productos = [];
            $vales     = [];

            if ($idDelivery > 0) {
                $delivery = $this->deliveriesModel->find($idDelivery);
                if (!$delivery) {
                    throw new Exception('Entrega no encontrada.');
                }
                $productos = json_decode((string) ($delivery['productos'] ?? '[]'), true) ?: [];
                $vales     = json_decode((string) ($delivery['jsonVales'] ?? '[]'), true) ?: [];
            } elseif ($idEmpresa > 0 && $sapDocEntry > 0) {
                $authEmpIds = array_map('intval', array_column($this->getAuthorizedEmpresas((int) user()->id), 'id'));
                if (!in_array($idEmpresa, $authEmpIds, true)) {
                    throw new Exception('Sin acceso autorizado a esta empresa.');
                }
                $snap      = $this->loadDeliverySnapshotFromSAP($idEmpresa, $sapDocEntry);
                $delivery  = $snap['delivery'];
                $productos = $snap['productos'];
                $vales     = $snap['vales'];
            } else {
                throw new Exception('Parámetros insuficientes para consultar la entrega.');
            }

            // Resolver estado de pago, anticipo, forma/fecha y conciliación en vivo
            $paymentInfo = $this->defaultPaymentFields(true);
            if (
                (int) ($delivery['sapSynced'] ?? 0) === 1
                && (int) ($delivery['sapDocEntry'] ?? 0) > 0
                && strtoupper((string) ($delivery['status'] ?? '')) !== 'CAN'
            ) {
                $stub = array_merge([
                    'idEmpresa'   => (int) ($delivery['idEmpresa'] ?? $idEmpresa),
                    'sapSynced'   => 1,
                    'sapDocEntry' => (int) $delivery['sapDocEntry'],
                    'status'      => (string) ($delivery['status'] ?? 'ABI'),
                    'total'       => (float) ($delivery['total'] ?? 0),
                ], $this->defaultPaymentFields(false));

                $resolved    = $this->attachPaymentInfoBatch([$stub]);
                $paymentInfo = $resolved[0] ?? $this->defaultPaymentFields(false);
            }

            return $this->response->setJSON([
                'error'     => false,
                'delivery'  => $delivery,
                'productos' => $productos,
                'vales'     => $vales,
                'payment'   => $paymentInfo,
                'token'     => csrf_hash(),
            ]);
        } catch (Throwable $e) {
            return $this->response->setJSON(['error' => true, 'message' => $e->getMessage(), 'token' => csrf_hash()]);
        }
    }

    public function delete(int $id)
    {
        try {
            if (!has_permission('deliveriesSAP-delete') && !in_groups('super-admin')) {
                throw new Exception('No tienes permiso para eliminar borradores de Entregas.');
            }

            $authEmpIds = array_map('intval', array_column($this->getAuthorizedEmpresas((int) user()->id), 'id'));
            $delivery   = $this->deliveriesModel
                ->whereIn('idEmpresa', count($authEmpIds) === 0 ? [0] : $authEmpIds)
                ->where('id', $id)
                ->first();

            if (!$delivery) {
                throw new Exception('Entrega no encontrada o sin acceso.');
            }
            if ((int) ($delivery['sapSynced'] ?? 0) === 1) {
                throw new Exception('No puedes eliminar una entrega ya enviada a SAP.');
            }

            $this->deliveriesModel->delete($id);

            $this->deliveryLogModel->record([
                'idDelivery'   => $id,
                'uuidDelivery' => $delivery['UUID'] ?? null,
                'action'       => 'DELETE',
                'description'  => "Borrador Entrega #{$delivery['codigo']} eliminado por " . user()->username,
            ]);

            return $this->response->setJSON(['error' => false, 'message' => 'Borrador eliminado correctamente.', 'token' => csrf_hash()]);
        } catch (Throwable $e) {
            return $this->response->setJSON(['error' => true, 'message' => $e->getMessage(), 'token' => csrf_hash()]);
        }
    }

    public function getDeliveryLogsAjax()
    {
        try {
            $idDelivery  = (int) ($this->request->getPost('idDelivery') ?? 0);
            $sapDocEntry = (int) ($this->request->getPost('sapDocEntry') ?? 0);

            if ($idDelivery <= 0 && $sapDocEntry <= 0) {
                throw new Exception('Entrega no especificada para historial.');
            }

            $builder = $this->deliveryLogModel->builder();
            if ($idDelivery > 0 && $sapDocEntry > 0) {
                $builder->groupStart()
                    ->where('idDelivery', $idDelivery)
                    ->orGroupStart()
                        ->where('sapObjType', 15)
                        ->where('sapDocEntry', $sapDocEntry)
                    ->groupEnd()
                    ->groupEnd();
            } elseif ($idDelivery > 0) {
                $builder->where('idDelivery', $idDelivery);
            } else {
                $builder->where('sapObjType', 15)->where('sapDocEntry', $sapDocEntry);
            }

            $rows = $builder->orderBy('id', 'DESC')->limit(100)->get()->getResultArray();

            $logs = [];
            foreach ($rows as $r) {
                $logs[] = [
                    'id'          => (int) $r['id'],
                    'action'      => (string) ($r['action'] ?? ''),
                    'description' => (string) ($r['description'] ?? ''),
                    'changes'     => !empty($r['changes_json']) ? (json_decode((string) $r['changes_json'], true) ?: []) : [],
                    'username'    => (string) ($r['username'] ?? ''),
                    'ip_address'  => (string) ($r['ip_address'] ?? ''),
                    'created_at'  => (string) ($r['created_at'] ?? ''),
                ];
            }

            return $this->response->setJSON(['error' => false, 'logs' => $logs, 'token' => csrf_hash()]);
        } catch (Throwable $e) {
            return $this->response->setJSON(['error' => true, 'message' => $e->getMessage(), 'logs' => [], 'token' => csrf_hash()]);
        }
    }

    public function getRelationshipMapAjax()
    {
        try {
            $idDelivery  = (int) ($this->request->getPost('idDelivery') ?? 0);
            $idEmpresa   = (int) ($this->request->getPost('idEmpresa') ?? 0);
            $sapDocEntry = (int) ($this->request->getPost('sapDocEntry') ?? 0);

            $delivery = null;
            if ($idDelivery > 0) {
                $delivery = $this->deliveriesModel->find($idDelivery);
                if (!$delivery) {
                    throw new Exception('Entrega no encontrada.');
                }
                $idEmpresa   = (int) ($delivery['idEmpresa'] ?? 1);
                $sapDocEntry = (int) ($delivery['sapDocEntry'] ?? 0);
            } elseif ($idEmpresa > 0 && $sapDocEntry > 0) {
                $authEmpIds = array_map('intval', array_column($this->getAuthorizedEmpresas((int) user()->id), 'id'));
                if (!in_array($idEmpresa, $authEmpIds, true)) {
                    throw new Exception('Sin acceso autorizado a esta empresa.');
                }
                $snap     = $this->loadDeliverySnapshotFromSAP($idEmpresa, $sapDocEntry);
                $delivery = $snap['delivery'];
            } else {
                throw new Exception('Entrega no especificada.');
            }

            $docEntry = (int) ($delivery['sapDocEntry'] ?? 0);
            $map      = [
                'upstream'   => [],
                'production' => null,
                'current'    => [
                    'objType'    => 15,
                    'label'      => 'Entrega de Mercancía',
                    'docEntry'   => $docEntry,
                    'docNum'     => (int) ($delivery['sapDocNum'] ?: $delivery['codigo']),
                    'seriesName' => (string) ($delivery['seriesName'] ?? ''),
                    'docDate'    => substr((string) ($delivery['fecha'] ?? ''), 0, 10),
                    'docTotal'   => (float) ($delivery['total'] ?? 0),
                    'status'     => (string) ($delivery['status'] ?? 'BOR'),
                    'sapSynced'  => (int) ($delivery['sapSynced'] ?? 0),
                ],
                'downstream' => [],
            ];

            $conn = $this->connectODBC($idEmpresa);
            try {
                $ofEntry = (int) ($delivery['docEntryOF'] ?? 0);
                if ($ofEntry > 0) {
                    $rsOf = @odbc_exec($conn, "
                        SELECT W.\"DocEntry\", W.\"DocNum\", W.\"Status\", W.\"ItemCode\", W.\"ProdName\",
                               W.\"PlannedQty\", W.\"CmpltQty\", TO_VARCHAR(W.\"PostDate\", 'YYYY-MM-DD') AS \"PostDate\",
                               IFNULL(S.\"SeriesName\", '') AS \"SeriesName\"
                        FROM \"OWOR\" W
                        LEFT JOIN \"NNM1\" S ON S.\"Series\" = W.\"Series\"
                        WHERE W.\"DocEntry\" = {$ofEntry}
                        LIMIT 1
                    ");
                    if ($rsOf && ($rOf = odbc_fetch_array($rsOf))) {
                        $map['production'] = [
                            'docEntry'   => (int) $rOf['DocEntry'],
                            'docNum'     => (int) $rOf['DocNum'],
                            'seriesName' => trim($this->toUtf8($rOf['SeriesName'] ?? '')),
                            'status'     => trim((string) ($rOf['Status'] ?? '')),
                            'itemCode'   => trim($this->toUtf8($rOf['ItemCode'] ?? '')),
                            'prodName'   => trim($this->toUtf8($rOf['ProdName'] ?? '')),
                            'plannedQty' => (float) ($rOf['PlannedQty'] ?? 0),
                            'cmpltQty'   => (float) ($rOf['CmpltQty'] ?? 0),
                            'postDate'   => trim((string) ($rOf['PostDate'] ?? '')),
                        ];
                        odbc_free_result($rsOf);
                    }
                }

                if ((int) ($delivery['sapSynced'] ?? 0) === 1 && $docEntry > 0) {
                    $rsBase = @odbc_exec($conn, "
                        SELECT DISTINCT \"BaseType\", \"BaseEntry\"
                        FROM \"DLN1\"
                        WHERE \"DocEntry\" = {$docEntry}
                          AND \"BaseType\" IN (23, 17, 13)
                          AND IFNULL(\"BaseEntry\", 0) > 0
                    ");
                    if ($rsBase) {
                        while ($rb = odbc_fetch_array($rsBase)) {
                            $hdr = $this->fetchSingleSapHeader($conn, (int) $rb['BaseType'], (int) $rb['BaseEntry']);
                            if ($hdr) {
                                $map['upstream'][] = $hdr;
                            }
                        }
                        odbc_free_result($rsBase);
                    }

                    foreach ([
                        ['objType' => 13, 'lines' => 'INV1'],
                        ['objType' => 16, 'lines' => 'RDN1'],
                    ] as $td) {
                        $rsT = @odbc_exec($conn, "
                            SELECT DISTINCT \"DocEntry\"
                            FROM \"{$td['lines']}\"
                            WHERE \"BaseType\" = 15 AND \"BaseEntry\" = {$docEntry}
                        ");
                        if ($rsT) {
                            while ($rt = odbc_fetch_array($rsT)) {
                                $hdr = $this->fetchSingleSapHeader($conn, $td['objType'], (int) $rt['DocEntry']);
                                if ($hdr) {
                                    $map['downstream'][] = $hdr;
                                }
                            }
                            odbc_free_result($rsT);
                        }
                    }
                } elseif (!empty($delivery['baseType']) && !empty($delivery['baseEntry'])) {
                    $hdr = $this->fetchSingleSapHeader($conn, (int) $delivery['baseType'], (int) $delivery['baseEntry']);
                    if ($hdr) {
                        $map['upstream'][] = $hdr;
                    }
                }
            } finally {
                odbc_close($conn);
            }

            return $this->response->setJSON(['error' => false, 'map' => $map, 'token' => csrf_hash()]);
        } catch (Throwable $e) {
            return $this->response->setJSON(['error' => true, 'message' => $e->getMessage(), 'token' => csrf_hash()]);
        }
    }

    protected function fetchSingleSapHeader($conn, int $objType, int $docEntry): ?array
    {
        $defs = [
            23 => ['header' => 'OQUT', 'label' => 'Oferta de Venta'],
            17 => ['header' => 'ORDR', 'label' => 'Orden de Venta'],
            15 => ['header' => 'ODLN', 'label' => 'Entrega'],
            16 => ['header' => 'ORDN', 'label' => 'Devolución'],
            13 => ['header' => 'OINV', 'label' => 'Factura de Deudores'],
        ];
        if (!isset($defs[$objType])) {
            return null;
        }

        $hdr        = $defs[$objType]['header'];
        $reserveCol = ($objType === 13) ? ", IFNULL(T0.\"isIns\", 'N') AS \"isIns\" " : ", 'N' AS \"isIns\" ";
        $rs         = @odbc_exec($conn, "
            SELECT T0.\"DocEntry\", T0.\"DocNum\", TO_VARCHAR(T0.\"DocDate\", 'YYYY-MM-DD') AS \"DocDate\",
                   T0.\"DocStatus\", IFNULL(T0.\"CANCELED\", 'N') AS \"CANCELED\",
                   IFNULL(T0.\"DocTotal\", 0) AS \"DocTotal\", IFNULL(S.\"SeriesName\", '') AS \"SeriesName\"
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

        $label = $defs[$objType]['label'];
        if ($objType === 13 && strtoupper(trim((string) ($r['isIns'] ?? 'N'))) === 'Y') {
            $label = 'Factura de Reserva';
        }

        return [
            'objType'    => $objType,
            'label'      => $label,
            'docEntry'   => (int) $r['DocEntry'],
            'docNum'     => (int) $r['DocNum'],
            'seriesName' => trim($this->toUtf8($r['SeriesName'] ?? '')),
            'docDate'    => trim((string) ($r['DocDate'] ?? '')),
            'status'     => trim((string) ($r['DocStatus'] ?? 'O')),
            'canceled'   => strtoupper(trim((string) ($r['CANCELED'] ?? 'N'))),
            'docTotal'   => round((float) ($r['DocTotal'] ?? 0), 2),
        ];
    }

// =========================================================================
    // 8. CONSULTA DE ORDEN DE FABRICACIÓN ENLAZADA (LISTADO Y FORMULARIO)
    // =========================================================================

    public function getLinkedProductionOrderAjax()
    {
        try {
            $idDelivery = (int) ($this->request->getPost('idDelivery') ?? 0);
            $docEntryOF = (int) ($this->request->getPost('docEntryOF') ?? 0);
            $idEmpresa  = (int) ($this->request->getPost('idEmpresa') ?? 0);

            if ($idDelivery > 0) {
                $delivery = $this->deliveriesModel->find($idDelivery);
                if (!$delivery) {
                    throw new Exception('Entrega no encontrada.');
                }
                $idEmpresa = (int) ($delivery['idEmpresa'] ?? 1);
                if ($docEntryOF <= 0) {
                    $docEntryOF = (int) ($delivery['docEntryOF'] ?? 0);
                }
            }

            if ($docEntryOF <= 0) {
                throw new Exception('Esta entrega no tiene una Orden de Fabricación (U_DocEntryOF) enlazada.');
            }
            if ($idEmpresa <= 0) {
                $idEmpresa = 1;
            }

            $authEmpIds = array_map('intval', array_column($this->getAuthorizedEmpresas((int) user()->id), 'id'));
            if (!in_array($idEmpresa, $authEmpIds, true)) {
                throw new Exception('No tienes acceso autorizado a la empresa de esta Orden de Fabricación.');
            }

            $ofHeader   = null;
            $components = [];
            $receipts   = [];
            $issues     = [];

            $conn = $this->connectODBC($idEmpresa);
            try {
                // 1) Cabecera OWOR
                $sqlHdr = "
                    SELECT
                        W.\"DocEntry\", W.\"DocNum\", W.\"Type\", W.\"Status\",
                        W.\"ItemCode\", W.\"ProdName\", W.\"PlannedQty\", W.\"CmpltQty\", W.\"RjctQty\",
                        W.\"Warehouse\", W.\"Uom\", W.\"Project\", W.\"OriginNum\", W.\"CardCode\",
                        IFNULL(W.\"Comments\", '') AS \"Comments\",
                        TO_VARCHAR(W.\"PostDate\", 'YYYY-MM-DD') AS \"PostDate\",
                        TO_VARCHAR(W.\"StartDate\", 'YYYY-MM-DD') AS \"StartDate\",
                        TO_VARCHAR(W.\"DueDate\", 'YYYY-MM-DD') AS \"DueDate\",
                        TO_VARCHAR(W.\"CloseDate\", 'YYYY-MM-DD') AS \"CloseDate\",
                        IFNULL(S.\"SeriesName\", '') AS \"SeriesName\",
                        IFNULL(U.\"U_NAME\", '') AS \"UserName\"
                    FROM \"OWOR\" W
                    LEFT JOIN \"NNM1\" S ON S.\"Series\" = W.\"Series\"
                    LEFT JOIN \"OUSR\" U ON U.\"USERID\" = W.\"UserSign\"
                    WHERE W.\"DocEntry\" = {$docEntryOF}
                    LIMIT 1
                ";
                $rsH = odbc_exec($conn, $sqlHdr);
                if ($rsH && ($r = odbc_fetch_array($rsH))) {
                    $statusMap = [
                        'P' => 'Planificada',
                        'R' => 'Liberada',
                        'L' => 'Cerrada',
                        'C' => 'Cancelada',
                    ];
                    $stCode   = strtoupper(trim((string) ($r['Status'] ?? '')));
                    $ofHeader = [
                        'docEntry'    => (int) $r['DocEntry'],
                        'docNum'      => (int) $r['DocNum'],
                        'seriesName'  => trim($this->toUtf8($r['SeriesName'] ?? '')),
                        'type'        => trim((string) ($r['Type'] ?? 'S')),
                        'status'      => $stCode,
                        'statusLabel' => $statusMap[$stCode] ?? $stCode,
                        'itemCode'    => trim($this->toUtf8($r['ItemCode'] ?? '')),
                        'prodName'    => trim($this->toUtf8($r['ProdName'] ?? '')),
                        'plannedQty'  => round((float) ($r['PlannedQty'] ?? 0), 4),
                        'cmpltQty'    => round((float) ($r['CmpltQty'] ?? 0), 4),
                        'rjctQty'     => round((float) ($r['RjctQty'] ?? 0), 4),
                        'warehouse'   => trim($this->toUtf8($r['Warehouse'] ?? '')),
                        'uom'         => trim($this->toUtf8($r['Uom'] ?? '')),
                        'project'     => trim($this->toUtf8($r['Project'] ?? '')),
                        'originNum'   => (int) ($r['OriginNum'] ?? 0),
                        'cardCode'    => trim($this->toUtf8($r['CardCode'] ?? '')),
                        'postDate'    => trim((string) ($r['PostDate'] ?? '')),
                        'startDate'   => trim((string) ($r['StartDate'] ?? '')),
                        'dueDate'     => trim((string) ($r['DueDate'] ?? '')),
                        'closeDate'   => trim((string) ($r['CloseDate'] ?? '')),
                        'userName'    => trim($this->toUtf8($r['UserName'] ?? '')),
                        'comments'    => trim($this->toUtf8($r['Comments'] ?? '')),
                    ];
                    odbc_free_result($rsH);
                }

                if (!$ofHeader) {
                    throw new Exception("No se encontró la Orden de Fabricación DocEntry {$docEntryOF} en SAP (OWOR).");
                }

                // 2) Componentes WOR1
                $rsC = @odbc_exec($conn, "
                    SELECT
                        C.\"LineNum\", C.\"ItemCode\", IFNULL(I.\"ItemName\", '') AS \"ItemName\",
                        C.\"BaseQty\", C.\"PlannedQty\", C.\"IssuedQty\", C.\"wareHouse\",
                        C.\"IssueType\", COALESCE(NULLIF(I.\"InvntryUom\", ''), 'PZA') AS \"Uom\",
                        IFNULL(C.\"U_AutDesvia\", 'N') AS \"U_AutDesvia\"
                    FROM \"WOR1\" C
                    LEFT JOIN \"OITM\" I ON I.\"ItemCode\" = C.\"ItemCode\"
                    WHERE C.\"DocEntry\" = {$docEntryOF}
                    ORDER BY C.\"VisOrder\" ASC, C.\"LineNum\" ASC
                ");
                if ($rsC) {
                    while ($rc = odbc_fetch_array($rsC)) {
                        $issueType = strtoupper(trim((string) ($rc['IssueType'] ?? 'B')));
                        $components[] = [
                            'lineNum'    => (int) $rc['LineNum'],
                            'itemCode'   => trim($this->toUtf8($rc['ItemCode'] ?? '')),
                            'itemName'   => trim($this->toUtf8($rc['ItemName'] ?? '')),
                            'baseQty'    => round((float) ($rc['BaseQty'] ?? 0), 4),
                            'plannedQty' => round((float) ($rc['PlannedQty'] ?? 0), 4),
                            'issuedQty'  => round((float) ($rc['IssuedQty'] ?? 0), 4),
                            'warehouse'  => trim($this->toUtf8($rc['wareHouse'] ?? '')),
                            'uom'        => trim($this->toUtf8($rc['Uom'] ?? 'PZA')),
                            'issueType'  => $issueType === 'M' ? 'Manual' : 'Notificación',
                            'autDesvia'  => trim((string) ($rc['U_AutDesvia'] ?? 'N')),
                        ];
                    }
                    odbc_free_result($rsC);
                }

                // 3) Recibos de Producción (OIGN / IGN1)
                $rsRec = @odbc_exec($conn, "
                    SELECT H.\"DocEntry\", H.\"DocNum\", TO_VARCHAR(H.\"DocDate\", 'YYYY-MM-DD') AS \"DocDate\",
                           L.\"ItemCode\", L.\"Quantity\", L.\"WhsCode\"
                    FROM \"IGN1\" L
                    INNER JOIN \"OIGN\" H ON H.\"DocEntry\" = L.\"DocEntry\"
                    WHERE L.\"BaseType\" = 202 AND L.\"BaseEntry\" = {$docEntryOF}
                    ORDER BY H.\"DocEntry\" ASC
                ");
                if ($rsRec) {
                    while ($rr = odbc_fetch_array($rsRec)) {
                        $receipts[] = [
                            'docEntry' => (int) $rr['DocEntry'],
                            'docNum'   => (int) $rr['DocNum'],
                            'docDate'  => trim((string) ($rr['DocDate'] ?? '')),
                            'itemCode' => trim($this->toUtf8($rr['ItemCode'] ?? '')),
                            'quantity' => round((float) ($rr['Quantity'] ?? 0), 4),
                            'whsCode'  => trim($this->toUtf8($rr['WhsCode'] ?? '')),
                        ];
                    }
                    odbc_free_result($rsRec);
                }

                // 4) Emisiones para Producción (OIGE / IGE1)
                $rsIss = @odbc_exec($conn, "
                    SELECT H.\"DocEntry\", H.\"DocNum\", TO_VARCHAR(H.\"DocDate\", 'YYYY-MM-DD') AS \"DocDate\",
                           COUNT(L.\"LineNum\") AS \"LineCount\"
                    FROM \"IGE1\" L
                    INNER JOIN \"OIGE\" H ON H.\"DocEntry\" = L.\"DocEntry\"
                    WHERE L.\"BaseType\" = 202 AND L.\"BaseEntry\" = {$docEntryOF}
                    GROUP BY H.\"DocEntry\", H.\"DocNum\", H.\"DocDate\"
                    ORDER BY H.\"DocEntry\" ASC
                ");
                if ($rsIss) {
                    while ($ri = odbc_fetch_array($rsIss)) {
                        $issues[] = [
                            'docEntry'  => (int) $ri['DocEntry'],
                            'docNum'    => (int) $ri['DocNum'],
                            'docDate'   => trim((string) ($ri['DocDate'] ?? '')),
                            'lineCount' => (int) ($ri['LineCount'] ?? 0),
                        ];
                    }
                    odbc_free_result($rsIss);
                }
            } finally {
                odbc_close($conn);
            }

            return $this->response->setJSON([
                'error'      => false,
                'header'     => $ofHeader,
                'components' => $components,
                'receipts'   => $receipts,
                'issues'     => $issues,
                'token'      => csrf_hash(),
            ]);
        } catch (Throwable $e) {
            return $this->response->setJSON(['error' => true, 'message' => $e->getMessage(), 'token' => csrf_hash()]);
        }
    }

    // =========================================================================
    // 9. FLUJO CONCRETO: BOM, CICLO COMPLETO DE OF Y BUSCADOR DE OF PENDIENTES
    // =========================================================================

    public function getBomForProductionAjax()
    {
        try {
            $idEmpresa  = (int) ($this->request->getPost('idEmpresa') ?? 1);
            $itemCode   = trim((string) ($this->request->getPost('itemCode') ?? ''));
            $whsCode    = trim((string) ($this->request->getPost('whsCode') ?? ''));
            $plannedQty = (float) ($this->request->getPost('plannedQty') ?? 1);

            if ($itemCode === '') {
                throw new Exception('Debe indicar el artículo de concreto para cargar su lista de materiales.');
            }
            if ($plannedQty <= 0) {
                $plannedQty = 1.0;
            }

            $itemEsc    = str_replace("'", "''", $itemCode);
            $whsEsc     = str_replace("'", "''", $whsCode);
            $header     = null;
            $components = [];

            $conn = $this->connectODBC($idEmpresa);
            try {
                $sqlHdr = "
                    SELECT
                        I.\"ItemCode\", I.\"ItemName\", I.\"ItmsGrpCod\",
                        IFNULL(I.\"QryGroup12\", 'N') AS \"QryGroup12\",
                        COALESCE(NULLIF(I.\"InvntryUom\", ''), NULLIF(I.\"SalUnitMsr\", ''), 'MTQ') AS \"Uom\",
                        IFNULL(T.\"Code\", '') AS \"BomCode\",
                        IFNULL(T.\"Qauntity\", 1) AS \"BomBaseQty\",
                        IFNULL(T.\"ToWH\", '') AS \"BomWhs\"
                    FROM \"OITM\" I
                    LEFT JOIN \"OITT\" T ON T.\"Code\" = I.\"ItemCode\"
                    WHERE I.\"ItemCode\" = '{$itemEsc}'
                    LIMIT 1
                ";
                $rsH = odbc_exec($conn, $sqlHdr);
                $rH  = $rsH ? odbc_fetch_array($rsH) : null;
                if ($rsH) {
                    odbc_free_result($rsH);
                }

                if (!$rH) {
                    throw new Exception("No se encontró el artículo {$itemCode} en OITM.");
                }

                $isConcreto = ((int) ($rH['ItmsGrpCod'] ?? 0) === 107 || strtoupper(trim((string) ($rH['QryGroup12'] ?? 'N'))) === 'Y');
                if (!$isConcreto) {
                    throw new Exception("El artículo {$itemCode} no pertenece al grupo CONCRETO (ItmsGrpCod 107 / QryGroup12).");
                }

                $bomCode    = trim($this->toUtf8($rH['BomCode'] ?? ''));
                $bomBaseQty = (float) ($rH['BomBaseQty'] ?? 1);
                if ($bomBaseQty <= 0) {
                    $bomBaseQty = 1.0;
                }
                if ($bomCode === '') {
                    throw new Exception("El artículo {$itemCode} no tiene una Lista de Materiales (OITT) configurada en SAP.");
                }

                $targetWhs = $whsCode !== '' ? $whsCode : trim($this->toUtf8($rH['BomWhs'] ?? ''));

                $header = [
                    'itemCode'   => trim($this->toUtf8($rH['ItemCode'] ?? '')),
                    'itemName'   => trim($this->toUtf8($rH['ItemName'] ?? '')),
                    'uom'        => trim($this->toUtf8($rH['Uom'] ?? 'MTQ')),
                    'bomBaseQty' => $bomBaseQty,
                    'plannedQty' => round($plannedQty, 4),
                    'warehouse'  => $targetWhs,
                ];

                $whsExpr = $whsEsc !== ''
                    ? "COALESCE(NULLIF('{$whsEsc}', ''), NULLIF(L.\"Warehouse\", ''), I.\"DfltWH\")"
                    : "COALESCE(NULLIF(L.\"Warehouse\", ''), I.\"DfltWH\")";

                $sqlLines = "
                    SELECT
                        L.\"ChildNum\", L.\"Code\" AS \"ItemCode\",
                        IFNULL(I.\"ItemName\", '') AS \"ItemName\",
                        IFNULL(L.\"Quantity\", 0) AS \"BomQty\",
                        IFNULL(L.\"Warehouse\", '') AS \"LineWhs\",
                        IFNULL(L.\"IssueMthd\", 'B') AS \"IssueMthd\",
                        COALESCE(NULLIF(L.\"Uom\", ''), NULLIF(I.\"InvntryUom\", ''), 'PZA') AS \"Uom\",
                        IFNULL(W.\"OnHand\", 0) AS \"OnHand\",
                        (IFNULL(W.\"OnHand\", 0) - IFNULL(W.\"IsCommited\", 0) + IFNULL(W.\"OnOrder\", 0)) AS \"Available\"
                    FROM \"ITT1\" L
                    INNER JOIN \"OITM\" I ON I.\"ItemCode\" = L.\"Code\"
                    LEFT JOIN \"OITW\" W ON W.\"ItemCode\" = L.\"Code\" AND W.\"WhsCode\" = {$whsExpr}
                    WHERE L.\"Father\" = '{$itemEsc}'
                      AND IFNULL(L.\"Type\", 4) = 4
                    ORDER BY L.\"ChildNum\" ASC
                ";

                $rsL = odbc_exec($conn, $sqlLines);
                if ($rsL) {
                    while ($rl = odbc_fetch_array($rsL)) {
                        $ratioBase = round(((float) ($rl['BomQty'] ?? 0)) / $bomBaseQty, 6);
                        $reqQty    = round($ratioBase * $plannedQty, 4);
                        $compWhs   = $targetWhs !== '' ? $targetWhs : trim($this->toUtf8($rl['LineWhs'] ?? ''));
                        $issueMthd = strtoupper(trim((string) ($rl['IssueMthd'] ?? 'B'))) === 'M' ? 'M' : 'B';

                        $components[] = [
                            'childNum'       => (int) ($rl['ChildNum'] ?? 0),
                            'itemCode'       => trim($this->toUtf8($rl['ItemCode'] ?? '')),
                            'itemName'       => trim($this->toUtf8($rl['ItemName'] ?? '')),
                            'origBaseQty'    => $ratioBase,
                            'baseQty'        => $ratioBase,
                            'plannedQty'     => $reqQty,
                            'uom'            => trim($this->toUtf8($rl['Uom'] ?? 'PZA')),
                            'warehouse'      => $compWhs,
                            'issueType'      => $issueMthd,
                            'issueTypeLabel' => $issueMthd === 'M' ? 'Manual' : 'Notificación',
                            'onHand'         => round((float) ($rl['OnHand'] ?? 0), 4),
                            'available'      => round((float) ($rl['Available'] ?? 0), 4),
                            'autDesvia'      => 'N',
                        ];
                    }
                    odbc_free_result($rsL);
                }
            } finally {
                odbc_close($conn);
            }

            if (empty($components)) {
                throw new Exception("La lista de materiales de {$itemCode} no contiene componentes.");
            }

            return $this->response->setJSON([
                'error'      => false,
                'header'     => $header,
                'components' => $components,
                'token'      => csrf_hash(),
            ]);
        } catch (Throwable $e) {
            return $this->response->setJSON(['error' => true, 'message' => $e->getMessage(), 'token' => csrf_hash()]);
        }
    }

    public function createProductionOrderAjax()
    {
        $session     = null;
        $absEntry    = 0;
        $docNumOF    = 0;
        $currentStep = 'VALIDACION';

        try {
            if (!has_permission('deliveriesSAP-production') && !in_groups('super-admin')) {
                throw new Exception('No tienes permiso para generar Órdenes de Fabricación desde Entregas.');
            }

            $idEmpresa  = (int) ($this->request->getPost('idEmpresa') ?? 0);
            $idSucursal = (int) ($this->request->getPost('idSucursal') ?? 0);
            $bplIdSAP   = (int) ($this->request->getPost('bplIdSAP') ?? 0);
            $idDelivery = (int) ($this->request->getPost('idDelivery') ?? 0);
            $itemCode   = trim((string) ($this->request->getPost('itemCode') ?? ''));
            $plannedQty = round((float) ($this->request->getPost('plannedQty') ?? 0), 4);
            $whsCode    = trim((string) ($this->request->getPost('whsCode') ?? ''));
            $seriesOF   = (int) ($this->request->getPost('seriesOF') ?? 0);
            $postDate   = substr((string) ($this->request->getPost('postDate') ?: date('Y-m-d')), 0, 10);
            $startDate  = substr((string) ($this->request->getPost('startDate') ?: $postDate), 0, 10);
            $dueDate    = substr((string) ($this->request->getPost('dueDate') ?: $postDate), 0, 10);
            $project    = trim((string) ($this->request->getPost('project') ?? ''));
            $cardCode   = trim((string) ($this->request->getPost('cardCode') ?? ''));
            $originNum  = (int) ($this->request->getPost('originNum') ?? 0);
            $comments   = trim((string) ($this->request->getPost('comments') ?? ''));

            if ($idEmpresa <= 0) {
                throw new Exception('Empresa requerida.');
            }
            $authEmpIds = array_map('intval', array_column($this->getAuthorizedEmpresas((int) user()->id), 'id'));
            if (!in_array($idEmpresa, $authEmpIds, true)) {
                throw new Exception('No tienes acceso autorizado a la empresa seleccionada.');
            }

            if ($bplIdSAP <= 0 && $idSucursal > 0) {
                $bplIdSAP = $this->resolveBplIdSAP($idEmpresa, $idSucursal);
            }
            if ($itemCode === '' || $plannedQty <= 0 || $whsCode === '') {
                throw new Exception('Artículo de concreto, cantidad planificada (> 0) y almacén son obligatorios.');
            }

            $componentsRaw = json_decode((string) ($this->request->getPost('components') ?? '[]'), true);
            if (!is_array($componentsRaw) || empty($componentsRaw)) {
                throw new Exception('Debes incluir al menos un componente en la Orden de Fabricación.');
            }

            $conn = $this->connectODBC($idEmpresa);
            try {
                $itemEsc = str_replace("'", "''", $itemCode);
                $rsChk   = @odbc_exec($conn, "SELECT \"ItmsGrpCod\", IFNULL(\"QryGroup12\", 'N') AS \"QryGroup12\" FROM \"OITM\" WHERE \"ItemCode\" = '{$itemEsc}' LIMIT 1");
                $rChk    = $rsChk ? odbc_fetch_array($rsChk) : null;
                if ($rsChk) {
                    odbc_free_result($rsChk);
                }
                if (!$rChk || ((int) ($rChk['ItmsGrpCod'] ?? 0) !== 107 && strtoupper(trim((string) ($rChk['QryGroup12'] ?? 'N'))) !== 'Y')) {
                    throw new Exception("El artículo {$itemCode} no corresponde al grupo CONCRETO.");
                }

                if ($seriesOF <= 0 && $bplIdSAP > 0) {
                    $rsSer = @odbc_exec($conn, "SELECT \"Series\" FROM \"NNM1\" WHERE \"ObjectCode\" = '202' AND \"Locked\" = 'N' AND \"BPLId\" = {$bplIdSAP} ORDER BY \"Series\" ASC LIMIT 1");
                    if ($rsSer && ($rSer = odbc_fetch_array($rsSer))) {
                        $seriesOF = (int) $rSer['Series'];
                        odbc_free_result($rsSer);
                    }
                }
            } finally {
                odbc_close($conn);
            }

            $ofLines     = [];
            $manualIndex = [];

            foreach ($componentsRaw as $comp) {
                $cItem = trim((string) ($comp['itemCode'] ?? ''));
                $cQty  = round((float) ($comp['plannedQty'] ?? 0), 6);
                $cWhs  = trim((string) ($comp['warehouse'] ?? '')) ?: $whsCode;
                $cIss  = strtoupper(trim((string) ($comp['issueType'] ?? 'B'))) === 'M' ? 'M' : 'B';

                if ($cItem === '' || $cQty <= 0) {
                    throw new Exception('Todos los componentes de la fabricación deben tener código y cantidad requerida mayor a cero.');
                }

                $cBaseQty    = round($cQty / $plannedQty, 6);
                $origBaseQty = isset($comp['origBaseQty']) ? (float) $comp['origBaseQty'] : $cBaseQty;
                $autDesvia   = strtoupper(trim((string) ($comp['autDesvia'] ?? 'N'))) === 'Y' ? 'Y' : 'N';
                if (abs($cBaseQty - $origBaseQty) > 0.0001) {
                    $autDesvia = 'Y';
                }

                $linePayload = [
                    'ItemNo'                   => $cItem,
                    'BaseQuantity'             => $cBaseQty,
                    'PlannedQuantity'          => round($cQty, 4),
                    'Warehouse'                => $cWhs,
                    'ProductionOrderIssueType' => ($cIss === 'M') ? 'im_Manual' : 'im_Backflush',
                    'U_AutDesvia'              => $autDesvia,
                ];
                if ($project !== '') {
                    $linePayload['Project'] = $project;
                }

                $ofLines[] = $linePayload;

                if ($cIss === 'M') {
                    $manualIndex[] = [
                        'seqIndex'  => count($ofLines) - 1,
                        'itemCode'  => $cItem,
                        'quantity'  => round($cQty, 4),
                        'warehouse' => $cWhs,
                    ];
                }
            }

            $ofPayload = [
                'ItemNo'                => $itemCode,
                'ProductionOrderType'   => 'bopotStandard',
                'ProductionOrderStatus' => 'boposPlanned',
                'PlannedQuantity'       => $plannedQty,
                'Warehouse'             => $whsCode,
                'PostingDate'           => $postDate,
                'StartDate'             => $startDate,
                'DueDate'               => $dueDate,
                'Remarks'               => mb_substr($comments !== '' ? $comments : ('Fabricación Web por ' . user()->username), 0, 254),
                'ProductionOrderLines'  => $ofLines,
            ];

            if ($seriesOF > 0) {
                $ofPayload['Series'] = $seriesOF;
            }
            if ($project !== '') {
                $ofPayload['Project'] = $project;
            }
            if ($cardCode !== '') {
                $ofPayload['CustomerCode'] = $cardCode;
            }
            if ($originNum > 0) {
                $ofPayload['ProductionOrderOrigin']       = 'bopooManual';
                $ofPayload['ProductionOrderOriginNumber'] = $originNum;
            }

            $session = $this->openServiceLayerSession($idEmpresa);

            // PASO 1: Crear Orden de Fabricación (Planificada)
            $currentStep = 'CREAR_OF';
            $createdOF   = $this->callServiceLayerWithSession($session, 'POST', 'ProductionOrders', $ofPayload);
            $absEntry    = (int) ($createdOF['AbsoluteEntry'] ?? 0);
            $docNumOF    = (int) ($createdOF['DocumentNumber'] ?? $absEntry);

            if ($absEntry <= 0) {
                throw new Exception('SAP Service Layer no devolvió AbsoluteEntry al crear la Orden de Fabricación.');
            }

            // PASO 2: Liberar Orden de Fabricación
            $currentStep = 'LIBERAR_OF';
            $this->callServiceLayerWithSession($session, 'PATCH', "ProductionOrders({$absEntry})", [
                'ProductionOrderStatus' => 'boposReleased',
            ]);

            // PASO 3: Emisión para Producción (solo componentes Manuales)
            $issueDocEntry = 0;
            $issueDocNum   = 0;
            if (!empty($manualIndex)) {
                $currentStep  = 'EMISION_MANUAL';
                $createdLines = is_array($createdOF['ProductionOrderLines'] ?? null) ? $createdOF['ProductionOrderLines'] : [];
                $exitDocLines = [];

                foreach ($manualIndex as $m) {
                    $seqIdx  = $m['seqIndex'];
                    $lineNum = isset($createdLines[$seqIdx]['LineNumber']) ? (int) $createdLines[$seqIdx]['LineNumber'] : $seqIdx;

                    $exitDocLines[] = [
                        'BaseType'      => 202,
                        'BaseEntry'     => $absEntry,
                        'BaseLine'      => $lineNum,
                        'Quantity'      => $m['quantity'],
                        'WarehouseCode' => $m['warehouse'],
                    ];
                }

                $exitPayload = [
                    'DocDate'       => $postDate,
                    'Comments'      => mb_substr("Emisión para Producción OF #{$docNumOF}", 0, 254),
                    'DocumentLines' => $exitDocLines,
                ];
                if ($bplIdSAP > 0) {
                    $exitPayload['BPL_IDAssignedToInvoice'] = $bplIdSAP;
                }

                $issueRes      = $this->callServiceLayerWithSession($session, 'POST', 'InventoryGenExits', $exitPayload);
                $issueDocEntry = (int) ($issueRes['DocEntry'] ?? 0);
                $issueDocNum   = (int) ($issueRes['DocNum'] ?? $issueDocEntry);
            }

            // PASO 4: Recibo de Producción (ejecuta Backflush automático)
            $currentStep    = 'RECIBO_PRODUCCION';
            $receiptPayload = [
                'DocDate'       => $postDate,
                'Comments'      => mb_substr("Recibo de Producción OF #{$docNumOF}", 0, 254),
                'DocumentLines' => [
                    [
                        'BaseType'        => 202,
                        'BaseEntry'       => $absEntry,
                        'Quantity'        => $plannedQty,
                        'TransactionType' => 'botrntComplete',
                        'WarehouseCode'   => $whsCode,
                    ],
                ],
            ];
            if ($bplIdSAP > 0) {
                $receiptPayload['BPL_IDAssignedToInvoice'] = $bplIdSAP;
            }

            $receiptRes      = $this->callServiceLayerWithSession($session, 'POST', 'InventoryGenEntries', $receiptPayload);
            $receiptDocEntry = (int) ($receiptRes['DocEntry'] ?? 0);
            $receiptDocNum   = (int) ($receiptRes['DocNum'] ?? $receiptDocEntry);

            // PASO 5: Cerrar Orden de Fabricación
            $currentStep = 'CERRAR_OF';
            $this->callServiceLayerWithSession($session, 'PATCH', "ProductionOrders({$absEntry})", [
                'ProductionOrderStatus' => 'boposClosed',
            ]);

            if ($idDelivery > 0) {
                $draft = $this->deliveriesModel->find($idDelivery);
                if ($draft && (int) ($draft['sapSynced'] ?? 0) === 0) {
                    $this->deliveriesModel->update($idDelivery, [
                        'docEntryOF'   => $absEntry,
                        'docNumOF'     => $docNumOF,
                        'ofStatus'     => 'L',
                        'deliveryType' => 'CONCRETO',
                        'updated_by'   => (int) user()->id,
                    ]);

                    $this->deliveryLogModel->record([
                        'idDelivery'   => $idDelivery,
                        'uuidDelivery' => $draft['UUID'] ?? null,
                        'sapObjType'   => 202,
                        'sapDocEntry'  => $absEntry,
                        'sapDocNum'    => $docNumOF,
                        'action'       => 'PRODUCTION_OK',
                        'description'  => "OF #{$docNumOF} (DocEntry {$absEntry}) creada, reportada (Recibo #{$receiptDocNum}) y cerrada automáticamente.",
                        'payload'      => $ofPayload,
                    ]);
                }
            }

            $this->registrarBitacora(
                "OF Concreto #{$docNumOF} (DocEntry {$absEntry}) creada y cerrada para {$itemCode} Cant: {$plannedQty} Alm: {$whsCode}",
                (string) user()->username,
                'DELIVERIES_SAP',
                $idDelivery
            );

            return $this->response->setJSON([
                'error'           => false,
                'message'         => "Orden de Fabricación #{$docNumOF} (FolioProd: {$absEntry}) generada, reportada y cerrada correctamente.",
                'docEntryOF'      => $absEntry,
                'docNumOF'        => $docNumOF,
                'ofStatus'        => 'L',
                'ofStatusLabel'   => 'Cerrada',
                'receiptDocEntry' => $receiptDocEntry,
                'receiptDocNum'   => $receiptDocNum,
                'issueDocEntry'   => $issueDocEntry,
                'issueDocNum'     => $issueDocNum,
                'token'           => csrf_hash(),
            ]);
        } catch (Throwable $e) {
            $extra = $absEntry > 0
                ? " [ATENCIÓN: La OF #{$docNumOF} (DocEntry: {$absEntry}) quedó creada en SAP hasta el paso {$currentStep}. Puedes revisarla o enlazarla desde el buscador de OF pendientes.]"
                : '';

            return $this->response->setJSON([
                'error'      => true,
                'message'    => $e->getMessage() . $extra,
                'step'       => $currentStep,
                'docEntryOF' => $absEntry,
                'docNumOF'   => $docNumOF,
                'token'      => csrf_hash(),
            ]);
        } finally {
            if ($session !== null) {
                $this->closeServiceLayerSession($session);
            }
        }
    }

    public function searchPendingProductionOrdersAjax()
    {
        try {
            $idEmpresa    = (int) ($this->request->getPost('idEmpresa') ?? 1);
            $whsCode      = trim((string) ($this->request->getPost('whsCode') ?? ''));
            $itemCode     = trim((string) ($this->request->getPost('itemCode') ?? ''));
            $searchTerm   = trim((string) ($this->request->getPost('searchTerm') ?? ''));
            $statusFilter = strtoupper(trim((string) ($this->request->getPost('statusFilter') ?? 'L')));

            $where = " WHERE (I.\"ItmsGrpCod\" = 107 OR IFNULL(I.\"QryGroup12\", 'N') = 'Y') ";

            if ($statusFilter === 'ALL') {
                $where .= " AND W.\"Status\" IN ('L', 'R') ";
            } elseif (in_array($statusFilter, ['L', 'R', 'P'], true)) {
                $where .= " AND W.\"Status\" = '{$statusFilter}' ";
            } else {
                $where .= " AND W.\"Status\" = 'L' ";
            }

            $where .= "
                AND NOT EXISTS (
                    SELECT 1 FROM \"ODLN\" D
                    WHERE IFNULL(D.\"CANCELED\", 'N') = 'N'
                      AND IFNULL(D.\"U_DocEntryOF\", 0) = W.\"DocEntry\"
                )
                AND NOT EXISTS (
                    SELECT 1 FROM \"OWTR\" T
                    WHERE IFNULL(T.\"CANCELED\", 'N') = 'N'
                      AND IFNULL(T.\"U_DocEntryOF\", 0) = W.\"DocEntry\"
                )
            ";

            if ($whsCode !== '') {
                $whsEsc = str_replace("'", "''", $whsCode);
                $where .= " AND W.\"Warehouse\" = '{$whsEsc}' ";
            }
            if ($itemCode !== '') {
                $itemEsc = str_replace("'", "''", $itemCode);
                $where  .= " AND W.\"ItemCode\" = '{$itemEsc}' ";
            }
            if ($searchTerm !== '') {
                $esc    = str_replace("'", "''", $searchTerm);
                $where .= " AND (
                    CAST(W.\"DocEntry\" AS NVARCHAR(30)) LIKE '%{$esc}%'
                    OR CAST(W.\"DocNum\" AS NVARCHAR(30)) LIKE '%{$esc}%'
                    OR UPPER(W.\"ItemCode\") LIKE UPPER('%{$esc}%')
                    OR UPPER(IFNULL(W.\"ProdName\", '')) LIKE UPPER('%{$esc}%')
                    OR UPPER(IFNULL(W.\"Comments\", '')) LIKE UPPER('%{$esc}%')
                ) ";
            }

            $localDraftMap = [];
            $draftRows     = $this->deliveriesModel
                ->select('id, codigo, docEntryOF')
                ->where('idEmpresa', $idEmpresa)
                ->where('sapSynced', 0)
                ->where('docEntryOF IS NOT NULL', null, false)
                ->where('docEntryOF >', 0)
                ->findAll();
            foreach ($draftRows as $dr) {
                $localDraftMap[(int) $dr['docEntryOF']] = (int) $dr['codigo'];
            }

            $orders = [];
            $conn   = $this->connectODBC($idEmpresa);
            try {
                $sql = "
                    SELECT
                        W.\"DocEntry\", W.\"DocNum\", W.\"Status\", W.\"ItemCode\",
                        IFNULL(W.\"ProdName\", I.\"ItemName\") AS \"ProdName\",
                        W.\"PlannedQty\", W.\"CmpltQty\", W.\"Warehouse\",
                        COALESCE(NULLIF(W.\"Uom\", ''), 'MTQ') AS \"Uom\",
                        TO_VARCHAR(W.\"PostDate\", 'YYYY-MM-DD') AS \"PostDate\",
                        IFNULL(W.\"Comments\", '') AS \"Comments\",
                        IFNULL(S.\"SeriesName\", '') AS \"SeriesName\"
                    FROM \"OWOR\" W
                    INNER JOIN \"OITM\" I ON I.\"ItemCode\" = W.\"ItemCode\"
                    LEFT JOIN \"NNM1\" S ON S.\"Series\" = W.\"Series\"
                    {$where}
                    ORDER BY W.\"DocEntry\" DESC
                    LIMIT 60
                ";

                $statusLabels = [
                    'P' => 'Planificada',
                    'R' => 'Liberada',
                    'L' => 'Cerrada',
                    'C' => 'Cancelada',
                ];

                $rs = odbc_exec($conn, $sql);
                if ($rs) {
                    while ($r = odbc_fetch_array($rs)) {
                        $de = (int) $r['DocEntry'];
                        $st = strtoupper(trim((string) ($r['Status'] ?? '')));

                        $orders[] = [
                            'docEntry'        => $de,
                            'docNum'          => (int) $r['DocNum'],
                            'seriesName'      => trim($this->toUtf8($r['SeriesName'] ?? '')),
                            'status'          => $st,
                            'statusLabel'     => $statusLabels[$st] ?? $st,
                            'itemCode'        => trim($this->toUtf8($r['ItemCode'] ?? '')),
                            'prodName'        => trim($this->toUtf8($r['ProdName'] ?? '')),
                            'plannedQty'      => round((float) ($r['PlannedQty'] ?? 0), 4),
                            'cmpltQty'        => round((float) ($r['CmpltQty'] ?? 0), 4),
                            'warehouse'       => trim($this->toUtf8($r['Warehouse'] ?? '')),
                            'uom'             => trim($this->toUtf8($r['Uom'] ?? 'MTQ')),
                            'postDate'        => trim((string) ($r['PostDate'] ?? '')),
                            'comments'        => trim($this->toUtf8($r['Comments'] ?? '')),
                            'inLocalDraftNum' => $localDraftMap[$de] ?? 0,
                        ];
                    }
                    odbc_free_result($rs);
                }
            } finally {
                odbc_close($conn);
            }

            return $this->response->setJSON([
                'error'  => false,
                'orders' => $orders,
                'token'  => csrf_hash(),
            ]);
        } catch (Throwable $e) {
            return $this->response->setJSON(['error' => true, 'message' => $e->getMessage(), 'orders' => [], 'token' => csrf_hash()]);
        }
    }

    // =========================================================================
    // 10. FLUJO BASE TRITURADA (VALES @VALESINFO) + ENVÍO ODLN A SERVICE LAYER
    // =========================================================================

    protected function resolveOriginSalesOrder($conn, int $baseType, int $baseEntry, int $docEntryOV = 0): array
    {
        $result = ['docEntryOV' => 0, 'docNumOV' => ''];

        if ($docEntryOV > 0) {
            $rs = @odbc_exec($conn, "SELECT \"DocEntry\", \"DocNum\" FROM \"ORDR\" WHERE \"DocEntry\" = {$docEntryOV} LIMIT 1");
            if ($rs && ($r = odbc_fetch_array($rs))) {
                $result['docEntryOV'] = (int) $r['DocEntry'];
                $result['docNumOV']   = trim((string) ($r['DocNum'] ?? ''));
                odbc_free_result($rs);
                return $result;
            }
            if ($rs) {
                odbc_free_result($rs);
            }
        }

        if ($baseType === 17 && $baseEntry > 0) {
            $rs = @odbc_exec($conn, "SELECT \"DocEntry\", \"DocNum\" FROM \"ORDR\" WHERE \"DocEntry\" = {$baseEntry} LIMIT 1");
            if ($rs && ($r = odbc_fetch_array($rs))) {
                $result['docEntryOV'] = (int) $r['DocEntry'];
                $result['docNumOV']   = trim((string) ($r['DocNum'] ?? ''));
                odbc_free_result($rs);
            } elseif ($rs) {
                odbc_free_result($rs);
            }
        } elseif ($baseType === 13 && $baseEntry > 0) {
            $rs = @odbc_exec($conn, "
                SELECT TOP 1 O.\"DocEntry\", O.\"DocNum\"
                FROM \"INV1\" L
                INNER JOIN \"ORDR\" O ON O.\"DocEntry\" = L.\"BaseEntry\"
                WHERE L.\"DocEntry\" = {$baseEntry}
                  AND L.\"BaseType\" = 17
            ");
            if ($rs && ($r = odbc_fetch_array($rs))) {
                $result['docEntryOV'] = (int) $r['DocEntry'];
                $result['docNumOV']   = trim((string) ($r['DocNum'] ?? ''));
                odbc_free_result($rs);
            } elseif ($rs) {
                odbc_free_result($rs);
            }
        }

        return $result;
    }

    public function getAvailableVouchersAjax()
    {
        try {
            if (!has_permission('deliveriesSAP-vouchers') && !in_groups('super-admin')) {
                throw new Exception('No tienes permiso para seleccionar Vales en Entregas.');
            }

            $idEmpresa  = (int) ($this->request->getPost('idEmpresa') ?? 1);
            $idDelivery = (int) ($this->request->getPost('idDelivery') ?? 0);
            $itemCode   = trim((string) ($this->request->getPost('itemCode') ?? ''));
            $baseType   = (int) ($this->request->getPost('baseType') ?? 0);
            $baseEntry  = (int) ($this->request->getPost('baseEntry') ?? 0);
            $docEntryOV = (int) ($this->request->getPost('docEntryOV') ?? 0);
            $docNumOV   = trim((string) ($this->request->getPost('docNumOV') ?? ''));
            $searchTerm = trim((string) ($this->request->getPost('searchTerm') ?? ''));

            $selectedRaw = json_decode((string) ($this->request->getPost('selectedCodes') ?? '[]'), true);
            $selectedMap = [];
            if (is_array($selectedRaw)) {
                foreach ($selectedRaw as $sc) {
                    $c = trim((string) $sc);
                    if ($c !== '') {
                        $selectedMap[$c] = true;
                    }
                }
            }

            $otherDraftsMap = [];
            $draftBuilder   = $this->deliveriesModel
                ->select('id, codigo, jsonVales')
                ->where('idEmpresa', $idEmpresa)
                ->where('sapSynced', 0)
                ->where('jsonVales IS NOT NULL', null, false);
            if ($idDelivery > 0) {
                $draftBuilder->where('id !=', $idDelivery);
            }
            foreach ($draftBuilder->findAll() as $dr) {
                $arr = json_decode((string) ($dr['jsonVales'] ?? '[]'), true);
                if (is_array($arr)) {
                    foreach ($arr as $vc) {
                        $otherDraftsMap[trim((string) $vc)] = (int) $dr['codigo'];
                    }
                }
            }

            $vouchers = [];
            $conn     = $this->connectODBC($idEmpresa);
            try {
                if ($docNumOV === '') {
                    $ov         = $this->resolveOriginSalesOrder($conn, $baseType, $baseEntry, $docEntryOV);
                    $docEntryOV = $ov['docEntryOV'];
                    $docNumOV   = $ov['docNumOV'];
                }

                if ($docNumOV === '') {
                    throw new Exception('No se identificó el folio de la Orden de Venta origen. Copia primero desde Orden de Venta o Factura de Reserva.');
                }

                $docNumEsc = str_replace("'", "''", $docNumOV);
                $where     = "
                    WHERE IFNULL(v.\"U_DOCENTRYUSO\", 0) = 0
                      AND v.\"U_DOCNUM\" = '{$docNumEsc}'
                      AND IFNULL(v.\"U_IMP\", 'N') = 'Y'
                      AND IFNULL(v.\"U_CANCEL\", 'N') = 'N'
                ";

                if ($itemCode !== '') {
                    $itemEsc = str_replace("'", "''", $itemCode);
                    $where  .= " AND v.\"U_ITEMCODE\" = '{$itemEsc}' ";
                }
                if ($searchTerm !== '') {
                    $esc    = str_replace("'", "''", $searchTerm);
                    $where .= " AND (
                        CAST(v.\"U_VALE\" AS NVARCHAR(50)) LIKE '%{$esc}%'
                        OR UPPER(IFNULL(v.\"U_WHSCODE\", '') || '-' || CAST(v.\"U_VALE\" AS NVARCHAR(50))) LIKE UPPER('%{$esc}%')
                    ) ";
                }

                $sql = "
                    SELECT
                        v.\"Code\", v.\"U_ITEMCODE\",
                        IFNULL(o.\"ItemName\", '') AS \"ItemName\",
                        IFNULL(v.\"U_WHSCODE\", '') AS \"U_WHSCODE\",
                        v.\"U_VALE\" AS \"RawVale\",
                        (IFNULL(v.\"U_WHSCODE\", '') || '-' || CAST(v.\"U_VALE\" AS NVARCHAR(50))) AS \"ValeDisplay\",
                        IFNULL(v.\"U_CANT\", 0) AS \"U_CANT\",
                        TO_VARCHAR(v.\"U_DOCDATE\", 'YYYY-MM-DD') AS \"DocDate\"
                    FROM \"@VALESINFO\" v
                    INNER JOIN \"OITM\" o ON v.\"U_ITEMCODE\" = o.\"ItemCode\"
                    {$where}
                    ORDER BY TO_INT(v.\"U_VALE\") ASC
                ";

                $rs = odbc_exec($conn, $sql);
                if ($rs) {
                    while ($r = odbc_fetch_array($rs)) {
                        $code = trim($this->toUtf8($r['Code'] ?? ''));
                        $vouchers[] = [
                            'code'            => $code,
                            'itemCode'        => trim($this->toUtf8($r['U_ITEMCODE'] ?? '')),
                            'itemName'        => trim($this->toUtf8($r['ItemName'] ?? '')),
                            'whsCode'         => trim($this->toUtf8($r['U_WHSCODE'] ?? '')),
                            'rawVale'         => trim($this->toUtf8($r['RawVale'] ?? '')),
                            'vale'            => trim($this->toUtf8($r['ValeDisplay'] ?? '')),
                            'cantidad'        => round((float) ($r['U_CANT'] ?? 0), 4),
                            'docDate'         => trim((string) ($r['DocDate'] ?? '')),
                            'selected'        => isset($selectedMap[$code]),
                            'inOtherDraftNum' => $otherDraftsMap[$code] ?? 0,
                        ];
                    }
                    odbc_free_result($rs);
                }
            } finally {
                odbc_close($conn);
            }

            return $this->response->setJSON([
                'error'      => false,
                'docEntryOV' => $docEntryOV,
                'docNumOV'   => $docNumOV,
                'vouchers'   => $vouchers,
                'token'      => csrf_hash(),
            ]);
        } catch (Throwable $e) {
            return $this->response->setJSON(['error' => true, 'message' => $e->getMessage(), 'vouchers' => [], 'token' => csrf_hash()]);
        }
    }

    public function getUsedVouchersAjax()
    {
        try {
            $idDelivery  = (int) ($this->request->getPost('idDelivery') ?? 0);
            $idEmpresa   = (int) ($this->request->getPost('idEmpresa') ?? 0);
            $sapDocEntry = (int) ($this->request->getPost('sapDocEntry') ?? 0);
            $sapSynced   = 0;
            $sapDocNum   = 0;
            $localCodes  = [];

            if ($idDelivery > 0) {
                $delivery = $this->deliveriesModel->find($idDelivery);
                if (!$delivery) {
                    throw new Exception('Entrega no encontrada.');
                }
                $idEmpresa   = (int) ($delivery['idEmpresa'] ?? 1);
                $sapSynced   = (int) ($delivery['sapSynced'] ?? 0);
                $sapDocEntry = (int) ($delivery['sapDocEntry'] ?? 0);
                $sapDocNum   = (int) ($delivery['sapDocNum'] ?? 0);
                $decoded     = json_decode((string) ($delivery['jsonVales'] ?? '[]'), true);
                if (is_array($decoded)) {
                    $localCodes = $decoded;
                }
            } elseif ($idEmpresa > 0 && $sapDocEntry > 0) {
                $authEmpIds = array_map('intval', array_column($this->getAuthorizedEmpresas((int) user()->id), 'id'));
                if (!in_array($idEmpresa, $authEmpIds, true)) {
                    throw new Exception('Sin acceso autorizado a esta empresa.');
                }
                $sapSynced = 1;
            } else {
                throw new Exception('Entrega no especificada.');
            }

            $vouchers = [];
            $conn     = $this->connectODBC($idEmpresa);
            try {
                if ($sapSynced === 1 && $sapDocEntry > 0) {
                    $sql = "
                        SELECT
                            T0.\"Code\", T0.\"U_ITEMCODE\",
                            IFNULL(T1.\"ItemName\", '') AS \"ItemName\",
                            (IFNULL(T0.\"U_WHSCODE\", '') || '-' || CAST(T0.\"U_VALE\" AS NVARCHAR(50))) AS \"ValeDisplay\",
                            IFNULL(T0.\"U_CANT\", 0) AS \"U_CANT\",
                            IFNULL(T0.\"U_IMP\", 'N') AS \"U_IMP\",
                            IFNULL(T0.\"U_CANCEL\", 'N') AS \"U_CANCEL\",
                            IFNULL(O.\"DocNum\", 0) AS \"NumEntrega\"
                        FROM \"@VALESINFO\" T0
                        INNER JOIN \"OITM\" T1 ON T0.\"U_ITEMCODE\" = T1.\"ItemCode\"
                        INNER JOIN \"ODLN\" O ON T0.\"U_DOCENTRYUSO\" = O.\"DocEntry\"
                        WHERE T0.\"U_DOCENTRYUSO\" = {$sapDocEntry}
                          AND IFNULL(T0.\"U_OBJTYPEUSO\", 15) IN (0, 15)
                        ORDER BY TO_INT(T0.\"U_VALE\") ASC
                    ";
                    $rs = @odbc_exec($conn, $sql);
                    if ($rs) {
                        while ($r = odbc_fetch_array($rs)) {
                            $vouchers[] = [
                                'code'       => trim($this->toUtf8($r['Code'] ?? '')),
                                'itemCode'   => trim($this->toUtf8($r['U_ITEMCODE'] ?? '')),
                                'itemName'   => trim($this->toUtf8($r['ItemName'] ?? '')),
                                'vale'       => trim($this->toUtf8($r['ValeDisplay'] ?? '')),
                                'cantidad'   => round((float) ($r['U_CANT'] ?? 0), 4),
                                'impreso'    => trim((string) ($r['U_IMP'] ?? 'N')),
                                'cancelado'  => trim((string) ($r['U_CANCEL'] ?? 'N')),
                                'numEntrega' => (int) ($r['NumEntrega'] ?? 0),
                            ];
                        }
                        odbc_free_result($rs);
                    }
                }

                if (empty($vouchers) && !empty($localCodes)) {
                    $escCodes = array_map(static fn($c) => "'" . str_replace("'", "''", trim((string) $c)) . "'", $localCodes);
                    $inList   = implode(',', array_unique($escCodes));
                    $rs       = @odbc_exec($conn, "
                        SELECT
                            T0.\"Code\", T0.\"U_ITEMCODE\", IFNULL(T1.\"ItemName\", '') AS \"ItemName\",
                            (IFNULL(T0.\"U_WHSCODE\", '') || '-' || CAST(T0.\"U_VALE\" AS NVARCHAR(50))) AS \"ValeDisplay\",
                            IFNULL(T0.\"U_CANT\", 0) AS \"U_CANT\",
                            IFNULL(T0.\"U_IMP\", 'N') AS \"U_IMP\",
                            IFNULL(T0.\"U_CANCEL\", 'N') AS \"U_CANCEL\"
                        FROM \"@VALESINFO\" T0
                        INNER JOIN \"OITM\" T1 ON T0.\"U_ITEMCODE\" = T1.\"ItemCode\"
                        WHERE T0.\"Code\" IN ({$inList})
                        ORDER BY TO_INT(T0.\"U_VALE\") ASC
                    ");
                    if ($rs) {
                        while ($r = odbc_fetch_array($rs)) {
                            $vouchers[] = [
                                'code'       => trim($this->toUtf8($r['Code'] ?? '')),
                                'itemCode'   => trim($this->toUtf8($r['U_ITEMCODE'] ?? '')),
                                'itemName'   => trim($this->toUtf8($r['ItemName'] ?? '')),
                                'vale'       => trim($this->toUtf8($r['ValeDisplay'] ?? '')),
                                'cantidad'   => round((float) ($r['U_CANT'] ?? 0), 4),
                                'impreso'    => trim((string) ($r['U_IMP'] ?? 'N')),
                                'cancelado'  => trim((string) ($r['U_CANCEL'] ?? 'N')),
                                'numEntrega' => $sapDocNum,
                            ];
                        }
                        odbc_free_result($rs);
                    }
                }
            } finally {
                odbc_close($conn);
            }

            return $this->response->setJSON([
                'error'     => false,
                'sapSynced' => $sapSynced,
                'vouchers'  => $vouchers,
                'token'     => csrf_hash(),
            ]);
        } catch (Throwable $e) {
            return $this->response->setJSON(['error' => true, 'message' => $e->getMessage(), 'vouchers' => [], 'token' => csrf_hash()]);
        }
    }

    public function sendToSAP()
    {
        $session = null;

        try {
            if (!has_permission('deliveriesSAP-send-sap') && !in_groups('super-admin')) {
                throw new Exception('No tienes permiso para enviar Entregas a SAP.');
            }

            $uid        = (int) user()->id;
            $idDelivery = (int) ($this->request->getPost('idDelivery') ?? 0);
            $delivery   = $this->deliveriesModel->find($idDelivery);

            if (!$delivery) {
                throw new Exception('No se encontró la entrega.');
            }
            if ((int) ($delivery['sapSynced'] ?? 0) === 1) {
                throw new Exception("Esta entrega ya fue enviada a SAP (DocNum: {$delivery['sapDocNum']}).");
            }

            $idEmpresa  = (int) ($delivery['idEmpresa'] ?? 0);
            $idSucursal = (int) ($delivery['idSucursal'] ?? 0);

            $authEmpIds = array_map('intval', array_column($this->getAuthorizedEmpresas($uid), 'id'));
            if (!in_array($idEmpresa, $authEmpIds, true)) {
                throw new Exception('No tienes acceso autorizado a la empresa de esta entrega.');
            }

            $authSucIds = $this->getAuthorizedSucursalIds($uid, $idEmpresa);
            if (!in_array($idSucursal, $authSucIds, true)) {
                throw new Exception('No tienes acceso autorizado a la sucursal de esta entrega.');
            }

            $productos = json_decode((string) ($delivery['productos'] ?? '[]'), true);
            if (empty($productos) || !is_array($productos)) {
                throw new Exception('La entrega no tiene partidas para enviar a SAP.');
            }

            $idVendedor = (int) ($delivery['idVendedor'] ?? $uid);
            $bplIdSAP   = (int) ($delivery['bplIdSAP'] ?? 0);
            if ($bplIdSAP <= 0) {
                $bplIdSAP = $this->resolveBplIdSAP($idEmpresa, $idSucursal);
            }
            if ($bplIdSAP <= 0) {
                throw new Exception('La sucursal seleccionada no está vinculada con SAP (BPLId).');
            }

            $whsCode    = trim((string) ($delivery['whsCode'] ?? ''));
            $seriesSAP  = (int) ($delivery['seriesSAP'] ?? 0);
            $porcIva    = (float) ($delivery['porcIva'] ?? 16);
            $defaultTax = $porcIva == 8 ? 'V8' : ($porcIva == 0 ? 'V0' : 'V16');

            $empInfo   = $this->resolveLinkedEmployeeInfo($idEmpresa, $idVendedor);
            $slpCode   = !empty($delivery['slpCodeSAP']) ? (int) $delivery['slpCodeSAP'] : ($empInfo['slpCode'] ?? null);
            $ownerCode = !empty($delivery['ownerCodeSAP']) ? (int) $delivery['ownerCodeSAP'] : ($empInfo['ownerCode'] ?? null);

            if ($slpCode === null || $slpCode <= 0) {
                throw new Exception('No hay Empleado de Ventas (SlpCode) seleccionado o enlazado para el usuario.');
            }

            $docEntryOF = (int) ($delivery['docEntryOF'] ?? 0);
            $docNumOF   = (int) ($delivery['docNumOF'] ?? 0);
            $ofStatus   = trim((string) ($delivery['ofStatus'] ?? ''));
            $docEntryOV = (int) ($delivery['docEntryOV'] ?? 0);

            $valesRaw   = json_decode((string) ($delivery['jsonVales'] ?? '[]'), true);
            $valesClean = [];
            if (is_array($valesRaw)) {
                foreach ($valesRaw as $vc) {
                    $c = trim((string) $vc);
                    if ($c !== '') {
                        $valesClean[] = $c;
                    }
                }
                $valesClean = array_values(array_unique($valesClean));
            }

            // VALIDACIONES PREVIAS POR ODBC (SOLO LECTURA)
            $conn = $this->connectODBC($idEmpresa);
            try {
                // 1) Cliente asignado a la sucursal (CRD8)
                $cardEsc = str_replace("'", "''", (string) $delivery['cardCode']);
                $rsCrd8  = @odbc_exec($conn, "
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
                    throw new Exception("El cliente {$delivery['cardCode']} no está asignado en SAP a la sucursal seleccionada (BPLId: {$bplIdSAP}).");
                }

                // 2) Serie por defecto (ObjectCode 15 = ODLN)
                if ($seriesSAP <= 0) {
                    $rsSer = @odbc_exec($conn, "SELECT \"Series\" FROM \"NNM1\" WHERE \"ObjectCode\" = '15' AND \"BPLId\" = {$bplIdSAP} AND \"Locked\" = 'N' ORDER BY \"Series\" ASC LIMIT 1");
                    if ($rsSer && ($rSer = odbc_fetch_array($rsSer))) {
                        $seriesSAP = (int) $rSer['Series'];
                        odbc_free_result($rsSer);
                    }
                }

                // 3) Almacén por defecto de la sucursal
                if ($whsCode === '') {
                    $rsWhs = @odbc_exec($conn, "SELECT \"WhsCode\" FROM \"OWHS\" WHERE \"Locked\" = 'N' AND \"BPLid\" = {$bplIdSAP} ORDER BY \"WhsCode\" ASC LIMIT 1");
                    if ($rsWhs && ($rowWhs = odbc_fetch_array($rsWhs))) {
                        $whsCode = trim($this->toUtf8($rowWhs['WhsCode'] ?? ''));
                        odbc_free_result($rsWhs);
                    }
                }

                // 4) Impuesto por defecto en OSTC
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

                // 5) Saldo abierto de documentos base (ORDR=17, OINV Reserva=13, OQUT=23)
                $baseChecks  = [];
                $qtyByItem   = [];
                $hasConcreto = false;

                foreach ($productos as $prod) {
                    $itemCode             = trim((string) ($prod['clave'] ?? ''));
                    $qty                  = (float) ($prod['cantidad'] ?? 0);
                    $qtyByItem[$itemCode] = ($qtyByItem[$itemCode] ?? 0.0) + $qty;

                    if (!empty($prod['isConcreto']) || (int) ($prod['itmsGrpCod'] ?? 0) === 107) {
                        $hasConcreto = true;
                    }

                    $bt = (int) ($prod['baseType'] ?? 0);
                    $be = (int) ($prod['baseEntry'] ?? 0);
                    $bl = (isset($prod['baseLine']) && $prod['baseLine'] !== '') ? (int) $prod['baseLine'] : null;

                    if ($bt > 0 && $be > 0) {
                        $k = "{$bt}:{$be}";
                        if (!isset($baseChecks[$k])) {
                            $baseChecks[$k] = ['type' => $bt, 'entry' => $be, 'lines' => []];
                        }
                        if ($bl !== null) {
                            $baseChecks[$k]['lines'][$bl] = ($baseChecks[$k]['lines'][$bl] ?? 0.0) + $qty;
                        }
                    }
                }

                foreach ($baseChecks as $bc) {
                    $tMeta    = $this->resolveBaseTableMeta($bc['type']);
                    $hdr      = $tMeta['header'];
                    $lin      = $tMeta['lines'];
                    $be       = (int) $bc['entry'];
                    $extraCol = ($bc['type'] === 13) ? ", IFNULL(\"isIns\", 'N') AS \"isIns\" " : ", 'N' AS \"isIns\" ";

                    $rsH = @odbc_exec($conn, "SELECT \"DocNum\", \"DocStatus\", \"CANCELED\" {$extraCol} FROM \"{$hdr}\" WHERE \"DocEntry\" = {$be} LIMIT 1");
                    $rH  = $rsH ? odbc_fetch_array($rsH) : null;
                    if ($rsH) {
                        odbc_free_result($rsH);
                    }

                    if (!$rH) {
                        throw new Exception("El documento base ({$hdr} DocEntry {$be}) ya no existe en SAP.");
                    }
                    if (strtoupper(trim((string) ($rH['CANCELED'] ?? 'N'))) === 'Y') {
                        throw new Exception("El documento base {$tMeta['label']} #{$rH['DocNum']} está CANCELADO en SAP.");
                    }
                    if ($bc['type'] === 13 && strtoupper(trim((string) ($rH['isIns'] ?? 'N'))) !== 'Y') {
                        throw new Exception("El documento #{$rH['DocNum']} no es una Factura de Reserva válida para entrega.");
                    }
                    if ($bc['type'] !== 13 && trim((string) ($rH['DocStatus'] ?? 'C')) !== 'O') {
                        throw new Exception("El documento base {$tMeta['label']} #{$rH['DocNum']} ya está CERRADO en SAP.");
                    }

                    if ($docEntryOV <= 0 && in_array($bc['type'], [17, 13], true)) {
                        $ov         = $this->resolveOriginSalesOrder($conn, $bc['type'], $be, 0);
                        $docEntryOV = $ov['docEntryOV'];
                    }

                    if (!empty($bc['lines'])) {
                        $inLines = implode(',', array_map('intval', array_keys($bc['lines'])));
                        $rsL     = @odbc_exec($conn, "SELECT \"LineNum\", \"ItemCode\", \"LineStatus\", IFNULL(\"OpenQty\", 0) AS \"OpenQty\" FROM \"{$lin}\" WHERE \"DocEntry\" = {$be} AND \"LineNum\" IN ({$inLines})");
                        $openMap = [];
                        if ($rsL) {
                            while ($rl = odbc_fetch_array($rsL)) {
                                $openMap[(int) $rl['LineNum']] = [
                                    'item'   => trim($this->toUtf8($rl['ItemCode'] ?? '')),
                                    'status' => trim((string) ($rl['LineStatus'] ?? 'C')),
                                    'open'   => (float) ($rl['OpenQty'] ?? 0),
                                ];
                            }
                            odbc_free_result($rsL);
                        }

                        foreach ($bc['lines'] as $ln => $reqQty) {
                            if (!isset($openMap[$ln])) {
                                throw new Exception("La línea {$ln} de {$tMeta['label']} #{$rH['DocNum']} no existe en SAP.");
                            }
                            if ($openMap[$ln]['status'] !== 'O' || $openMap[$ln]['open'] <= 0) {
                                throw new Exception("La partida {$openMap[$ln]['item']} de {$tMeta['label']} #{$rH['DocNum']} ya fue entregada/cerrada en SAP.");
                            }
                            if ($reqQty > ($openMap[$ln]['open'] + 0.0001)) {
                                throw new Exception("Cantidad ({$reqQty}) excede saldo abierto ({$openMap[$ln]['open']}) de {$openMap[$ln]['item']} en {$tMeta['label']} #{$rH['DocNum']}.");
                            }
                        }
                    }
                }

                // 6) Validar Orden de Fabricación (U_DocEntryOF) para Concreto
                if ($hasConcreto && $docEntryOF <= 0) {
                    throw new Exception('Esta entrega contiene CONCRETO: debes generar la producción o seleccionar una Orden de Fabricación pendiente en FolioProd (U_DocEntryOF) antes de enviar a SAP.');
                }
                if ($docEntryOF > 0) {
                    $rsOf = @odbc_exec($conn, "SELECT \"DocEntry\", \"DocNum\", \"Status\" FROM \"OWOR\" WHERE \"DocEntry\" = {$docEntryOF} LIMIT 1");
                    $rOf  = $rsOf ? odbc_fetch_array($rsOf) : null;
                    if ($rsOf) {
                        odbc_free_result($rsOf);
                    }
                    if (!$rOf) {
                        throw new Exception("La Orden de Fabricación (FolioProd: {$docEntryOF}) no existe en SAP.");
                    }
                    $ofStatus = strtoupper(trim((string) ($rOf['Status'] ?? '')));
                    $docNumOF = (int) ($rOf['DocNum'] ?? $docEntryOF);
                    if ($ofStatus === 'C') {
                        throw new Exception("La Orden de Fabricación #{$docNumOF} (FolioProd: {$docEntryOF}) está CANCELADA en SAP.");
                    }

                    $rsUsedOf = @odbc_exec($conn, "
                        SELECT TOP 1 'ODLN' AS \"Src\", \"DocNum\" FROM \"ODLN\" WHERE IFNULL(\"CANCELED\", 'N') = 'N' AND IFNULL(\"U_DocEntryOF\", 0) = {$docEntryOF}
                        UNION ALL
                        SELECT TOP 1 'OWTR' AS \"Src\", \"DocNum\" FROM \"OWTR\" WHERE IFNULL(\"CANCELED\", 'N') = 'N' AND IFNULL(\"U_DocEntryOF\", 0) = {$docEntryOF}
                    ");
                    $rUsedOf = $rsUsedOf ? odbc_fetch_array($rsUsedOf) : null;
                    if ($rsUsedOf) {
                        odbc_free_result($rsUsedOf);
                    }
                    if ($rUsedOf) {
                        throw new Exception("La Orden de Fabricación #{$docNumOF} (FolioProd: {$docEntryOF}) ya fue enlazada en {$rUsedOf['Src']} #{$rUsedOf['DocNum']}.");
                    }
                }

                // 7) Validar Vales seleccionados (@VALESINFO) para Base Triturada
                if (!empty($valesClean)) {
                    $escCodes   = array_map(static fn($c) => "'" . str_replace("'", "''", $c) . "'", $valesClean);
                    $inList     = implode(',', $escCodes);
                    $rsV        = @odbc_exec($conn, "
                        SELECT \"Code\", \"U_ITEMCODE\", \"U_VALE\", \"U_WHSCODE\",
                               IFNULL(\"U_CANT\", 0) AS \"U_CANT\",
                               IFNULL(\"U_DOCENTRYUSO\", 0) AS \"U_DOCENTRYUSO\",
                               IFNULL(\"U_IMP\", 'N') AS \"U_IMP\",
                               IFNULL(\"U_CANCEL\", 'N') AS \"U_CANCEL\"
                        FROM \"@VALESINFO\"
                        WHERE \"Code\" IN ({$inList})
                    ");
                    $foundCodes = [];
                    $sumByItem  = [];
                    if ($rsV) {
                        while ($rv = odbc_fetch_array($rsV)) {
                            $code = trim($this->toUtf8($rv['Code'] ?? ''));
                            $vale = trim($this->toUtf8(($rv['U_WHSCODE'] ?? '') . '-' . ($rv['U_VALE'] ?? '')));
                            $item = trim($this->toUtf8($rv['U_ITEMCODE'] ?? ''));

                            $foundCodes[$code] = true;
                            if ((int) ($rv['U_DOCENTRYUSO'] ?? 0) > 0) {
                                throw new Exception("El vale {$vale} (Code {$code}) ya fue utilizado en otro documento ({$rv['U_DOCENTRYUSO']}).");
                            }
                            if (strtoupper(trim((string) ($rv['U_CANCEL'] ?? 'N'))) === 'Y') {
                                throw new Exception("El vale {$vale} (Code {$code}) está CANCELADO en SAP.");
                            }
                            if (strtoupper(trim((string) ($rv['U_IMP'] ?? 'N'))) !== 'Y') {
                                throw new Exception("El vale {$vale} (Code {$code}) aún no está marcado como IMPRESO en SAP.");
                            }

                            $sumByItem[$item] = ($sumByItem[$item] ?? 0.0) + (float) ($rv['U_CANT'] ?? 0);
                        }
                        odbc_free_result($rsV);
                    }

                    foreach ($valesClean as $vc) {
                        if (!isset($foundCodes[$vc])) {
                            throw new Exception("El vale con identificador Code '{$vc}' no existe en @VALESINFO.");
                        }
                    }

                    foreach ($sumByItem as $vItem => $vSum) {
                        $lineQty = (float) ($qtyByItem[$vItem] ?? 0);
                        if ($vSum > ($lineQty + 0.001)) {
                            throw new Exception("La suma de vales ({$vSum}) para el artículo {$vItem} excede la cantidad de la entrega ({$lineQty}).");
                        }
                    }
                }
            } finally {
                odbc_close($conn);
            }

            // PAYLOAD DE DELIVERYNOTES (ODLN) PARA SAP SERVICE LAYER
            $docLines = [];
            foreach ($productos as $prod) {
                $lineWhs = trim((string) ($prod['whsCode'] ?? '')) ?: $whsCode;
                $lineTax = trim((string) ($prod['taxCode'] ?? '')) ?: $defaultTax;

                $line = [
                    'ItemCode'        => (string) $prod['clave'],
                    'ItemDescription' => mb_substr((string) ($prod['descripcion'] ?? ''), 0, 100),
                    'Quantity'        => (float) ($prod['cantidad'] ?? 0),
                    'UnitPrice'       => (float) ($prod['precio'] ?? 0),
                    'DiscountPercent' => (float) ($prod['descuento'] ?? 0),
                    'TaxCode'         => $lineTax,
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
                    $line['BaseType']  = (int) $prod['baseType'];
                    $line['BaseEntry'] = (int) $prod['baseEntry'];
                    $line['BaseLine']  = (int) $prod['baseLine'];
                }

                $docLines[] = $line;
            }

            $payload = [
                'CardCode'                => (string) $delivery['cardCode'],
                'DocDate'                 => substr((string) $delivery['fecha'], 0, 10),
                'DocDueDate'              => substr((string) ($delivery['fechaEntrega'] ?: $delivery['fecha']), 0, 10),
                'TaxDate'                 => substr((string) ($delivery['fechaDocumento'] ?: $delivery['fecha']), 0, 10),
                'BPL_IDAssignedToInvoice' => $bplIdSAP,
                'SalesPersonCode'         => $slpCode,
                'Comments'                => mb_substr((string) ($delivery['observaciones'] ?: "Entrega Web #{$delivery['codigo']}"), 0, 254),
                'U_TipoVenta'             => (string) ($delivery['tipoVenta'] ?: 'C'),
                'U_AceptaDesv'            => (($delivery['aceptaDesv'] ?? 'N') === 'Y') ? 'Y' : 'N',
                'U_Cancelar'              => (($delivery['cancelarFlag'] ?? 'N') === 'Y') ? 'Y' : 'N',
                'U_Authorized'            => in_array((string) ($delivery['authorized'] ?? 'U'), ['U', 'Y', 'N'], true) ? (string) $delivery['authorized'] : 'U',
                'U_NumImpresion'          => 0,
                'U_userName'              => mb_substr((string) user()->username, 0, 50),
                'DocumentLines'           => $docLines,
            ];

            if ($seriesSAP > 0) {
                $payload['Series'] = $seriesSAP;
            }
            if ($whsCode !== '') {
                $payload['U_WhsCode'] = $whsCode;
            }
            if (!empty($delivery['folioInterno']) && (string) $delivery['folioInterno'] !== '0') {
                $payload['U_FolioInterno'] = mb_substr((string) $delivery['folioInterno'], 0, 15);
            }
            if (!empty($delivery['namePriceList'])) {
                $payload['U_ListName'] = mb_substr((string) $delivery['namePriceList'], 0, 30);
            }
            if ($ownerCode !== null && $ownerCode > 0) {
                $payload['DocumentsOwner'] = $ownerCode;
            }
            if (!empty($delivery['cntctCode'])) {
                $payload['ContactPersonCode'] = (int) $delivery['cntctCode'];
            }
            if (!empty($delivery['numAtCard'])) {
                $payload['NumAtCard'] = mb_substr((string) $delivery['numAtCard'], 0, 100);
            }
            if (!empty($delivery['moneda'])) {
                $payload['DocCurrency'] = (string) $delivery['moneda'];
            }
            if (!empty($delivery['proyecto'])) {
                $payload['Project'] = (string) $delivery['proyecto'];
            }
            if ((float) ($delivery['descuentoPrcnt'] ?? 0) > 0) {
                $payload['DiscountPercent'] = (float) $delivery['descuentoPrcnt'];
            }
            if (!empty($delivery['payToCode'])) {
                $payload['PayToCode'] = (string) $delivery['payToCode'];
            }
            if (!empty($delivery['shipToCode'])) {
                $payload['ShipToCode'] = (string) $delivery['shipToCode'];
            }

            $horaLimpia = preg_replace('/[^0-9]/', '', (string) ($delivery['horaSalida'] ?? ''));
            if ($horaLimpia !== '') {
                $payload['U_HoraSalida'] = (int) $horaLimpia;
            }
            if (!empty($delivery['activoF'])) {
                $payload['U_ActivoF'] = mb_substr((string) $delivery['activoF'], 0, 50);
            }
            if (!empty($delivery['nombreOlla'])) {
                $payload['U_NombreOlla'] = mb_substr((string) $delivery['nombreOlla'], 0, 40);
            }
            if (!empty($delivery['chofer']) && (int) $delivery['chofer'] > 0) {
                $payload['U_Chofer'] = (int) $delivery['chofer'];
            }
            if (!empty($delivery['bomba'])) {
                $payload['U_Bomba'] = mb_substr((string) $delivery['bomba'], 0, 50);
            }
            if (!empty($delivery['empBomba']) && (int) $delivery['empBomba'] > 0) {
                $payload['U_EmpBomba'] = (int) $delivery['empBomba'];
            }
            if (!empty($delivery['empBombaName'])) {
                $payload['U_EmpBombaName'] = mb_substr((string) $delivery['empBombaName'], 0, 50);
            }
            if (!empty($delivery['autorizador']) && (int) $delivery['autorizador'] > 0) {
                $payload['U_Autorizador'] = (int) $delivery['autorizador'];
            }
            if (!empty($delivery['nombreAutorizador'])) {
                $payload['U_NombreEmpleado'] = mb_substr((string) $delivery['nombreAutorizador'], 0, 40);
            }
            if (!empty($delivery['placa'])) {
                $payload['U_Placa'] = mb_substr((string) $delivery['placa'], 0, 10);
            }
            if (!empty($delivery['vehiculo'])) {
                $payload['U_Vehiculo'] = mb_substr((string) $delivery['vehiculo'], 0, 100);
            }
            if (!empty($delivery['conductor'])) {
                $payload['U_Conductor'] = mb_substr((string) $delivery['conductor'], 0, 60);
            }
            if (!empty($delivery['reveni'])) {
                $payload['U_Reveni'] = mb_substr((string) $delivery['reveni'], 0, 40);
            }
            if (!empty($delivery['gravaMM'])) {
                $payload['U_GravaMM'] = mb_substr((string) $delivery['gravaMM'], 0, 50);
            }
            if (!empty($delivery['resistencia'])) {
                $payload['U_Resistencia'] = mb_substr((string) $delivery['resistencia'], 0, 40);
            }
            if ($delivery['quantityC'] !== null && $delivery['quantityC'] !== '' && (float) $delivery['quantityC'] > 0) {
                $payload['U_QuantityC'] = (float) $delivery['quantityC'];
            }
            if ($docEntryOF > 0) {
                $payload['U_DocEntryOF'] = $docEntryOF;
            }
            if ($docEntryOV > 0) {
                $payload['U_DocEntryOV'] = $docEntryOV;
            }
            if (!empty($valesClean)) {
                $payload['U_JsonVales'] = json_encode($valesClean, JSON_UNESCAPED_UNICODE);
            }

            // ENVÍO A SAP SERVICE LAYER (POST /DeliveryNotes)
            $session  = $this->openServiceLayerSession($idEmpresa);
            $sapRes   = $this->callServiceLayerWithSession($session, 'POST', 'DeliveryNotes', $payload);
            $docEntry = (int) ($sapRes['DocEntry'] ?? 0);
            $docNum   = (int) ($sapRes['DocNum'] ?? $docEntry);

            if ($docEntry <= 0) {
                throw new Exception('SAP Service Layer no devolvió DocEntry al crear la Entrega.');
            }

            // Verificar si PostTransactionNotice marcó U_DOCENTRYUSO; si no, marcar vía Service Layer
            $valesSyncWarn = '';
            if (!empty($valesClean)) {
                $pendingMark = [];
                $connChk     = null;
                try {
                    $connChk  = $this->connectODBC($idEmpresa);
                    $escCodes = array_map(static fn($c) => "'" . str_replace("'", "''", $c) . "'", $valesClean);
                    $inList   = implode(',', $escCodes);
                    $rsChkV   = @odbc_exec($connChk, "SELECT \"Code\", IFNULL(\"U_DOCENTRYUSO\", 0) AS \"Uso\" FROM \"@VALESINFO\" WHERE \"Code\" IN ({$inList})");
                    if ($rsChkV) {
                        while ($rv = odbc_fetch_array($rsChkV)) {
                            if ((int) ($rv['Uso'] ?? 0) === 0) {
                                $pendingMark[] = trim($this->toUtf8($rv['Code'] ?? ''));
                            }
                        }
                        odbc_free_result($rsChkV);
                    }
                } catch (Throwable $ignore) {
                } finally {
                    if ($connChk) {
                        @odbc_close($connChk);
                    }
                }

                foreach ($pendingMark as $vCode) {
                    try {
                        $codeUrl = rawurlencode($vCode);
                        $this->callServiceLayerWithSession($session, 'PATCH', "U_VALESINFO('{$codeUrl}')", [
                            'U_DOCENTRYUSO' => $docEntry,
                            'U_OBJTYPEUSO'  => 15,
                        ]);
                    } catch (Throwable $eVale) {
                        log_message('warning', "DeliveriesSAPController::sendToSAP -> No se pudo marcar U_VALESINFO('{$vCode}') vía SL: " . $eVale->getMessage());
                        $valesSyncWarn = ' (Aviso: revisa en SAP que los vales hayan quedado marcados con U_DOCENTRYUSO).';
                    }
                }
            }

            // Recuperar SeriesName y U_FolioInterno reales asignados en SAP
            $seriesNameReal   = (string) ($delivery['seriesName'] ?? '');
            $folioInternoReal = (string) ($delivery['folioInterno'] ?? '0');
            $connPost         = null;
            try {
                $connPost = $this->connectODBC($idEmpresa);
                $rsPost   = @odbc_exec($connPost, "
                    SELECT IFNULL(S.\"SeriesName\", '') AS \"SeriesName\",
                           IFNULL(D.\"U_FolioInterno\", '') AS \"U_FolioInterno\"
                    FROM \"ODLN\" D
                    LEFT JOIN \"NNM1\" S ON S.\"Series\" = D.\"Series\"
                    WHERE D.\"DocEntry\" = {$docEntry}
                    LIMIT 1
                ");
                if ($rsPost && ($rPost = odbc_fetch_array($rsPost))) {
                    if (!empty($rPost['SeriesName'])) {
                        $seriesNameReal = trim($this->toUtf8($rPost['SeriesName']));
                    }
                    if ($rPost['U_FolioInterno'] !== null && trim((string) $rPost['U_FolioInterno']) !== '') {
                        $folioInternoReal = trim($this->toUtf8($rPost['U_FolioInterno']));
                    }
                    odbc_free_result($rsPost);
                }
            } catch (Throwable $ignore) {
            } finally {
                if ($connPost) {
                    @odbc_close($connPost);
                }
            }

            $deliveryType = $this->detectDeliveryType($productos, $docEntryOF, $valesClean);

            $this->deliveriesModel->update($idDelivery, [
                'bplIdSAP'     => $bplIdSAP,
                'seriesSAP'    => $seriesSAP ?: ($delivery['seriesSAP'] ?? null),
                'seriesName'   => $seriesNameReal,
                'folioInterno' => $folioInternoReal,
                'whsCode'      => $whsCode,
                'slpCodeSAP'   => $slpCode,
                'ownerCodeSAP' => $ownerCode,
                'deliveryType' => $deliveryType,
                'docEntryOF'   => $docEntryOF > 0 ? $docEntryOF : null,
                'docNumOF'     => $docNumOF > 0 ? $docNumOF : null,
                'ofStatus'     => $ofStatus !== '' ? $ofStatus : null,
                'docEntryOV'   => $docEntryOV > 0 ? $docEntryOV : null,
                'sapDocEntry'  => $docEntry,
                'sapDocNum'    => $docNum,
                'sapSynced'    => 1,
                'status'       => 'ABI',
                'updated_by'   => $uid,
            ]);

            $extraLog = $docEntryOF > 0
                ? " | OF DocEntry: {$docEntryOF}"
                : (!empty($valesClean) ? (' | Vales: ' . implode(',', $valesClean)) : '');

            $this->deliveryLogModel->record([
                'idDelivery'   => $idDelivery,
                'uuidDelivery' => $delivery['UUID'] ?? null,
                'sapObjType'   => 15,
                'sapDocEntry'  => $docEntry,
                'sapDocNum'    => $docNum,
                'action'       => 'SEND_SAP',
                'description'  => "Entrega creada en SAP (DeliveryNotes DocNum: {$docNum}, DocEntry: {$docEntry}{$extraLog})",
                'payload'      => $payload,
            ]);

            $this->registrarBitacora(
                "Entrega #{$delivery['codigo']} enviada a SAP -> DocNum {$docNum}{$extraLog}",
                (string) user()->username,
                'DELIVERIES_SAP',
                $idDelivery
            );

            return $this->response->setJSON([
                'error'        => false,
                'message'      => "Entrega creada en SAP exitosamente (DocNum: {$docNum}).{$valesSyncWarn}",
                'docEntry'     => $docEntry,
                'docNum'       => $docNum,
                'seriesName'   => $seriesNameReal,
                'folioInterno' => $folioInternoReal,
                'token'        => csrf_hash(),
            ]);
        } catch (Throwable $e) {
            return $this->response->setJSON([
                'error'   => true,
                'message' => $e->getMessage(),
                'token'   => csrf_hash(),
            ]);
        } finally {
            if ($session !== null) {
                $this->closeServiceLayerSession($session);
            }
        }
    }

// =========================================================================
    // 11. IMPRESIÓN MEDIA CARTA PREIMPRESA (WEB + ORIGEN SAP) Y CANDADO 1 IMP.
    // =========================================================================

    public function printDelivery(int $idDelivery)
    {
        $auth = service('authentication');
        if (!$auth->check()) {
            return redirect()->route('admin');
        }

        $uid        = (int) user()->id;
        $empresas   = $this->getAuthorizedEmpresas($uid);
        $empresasID = count($empresas) === 0 ? [0] : array_map('intval', array_column($empresas, 'id'));

        $delivery = $this->deliveriesModel
            ->whereIn('idEmpresa', $empresasID)
            ->where('id', $idDelivery)
            ->first();

        if (!$delivery || (int) ($delivery['sapSynced'] ?? 0) !== 1 || (int) ($delivery['sapDocEntry'] ?? 0) <= 0) {
            return $this->response
                ->setStatusCode(404)
                ->setHeader('Content-Type', 'text/plain; charset=UTF-8')
                ->setBody('Entrega no encontrada o aún no sincronizada en SAP.');
        }

        $authSucIds = $this->getAuthorizedSucursalIds($uid, (int) $delivery['idEmpresa']);
        if (!in_array((int) $delivery['idSucursal'], $authSucIds, true)) {
            return $this->response
                ->setStatusCode(403)
                ->setHeader('Content-Type', 'text/plain; charset=UTF-8')
                ->setBody('No tienes acceso autorizado a la sucursal de esta entrega.');
        }

        $canViewAll = has_permission('deliveriesSAP-view-all') || in_groups('super-admin');
        if (
            !$canViewAll &&
            (int) $delivery['idVendedor'] !== $uid &&
            (int) ($delivery['created_by'] ?? 0) !== $uid
        ) {
            return $this->response
                ->setStatusCode(403)
                ->setHeader('Content-Type', 'text/plain; charset=UTF-8')
                ->setBody('No tienes permiso para imprimir esta entrega.');
        }

        return $this->executePrintDelivery((int) $delivery['idEmpresa'], (int) $delivery['sapDocEntry'], $delivery);
    }

    /**
     * Impresión Media Carta directa para entregas de origen SAP (sin fila previa en `deliveries_sap`).
     */
    public function printSapDelivery(int $idEmpresa, int $docEntry)
    {
        $auth = service('authentication');
        if (!$auth->check()) {
            return redirect()->route('admin');
        }

        $uid        = (int) user()->id;
        $empresas   = $this->getAuthorizedEmpresas($uid);
        $empresasID = count($empresas) === 0 ? [0] : array_map('intval', array_column($empresas, 'id'));

        if (!in_array($idEmpresa, $empresasID, true) || $docEntry <= 0) {
            return $this->response
                ->setStatusCode(403)
                ->setHeader('Content-Type', 'text/plain; charset=UTF-8')
                ->setBody('Sin acceso autorizado para imprimir esta entrega.');
        }

        $localDelivery = $this->deliveriesModel
            ->where('idEmpresa', $idEmpresa)
            ->where('sapSynced', 1)
            ->where('sapDocEntry', $docEntry)
            ->first();

        return $this->executePrintDelivery($idEmpresa, $docEntry, $localDelivery ?: null);
    }

    /**
     * Lógica unificada de impresión media carta y candado de 1 impresión
     * para entregas tanto Web como de origen SAP.
     */
    protected function executePrintDelivery(int $idEmpresa, int $docEntry, ?array $localDelivery = null)
    {
        $uid        = (int) user()->id;
        $idDelivery = $localDelivery ? (int) $localDelivery['id'] : 0;
        $canReprint = has_permission('deliveriesSAP-reprint') || in_groups('super-admin');

        try {
            $printData = $this->fetchDeliveryPrintData($idEmpresa, $docEntry);
            $hdr       = $printData['header'];

            if ($localDelivery === null && (int) ($hdr['bplId'] ?? 0) > 0) {
                $authBpls = $this->getAuthorizedBplIds($uid, $idEmpresa);
                if (!in_array((int) $hdr['bplId'], $authBpls, true)) {
                    return $this->response
                        ->setStatusCode(403)
                        ->setHeader('Content-Type', 'text/plain; charset=UTF-8')
                        ->setBody('No tienes acceso autorizado a la sucursal de esta entrega SAP.');
                }
            }

            if ($hdr['canceled'] === 'Y') {
                return $this->response
                    ->setStatusCode(403)
                    ->setHeader('Content-Type', 'text/plain; charset=UTF-8')
                    ->setBody('Esta entrega se encuentra CANCELADA en SAP y no puede imprimirse.');
            }

            $localLogCount = (int) $this->deliveryLogModel->builder()
                ->where('sapObjType', 15)
                ->where('sapDocEntry', $docEntry)
                ->whereIn('action', ['PRINT', 'REPRINT'])
                ->countAllResults();

            $currentImpresiones = max(
                (int) ($hdr['numImpresion'] ?? 0),
                $localDelivery ? (int) ($localDelivery['numImpresion'] ?? 0) : 0,
                $localLogCount
            );

            // Candado estricto: máximo 1 impresión si no cuenta con permiso de reimpresión
            if ($currentImpresiones >= 1 && !$canReprint) {
                $this->deliveryLogModel->record([
                    'idDelivery'   => $idDelivery,
                    'uuidDelivery' => $localDelivery['UUID'] ?? null,
                    'sapObjType'   => 15,
                    'sapDocEntry'  => $docEntry,
                    'sapDocNum'    => (int) $hdr['docNum'],
                    'action'       => 'PRINT_BLOCKED',
                    'description'  => 'Intento de reimpresión bloqueado para ' . user()->username . " (Impresiones actuales: {$currentImpresiones}).",
                ]);

                return $this->response
                    ->setStatusCode(403)
                    ->setHeader('Content-Type', 'text/html; charset=UTF-8')
                    ->setBody(
                        '<div style="font-family:Arial,sans-serif;max-width:520px;margin:60px auto;padding:20px;border:1px solid #dc3545;border-radius:6px;background:#fff5f5;color:#721c24;">'
                        . '<h3 style="margin-top:0;">Impresión bloqueada</h3>'
                        . '<p>La remisión de la Entrega <strong>#' . esc($hdr['docNum']) . '</strong> ya fue impresa (' . $currentImpresiones . ' vez/veces).</p>'
                        . '<p style="margin-bottom:0;">Solicita autorización o el permiso <code>deliveriesSAP-reprint</code> para poder reimprimirla.</p>'
                        . '</div>'
                    );
            }

            $built          = $this->buildDeliveryRemisionPdf($printData, $idEmpresa);
            $newImpresiones = $currentImpresiones + 1;
            $slSyncNote     = '';

            // Incrementar U_NumImpresion en SAP exclusivamente vía Service Layer
            try {
                $this->requestServiceLayer($idEmpresa, 'PATCH', "DeliveryNotes({$docEntry})", [
                    'U_NumImpresion' => $newImpresiones,
                ]);
            } catch (Throwable $eSl) {
                $slSyncNote = ' [Aviso SL: ' . mb_substr($eSl->getMessage(), 0, 140) . ']';
                log_message('warning', "DeliveriesSAPController::executePrintDelivery -> PATCH DeliveryNotes({$docEntry}) U_NumImpresion={$newImpresiones}: " . $eSl->getMessage());
            }

            if ($idDelivery > 0) {
                $this->deliveriesModel->update($idDelivery, [
                    'numImpresion' => $newImpresiones,
                    'folioInterno' => $hdr['folioInterno'] !== '' ? $hdr['folioInterno'] : ($localDelivery['folioInterno'] ?? '0'),
                    'updated_by'   => $uid,
                ]);
            }

            $this->deliveryLogModel->record([
                'idDelivery'   => $idDelivery,
                'uuidDelivery' => $localDelivery['UUID'] ?? null,
                'sapObjType'   => 15,
                'sapDocEntry'  => $docEntry,
                'sapDocNum'    => (int) $hdr['docNum'],
                'action'       => $newImpresiones > 1 ? 'REPRINT' : 'PRINT',
                'description'  => ($newImpresiones > 1 ? 'Reimpresión' : 'Primera impresión')
                    . " de remisión media carta (#{$newImpresiones}) por " . user()->username . $slSyncNote,
            ]);

            $this->registrarBitacora(
                ($newImpresiones > 1 ? 'Reimpresión' : 'Impresión') . " Entrega SAP #{$hdr['docNum']} (Imp #{$newImpresiones})",
                (string) user()->username,
                'DELIVERIES_SAP',
                $idDelivery
            );
        } catch (Throwable $e) {
            return $this->response
                ->setStatusCode(500)
                ->setHeader('Content-Type', 'text/plain; charset=UTF-8')
                ->setBody('Error generando PDF de Remisión: ' . $e->getMessage());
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

    /**
     * Consulta solo lectura por ODBC replicando SBO_RP_TrasladoImp (TypeObj = 15)
     * más aditivos de concreto y offsets RM1..RM5 de @CHEQUECONFIG.
     */
    protected function fetchDeliveryPrintData(int $idEmpresa, int $docEntry): array
    {
        $header   = null;
        $lines    = [];
        $aditivos = [];
        $rmConfig = ['RM1' => 0, 'RM2' => 0, 'RM3' => 0, 'RM4' => 0, 'RM5' => 0];

        $conn = $this->connectODBC($idEmpresa);
        try {
            $rsRm = @odbc_exec($conn, "
                SELECT
                    MAX(CASE WHEN \"Code\" = 'RM1' THEN ROUND(\"Name\", 0) ELSE 0 END) AS \"RM1\",
                    MAX(CASE WHEN \"Code\" = 'RM2' THEN ROUND(\"Name\", 0) ELSE 0 END) AS \"RM2\",
                    MAX(CASE WHEN \"Code\" = 'RM3' THEN ROUND(\"Name\", 0) ELSE 0 END) AS \"RM3\",
                    MAX(CASE WHEN \"Code\" = 'RM4' THEN ROUND(\"Name\", 0) ELSE 0 END) AS \"RM4\",
                    MAX(CASE WHEN \"Code\" = 'RM5' THEN ROUND(\"Name\", 0) ELSE 0 END) AS \"RM5\"
                FROM \"@CHEQUECONFIG\"
            ");
            if ($rsRm && ($rRm = odbc_fetch_array($rsRm))) {
                foreach (['RM1', 'RM2', 'RM3', 'RM4', 'RM5'] as $k) {
                    $rmConfig[$k] = (int) ($rRm[$k] ?? 0);
                }
                odbc_free_result($rsRm);
            }

            $sql = "
                SELECT
                    TO_VARCHAR(t0.\"DocDate\", 'YYYY-MM-DD') AS \"DocDate\",
                    t0.\"DocNum\",
                    IFNULL(t0.\"BPLId\", 0) AS \"BPLId\",
                    IFNULL(t0.\"CANCELED\", 'N') AS \"CANCELED\",
                    IFNULL(t0.\"U_NumImpresion\", 0) AS \"U_NumImpresion\",
                    IFNULL(t0.\"U_FolioInterno\", '') AS \"U_FolioInterno\",
                    t0.\"CardName\",
                    IFNULL(t0.\"LicTradNum\", '') AS \"LicTradNum\",
                    t0.\"CardCode\",
                    IFNULL(t3.\"Address2B\", '') AS \"Telefono\",
                    TRIM(IFNULL(t3.\"StreetB\", '') || ' ' || IFNULL(t3.\"BlockB\", '') || ' ' || IFNULL(CAST(t3.\"ZipCodeB\" AS NVARCHAR(30)), '')) AS \"DireccionF\",
                    TRIM(IFNULL(t3.\"BlockS\", '') || ' ' || IFNULL(t3.\"StreetS\", IFNULL(t3.\"StreetB\", ''))) AS \"DireccionD\",
                    t1.\"LineNum\",
                    t2.\"ItemCode\",
                    t2.\"ItemName\",
                    IFNULL(t2.\"ItmsGrpCod\", 0) AS \"ItmsGrpCod\",
                    IFNULL(t2.\"QryGroup12\", 'N') AS \"QryGroup12\",
                    IFNULL(t2.\"QryGroup7\", 'N') AS \"Decimales\",
                    COALESCE(NULLIF(t1.\"unitMsr\", ''), NULLIF(t2.\"SalUnitMsr\", ''), '') AS \"Uom\",
                    CASE WHEN IFNULL(t0.\"U_Reveni\", '') <> '' THEN t0.\"U_Reveni\" ELSE IFNULL(t2.\"U_Reveni\", '') END AS \"U_Reveni\",
                    CASE WHEN IFNULL(t0.\"U_GravaMM\", '') <> '' THEN t0.\"U_GravaMM\" ELSE IFNULL(t2.\"U_GravaMM\", '') END AS \"U_GravaMM\",
                    CASE WHEN IFNULL(t0.\"U_Resistencia\", '') <> '' THEN t0.\"U_Resistencia\" ELSE IFNULL(t2.\"U_Resistencia\", '') END AS \"U_Resistencia\",
                    COALESCE(NULLIF(t0.\"U_WhsCode\", ''), IFNULL(t1.\"WhsCode\", '')) AS \"FromWhsCod\",
                    IFNULL(t5.\"U_NAME\", '') AS \"Despachador\",
                    TRIM(IFNULL(t6.\"firstName\", '') || ' ' || IFNULL(t6.\"lastName\", '')) AS \"Operador\",
                    IFNULL(t0.\"U_ActivoF\", '') AS \"U_ActivoF\",
                    IFNULL(t1.\"Quantity\", 0) AS \"CantReq\",
                    IFNULL(t7.\"Quantity\", 0) AS \"CantOV\",
                    IFNULL(t8.\"CantImpreso\", 0) + 1 AS \"CantImpreso\",
                    IFNULL(t8.\"Consumido\", 0) AS \"CanConsumido\",
                    IFNULL(t9.\"DocNum\", 0) AS \"FolioOV\",
                    IFNULL(t0.\"U_HoraSalida\", 0) AS \"U_HoraSalida\",
                    IFNULL(t0.\"Comments\", '') AS \"Comentarios\",
                    CASE WHEN IFNULL(t12.\"PrjCode\", '') <> ''
                         THEN t12.\"PrjCode\" || '-' || IFNULL(t12.\"PrjName\", '')
                         ELSE '' END AS \"Proyecto\"
                FROM \"ODLN\" t0
                INNER JOIN \"DLN1\" t1 ON t1.\"DocEntry\" = t0.\"DocEntry\"
                INNER JOIN \"OITM\" t2 ON t2.\"ItemCode\" = t1.\"ItemCode\"
                LEFT JOIN \"DLN12\" t3 ON t3.\"DocEntry\" = t0.\"DocEntry\"
                LEFT JOIN (
                    SELECT
                        SUM(b0.\"Consumido\") AS \"Consumido\",
                        COUNT(b0.\"DocEntry\") AS \"CantImpreso\",
                        b0.\"BaseLine\"
                    FROM (
                        SELECT
                            d0.\"DocEntry\",
                            d0.\"ItemCode\",
                            d0.\"BaseLine\",
                            SUM(d0.\"Quantity\") AS \"Consumido\"
                        FROM \"DLN1\" d0
                        INNER JOIN \"DLN1\" d1
                                ON d0.\"BaseEntry\" = d1.\"BaseEntry\"
                               AND d0.\"BaseType\" = d1.\"BaseType\"
                               AND d0.\"BaseLine\" = d1.\"BaseLine\"
                               AND d1.\"DocEntry\" = {$docEntry}
                               AND d0.\"DocEntry\" < d1.\"DocEntry\"
                        INNER JOIN \"ODLN\" d2
                                ON d2.\"DocEntry\" = d0.\"DocEntry\"
                               AND IFNULL(d2.\"CANCELED\", 'N') = 'N'
                        GROUP BY d0.\"DocEntry\", d0.\"ItemCode\", d0.\"BaseLine\"
                    ) b0
                    GROUP BY b0.\"BaseLine\"
                ) t8 ON t8.\"BaseLine\" = t1.\"BaseLine\"
                LEFT JOIN (
                    SELECT \"LineNum\", \"DocEntry\", \"Quantity\", 17 AS \"ObjType\", \"DocEntry\" AS \"BaseEntry\" FROM \"RDR1\"
                    UNION ALL
                    SELECT \"LineNum\", \"DocEntry\", \"Quantity\", 13 AS \"ObjType\", IFNULL(\"BaseEntry\", \"DocEntry\") AS \"BaseEntry\" FROM \"INV1\"
                ) t7 ON t7.\"LineNum\" = t1.\"BaseLine\" AND t7.\"DocEntry\" = t1.\"BaseEntry\" AND t7.\"ObjType\" = t1.\"BaseType\"
                INNER JOIN \"OUSR\" t5 ON t5.\"USERID\" = t0.\"UserSign\"
                LEFT JOIN \"OHEM\" t6 ON t6.\"empID\" = t0.\"U_Chofer\"
                LEFT JOIN \"ORDR\" t9 ON t9.\"DocEntry\" = t7.\"BaseEntry\"
                LEFT JOIN \"OPRJ\" t12 ON t12.\"PrjCode\" = t0.\"Project\"
                WHERE t0.\"DocEntry\" = {$docEntry}
                ORDER BY t1.\"VisOrder\" ASC, t1.\"LineNum\" ASC
            ";

            $rs = odbc_exec($conn, $sql);
            if (!$rs) {
                throw new Exception('Error ODBC consultando datos de impresión de Entrega: ' . odbc_errormsg($conn));
            }

            $allLines   = [];
            $isConcreto = false;

            while ($r = odbc_fetch_array($rs)) {
                if ($header === null) {
                    $header = [
                        'docEntry'     => $docEntry,
                        'docNum'       => (int) ($r['DocNum'] ?? 0),
                        'bplId'        => (int) ($r['BPLId'] ?? 0),
                        'docDate'      => trim((string) ($r['DocDate'] ?? '')),
                        'canceled'     => strtoupper(trim((string) ($r['CANCELED'] ?? 'N'))),
                        'numImpresion' => (int) ($r['U_NumImpresion'] ?? 0),
                        'folioInterno' => trim($this->toUtf8($r['U_FolioInterno'] ?? '')),
                        'cardCode'     => trim($this->toUtf8($r['CardCode'] ?? '')),
                        'cardName'     => trim($this->toUtf8($r['CardName'] ?? '')),
                        'licTradNum'   => trim($this->toUtf8($r['LicTradNum'] ?? '')),
                        'telefono'     => trim($this->toUtf8($r['Telefono'] ?? '')),
                        'direccionF'   => preg_replace('/\s+/', ' ', trim($this->toUtf8($r['DireccionF'] ?? ''))),
                        'direccionD'   => preg_replace('/\s+/', ' ', trim($this->toUtf8($r['DireccionD'] ?? ''))),
                        'fromWhsCod'   => trim($this->toUtf8($r['FromWhsCod'] ?? '')),
                        'despachador'  => trim($this->toUtf8($r['Despachador'] ?? '')),
                        'operador'     => preg_replace('/\s+/', ' ', trim($this->toUtf8($r['Operador'] ?? ''))),
                        'activoF'      => trim($this->toUtf8($r['U_ActivoF'] ?? '')),
                        'horaSalida'   => $this->formatHoraSalida($r['U_HoraSalida'] ?? ''),
                        'comentarios'  => trim($this->toUtf8($r['Comentarios'] ?? '')),
                        'proyecto'     => trim($this->toUtf8($r['Proyecto'] ?? '')),
                        'folioOV'      => (int) ($r['FolioOV'] ?? 0),
                    ];
                }

                $lineIsConc = (
                    strtoupper(trim((string) ($r['QryGroup12'] ?? 'N'))) === 'Y'
                    || (int) ($r['ItmsGrpCod'] ?? 0) === 107
                );
                if ($lineIsConc) {
                    $isConcreto = true;
                }

                $cantReq      = (float) ($r['CantReq'] ?? 0);
                $cantOV       = (float) ($r['CantOV'] ?? 0);
                $canConsumido = (float) ($r['CanConsumido'] ?? 0);
                $cantActual   = $canConsumido + $cantReq;
                $cantPend     = max(0.0, $cantOV - $cantActual);

                $allLines[] = [
                    'lineNum'      => (int) ($r['LineNum'] ?? 0),
                    'itemCode'     => trim($this->toUtf8($r['ItemCode'] ?? '')),
                    'itemName'     => trim($this->toUtf8($r['ItemName'] ?? '')),
                    'uom'          => trim($this->toUtf8($r['Uom'] ?? '')),
                    'isConcreto'   => $lineIsConc,
                    'decimales'    => strtoupper(trim((string) ($r['Decimales'] ?? 'N'))),
                    'reveni'       => trim($this->toUtf8($r['U_Reveni'] ?? '')),
                    'gravaMM'      => trim($this->toUtf8($r['U_GravaMM'] ?? '')),
                    'resistencia'  => trim($this->toUtf8($r['U_Resistencia'] ?? '')),
                    'cantReq'      => $cantReq,
                    'cantOV'       => $cantOV,
                    'cantImpreso'  => (int) ($r['CantImpreso'] ?? 1),
                    'canConsumido' => $canConsumido,
                    'cantActual'   => $cantActual,
                    'cantPend'     => $cantPend,
                ];
            }
            odbc_free_result($rs);

            if ($header === null) {
                throw new Exception("No se encontró la Entrega DocEntry {$docEntry} en ODLN.");
            }

            if ($isConcreto) {
                foreach ($allLines as $ln) {
                    if ($ln['isConcreto'] && empty($lines)) {
                        $lines[] = $ln;
                    } elseif (!$ln['isConcreto']) {
                        $aditivos[] = trim($ln['itemName'] . ' (' . number_format($ln['cantReq'], 2) . ($ln['uom'] !== '' ? ' ' . $ln['uom'] : '') . ')');
                    }
                }
                if (empty($lines) && !empty($allLines)) {
                    $lines[] = $allLines[0];
                }
            } else {
                $lines = $allLines;
            }

            $header['concreto'] = $isConcreto ? 1 : 0;
            $header['aditivos'] = implode(', ', $aditivos);
        } finally {
            odbc_close($conn);
        }

        return [
            'header'   => $header,
            'lines'    => $lines,
            'rmConfig' => $rmConfig,
        ];
    }

    protected function formatHoraSalida($raw): string
    {
        $digits = preg_replace('/[^0-9]/', '', trim((string) $raw));
        if ($digits === '' || (int) $digits === 0) {
            return '';
        }

        if (strlen($digits) <= 2) {
            return $digits . ':00';
        }
        if (strlen($digits) === 3) {
            return substr($digits, 0, 1) . ':' . substr($digits, 1, 2);
        }
        if (strlen($digits) === 4) {
            return ltrim(substr($digits, 0, 2), '0') . ':' . substr($digits, 2, 2);
        }

        $padded = str_pad($digits, 6, '0', STR_PAD_LEFT);
        return ltrim(substr($padded, 0, 2), '0') . ':' . substr($padded, 2, 2);
    }

    protected function loadRemisionLayoutConfig(int $idEmpresa): array
    {
        $defaults = [
            'offsetX'    => 0.0,
            'offsetY'    => 0.0,
            'fontFamily' => 'helvetica',
            'fontSize'   => 8.0,
            'fontSmall'  => 7.0,
            'header' => [
                'docDate'      => [145.0, 25.5, 25.0],
                'fromWhsCod'   => [170.0, 25.5, 16.0],
                'folioInterno' => [186.0, 25.5, 27.0],
            ],
            'client' => [
                'cardInfo'   => [24.0, 41.5, 84.0],
                'proyecto'   => [24.0, 46.5, 84.0],
                'direccionD' => [24.0, 51.0, 84.0],
                'telefono'   => [24.0, 56.0, 60.0],
                'billName'   => [126.0, 41.5, 84.0],
                'direccionF' => [126.0, 46.5, 84.0],
                'rfc'        => [126.0, 54.0, 60.0],
            ],
            'concreto' => [
                'folioOV'     => [8.0,  67.5, 24.0],
                'itemCode'    => [33.0, 67.5, 95.0],
                'itemName'    => [33.0, 72.0, 95.0],
                'cantImpreso' => [133.0, 67.5, 18.0],
                'cantOV'      => [156.0, 67.5, 24.0],
                'cantPend'    => [184.0, 67.5, 24.0],
                'cantReq'     => [10.0, 85.0, 24.0],
                'resistencia' => [42.0, 85.0, 28.0],
                'gravaMM'     => [76.0, 85.0, 26.0],
                'reveni'      => [108.0, 85.0, 26.0],
                'aditivos'    => [138.0, 85.0, 72.0],
            ],
            'base' => [
                'startY'     => 68.0,
                'rowHeight'  => 5.2,
                'maxRows'    => 6,
                'cantReq'    => [10.0, 20.0],
                'itemCode'   => [33.0, 32.0],
                'itemName'   => [66.0, 88.0],
                'cantActual' => [158.0, 22.0],
                'cantPend'   => [184.0, 24.0],
            ],
            'footer' => [
                'horaSalida'  => [12.0, 102.0, 20.0],
                'despachador' => [132.0, 102.0, 32.0],
                'activoF'     => [166.0, 102.0, 18.0],
                'operador'    => [185.0, 102.0, 28.0],
                'comentarios' => [90.0, 114.5, 118.0],
            ],
        ];

        $candidates = [
            WRITEPATH . "templates/deliveries_sap/remision_layout_{$idEmpresa}.json",
            WRITEPATH . 'templates/deliveries_sap/remision_layout.json',
        ];

        foreach ($candidates as $file) {
            if (is_file($file) && is_readable($file)) {
                $decoded = json_decode((string) file_get_contents($file), true);
                if (is_array($decoded)) {
                    return array_replace_recursive($defaults, $decoded);
                }
            }
        }

        return $defaults;
    }

    protected function buildDeliveryRemisionPdf(array $printData, int $idEmpresa): array
    {
        $hdr = $printData['header'];
        $lns = $printData['lines'];
        $cfg = $this->loadRemisionLayoutConfig($idEmpresa);

        $ox = (float) ($cfg['offsetX'] ?? 0.0);
        $oy = (float) ($cfg['offsetY'] ?? 0.0);

        $pdf = new \TCPDF('P', 'mm', [215.9, 279.4], true, 'UTF-8', false);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(0, 0, 0);
        $pdf->SetAutoPageBreak(false, 0);
        $pdf->AddPage();

        $fontFamily = (string) ($cfg['fontFamily'] ?? 'helvetica');
        $fontSize   = (float) ($cfg['fontSize'] ?? 8.0);
        $fontSmall  = (float) ($cfg['fontSmall'] ?? 7.0);
        $pdf->SetFont($fontFamily, '', $fontSize);
        $pdf->SetTextColor(0, 0, 0);

        $putText = static function (float $x, float $y, float $w, string $text, string $align = 'L', bool $multi = false, float $lineH = 3.6) use ($pdf, $ox, $oy): void {
            $txt = trim($text);
            if ($txt === '') {
                return;
            }
            $pdf->SetXY($x + $ox, $y + $oy);
            if ($multi) {
                $pdf->MultiCell($w, $lineH, $txt, 0, $align, false, 0);
            } else {
                $pdf->Cell($w, $lineH, $txt, 0, 0, $align, false, '', 1);
            }
        };

        $fechaFmt = $hdr['docDate'] !== '' ? date('d-M-Y', strtotime($hdr['docDate'])) : '';
        $folioImp = ($hdr['folioInterno'] !== '' && $hdr['folioInterno'] !== '0')
            ? $hdr['folioInterno']
            : ($hdr['fromWhsCod'] . str_pad((string) $hdr['docNum'], 8, '0', STR_PAD_LEFT));

        $putText($cfg['header']['docDate'][0],      $cfg['header']['docDate'][1],      $cfg['header']['docDate'][2],      $fechaFmt);
        $putText($cfg['header']['fromWhsCod'][0],   $cfg['header']['fromWhsCod'][1],   $cfg['header']['fromWhsCod'][2],   $hdr['fromWhsCod'], 'C');
        $putText($cfg['header']['folioInterno'][0], $cfg['header']['folioInterno'][1], $cfg['header']['folioInterno'][2], $folioImp);

        $pdf->SetFont($fontFamily, '', $fontSmall);
        $putText($cfg['client']['cardInfo'][0],   $cfg['client']['cardInfo'][1],   $cfg['client']['cardInfo'][2],   trim($hdr['cardCode'] . ' ' . $hdr['cardName']));
        $putText($cfg['client']['proyecto'][0],   $cfg['client']['proyecto'][1],   $cfg['client']['proyecto'][2],   $hdr['proyecto']);
        $putText($cfg['client']['direccionD'][0], $cfg['client']['direccionD'][1], $cfg['client']['direccionD'][2], $hdr['direccionD'], 'L', true, 3.2);
        $putText($cfg['client']['telefono'][0],   $cfg['client']['telefono'][1],   $cfg['client']['telefono'][2],   $hdr['telefono']);

        $putText($cfg['client']['billName'][0],   $cfg['client']['billName'][1],   $cfg['client']['billName'][2],   $hdr['cardName']);
        $putText($cfg['client']['direccionF'][0], $cfg['client']['direccionF'][1], $cfg['client']['direccionF'][2], $hdr['direccionF'], 'L', true, 3.2);
        $putText($cfg['client']['rfc'][0],        $cfg['client']['rfc'][1],        $cfg['client']['rfc'][2],        $hdr['licTradNum']);

        $pdf->SetFont($fontFamily, '', $fontSize);
        if ((int) ($hdr['concreto'] ?? 0) === 1 && !empty($lns)) {
            $ln = $lns[0];
            $c  = $cfg['concreto'];

            $putText($c['folioOV'][0],     $c['folioOV'][1],     $c['folioOV'][2],     $hdr['folioOV'] > 0 ? (string) $hdr['folioOV'] : '');
            $putText($c['itemCode'][0],    $c['itemCode'][1],    $c['itemCode'][2],    $ln['itemCode']);
            $pdf->SetFont($fontFamily, '', $fontSmall);
            $putText($c['itemName'][0],    $c['itemName'][1],    $c['itemName'][2],    $ln['itemName'], 'L', true, 3.2);
            $pdf->SetFont($fontFamily, '', $fontSize);

            $putText($c['cantImpreso'][0], $c['cantImpreso'][1], $c['cantImpreso'][2], (string) $ln['cantImpreso'], 'C');
            $putText($c['cantOV'][0],      $c['cantOV'][1],      $c['cantOV'][2],      number_format($ln['cantOV'], 2), 'R');
            $putText($c['cantPend'][0],    $c['cantPend'][1],    $c['cantPend'][2],    number_format($ln['cantPend'], 2), 'R');

            $putText($c['cantReq'][0],     $c['cantReq'][1],     $c['cantReq'][2],     number_format($ln['cantReq'], 2), 'R');
            $putText($c['resistencia'][0], $c['resistencia'][1], $c['resistencia'][2], $ln['resistencia'], 'C');
            $putText($c['gravaMM'][0],     $c['gravaMM'][1],     $c['gravaMM'][2],     $ln['gravaMM'], 'C');
            $putText($c['reveni'][0],      $c['reveni'][1],      $c['reveni'][2],      $ln['reveni'], 'C');

            if (!empty($hdr['aditivos'])) {
                $pdf->SetFont($fontFamily, '', $fontSmall);
                $putText($c['aditivos'][0], $c['aditivos'][1], $c['aditivos'][2], $hdr['aditivos'], 'L', true, 3.1);
                $pdf->SetFont($fontFamily, '', $fontSize);
            }
        } else {
            $b       = $cfg['base'];
            $yCursor = (float) $b['startY'];
            $rowH    = (float) $b['rowHeight'];
            $maxRows = (int) ($b['maxRows'] ?? 6);

            foreach (array_slice($lns, 0, $maxRows) as $ln) {
                $putText($b['cantReq'][0],    $yCursor, $b['cantReq'][1],    number_format($ln['cantReq'], 2), 'R');
                $putText($b['itemCode'][0],   $yCursor, $b['itemCode'][1],   $ln['itemCode']);
                $pdf->SetFont($fontFamily, '', $fontSmall);
                $putText($b['itemName'][0],   $yCursor, $b['itemName'][1],   $ln['itemName']);
                $pdf->SetFont($fontFamily, '', $fontSize);
                $putText($b['cantActual'][0], $yCursor, $b['cantActual'][1], number_format($ln['cantActual'], 2), 'R');
                $putText($b['cantPend'][0],   $yCursor, $b['cantPend'][1],   number_format($ln['cantPend'], 2), 'R');
                $yCursor += $rowH;
            }
        }

        $f = $cfg['footer'];
        $pdf->SetFont($fontFamily, '', $fontSmall);
        $putText($f['horaSalida'][0],  $f['horaSalida'][1],  $f['horaSalida'][2],  $hdr['horaSalida'], 'C');
        $putText($f['despachador'][0], $f['despachador'][1], $f['despachador'][2], $hdr['despachador']);
        $putText($f['activoF'][0],     $f['activoF'][1],     $f['activoF'][2],     $hdr['activoF'], 'C');
        $putText($f['operador'][0],    $f['operador'][1],    $f['operador'][2],    $hdr['operador']);
        $putText($f['comentarios'][0], $f['comentarios'][1], $f['comentarios'][2], $hdr['comentarios'], 'L', true, 3.2);

        $fileName  = preg_replace('/[^A-Za-z0-9_\-]/', '_', 'Remision_ODLN_' . $hdr['docNum']) . '.pdf';
        $pdfBinary = $pdf->Output($fileName, 'S');

        return [
            'pdfBinary' => $pdfBinary,
            'fileName'  => $fileName,
        ];
    }
}