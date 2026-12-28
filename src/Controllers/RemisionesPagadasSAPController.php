<?php

namespace julio101290\boilerplateservicelayer\Controllers;

use App\Controllers\BaseController;
use CodeIgniter\API\ResponseTrait;
use Exception;
use Throwable;
use julio101290\boilerplatecompanies\Models\EmpresasModel;
use julio101290\boilerplateservicelayer\Models\SapservicelayerModel;
use julio101290\boilerplateservicelayer\Models\Link_sap_branchofficeModel;
use julio101290\boilerplateservicelayer\Models\User_sap_linkModel;

class RemisionesPagadasSAPController extends BaseController {

    use ResponseTrait;

    protected $empresa;
    protected $serviceLayerModel;
    protected $linkSapBranchOffice;
    protected $userSapLink;

    public function __construct() {
        $this->empresa = new EmpresasModel();
        $this->serviceLayerModel = new SapservicelayerModel();
        $this->linkSapBranchOffice = new Link_sap_branchofficeModel();
        $this->userSapLink = new User_sap_linkModel();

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

    public function index() {
        $auth = service('authentication');
        if (!$auth->check()) {
            return redirect()->route('admin');
        }

        if (!has_permission('remisionesPagadasSAP-permission')) {
            return redirect()->route('admin')->with('error', 'No tienes permiso para acceder a este módulo.');
        }

        $idUser = (int) user()->id;
        $empresas = $this->empresa->mdlEmpresasPorUsuario($idUser);

        $data = [
            'title' => 'Remisiones Pagadas - Saldos Iniciales',
            'subtitle' => 'Consulta de facturas pagadas y órdenes/remisiones sin factura con corte al 2025-12-31',
            'empresas' => $empresas,
            'idEmpresa' => (int) ($empresas[0]['id'] ?? 1),
            'fechaIni' => date('Y-m-01'),
            'fechaFin' => date('Y-m-d'),
        ];

        return view('julio101290\boilerplateservicelayer\Views\remisionesPagadasSAP', $data);
    }

    public function getDataAjax() {
        $auth = service('authentication');
        if (!$auth->check()) {
            return $this->response->setStatusCode(401)->setJSON([
                'error' => true,
                'message' => 'Sesión no válida o expirada.',
                'data' => [],
                'token' => csrf_hash(),
            ]);
        }

        if (!has_permission('remisionesPagadasSAP-permission')) {
            return $this->response->setStatusCode(403)->setJSON([
                'error' => true,
                'message' => 'No tienes permiso para consultar esta información.',
                'data' => [],
                'token' => csrf_hash(),
            ]);
        }

        try {
            $params = [
                'idUser' => (int) user()->id,
                'idEmpresa' => (int) ($this->request->getPost('idEmpresa') ?? 1),
                'fechaIni' => trim((string) ($this->request->getPost('fechaIni') ?? date('Y-m-01'))),
                'fechaFin' => trim((string) ($this->request->getPost('fechaFin') ?? date('Y-m-d'))),
                'bplId' => trim((string) ($this->request->getPost('bplId') ?? 'TODOS')),
                'tipo' => strtoupper(trim((string) ($this->request->getPost('tipo') ?? 'TODOS'))),
                'filtroTexto' => trim((string) ($this->request->getPost('filtroTexto') ?? '')),
            ];

            $rows = $this->consultarRemisionesPagadas($params);

            return $this->response->setJSON([
                'error' => false,
                'totalRegistros' => count($rows),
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

    public function exportCsv() {
        $auth = service('authentication');
        if (!$auth->check()) {
            return redirect()->route('admin');
        }

        if (!has_permission('remisiones-pagadas-sap')) {
            return $this->response->setStatusCode(403)->setBody('No tienes permiso para exportar esta información.');
        }

        try {
            $params = [
                'idUser' => (int) user()->id,
                'idEmpresa' => (int) ($this->request->getGet('idEmpresa') ?? 1),
                'fechaIni' => trim((string) ($this->request->getGet('fechaIni') ?? date('Y-m-01'))),
                'fechaFin' => trim((string) ($this->request->getGet('fechaFin') ?? date('Y-m-d'))),
                'bplId' => trim((string) ($this->request->getGet('bplId') ?? 'TODOS')),
                'tipo' => strtoupper(trim((string) ($this->request->getGet('tipo') ?? 'TODOS'))),
                'filtroTexto' => trim((string) ($this->request->getGet('filtroTexto') ?? '')),
            ];

            $rows = $this->consultarRemisionesPagadas($params);

            $out = fopen('php://temp', 'r+');
            // BOM UTF-8 para compatibilidad directa con Excel
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Tipo', 'DocNum', 'NumAtCard', 'CardCode', 'CardName', 'Dscription']);

            foreach ($rows as $r) {
                fputcsv($out, [
                    $r['Tipo'],
                    $r['DocNum'],
                    $r['NumAtCard'],
                    $r['CardCode'],
                    $r['CardName'],
                    $r['Dscription'],
                ]);
            }

            rewind($out);
            $csvContent = stream_get_contents($out);
            fclose($out);

            $fileName = 'REMISIONES_PAGADAS_SALDOS_INICIALES_' . date('Ymd_His') . '.csv';

            return $this->response
                ->setStatusCode(200)
                ->setHeader('Content-Type', 'text/csv; charset=UTF-8')
                ->setHeader('Content-Disposition', 'attachment; filename="' . $fileName . '"')
                ->setBody($csvContent);
        } catch (Throwable $e) {
            return $this->response->setStatusCode(500)->setBody('Error al exportar CSV: ' . esc($e->getMessage()));
        }
    }

    private function consultarRemisionesPagadas(array $params): array {
        $idEmpresa = (int) $params['idEmpresa'];
        $fechaIni = $this->sanitizeDate($params['fechaIni'], date('Y-m-01'));
        $fechaFin = $this->sanitizeDate($params['fechaFin'], date('Y-m-d'));
        $tipo = $params['tipo'];
        $filtroTexto = mb_strtoupper(trim((string) $params['filtroTexto']));

        if ($fechaIni > $fechaFin) {
            $tmp = $fechaIni;
            $fechaIni = $fechaFin;
            $fechaFin = $tmp;
        }

        $whereBplOrct = '';
        $whereBplOjdt = '';
        if ($params['bplId'] !== '' && $params['bplId'] !== 'TODOS' && is_numeric($params['bplId'])) {
            $bplInt = (int) $params['bplId'];
            $whereBplOrct = " AND t0.\"BPLId\" = {$bplInt} ";
            $whereBplOjdt = " AND t1.\"BPLId\" = {$bplInt} ";
        }

        $sqlFactura = "
            SELECT
                'Factura' AS \"Tipo\",
                t2.\"DocNum\",
                IFNULL(t2.\"NumAtCard\", '') AS \"NumAtCard\",
                t2.\"CardCode\",
                t2.\"CardName\",
                IFNULL(t3.\"Dscription\", '') AS \"Dscription\"
            FROM \"ORCT\" t0
            INNER JOIN \"RCT2\" t1 ON t0.\"DocEntry\" = t1.\"DocNum\" AND t1.\"InvType\" = 13
            INNER JOIN \"OINV\" t2 ON t2.\"DocEntry\" = t1.\"DocEntry\"
            INNER JOIN \"INV1\" t3 ON t3.\"DocEntry\" = t2.\"DocEntry\"
            WHERE t0.\"Canceled\" = 'N'
              AND t2.\"DocStatus\" = 'C'
              AND t0.\"DocDate\" BETWEEN '{$fechaIni}' AND '{$fechaFin}'
              AND t2.\"DocDate\" = '20251231'
              {$whereBplOrct}
        ";

        $sqlSinFactura = "
            SELECT
                'Sin Factura' AS \"Tipo\",
                t1.\"DocNum\",
                IFNULL(t1.\"NumAtCard\", '') AS \"NumAtCard\",
                t1.\"CardCode\",
                t1.\"CardName\",
                IFNULL(t2.\"Dscription\", '') AS \"Dscription\"
            FROM \"OJDT\" t0
            INNER JOIN \"ORDR\" t1 ON t0.\"U_DocEntryOV\" = t1.\"DocEntry\"
            INNER JOIN \"RDR1\" t2 ON t2.\"DocEntry\" = t1.\"DocEntry\" AND IFNULL(t1.\"U_TipoVenta\", '') <> 'C'
            WHERE t1.\"CANCELED\" = 'N'
              AND t1.\"DocStatus\" = 'C'
              AND t0.\"RefDate\" BETWEEN '{$fechaIni}' AND '{$fechaFin}'
              AND t1.\"DocDate\" = '20251231'
              {$whereBplOjdt}
        ";

        if ($tipo === 'FACTURA') {
            $sql = $sqlFactura;
        } elseif ($tipo === 'SIN_FACTURA') {
            $sql = $sqlSinFactura;
        } else {
            $sql = $sqlFactura . "\nUNION ALL\n" . $sqlSinFactura;
        }

        $conn = $this->connectODBC($idEmpresa);
        $rows = [];
        $rs = @odbc_exec($conn, $sql);

        if (!$rs) {
            $err = odbc_errormsg($conn);
            odbc_close($conn);
            throw new Exception('Error al consultar SAP HANA ODBC: ' . $this->toUtf8($err));
        }

        while ($row = odbc_fetch_array($rs)) {
            $item = [
                'Tipo' => trim($this->toUtf8($row['Tipo'] ?? '')),
                'DocNum' => trim($this->toUtf8($row['DocNum'] ?? '')),
                'NumAtCard' => trim($this->toUtf8($row['NumAtCard'] ?? '')),
                'CardCode' => trim($this->toUtf8($row['CardCode'] ?? '')),
                'CardName' => trim($this->toUtf8($row['CardName'] ?? '')),
                'Dscription' => trim($this->toUtf8($row['Dscription'] ?? '')),
            ];

            if ($filtroTexto !== '') {
                $haystack = mb_strtoupper(
                    $item['DocNum'] . ' ' .
                    $item['NumAtCard'] . ' ' .
                    $item['CardCode'] . ' ' .
                    $item['CardName'] . ' ' .
                    $item['Dscription']
                );
                if (mb_strpos($haystack, $filtroTexto) === false) {
                    continue;
                }
            }

            $rows[] = $item;
        }

        odbc_free_result($rs);
        odbc_close($conn);

        return $rows;
    }

    private function connectODBC(int $idEmpresa = 0) {
        $tableSL = $this->serviceLayerModel->table ?? 'sapservicelayer';
        $builder = $this->serviceLayerModel->builder();
        if ($idEmpresa > 0) {
            $this->applyCompanyFilter($builder, $tableSL, $idEmpresa);
        }
        $dataConect = $builder->where('deleted_at', null)->get()->getRowArray()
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
            $err = odbc_errormsg($conn);
            odbc_close($conn);
            throw new Exception('Error SET SCHEMA: ' . $err);
        }

        return $conn;
    }

    private function sanitizeDate(string $date, string $default): string {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? $date : $default;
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
