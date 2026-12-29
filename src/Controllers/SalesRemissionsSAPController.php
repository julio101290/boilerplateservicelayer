<?php

namespace julio101290\boilerplateservicelayer\Controllers;

use App\Controllers\BaseController;
use CodeIgniter\API\ResponseTrait;
use Exception;
use Throwable;
use julio101290\boilerplatecompanies\Models\EmpresasModel;
use julio101290\boilerplatebranchoffice\Models\BranchofficesModel;
use julio101290\boilerplateservicelayer\Models\SapservicelayerModel;
use julio101290\boilerplateservicelayer\Models\Link_sap_branchofficeModel;
use julio101290\boilerplateservicelayer\Models\User_sap_linkModel;

class SalesRemissionsSAPController extends BaseController {

    use ResponseTrait;

    protected $empresa;
    protected $sucursales;
    protected $serviceLayerModel;
    protected $linkSapBranchOffice;
    protected $userSapLink;

    public function __construct() {
        $this->empresa = new EmpresasModel();
        $this->sucursales = new BranchofficesModel();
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

        $idUser = (int) user()->id;
        $empresas = $this->empresa->mdlEmpresasPorUsuario($idUser);

        $data = [
            'title' => 'Reporte de Remisiones y Ventas SAP',
            'subtitle' => 'Consulta de remisiones de venta (ODLN) y movimientos sin factura (OWTR) con costos, cierre y pagos',
            'empresas' => $empresas,
            'idEmpresa' => (int) ($empresas[0]['id'] ?? 1),
            'fechaIni' => date('Y-m-01'),
            'fechaFin' => date('Y-m-d'),
        ];

        return view('julio101290\boilerplateservicelayer\Views\salesRemissionsSAP', $data);
    }

    public function getBranchesAjax() {
        try {
            $idUser = (int) user()->id;
            $idEmpresa = (int) ($this->request->getPost('idEmpresa') ?? 1);
            $sucursales = $this->getAllowedSAPBranches($idUser, $idEmpresa);

            return $this->response->setJSON([
                        'error' => false,
                        'sucursales' => $sucursales,
                        'token' => csrf_hash(),
            ]);
        } catch (Throwable $e) {
            return $this->response->setJSON([
                        'error' => true,
                        'message' => $e->getMessage(),
                        'sucursales' => [],
                        'token' => csrf_hash(),
            ]);
        }
    }

