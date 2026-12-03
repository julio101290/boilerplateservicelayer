<?php

namespace julio101290\boilerplateservicelayer\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateIncomingPaymentsSAP extends Migration
{
    public function up()
    {
        // =====================================================================
        // 1. TABLA PRINCIPAL: incoming_payments_sap (ORCT / IncomingPayments)
        // =====================================================================
        if (!$this->db->tableExists('incoming_payments_sap')) {
            $this->forge->addField([
                'id' => [
                    'type'           => 'BIGINT',
                    'unsigned'       => true,
                    'auto_increment' => true,
                ],
                'UUID' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 36,
                ],
                'idEmpresa' => [
                    'type'       => 'INT',
                    'unsigned'   => true,
                    'default'    => 1,
                ],
                'idSucursal' => [
                    'type'       => 'INT',
                    'unsigned'   => true,
                    'default'    => 0,
                ],
                'bplIdSAP' => [
                    'type'    => 'INT',
                    'default' => 0,
                ],
                'codigo' => [
                    'type'    => 'INT',
                    'default' => 0,
                ],
                // Tipo de pago SAP: rCustomer (Cliente), rSupplier (Proveedor), rAccount (Cuenta)
                'docType' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 20,
                    'default'    => 'rCustomer',
                ],
                'seriesSAP' => [
                    'type' => 'INT',
                    'null' => true,
                ],
                'seriesName' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 30,
                    'null'       => true,
                ],
                // Socio de Negocios
                'cardCode' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 50,
                    'null'       => true,
                ],
                'cardName' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 200,
                    'null'       => true,
                ],
                'rfc' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 30,
                    'null'       => true,
                ],
                'payToCode' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 100,
                    'null'       => true,
                ],
                'address' => [
                    'type' => 'TEXT',
                    'null' => true,
                ],
                'cntctCode' => [
                    'type' => 'INT',
                    'null' => true,
                ],
                // Fechas y referencias
                'fecha' => [
                    'type' => 'DATE',
                    'null' => true,
                ],
                'fechaVencimiento' => [
                    'type' => 'DATE',
                    'null' => true,
                ],
                'fechaDocumento' => [
                    'type' => 'DATE',
                    'null' => true,
                ],
                'counterReference' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 50,
                    'null'       => true,
                ],
                'docCurrency' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 10,
                    'default'    => 'MXP',
                ],
                'docRate' => [
                    'type'       => 'DECIMAL',
                    'constraint' => '18,6',
                    'default'    => 1.000000,
                ],
                // Pago a cuenta (sin documento base)
                'payOnAccount' => [
                    'type'       => 'TINYINT',
                    'constraint' => 1,
                    'default'    => 0,
                ],
                'onAccountSum' => [
                    'type'       => 'DECIMAL',
                    'constraint' => '18,2',
                    'default'    => 0.00,
                ],
                'controlAccount' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 50,
                    'null'       => true,
                ],
                // Medio de pago principal: TRANSFER | CASH | CHECK
                'paymentMean' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 20,
                    'default'    => 'TRANSFER',
                ],
                // Transferencia bancaria
                'transferAccount' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 50,
                    'null'       => true,
                ],
                'transferSum' => [
                    'type'       => 'DECIMAL',
                    'constraint' => '18,2',
                    'default'    => 0.00,
                ],
                'transferDate' => [
                    'type' => 'DATE',
                    'null' => true,
                ],
                'transferReference' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 100,
                    'null'       => true,
                ],
                // Efectivo
                'cashAccount' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 50,
                    'null'       => true,
                ],
                'cashSum' => [
                    'type'       => 'DECIMAL',
                    'constraint' => '18,2',
                    'default'    => 0.00,
                ],
                // Cheque (JSON de PaymentChecks)
                'checksJson' => [
                    'type' => 'LONGTEXT',
                    'null' => true,
                ],
                'checkSum' => [
                    'type'       => 'DECIMAL',
                    'constraint' => '18,2',
                    'default'    => 0.00,
                ],
                // Totales del pago
                'invoicesTotal' => [
                    'type'       => 'DECIMAL',
                    'constraint' => '18,2',
                    'default'    => 0.00,
                ],
                'totalPago' => [
                    'type'       => 'DECIMAL',
                    'constraint' => '18,2',
                    'default'    => 0.00,
                ],
                // Líneas JSON: PaymentInvoices (OINV/ODPI) o PaymentAccounts (rAccount)
                'invoicesJson' => [
                    'type' => 'LONGTEXT',
                    'null' => true,
                ],
                'accountsJson' => [
                    'type' => 'LONGTEXT',
                    'null' => true,
                ],
                // UDFs operativos de Pagos Recibidos
                'timbrar' => [
                    'type'       => 'CHAR',
                    'constraint' => 1,
                    'default'    => 'N',
                ],
                'fechaPago' => [
                    'type' => 'DATE',
                    'null' => true,
                ],
                'horaPago' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 20,
                    'null'       => true,
                ],
                'formaPagoSAT' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 10,
                    'default'    => '03',
                ],
                'pagoPesos' => [
                    'type'       => 'CHAR',
                    'constraint' => 1,
                    'default'    => 'N',
                ],
                'gloPaymentType' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 30,
                    'null'       => true,
                ],
                'gloCodeMov' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 60,
                    'null'       => true,
                ],
                'fzAuxiliar' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 60,
                    'null'       => true,
                ],
                // Datos bancarios ordenante / SPEI / Sustitución REP
                'rfcEmisorCtaOrd' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 20,
                    'null'       => true,
                ],
                'ctaOrdenante' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 60,
                    'null'       => true,
                ],
                'nomBancoOrdExt' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 150,
                    'null'       => true,
                ],
                'tipoCadPago' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 10,
                    'null'       => true,
                ],
                'certPago' => [
                    'type' => 'TEXT',
                    'null' => true,
                ],
                'cadPago' => [
                    'type' => 'TEXT',
                    'null' => true,
                ],
                'selloPago' => [
                    'type' => 'TEXT',
                    'null' => true,
                ],
                'tipoCanPago' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 10,
                    'null'       => true,
                ],
                'folioFiscalCan' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 100,
                    'null'       => true,
                ],
                // Comentarios
                'comentarios' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 254,
                    'null'       => true,
                ],
                'comentariosDiario' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 50,
                    'null'       => true,
                ],
                // Sincronización SAP y Timbrado REP
                'status' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 10,
                    'default'    => 'BOR',
                ],
                'sapSynced' => [
                    'type'       => 'TINYINT',
                    'constraint' => 1,
                    'default'    => 0,
                ],
                'sapDocEntry' => [
                    'type'    => 'INT',
                    'default' => 0,
                ],
                'sapDocNum' => [
                    'type'    => 'INT',
                    'default' => 0,
                ],
                'folioFiscal' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 64,
                    'null'       => true,
                ],
                'archivoXML' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 255,
                    'null'       => true,
                ],
                'archivoPDF' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 255,
                    'null'       => true,
                ],
                'errorTimbrado' => [
                    'type' => 'TEXT',
                    'null' => true,
                ],
                // Auditoría de usuario web
                'idUsuario' => [
                    'type'     => 'INT',
                    'unsigned' => true,
                    'default'  => 0,
                ],
                'nombreUsuario' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 120,
                    'null'       => true,
                ],
                'created_by' => [
                    'type'     => 'INT',
                    'unsigned' => true,
                    'null'     => true,
                ],
                'updated_by' => [
                    'type'     => 'INT',
                    'unsigned' => true,
                    'null'     => true,
                ],
                'created_at' => ['type' => 'DATETIME', 'null' => true],
                'updated_at' => ['type' => 'DATETIME', 'null' => true],
                'deleted_at' => ['type' => 'DATETIME', 'null' => true],
            ]);

            $this->forge->addKey('id', true);
            $this->forge->addUniqueKey('UUID');
            $this->forge->addKey(['idEmpresa', 'idSucursal']);
            $this->forge->addKey('cardCode');
            $this->forge->addKey('sapDocEntry');
            $this->forge->addKey('status');
            $this->forge->createTable('incoming_payments_sap', true);
        }

        // =====================================================================
        // 2. TABLA DE BITÁCORA: incoming_payments_sap_log
        // =====================================================================
        if (!$this->db->tableExists('incoming_payments_sap_log')) {
            $this->forge->addField([
                'id' => [
                    'type'           => 'BIGINT',
                    'unsigned'       => true,
                    'auto_increment' => true,
                ],
                'idPayment' => [
                    'type'     => 'BIGINT',
                    'unsigned' => true,
                ],
                'uuidPayment' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 36,
                    'null'       => true,
                ],
                'sapDocEntry' => [
                    'type' => 'INT',
                    'null' => true,
                ],
                'sapDocNum' => [
                    'type' => 'INT',
                    'null' => true,
                ],
                'action' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 30,
                ],
                'description' => [
                    'type' => 'TEXT',
                    'null' => true,
                ],
                'changes_json' => [
                    'type' => 'LONGTEXT',
                    'null' => true,
                ],
                'payload_json' => [
                    'type' => 'LONGTEXT',
                    'null' => true,
                ],
                'user_id' => [
                    'type'     => 'INT',
                    'unsigned' => true,
                    'null'     => true,
                ],
                'username' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 100,
                    'null'       => true,
                ],
                'ip_address' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 45,
                    'null'       => true,
                ],
                'created_at' => ['type' => 'DATETIME', 'null' => true],
            ]);

            $this->forge->addKey('id', true);
            $this->forge->addKey('idPayment');
            $this->forge->createTable('incoming_payments_sap_log', true);
        }
    }

    public function down()
    {
        $this->forge->dropTable('incoming_payments_sap_log', true);
        $this->forge->dropTable('incoming_payments_sap', true);
    }
}