    public function searchClientsAjax() {
        try {
            $idEmpresa = (int) ($this->request->getGet('idEmpresa') ?? 1);
            $term = trim((string) ($this->request->getGet('q') ?? ''));

            $conn = $this->connectODBC($idEmpresa);
            $termClean = str_replace("'", "''", strtoupper($term));

            $whereSearch = '';
            if ($termClean !== '') {
                $whereSearch = " AND (
                    UPPER(t0.\"CardCode\") LIKE '%{$termClean}%'
                    OR UPPER(t0.\"CardName\") LIKE '%{$termClean}%'
                    OR UPPER(IFNULL(t0.\"LicTradNum\", '')) LIKE '%{$termClean}%'
                ) ";
            }

            $sql = "
                SELECT
                    t0.\"CardCode\",
                    t0.\"CardName\",
                    IFNULL(t0.\"LicTradNum\", '') AS \"RFC\"
                FROM \"OCRD\" t0
                WHERE t0.\"CardType\" = 'C'
                {$whereSearch}
                ORDER BY t0.\"CardName\" ASC
                LIMIT 30
            ";

            $results = [];
            $rs = @odbc_exec($conn, $sql);
            if ($rs) {
                while ($row = odbc_fetch_array($rs)) {
                    $code = trim($this->toUtf8($row['CardCode'] ?? ''));
                    $name = trim($this->toUtf8($row['CardName'] ?? ''));
                    $rfc = trim($this->toUtf8($row['RFC'] ?? ''));

                    $label = "{$code} - {$name}";
                    if ($rfc !== '') {
                        $label .= " ({$rfc})";
                    }

                    $results[] = [
                        'id' => $code,
                        'text' => $label,
                    ];
                }
                odbc_free_result($rs);
            }

            odbc_close($conn);

            return $this->response->setJSON(['results' => $results]);
        } catch (Throwable $e) {
            return $this->response->setJSON([
                        'results' => [],
                        'error' => $e->getMessage(),
            ]);
        }
    }

    public function getReportDataAjax() {
        try {
            $params = $this->extractParamsFromPost();
            $result = $this->buildRemissionsDataset($params);

            return $this->response->setJSON([
                        'error' => false,
                        'kpis' => $result['kpis'],
                        'data' => $result['rows'],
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

    public function report() {
        $auth = service('authentication');
        if (!$auth->check()) {
            return redirect()->route('admin');
        }

        @ini_set('memory_limit', '512M');

        try {
            $params = $this->extractParamsFromGet();
            $dataset = $this->buildRemissionsDataset($params);
            $datosEmpresa = $this->empresa->find($params['idEmpresa']) ?: $this->empresa->first();
            $nombreEmpresa = !empty($datosEmpresa['nombre']) ? $datosEmpresa['nombre'] : 'MI EMPRESA SA DE CV';
            $rfcEmpresa = !empty($datosEmpresa['rfc']) ? $datosEmpresa['rfc'] : '';

            $rutasLogoEmpresa = [
                'writable/templates/quotes/logoReportes.png',
                'public/img/logoReportes.png',
                'public/images/logoReportes.png',
            ];
            if (!empty($datosEmpresa['logo'])) {
                array_unshift($rutasLogoEmpresa, 'public/images/logo/' . $datosEmpresa['logo']);
            }
            if (!empty($datosEmpresa['rfc'])) {
                array_unshift($rutasLogoEmpresa, 'public/images/logo/' . $datosEmpresa['rfc'] . '_logo.png');
            }

            $logoHeaderPath = $this->prepararImagenTCPDF($rutasLogoEmpresa, 'pdf_logo_rem_' . $params['idEmpresa']);
            $logoHtml = $logoHeaderPath ? '<img src="' . $logoHeaderPath . '" style="width:120px;">' : '';

            $kpis = $dataset['kpis'];
            $rows = $dataset['rows'];
            $fechaEmision = date('Y-m-d H:i');
            $tipoFechaTxt = $dataset['tipoFecha'] === 'PAGO' ? 'Fecha de Pago / Cierre' : 'Fecha de Remisión';

            $htmlHeader = <<<EOF
<table cellpadding="3" cellspacing="0" style="width:100%; border-bottom: 2px solid #a82020;">
    <tr>
        <td style="width:24%; vertical-align:middle;">{$logoHtml}</td>
        <td style="width:48%; text-align:center; vertical-align:middle;">
            <span style="font-size:12px; font-weight:bold; color:#a82020;">{$this->escPdf($nombreEmpresa)}</span><br>
            <span style="font-size:8px; color:#555555;">RFC: {$this->escPdf($rfcEmpresa)}</span><br>
            <span style="font-size:10px; font-weight:bold; color:#222222;">REPORTE DE REMISIONES Y VENTAS SAP</span><br>
            <span style="font-size:8px; color:#444444;">Sucursal: {$this->escPdf($dataset['sucursalTexto'])}</span>
        </td>
        <td style="width:28%; text-align:right; font-size:8px; vertical-align:middle;">
            <b>Base Fecha:</b> {$this->escPdf($tipoFechaTxt)}<br>
            <b>Periodo:</b> {$this->escPdf($dataset['fechaIni'])} al {$this->escPdf($dataset['fechaFin'])}<br>
            <b>Registros:</b> {$kpis['totalRegistros']} | <b>Emitido:</b> {$fechaEmision}
        </td>
    </tr>
</table>
<br>
<table cellpadding="4" cellspacing="0" style="width:100%; font-size:8px; border:1px solid #a82020;">
    <tr style="background-color:#a82020; color:#ffffff; text-align:center; font-weight:bold;">
        <td style="width:20%;">Venta Total</td>
        <td style="width:20%;">Costo Total</td>
        <td style="width:20%;">Utilidad Bruta</td>
        <td style="width:20%;">Margen %</td>
        <td style="width:20%;">Cant. Cemento</td>
    </tr>
    <tr style="text-align:right; font-weight:bold; background-color:#fff8f8;">
        <td>$ {$this->fmt($kpis['totalVenta'])}</td>
        <td>$ {$this->fmt($kpis['totalCosto'])}</td>
        <td style="color:#1e7e34;">$ {$this->fmt($kpis['utilidadBruta'])}</td>
        <td>{$this->fmt($kpis['margenPct'])}%</td>
        <td style="text-align:center;">{$this->fmt($kpis['totalCemento'])}</td>
    </tr>
</table>
<br>
EOF;

            $rowsHtml = '';
            $i = 0;
            foreach ($rows as $r) {
                $i++;
                $bg = ($i % 2 === 0) ? '#f7f7f7' : '#ffffff';
                $rowsHtml .= '
                <tr style="background-color:' . $bg . ';">
                    <td style="width:7%; text-align:center;">' . $this->escPdf($r['Fecha']) . '</td>
                    <td style="width:7%; text-align:center;">' . $this->escPdf($r['FechaPago'] ?: '-') . '</td>
                    <td style="width:7%; text-align:center;"><b>' . $this->escPdf($r['Venta']) . '</b></td>
                    <td style="width:6%; text-align:center;">' . $this->escPdf($r['FolioRemision']) . '</td>
                    <td style="width:16%; text-align:left;">' . $this->escPdf(mb_substr($r['Cliente'], 0, 32)) . '</td>
                    <td style="width:16%; text-align:left;">' . $this->escPdf(mb_substr($r['Descripcion'], 0, 32)) . '</td>
                    <td style="width:6%; text-align:right;">' . $this->fmt($r['Cantidad']) . '</td>
                    <td style="width:9%; text-align:right;">' . $this->fmt($r['Total']) . '</td>
                    <td style="width:9%; text-align:right;">' . $this->fmt($r['Costo']) . '</td>
                    <td style="width:9%; text-align:right;">' . $this->fmt($r['Utilidad']) . '</td>
                    <td style="width:8%; text-align:center;">' . $this->escPdf($r['TipoCierre']) . '</td>
                </tr>';
            }

            if ($rowsHtml === '') {
                $rowsHtml = '<tr><td colspan="11" style="text-align:center; padding:10px;">No se encontraron registros para los filtros seleccionados.</td></tr>';
            }

            $htmlTable = <<<EOF
<table cellpadding="3" cellspacing="0" border="0.2" style="width:100%; font-size:7px; border-color:#cccccc;">
    <thead>
        <tr style="background-color:#a82020; color:#ffffff; text-align:center; font-weight:bold;">
            <th style="width:7%;">Fecha Rem.</th>
            <th style="width:7%;">Fecha Pago</th>
            <th style="width:7%;">Origen</th>
            <th style="width:6%;">Remisión</th>
            <th style="width:16%;">Cliente</th>
            <th style="width:16%;">Artículo / Descripción</th>
            <th style="width:6%;">Cant.</th>
            <th style="width:9%;">Total</th>
            <th style="width:9%;">Costo</th>
            <th style="width:9%;">Utilidad</th>
            <th style="width:8%;">Cierre</th>
        </tr>
    </thead>
    <tbody>
        {$rowsHtml}
    </tbody>
</table>
EOF;

            $pdf = new \TCPDF('L', PDF_UNIT, 'LETTER', true, 'UTF-8', false);
            $pdf->setPrintHeader(false);
            $pdf->setPrintFooter(false);
            $pdf->SetMargins(8, 8, 8);
            $pdf->SetAutoPageBreak(true, 10);
            $pdf->AddPage();
            $pdf->writeHTML($htmlHeader . $htmlTable, true, false, true, false, '');

            if (ob_get_length()) {
                ob_end_clean();
            }

            $fileName = "REPORTE_REMISIONES_{$dataset['fechaIni']}_{$dataset['fechaFin']}.pdf";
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
        } catch (Throwable $e) {
            return $this->response->setStatusCode(500)->setBody('Error al generar PDF: ' . esc($e->getMessage()));
        }
    }

    public function exportExcel() {
        $auth = service('authentication');
        if (!$auth->check()) {
            return redirect()->route('admin');
        }

        @ini_set('memory_limit', '512M');

        try {
            $params = $this->extractParamsFromGet();
            $dataset = $this->buildRemissionsDataset($params);
            $datosEmpresa = $this->empresa->find($params['idEmpresa']) ?: $this->empresa->first();
            $nombreEmpresa = !empty($datosEmpresa['nombre']) ? $datosEmpresa['nombre'] : 'MI EMPRESA SA DE CV';
            $rfcEmpresa = !empty($datosEmpresa['rfc']) ? $datosEmpresa['rfc'] : '';

            $tipoFechaTxt = $dataset['tipoFecha'] === 'PAGO' ? 'Fecha de Pago / Cierre' : 'Fecha de Remisión';
            $kpis = $dataset['kpis'];
            $rows = $dataset['rows'];

            $columns = [
                ['key' => 'Fecha',              'label' => 'Fecha Remisión',     'type' => 'text'],
                ['key' => 'FechaCreacion',      'label' => 'Fecha Creación',     'type' => 'text'],
                ['key' => 'HoraReg',            'label' => 'Hora Reg.',          'type' => 'text'],
                ['key' => 'FechaPago',          'label' => 'Fecha Pago',         'type' => 'text'],
                ['key' => 'FolioPago',          'label' => 'Folio Pago',         'type' => 'text'],
                ['key' => 'TipoCierre',         'label' => 'Tipo Cierre',        'type' => 'text'],
                ['key' => 'Venta',              'label' => 'Origen',             'type' => 'text'],
                ['key' => 'Almacen',            'label' => 'Almacén',            'type' => 'text'],
                ['key' => 'U_FolioInterno',     'label' => 'Folio Interno',      'type' => 'text'],
                ['key' => 'FolioRemision',      'label' => 'Folio Remisión',     'type' => 'text'],
                ['key' => 'PymntGroup',         'label' => 'Condición Pago',     'type' => 'text'],
                ['key' => 'CveObra',            'label' => 'Cve Obra',           'type' => 'text'],
                ['key' => 'Cliente',            'label' => 'Cliente',            'type' => 'text'],
                ['key' => 'Destino',            'label' => 'Destino',            'type' => 'text'],
                ['key' => 'CveVend',            'label' => 'Cve Vendedor',       'type' => 'text'],
                ['key' => 'Vendedor',           'label' => 'Vendedor',           'type' => 'text'],
                ['key' => 'FolioArticulo',      'label' => 'Artículo',           'type' => 'text'],
                ['key' => 'Descripcion',        'label' => 'Descripción',        'type' => 'text'],
                ['key' => 'Concreto',           'label' => 'Concreto',           'type' => 'text'],
                ['key' => 'Cantidad',           'label' => 'Cantidad',           'type' => 'num'],
                ['key' => 'Unidad',             'label' => 'Unidad',             'type' => 'text'],
                ['key' => 'PrecioUnitario',     'label' => 'Precio Unitario',    'type' => 'money'],
                ['key' => 'Descuento',          'label' => '% Descuento',        'type' => 'num'],
                ['key' => 'PrecioUniFinal',     'label' => 'Precio Final',       'type' => 'money'],
                ['key' => 'Total',              'label' => 'Total',              'type' => 'money'],
                ['key' => 'Costo',              'label' => 'Costo',              'type' => 'money'],
                ['key' => 'Utilidad',           'label' => 'Utilidad',           'type' => 'money'],
                ['key' => 'CantCemento',        'label' => 'Cant. Cemento',      'type' => 'num'],
                ['key' => 'FolioFactura',       'label' => 'Folio Factura',      'type' => 'text'],
                ['key' => 'FechaFactura',       'label' => 'Fecha Factura',      'type' => 'text'],
                ['key' => 'FolioPedido',        'label' => 'Folio Pedido',       'type' => 'text'],
                ['key' => 'FechaPedido',        'label' => 'Fecha Pedido',       'type' => 'text'],
                ['key' => 'FolioEquipo',        'label' => 'Folio Equipo',       'type' => 'text'],
                ['key' => 'NombreEquipo',       'label' => 'Equipo',             'type' => 'text'],
                ['key' => 'Chofer',             'label' => 'Chofer',             'type' => 'text'],
                ['key' => 'U_DocEntryOF',       'label' => 'DocEntry OF',        'type' => 'text'],
                ['key' => 'Capturo',            'label' => 'Capturó',            'type' => 'text'],
                ['key' => 'ObservacionRemi',    'label' => 'Obs. Remisión',      'type' => 'text'],
                ['key' => 'ObservacionePedido', 'label' => 'Obs. Pedido',        'type' => 'text'],
                ['key' => 'Cancelado',          'label' => 'Cancelado',          'type' => 'text'],
                ['key' => 'FechaCancel',        'label' => 'Fecha Cancelación',  'type' => 'text'],
                ['key' => 'RazonCancel',        'label' => 'Razón Cancelación',  'type' => 'text'],
            ];

            // Usar PhpSpreadsheet nativo (.xlsx) si está instalado
            if (class_exists(\PhpOffice\PhpSpreadsheet\Spreadsheet::class)) {
                $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
                $sheet = $spreadsheet->getActiveSheet();
                $sheet->setTitle('Remisiones SAP');

                $lastColLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($columns));

                // Encabezado corporativo
                $sheet->setCellValue('A1', $nombreEmpresa . ($rfcEmpresa !== '' ? " (RFC: {$rfcEmpresa})" : ''));
                $sheet->mergeCells("A1:{$lastColLetter}1");
                $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13)->getColor()->setARGB('FFA82020');

                $sheet->setCellValue('A2', "REPORTE DE REMISIONES Y VENTAS SAP | Sucursal: {$dataset['sucursalTexto']} | Base: {$tipoFechaTxt} ({$dataset['fechaIni']} al {$dataset['fechaFin']})");
                $sheet->mergeCells("A2:{$lastColLetter}2");
                $sheet->getStyle('A2')->getFont()->setBold(true)->setSize(10);

                // Resumen KPIs
                $sheet->setCellValue('A4', 'Venta Total');
                $sheet->setCellValue('B4', (float) $kpis['totalVenta']);
                $sheet->setCellValue('C4', 'Costo Total');
                $sheet->setCellValue('D4', (float) $kpis['totalCosto']);
                $sheet->setCellValue('E4', 'Utilidad Bruta');
                $sheet->setCellValue('F4', (float) $kpis['utilidadBruta']);
                $sheet->setCellValue('G4', 'Margen %');
                $sheet->setCellValue('H4', (float) $kpis['margenPct']);
                $sheet->setCellValue('I4', 'Cant. Cemento');
                $sheet->setCellValue('J4', (float) $kpis['totalCemento']);
                $sheet->setCellValue('K4', 'Registros');
                $sheet->setCellValue('L4', (int) $kpis['totalRegistros']);

                $sheet->getStyle('A4:L4')->getFont()->setBold(true);
                $sheet->getStyle('B4')->getNumberFormat()->setFormatCode('$#,##0.00');
                $sheet->getStyle('D4')->getNumberFormat()->setFormatCode('$#,##0.00');
                $sheet->getStyle('F4')->getNumberFormat()->setFormatCode('$#,##0.00');
                $sheet->getStyle('H4')->getNumberFormat()->setFormatCode('#,##0.00"%"');
                $sheet->getStyle('J4')->getNumberFormat()->setFormatCode('#,##0.00');

                // Cabeceras de tabla (fila 6)
                $headerRow = 6;
                foreach ($columns as $idx => $col) {
                    $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($idx + 1);
                    $sheet->setCellValue("{$colLetter}{$headerRow}", $col['label']);
                }

                $sheet->getStyle("A{$headerRow}:{$lastColLetter}{$headerRow}")->applyFromArray([
                    'font' => [
                        'bold' => true,
                        'color' => ['argb' => 'FFFFFFFF'],
                    ],
                    'fill' => [
                        'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                        'startColor' => ['argb' => 'FFA82020'],
                    ],
                    'alignment' => [
                        'horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER,
                        'vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER,
                    ],
                ]);

                // Datos
                $rowNum = $headerRow + 1;
                $firstDataRow = $rowNum;
                foreach ($rows as $r) {
                    foreach ($columns as $idx => $col) {
                        $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($idx + 1);
                        $val = $r[$col['key']] ?? '';
                        if ($col['type'] === 'money' || $col['type'] === 'num') {
                            $sheet->setCellValue("{$colLetter}{$rowNum}", (float) $val);
                        } else {
                            $sheet->setCellValueExplicit(
                                "{$colLetter}{$rowNum}",
                                (string) $val,
                                \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING
                            );
                        }
                    }
                    $rowNum++;
                }
                $lastDataRow = $rowNum - 1;

                // Formatos numéricos y fila de totales
                if ($lastDataRow >= $firstDataRow) {
                    $totalRow = $lastDataRow + 1;
                    $sheet->setCellValue("A{$totalRow}", 'TOTALES');
                    $sheet->getStyle("A{$totalRow}:{$lastColLetter}{$totalRow}")->getFont()->setBold(true);
                    $sheet->getStyle("A{$totalRow}:{$lastColLetter}{$totalRow}")->getFill()
                            ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
                            ->getStartColor()->setARGB('FFF2F2F2');

                    $sumKeys = ['Cantidad', 'Total', 'Costo', 'Utilidad', 'CantCemento'];

                    foreach ($columns as $idx => $col) {
                        $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($idx + 1);
                        if ($col['type'] === 'money') {
                            $sheet->getStyle("{$colLetter}{$firstDataRow}:{$colLetter}{$totalRow}")
                                    ->getNumberFormat()->setFormatCode('$#,##0.00');
                        } elseif ($col['type'] === 'num') {
                            $sheet->getStyle("{$colLetter}{$firstDataRow}:{$colLetter}{$totalRow}")
                                    ->getNumberFormat()->setFormatCode('#,##0.00');
                        }

                        if (in_array($col['key'], $sumKeys, true)) {
                            $sheet->setCellValue("{$colLetter}{$totalRow}", "=SUM({$colLetter}{$firstDataRow}:{$colLetter}{$lastDataRow})");
                        }
                    }

                    $sheet->setAutoFilter("A{$headerRow}:{$lastColLetter}{$lastDataRow}");
                }

                $sheet->freezePane('A7');
                foreach ($columns as $idx => $col) {
                    $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($idx + 1);
                    $sheet->getColumnDimension($colLetter)->setAutoSize(true);
                }

                if (ob_get_length()) {
                    ob_end_clean();
                }

                ob_start();
                $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
                $writer->save('php://output');
                $excelBinary = ob_get_clean();

                $fileName = "REPORTE_REMISIONES_{$dataset['fechaIni']}_{$dataset['fechaFin']}.xlsx";

                return $this->response
                                ->setStatusCode(200)
                                ->setHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
                                ->setHeader('Content-Disposition', 'attachment; filename="' . $fileName . '"')
                                ->setHeader('Content-Length', (string) strlen($excelBinary))
                                ->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
                                ->setHeader('Pragma', 'no-cache')
                                ->setHeader('Expires', '0')
                                ->setBody($excelBinary);
            }

            // Respaldo automático .xls (HTML compatible con Excel) si no existe PhpSpreadsheet
            $html = "\xEF\xBB\xBF";
            $html .= '<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel" xmlns="http://www.w3.org/TR/REC-html40">';
            $html .= '<head><meta charset="UTF-8"><style>';
            $html .= 'table { border-collapse: collapse; font-family: Arial, sans-serif; font-size: 11px; }';
            $html .= 'th { background-color: #a82020; color: #ffffff; border: 1px solid #cccccc; padding: 5px; }';
            $html .= 'td { border: 1px solid #dddddd; padding: 4px; }';
            $html .= '.num { mso-number-format:"\#\,\#\#0\.00"; text-align:right; }';
            $html .= '.money { mso-number-format:"\$\#\,\#\#0\.00"; text-align:right; }';
            $html .= '.txt { mso-number-format:"\@"; }';
            $html .= '</style></head><body>';
            $html .= '<h3>' . $this->escPdf($nombreEmpresa) . ' - REPORTE DE REMISIONES Y VENTAS SAP</h3>';
            $html .= '<p><b>Sucursal:</b> ' . $this->escPdf($dataset['sucursalTexto']) . ' | <b>Base Fecha:</b> ' . $this->escPdf($tipoFechaTxt) . ' | <b>Periodo:</b> ' . $this->escPdf($dataset['fechaIni']) . ' al ' . $this->escPdf($dataset['fechaFin']) . '</p>';
            $html .= '<table><thead><tr>';
            foreach ($columns as $col) {
                $html .= '<th>' . $this->escPdf($col['label']) . '</th>';
            }
            $html .= '</tr></thead><tbody>';

            foreach ($rows as $r) {
                $html .= '<tr>';
                foreach ($columns as $col) {
                    $val = $r[$col['key']] ?? '';
                    if ($col['type'] === 'money') {
                        $html .= '<td class="money">' . number_format((float) $val, 2, '.', '') . '</td>';
                    } elseif ($col['type'] === 'num') {
                        $html .= '<td class="num">' . number_format((float) $val, 2, '.', '') . '</td>';
                    } else {
                        $html .= '<td class="txt">' . $this->escPdf((string) $val) . '</td>';
                    }
                }
                $html .= '</tr>';
            }

            $html .= '</tbody></table></body></html>';

            if (ob_get_length()) {
                ob_end_clean();
            }

            $fileName = "REPORTE_REMISIONES_{$dataset['fechaIni']}_{$dataset['fechaFin']}.xls";

            return $this->response
                            ->setStatusCode(200)
                            ->setHeader('Content-Type', 'application/vnd.ms-excel; charset=UTF-8')
                            ->setHeader('Content-Disposition', 'attachment; filename="' . $fileName . '"')
                            ->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
                            ->setHeader('Pragma', 'no-cache')
                            ->setHeader('Expires', '0')
                            ->setBody($html);
        } catch (Throwable $e) {
            return $this->response->setStatusCode(500)->setBody('Error al exportar Excel: ' . esc($e->getMessage()));
        }
    }

    private function extractParamsFromPost(): array {
        return [
            'idUser' => (int) user()->id,
            'idEmpresa' => (int) ($this->request->getPost('idEmpresa') ?? 1),
            'bplId' => trim((string) ($this->request->getPost('bplId') ?? 'TODOS')),
            'cardCode' => trim((string) ($this->request->getPost('cardCode') ?? '')),
            'fechaIni' => trim((string) ($this->request->getPost('fechaIni') ?? date('Y-m-01'))),
            'fechaFin' => trim((string) ($this->request->getPost('fechaFin') ?? date('Y-m-d'))),
            'tipoFecha' => strtoupper(trim((string) ($this->request->getPost('tipoFecha') ?? 'REMISION'))),
            'tipoVenta' => strtoupper(trim((string) ($this->request->getPost('tipoVenta') ?? 'TODOS'))),
            'soloConcreto' => strtoupper(trim((string) ($this->request->getPost('soloConcreto') ?? 'N'))),
            'filtroTexto' => trim((string) ($this->request->getPost('filtroTexto') ?? '')),
        ];
    }

    private function extractParamsFromGet(): array {
        return [
            'idUser' => (int) user()->id,
            'idEmpresa' => (int) ($this->request->getGet('idEmpresa') ?? 1),
            'bplId' => trim((string) ($this->request->getGet('bplId') ?? 'TODOS')),
            'cardCode' => trim((string) ($this->request->getGet('cardCode') ?? '')),
            'fechaIni' => trim((string) ($this->request->getGet('fechaIni') ?? date('Y-m-01'))),
            'fechaFin' => trim((string) ($this->request->getGet('fechaFin') ?? date('Y-m-d'))),
            'tipoFecha' => strtoupper(trim((string) ($this->request->getGet('tipoFecha') ?? 'REMISION'))),
            'tipoVenta' => strtoupper(trim((string) ($this->request->getGet('tipoVenta') ?? 'TODOS'))),
            'soloConcreto' => strtoupper(trim((string) ($this->request->getGet('soloConcreto') ?? 'N'))),
            'filtroTexto' => trim((string) ($this->request->getGet('filtroTexto') ?? '')),
        ];
    }

    private function buildRemissionsDataset(array $params): array {
        $idUser = (int) $params['idUser'];
        $idEmpresa = (int) $params['idEmpresa'];
        $bplId = trim((string) $params['bplId']);
        $cardCode = trim((string) $params['cardCode']);
        $fechaIni = $this->sanitizeDate($params['fechaIni'], date('Y-m-01'));
        $fechaFin = $this->sanitizeDate($params['fechaFin'], date('Y-m-d'));
        $tipoFecha = ($params['tipoFecha'] === 'PAGO') ? 'PAGO' : 'REMISION';
        $tipoVenta = $params['tipoVenta'];
        $soloConcreto = $params['soloConcreto'];
        $filtroTexto = trim((string) $params['filtroTexto']);

        if ($fechaIni > $fechaFin) {
            [$fechaIni, $fechaFin] = [$fechaFin, $fechaIni];
        }

        $sucursales = $this->getAllowedSAPBranches($idUser, $idEmpresa);
        $allowedBplIn = array_column($sucursales, 'bplId');
        $sucursalTexto = 'TODAS LAS SUCURSALES';

        $conn = $this->connectODBC($idEmpresa);

        // Resolver usuario SAP para permisos de almacén (QUA_PermisosWhsUser)
        $sapUserId = $this->resolveSapUserIdForPermissions($conn, $idEmpresa, $idUser);

        $joinPermOdln = $sapUserId > 0 ? "INNER JOIN \"QUA_PermisosWhsUser\" a12 ON a12.\"WhsCode\" = t0.\"U_WhsCode\" AND a12.\"userId\" = {$sapUserId}" : "";
        $joinPermOwtr = $sapUserId > 0 ? "INNER JOIN \"QUA_PermisosWhsUser\" a12 ON a12.\"WhsCode\" = t0.\"Filler\" AND a12.\"userId\" = {$sapUserId}" : "";

        $whereBpl = '';
        if ($bplId !== '' && $bplId !== 'TODOS' && is_numeric($bplId)) {
            $bplInt = (int) $bplId;
            $whereBpl = " AND T0.\"BPLId\" = {$bplInt} ";
            foreach ($sucursales as $s) {
                if ((int) $s['bplId'] === $bplInt) {
                    $sucursalTexto = $s['text'];
                    break;
                }
            }
        } elseif (!empty($allowedBplIn)) {
            $inStr = implode(',', array_map('intval', $allowedBplIn));
            $whereBpl = " AND T0.\"BPLId\" IN ({$inStr}) ";
        }

        $whereClientOdln = '';
        $whereClientOwtr = '';
        if ($cardCode !== '') {
            $cardClean = str_replace("'", "''", $cardCode);
            $whereClientOdln = " AND T0.\"CardCode\" = '{$cardClean}' ";
            $whereClientOwtr = " AND (T0.\"CardCode\" = '{$cardClean}' OR t21.\"CardCode\" = '{$cardClean}') ";
        }

        // Configurar modo de filtro de fechas usando TO_DATE para evitar problemas de formato/hora en HANA
        $hanaDateIni = "TO_DATE('{$fechaIni}', 'YYYY-MM-DD')";
        $hanaDateFin = "TO_DATE('{$fechaFin}', 'YYYY-MM-DD')";

        if ($tipoFecha === 'PAGO') {
            $joinTypeT24 = 'INNER JOIN';
            $filterOrctDate = " AND TO_DATE(t0.\"DocDate\") BETWEEN {$hanaDateIni} AND {$hanaDateFin} ";
            $filterOinvDate = " AND TO_DATE(t2.\"DocDate\") BETWEEN {$hanaDateIni} AND {$hanaDateFin} ";
            $filterOdlnCloseDate = " AND TO_DATE(t0.\"DocDate\") BETWEEN {$hanaDateIni} AND {$hanaDateFin} ";
            $filterOjdtDate = " AND TO_DATE(\"RefDate\") BETWEEN {$hanaDateIni} AND {$hanaDateFin} ";
            $whereMainDocDate = " AND TO_DATE(t0.\"DocDate\") <= {$hanaDateFin} ";
            $orderBySql = ' ORDER BY A0."FechaPago" ASC, A0."Fecha" ASC ';
        } else {
            // Modo REMISION: filtra directo por DocDate de ODLN / OWTR y trae datos de pago si existen
            $joinTypeT24 = 'LEFT JOIN';
            $filterOrctDate = '';
            $filterOinvDate = '';
            $filterOdlnCloseDate = '';
            $filterOjdtDate = '';
            $whereMainDocDate = " AND TO_DATE(t0.\"DocDate\") BETWEEN {$hanaDateIni} AND {$hanaDateFin} ";
            $orderBySql = ' ORDER BY A0."Fecha" ASC, A0."FolioRemision" ASC ';
        }

        $sql = "
            SELECT *
            FROM (
                SELECT
                    'VENTA' AS \"Venta\",
                    t6.\"Almacen\",
                    t0.\"U_FolioInterno\",
                    t0.\"DocNum\" AS \"FolioRemision\",
                    TO_VARCHAR(t0.\"DocDate\", 'YYYY-MM-DD') AS \"Fecha\",
                    TO_VARCHAR(t0.\"CreateDate\", 'YYYY-MM-DD') AS \"FechaCreacion\",
                    t0.\"CreateTS\" AS \"HoraReg\",
                    'ConFA' AS \"Estatus\",
                    T25.\"PymntGroup\",
                    t6.\"Proyecto\" AS \"CveObra\",
                    t0.\"CardName\" AS \"Cliente\",
                    IFNULL(t7.\"BlockS\", '') AS \"Destino\",
                    IFNULL(t8.\"ExtEmpNo\", '') AS \"CveVend\",
                    t2.\"SlpName\" AS \"Vendedor\",
                    t0.\"Comments\" AS \"ObservacionRemi\",
                    T1.\"ItemCode\" AS \"FolioArticulo\",
                    T1.\"Dscription\" AS \"Descripcion\",
                    t4.\"QryGroup12\" AS \"Concreto\",
                    T1.\"Quantity\" AS \"Cantidad\",
                    T1.\"UomCode\" AS \"Unidad\",
                    T1.\"PriceBefDi\" AS \"PrecioUnitario\",
                    T1.\"DiscPrcnt\" AS \"Descuento\",
                    T1.\"Price\" AS \"PrecioUniFinal\",
                    T1.\"LineTotal\" AS \"Total\",
                    IFNULL(t9.\"Total\", 0) * -1 AS \"Costo\",
                    T10.\"PrcCode\" AS \"FolioEquipo\",
                    T10.\"PrcName\" AS \"NombreEquipo\",
                    IFNULL(t22.\"lastName\", '') || ' ' || IFNULL(t22.\"middleName\", '') || ' ' || IFNULL(t22.\"firstName\", '') AS \"Chofer\",
                    IFNULL(t20.\"Cant\", 0) AS \"CantCemento\",
                    t11.\"DocNum\" AS \"FolioFactura\",
                    TO_VARCHAR(t11.\"FechaF\", 'YYYY-MM-DD') AS \"FechaFactura\",
                    t12.\"DocNum\" AS \"FolioPedido\",
                    TO_VARCHAR(t12.\"DocDate\", 'YYYY-MM-DD') AS \"FechaPedido\",
                    IFNULL(t12.\"Comments\", '') AS \"ObservacionePedido\",
                    t14.\"U_NAME\" AS \"Capturo\",
                    CASE WHEN t13.\"BaseEntry\" IS NOT NULL THEN 'Cancelado' ELSE '' END AS \"Cancelado\",
                    TO_VARCHAR(t13.\"DocDate\", 'YYYY-MM-DD') AS \"FechaCancel\",
                    IFNULL(t12.\"Comments\", '') AS \"RazonCancel\",
                    t0.\"U_DocEntryOF\",
                    TO_VARCHAR(t24.\"FechaPago\", 'YYYY-MM-DD') AS \"FechaPago\",
                    t24.\"FolioPago\",
                    IFNULL(t24.\"TipoCierre\", 'Pendiente') AS \"TipoCierre\"
                FROM \"ODLN\" T0
                INNER JOIN \"DLN1\" T1 ON T0.\"DocEntry\" = T1.\"DocEntry\"
                INNER JOIN (
                    SELECT \"DocEntry\", MAX(\"Project\") AS \"Proyecto\", MAX(\"WhsCode\") AS \"Almacen\"
                    FROM \"DLN1\"
                    GROUP BY \"DocEntry\"
                ) t6 ON t6.\"DocEntry\" = t0.\"DocEntry\"
                INNER JOIN \"OSLP\" T2 ON T0.\"SlpCode\" = T2.\"SlpCode\"
                INNER JOIN \"OITM\" t4 ON t4.\"ItemCode\" = t1.\"ItemCode\"
                INNER JOIN \"OBPL\" t5 ON t5.\"BPLId\" = t0.\"BPLId\"
                LEFT JOIN \"DLN12\" t7 ON t7.\"DocEntry\" = t0.\"DocEntry\"
                LEFT JOIN \"OHEM\" t8 ON t8.\"salesPrson\" = t2.\"SlpCode\"
                LEFT JOIN \"OPRC\" T10 ON T10.\"PrcCode\" = t0.\"U_ActivoF\"
                LEFT JOIN \"OHEM\" t22 ON t22.\"empID\" = t0.\"U_Chofer\"
                LEFT JOIN \"OCTG\" T25 ON T25.\"GroupNum\" = T0.\"GroupNum\"
                LEFT JOIN (
                    SELECT b1.\"BaseEntry\", MAX(b0.\"DocNum\") AS \"DocNum\", MAX(b0.\"DocDate\") AS \"FechaF\"
                    FROM \"OINV\" b0
                    INNER JOIN \"INV1\" b1 ON b0.\"DocEntry\" = b1.\"DocEntry\" AND b1.\"BaseType\" = 15
                    WHERE b0.\"CANCELED\" = 'N'
                    GROUP BY b1.\"BaseEntry\"
                ) t11 ON t11.\"BaseEntry\" = t0.\"DocEntry\"
                LEFT JOIN \"ORDR\" t12 ON T1.\"BaseEntry\" = T12.\"DocEntry\"
                LEFT JOIN (
                    SELECT b1.\"BaseEntry\", b0.\"Comments\", b0.\"DocDate\"
                    FROM \"ODLN\" b0
                    INNER JOIN \"DLN1\" b1 ON b0.\"DocEntry\" = b1.\"DocEntry\"
                    WHERE b1.\"BaseType\" = 15
                    GROUP BY b1.\"BaseEntry\", b0.\"Comments\", b0.\"DocDate\"
                ) t13 ON t13.\"BaseEntry\" = t0.\"DocEntry\"
                LEFT JOIN \"OUSR\" t14 ON t14.\"USERID\" = t0.\"UserSign\"
                LEFT JOIN (
                    SELECT t1.\"BaseEntry\", t5.\"ItemCode\", SUM(t4.\"OutQty\") AS \"Cant\", SUM(t4.\"TransValue\") * -1 AS \"Total\"
                    FROM \"OIGE\" t0
                    INNER JOIN \"IGE1\" t1 ON t0.\"DocEntry\" = t1.\"DocEntry\"
                    INNER JOIN \"OITM\" t2 ON t2.\"ItemCode\" = t1.\"ItemCode\"
                    INNER JOIN \"OITB\" t3 ON t3.\"ItmsGrpCod\" = t2.\"ItmsGrpCod\"
                    INNER JOIN \"OINM\" t4 ON t4.\"DocLineNum\" = t1.\"LineNum\" AND t4.\"CreatedBy\" = t1.\"DocEntry\"
                        AND t4.\"TransType\" = t0.\"ObjType\"
                    INNER JOIN \"OWOR\" t5 ON t5.\"DocEntry\" = t1.\"BaseEntry\"
                    WHERE UPPER(t3.\"ItmsGrpNam\") LIKE '%CEMEN%' AND t1.\"BaseType\" = '202'
                    GROUP BY t5.\"ItemCode\", t1.\"BaseEntry\"
                ) t20 ON t20.\"BaseEntry\" = t0.\"U_DocEntryOF\"
                LEFT JOIN (
                    SELECT t0.\"CreatedBy\" AS \"DocEntry\", t0.\"DocLineNum\" AS \"SLineNum\", SUM(\"TransValue\") AS \"Total\"
                    FROM \"OINM\" t0
                    WHERE t0.\"TransType\" = 15
                    GROUP BY t0.\"CreatedBy\", t0.\"DocLineNum\"
                ) t9 ON t9.\"DocEntry\" = t0.\"DocEntry\" AND t1.\"LineNum\" = t9.\"SLineNum\"
                {$joinPermOdln}
                {$joinTypeT24} (
                    SELECT
                        x24.\"DocEntry\",
                        x24.\"Tipo\",
                        MAX(x24.\"FechaPago\") AS \"FechaPago\",
                        MAX(x24.\"FolioPago\") AS \"FolioPago\",
                        MAX(x24.\"TipoCierre\") AS \"TipoCierre\"
                    FROM (
                        SELECT t3.\"BaseEntry\" AS \"DocEntry\", '15' AS \"Tipo\", MAX(t0.\"DocDate\") AS \"FechaPago\", MAX(t0.\"DocNum\") AS \"FolioPago\", 'Pago' AS \"TipoCierre\"
                        FROM \"ORCT\" t0
                        INNER JOIN \"RCT2\" t1 ON t0.\"DocEntry\" = t1.\"DocNum\" AND t1.\"InvType\" = 13
                        INNER JOIN \"OINV\" t2 ON t2.\"DocEntry\" = t1.\"DocEntry\"
                        INNER JOIN \"INV1\" t3 ON t3.\"DocEntry\" = t2.\"DocEntry\" AND t3.\"BaseType\" = '15'
                        WHERE t0.\"Canceled\" = 'N' AND t2.\"DocStatus\" = 'C' {$filterOrctDate}
                        GROUP BY t3.\"BaseEntry\"
                        UNION ALL
                        SELECT t2.\"DocEntry\", '1' AS \"Tipo\", MAX(t0.\"DocDate\") AS \"FechaPago\", MAX(t0.\"DocNum\") AS \"FolioPago\", 'Pago' AS \"TipoCierre\"
                        FROM \"ORCT\" t0
                        INNER JOIN \"RCT2\" t1 ON t0.\"DocEntry\" = t1.\"DocNum\" AND t1.\"InvType\" = 13
                        INNER JOIN \"OINV\" t2 ON t2.\"DocEntry\" = t1.\"DocEntry\"
                        INNER JOIN \"INV1\" t3 ON t3.\"DocEntry\" = t2.\"DocEntry\" AND t3.\"BaseType\" <> '15'
                        WHERE t0.\"Canceled\" = 'N' AND t2.\"DocStatus\" = 'C' {$filterOrctDate}
                        GROUP BY t2.\"DocEntry\"
                        UNION ALL
                        SELECT
                            CASE WHEN t3.\"BaseType\" = '15' THEN t3.\"BaseEntry\" ELSE t3.\"DocEntry\" END AS \"DocEntry\",
                            CASE WHEN t3.\"BaseType\" = '15' THEN '15' ELSE '1' END AS \"Tipo\",
                            MAX(t2.\"DocDate\") AS \"FechaPago\",
                            MAX(t2.\"DocNum\") AS \"FolioPago\",
                            'Anticipo' AS \"TipoCierre\"
                        FROM \"OINV\" t2
                        INNER JOIN \"INV1\" t3 ON t3.\"DocEntry\" = t2.\"DocEntry\"
                        LEFT JOIN \"RCT2\" t4 ON t4.\"DocEntry\" = t2.\"DocEntry\" AND t4.\"InvType\" = 13
                        WHERE t2.\"CANCELED\" = 'N' AND t2.\"DocStatus\" = 'C' AND IFNULL(t4.\"DocEntry\", 0) = 0 {$filterOinvDate}
                        GROUP BY
                            CASE WHEN t3.\"BaseType\" = '15' THEN t3.\"BaseEntry\" ELSE t3.\"DocEntry\" END,
                            CASE WHEN t3.\"BaseType\" = '15' THEN '15' ELSE '1' END
                        UNION ALL
                        SELECT
                            t0.\"DocEntry\", '15' AS \"Tipo\", MAX(t0.\"DocDate\") AS \"FechaPago\", MAX(t0.\"DocNum\") AS \"FolioPago\", 'RemisionCierre' AS \"TipoCierre\"
                        FROM \"ODLN\" t0
                        INNER JOIN \"DLN1\" t1 ON t0.\"DocEntry\" = t1.\"DocEntry\" AND t1.\"BaseType\" <> '13'
                        LEFT JOIN \"INV1\" t2 ON t2.\"BaseEntry\" = t0.\"DocEntry\" AND t2.\"BaseType\" = t0.\"ObjType\"
                        WHERE t0.\"DocStatus\" = 'C' AND IFNULL(t2.\"DocEntry\", 0) = 0 {$filterOdlnCloseDate}
                        GROUP BY t0.\"DocEntry\"
                    ) x24
                    GROUP BY x24.\"DocEntry\", x24.\"Tipo\"
                ) t24 ON (t24.\"DocEntry\" = t0.\"DocEntry\" AND t1.\"BaseType\" <> '13' AND t24.\"Tipo\" = '15')
                      OR (t24.\"DocEntry\" = t1.\"BaseEntry\" AND t1.\"BaseType\" = '13' AND t24.\"Tipo\" = '1')
                WHERE T0.\"U_TipoVenta\" = 'C'
                  {$whereMainDocDate}
                  AND t0.\"CANCELED\" = 'N'
                  {$whereBpl}
                  {$whereClientOdln}

                UNION ALL

                SELECT
                    'SIN FACTURA' AS \"Venta\",
                    T1.\"FromWhsCod\" AS \"Almacen\",
                    t0.\"U_FolioInterno\",
                    t0.\"DocNum\" AS \"FolioRemision\",
                    TO_VARCHAR(t0.\"DocDate\", 'YYYY-MM-DD') AS \"Fecha\",
                    TO_VARCHAR(t0.\"CreateDate\", 'YYYY-MM-DD') AS \"FechaCreacion\",
                    t0.\"CreateTS\" AS \"HoraReg\",
                    'ConFA' AS \"Estatus\",
                    T25.\"PymntGroup\",
                    t6.\"Proyecto\" AS \"CveObra\",
                    t0.\"CardName\" AS \"Cliente\",
                    IFNULL(t7.\"BlockS\", '') AS \"Destino\",
                    IFNULL(t8.\"ExtEmpNo\", '') AS \"CveVend\",
                    t2.\"SlpName\" AS \"Vendedor\",
                    t0.\"JrnlMemo\" AS \"ObservacionRemi\",
                    T1.\"ItemCode\" AS \"FolioArticulo\",
                    T1.\"Dscription\" AS \"Descripcion\",
                    t4.\"QryGroup12\" AS \"Concreto\",
                    T1.\"Quantity\" AS \"Cantidad\",
                    T1.\"UomCode\" AS \"Unidad\",
                    T26.\"PriceBefDi\" AS \"PrecioUnitario\",
                    T26.\"DiscPrcnt\" AS \"Descuento\",
                    T26.\"Price\" AS \"PrecioUniFinal\",
                    IFNULL(T26.\"Price\", 0) * IFNULL(T1.\"Quantity\", 0) AS \"Total\",
                    IFNULL(t9.\"Total\", 0) AS \"Costo\",
                    T10.\"PrcCode\" AS \"FolioEquipo\",
                    T10.\"PrcName\" AS \"NombreEquipo\",
                    IFNULL(t22.\"lastName\", '') || ' ' || IFNULL(t22.\"middleName\", '') || ' ' || IFNULL(t22.\"firstName\", '') AS \"Chofer\",
                    IFNULL(t20.\"Cant\", 0) AS \"CantCemento\",
                    t11.\"DocNum\" AS \"FolioFactura\",
                    TO_VARCHAR(t11.\"FechaF\", 'YYYY-MM-DD') AS \"FechaFactura\",
                    t21.\"DocNum\" AS \"FolioPedido\",
                    TO_VARCHAR(t21.\"DocDate\", 'YYYY-MM-DD') AS \"FechaPedido\",
                    IFNULL(t21.\"Comments\", '') AS \"ObservacionePedido\",
                    t14.\"U_NAME\" AS \"Capturo\",
                    CASE WHEN t13.\"BaseEntry\" IS NOT NULL THEN 'Cancelado' ELSE '' END AS \"Cancelado\",
                    TO_VARCHAR(t13.\"DocDate\", 'YYYY-MM-DD') AS \"FechaCancel\",
                    IFNULL(t12.\"Comments\", '') AS \"RazonCancel\",
                    t0.\"U_DocEntryOF\",
                    TO_VARCHAR(t24.\"FechaPago\", 'YYYY-MM-DD') AS \"FechaPago\",
                    t24.\"FolioPago\",
                    CASE WHEN t24.\"FolioPago\" IS NOT NULL THEN 'Efectivo' ELSE 'Pendiente' END AS \"TipoCierre\"
                FROM \"OWTR\" T0
                INNER JOIN \"WTR1\" T1 ON T0.\"DocEntry\" = T1.\"DocEntry\"
                INNER JOIN (
                    SELECT \"DocEntry\", MAX(\"Project\") AS \"Proyecto\", MAX(\"WhsCode\") AS \"Almacen\"
                    FROM \"WTR1\"
                    GROUP BY \"DocEntry\"
                ) t6 ON t6.\"DocEntry\" = t0.\"DocEntry\"
                INNER JOIN \"ORDR\" t21 ON t21.\"DocEntry\" = t0.\"U_DocEntryOV\"
                LEFT JOIN \"RDR1\" t26 ON t26.\"DocEntry\" = t21.\"DocEntry\" AND t26.\"LineNum\" = t1.\"U_LineNumRel\"
                INNER JOIN \"OSLP\" T2 ON t21.\"SlpCode\" = T2.\"SlpCode\"
                INNER JOIN \"OITM\" t4 ON t4.\"ItemCode\" = t1.\"ItemCode\"
                INNER JOIN \"OBPL\" t5 ON t5.\"BPLId\" = t0.\"BPLId\"
                LEFT JOIN \"WTR12\" t7 ON t7.\"DocEntry\" = t21.\"DocEntry\"
                LEFT JOIN \"OHEM\" t8 ON t8.\"salesPrson\" = t2.\"SlpCode\"
                LEFT JOIN \"OPRC\" T10 ON T10.\"PrcCode\" = t0.\"U_ActivoF\"
                LEFT JOIN \"OHEM\" t22 ON t22.\"empID\" = t0.\"U_Chofer\"
                LEFT JOIN \"OCTG\" T25 ON T25.\"GroupNum\" = t21.\"GroupNum\"
                LEFT JOIN (
                    SELECT b1.\"BaseEntry\", MAX(b0.\"DocNum\") AS \"DocNum\", MAX(b0.\"DocDate\") AS \"FechaF\"
                    FROM \"OINV\" b0
                    INNER JOIN \"INV1\" b1 ON b0.\"DocEntry\" = b1.\"DocEntry\" AND b1.\"BaseType\" = 15
                    WHERE b0.\"CANCELED\" = 'N'
                    GROUP BY b1.\"BaseEntry\"
                ) t11 ON t11.\"BaseEntry\" = t0.\"DocEntry\"
                LEFT JOIN \"ORDR\" t12 ON T1.\"BaseEntry\" = T12.\"DocEntry\"
                LEFT JOIN (
                    SELECT b1.\"BaseEntry\", b0.\"Comments\", b0.\"DocDate\"
                    FROM \"ODLN\" b0
                    INNER JOIN \"DLN1\" b1 ON b0.\"DocEntry\" = b1.\"DocEntry\"
                    WHERE b1.\"BaseType\" = 15
                    GROUP BY b1.\"BaseEntry\", b0.\"Comments\", b0.\"DocDate\"
                ) t13 ON t13.\"BaseEntry\" = t0.\"DocEntry\"
                LEFT JOIN \"OUSR\" t14 ON t14.\"USERID\" = t0.\"UserSign\"
                LEFT JOIN (
                    SELECT t1.\"BaseEntry\", t5.\"ItemCode\", SUM(t4.\"OutQty\") AS \"Cant\", SUM(t4.\"TransValue\") * -1 AS \"Total\"
                    FROM \"OIGE\" t0
                    INNER JOIN \"IGE1\" t1 ON t0.\"DocEntry\" = t1.\"DocEntry\"
                    INNER JOIN \"OITM\" t2 ON t2.\"ItemCode\" = t1.\"ItemCode\"
                    INNER JOIN \"OITB\" t3 ON t3.\"ItmsGrpCod\" = t2.\"ItmsGrpCod\"
                    INNER JOIN \"OINM\" t4 ON t4.\"DocLineNum\" = t1.\"LineNum\" AND t4.\"CreatedBy\" = t1.\"DocEntry\"
                        AND t4.\"TransType\" = t0.\"ObjType\"
                    INNER JOIN \"OWOR\" t5 ON t5.\"DocEntry\" = t1.\"BaseEntry\"
                    WHERE UPPER(t3.\"ItmsGrpNam\") LIKE '%CEMEN%' AND t1.\"BaseType\" = '202'
                    GROUP BY t5.\"ItemCode\", t1.\"BaseEntry\"
                ) t20 ON t20.\"BaseEntry\" = t0.\"U_DocEntryOF\"
                LEFT JOIN (
                    SELECT t0.\"CreatedBy\" AS \"DocEntry\", t0.\"DocLineNum\" AS \"SLineNum\", SUM(\"TransValue\" * -1) AS \"Total\"
                    FROM \"OINM\" t0
                    WHERE t0.\"TransType\" = 67 AND t0.\"OutQty\" > 0
                    GROUP BY t0.\"CreatedBy\", t0.\"DocLineNum\"
                ) t9 ON t9.\"DocEntry\" = t0.\"DocEntry\" AND t1.\"LineNum\" = t9.\"SLineNum\"
                {$joinPermOwtr}
                {$joinTypeT24} (
                    SELECT \"U_DocEntryOV\", MAX(\"RefDate\") AS \"FechaPago\", MAX(\"TransId\") AS \"FolioPago\"
                    FROM \"OJDT\"
                    WHERE \"U_DocEntryOV\" IS NOT NULL
                    {$filterOjdtDate}
                    GROUP BY \"U_DocEntryOV\"
                ) t24 ON t24.\"U_DocEntryOV\" = t0.\"U_DocEntryOV\"
                WHERE T0.\"U_TipoVenta\" <> 'C'
                  {$whereMainDocDate}
                  AND t0.\"CANCELED\" = 'N'
                  {$whereBpl}
                  {$whereClientOwtr}
            ) A0
            {$orderBySql}
        ";

        $rs = @odbc_exec($conn, $sql);
        if (!$rs) {
            $err = odbc_errormsg($conn);
            odbc_close($conn);
            throw new Exception('Error SQL HANA: ' . $this->toUtf8($err));
        }

        $rows = [];
        $totalVenta = 0.0;
        $totalCosto = 0.0;
        $totalCemento = 0.0;

        while ($r = odbc_fetch_array($rs)) {
            $venta = trim($this->toUtf8($r['Venta'] ?? 'VENTA'));
            $concreto = trim($this->toUtf8($r['Concreto'] ?? 'N'));
            $cliente = trim($this->toUtf8($r['Cliente'] ?? ''));
            $folioRem = trim($this->toUtf8($r['FolioRemision'] ?? ''));
            $folioArt = trim($this->toUtf8($r['FolioArticulo'] ?? ''));
            $desc = trim($this->toUtf8($r['Descripcion'] ?? ''));
            $vendedor = trim($this->toUtf8($r['Vendedor'] ?? ''));
            $chofer = trim($this->toUtf8($r['Chofer'] ?? ''));
            $equipo = trim($this->toUtf8($r['NombreEquipo'] ?? ''));
            $folioFac = trim($this->toUtf8($r['FolioFactura'] ?? ''));
            $folioPed = trim($this->toUtf8($r['FolioPedido'] ?? ''));
            $tipoCierre = trim($this->toUtf8($r['TipoCierre'] ?? ''));

            if ($tipoVenta !== 'TODOS' && strtoupper($venta) !== $tipoVenta) {
                continue;
            }
            if ($soloConcreto === 'Y' && strtoupper($concreto) !== 'Y') {
                continue;
            }
            if ($filtroTexto !== '') {
                $needle = mb_strtoupper($filtroTexto);
                $haystack = mb_strtoupper("{$cliente} {$folioRem} {$folioArt} {$desc} {$vendedor} {$chofer} {$equipo} {$folioFac} {$folioPed}");
                if (mb_strpos($haystack, $needle) === false) {
                    continue;
                }
            }

            $cant = round((float) ($r['Cantidad'] ?? 0), 2);
            $precioUnit = round((float) ($r['PrecioUnitario'] ?? 0), 2);
            $descPct = round((float) ($r['Descuento'] ?? 0), 2);
            $precioFinal = round((float) ($r['PrecioUniFinal'] ?? 0), 2);
            $total = round((float) ($r['Total'] ?? 0), 2);
            $costo = round((float) ($r['Costo'] ?? 0), 2);
            $utilidad = round($total - $costo, 2);
            $cantCem = round((float) ($r['CantCemento'] ?? 0), 2);

            $totalVenta += $total;
            $totalCosto += $costo;
            $totalCemento += $cantCem;

            $rows[] = [
                'Venta' => $venta,
                'Almacen' => trim($this->toUtf8($r['Almacen'] ?? '')),
                'U_FolioInterno' => trim($this->toUtf8($r['U_FolioInterno'] ?? '')),
                'FolioRemision' => $folioRem,
                'Fecha' => trim($this->toUtf8($r['Fecha'] ?? '')),
                'FechaCreacion' => trim($this->toUtf8($r['FechaCreacion'] ?? '')),
                'HoraReg' => trim($this->toUtf8($r['HoraReg'] ?? '')),
                'Estatus' => trim($this->toUtf8($r['Estatus'] ?? '')),
                'PymntGroup' => trim($this->toUtf8($r['PymntGroup'] ?? '')),
                'CveObra' => trim($this->toUtf8($r['CveObra'] ?? '')),
                'Cliente' => $cliente,
                'Destino' => trim($this->toUtf8($r['Destino'] ?? '')),
                'CveVend' => trim($this->toUtf8($r['CveVend'] ?? '')),
                'Vendedor' => $vendedor,
                'ObservacionRemi' => trim($this->toUtf8($r['ObservacionRemi'] ?? '')),
                'FolioArticulo' => $folioArt,
                'Descripcion' => $desc,
                'Concreto' => $concreto,
                'Cantidad' => $cant,
                'Unidad' => trim($this->toUtf8($r['Unidad'] ?? '')),
                'PrecioUnitario' => $precioUnit,
                'Descuento' => $descPct,
                'PrecioUniFinal' => $precioFinal,
                'Total' => $total,
                'Costo' => $costo,
                'Utilidad' => $utilidad,
                'FolioEquipo' => trim($this->toUtf8($r['FolioEquipo'] ?? '')),
                'NombreEquipo' => $equipo,
                'Chofer' => trim($chofer),
                'CantCemento' => $cantCem,
                'FolioFactura' => $folioFac,
                'FechaFactura' => trim($this->toUtf8($r['FechaFactura'] ?? '')),
                'FolioPedido' => $folioPed,
                'FechaPedido' => trim($this->toUtf8($r['FechaPedido'] ?? '')),
                'ObservacionePedido' => trim($this->toUtf8($r['ObservacionePedido'] ?? '')),
                'Capturo' => trim($this->toUtf8($r['Capturo'] ?? '')),
                'Cancelado' => trim($this->toUtf8($r['Cancelado'] ?? '')),
                'FechaCancel' => trim($this->toUtf8($r['FechaCancel'] ?? '')),
                'RazonCancel' => trim($this->toUtf8($r['RazonCancel'] ?? '')),
                'U_DocEntryOF' => trim($this->toUtf8($r['U_DocEntryOF'] ?? '')),
                'FechaPago' => trim($this->toUtf8($r['FechaPago'] ?? '')),
                'FolioPago' => trim($this->toUtf8($r['FolioPago'] ?? '')),
                'TipoCierre' => $tipoCierre,
            ];
        }

        odbc_free_result($rs);
        odbc_close($conn);

        $utilidadBruta = round($totalVenta - $totalCosto, 2);
        $margenPct = $totalVenta > 0.005 ? round(($utilidadBruta / $totalVenta) * 100, 2) : 0.0;

        return [
            'fechaIni' => $fechaIni,
            'fechaFin' => $fechaFin,
            'tipoFecha' => $tipoFecha,
            'sucursalTexto' => $sucursalTexto,
            'kpis' => [
                'totalVenta' => round($totalVenta, 2),
                'totalCosto' => round($totalCosto, 2),
                'utilidadBruta' => $utilidadBruta,
                'margenPct' => $margenPct,
                'totalCemento' => round($totalCemento, 2),
                'totalRegistros' => count($rows),
            ],
            'rows' => $rows,
        ];
    }

    private function resolveSapUserIdForPermissions($conn, int $idEmpresa, int $idUser): int {
        try {
            $db = \Config\Database::connect();
            if (!$db->tableExists('user_sap_link')) {
                return 0;
            }

            $builder = $this->userSapLink->builder();
            $this->applyCompanyFilter($builder, 'user_sap_link', $idEmpresa);
            $link = $builder
                    ->where('iduser', $idUser)
                    ->where('deleted_at', null)
                    ->get()
                    ->getRowArray();

            if (!$link || empty($link['sapuser'])) {
                return 0;
            }

            $sapUser = trim((string) $link['sapuser']);
            $uid = 0;

            if (is_numeric($sapUser)) {
                $uid = (int) $sapUser;
            } else {
                $codeClean = str_replace("'", "''", $sapUser);
                $rs = @odbc_exec($conn, "SELECT \"USERID\" FROM \"OUSR\" WHERE UPPER(\"USER_CODE\") = UPPER('{$codeClean}') LIMIT 1");
                if ($rs && ($row = odbc_fetch_array($rs))) {
                    $uid = (int) ($row['USERID'] ?? 0);
                    odbc_free_result($rs);
                }
            }

            if ($uid > 0) {
                $rsChk = @odbc_exec($conn, "SELECT COUNT(*) AS \"Cnt\" FROM \"QUA_PermisosWhsUser\" WHERE \"userId\" = {$uid}");
                if ($rsChk && ($r = odbc_fetch_array($rsChk))) {
                    $cnt = (int) ($r['Cnt'] ?? 0);
                    odbc_free_result($rsChk);
                    return $cnt > 0 ? $uid : 0;
                }
            }
        } catch (Throwable $ignore) {
            
        }

        return 0;
    }

    private function getAllowedSAPBranches(int $idUser, int $idEmpresa): array {
        $db = \Config\Database::connect();
        $allowedBpl = [];

        if ($db->tableExists('usuarios_sucursal') && $db->tableExists('link_sap_branchoffice')) {
            $userBranches = $db->table('usuarios_sucursal')
                    ->select('idSucursal')
                    ->where('idUsuario', $idUser)
                    ->where('status', 'on')
                    ->get()
                    ->getResultArray();

            if (!empty($userBranches)) {
                $branchIds = array_column($userBranches, 'idSucursal');
                $enlBuilder = $this->linkSapBranchOffice->builder();
                $this->applyCompanyFilter($enlBuilder, 'link_sap_branchoffice', $idEmpresa);
                $links = $enlBuilder
                        ->whereIn('idBranchOffice', $branchIds)
                        ->where('deleted_at', null)
                        ->get()
                        ->getResultArray();

                foreach ($links as $l) {
                    if (!empty($l['idBranchOfficeSAP'])) {
                        $allowedBpl[] = (int) $l['idBranchOfficeSAP'];
                    }
                }
            }
        }

        $branches = [];
        try {
            $conn = $this->connectODBC($idEmpresa);
            $where = ' WHERE "Disabled" = \'N\' ';
            if (!empty($allowedBpl)) {
                $where .= ' AND "BPLId" IN (' . implode(',', array_unique($allowedBpl)) . ') ';
            }

            $rs = @odbc_exec($conn, 'SELECT "BPLId", "BPLName" FROM "OBPL" ' . $where . ' ORDER BY "BPLId" ASC');
            if ($rs) {
                while ($row = odbc_fetch_array($rs)) {
                    $id = (int) $row['BPLId'];
                    $name = trim($this->toUtf8($row['BPLName'] ?? ''));
                    $branches[] = [
                        'bplId' => $id,
                        'text' => "{$id} - {$name}",
                    ];
                }
                odbc_free_result($rs);
            }
            odbc_close($conn);
        } catch (Throwable $ignore) {
            
        }

        return $branches;
    }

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

    private function prepararImagenTCPDF(array $rutasRelativas, string $cacheKey): string {
        foreach ($rutasRelativas as $rel) {
            $full = ROOTPATH . ltrim($rel, '/');
            if (!is_file($full)) {
                continue;
            }
            if (extension_loaded('gd') && strtolower(pathinfo($full, PATHINFO_EXTENSION)) === 'png') {
                $tmpDir = WRITEPATH . 'cache/tcpdf_img/';
                if (!is_dir($tmpDir)) {
                    @mkdir($tmpDir, 0775, true);
                }
                $dest = $tmpDir . $cacheKey . '.jpg';
                $img = @imagecreatefrompng($full);
                if ($img) {
                    $w = imagesx($img);
                    $h = imagesy($img);
                    $bg = imagecreatetruecolor($w, $h);
                    imagefill($bg, 0, 0, imagecolorallocate($bg, 255, 255, 255));
                    imagecopy($bg, $img, 0, 0, 0, 0, $w, $h);
                    imagejpeg($bg, $dest, 92);
                    imagedestroy($img);
                    imagedestroy($bg);
                    return $dest;
                }
            }
            return $full;
        }
        return '';
    }

    private function sanitizeDate(string $date, string $default): string {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? $date : $default;
    }

    private function fmt($num): string {
        return number_format((float) $num, 2, '.', ',');
    }

    private function escPdf(string $text): string {
        return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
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
