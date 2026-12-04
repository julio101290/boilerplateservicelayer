<?php

namespace julio101290\boilerplateservicelayer\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddDiscountAuthToSalesOrdersSAP extends Migration
{
    public function up()
    {
        if (!$this->db->tableExists('sales_orders_sap')) {
            return;
        }

        $fieldsToAdd = [];

        if (!$this->db->fieldExists('auth_required', 'sales_orders_sap')) {
            $fieldsToAdd['auth_required'] = [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'default'    => 0,
                'null'       => false,
                'after'      => 'status',
            ];
        }

        if (!$this->db->fieldExists('auth_whs_code', 'sales_orders_sap')) {
            $fieldsToAdd['auth_whs_code'] = [
                'type'       => 'VARCHAR',
                'constraint' => 30,
                'null'       => true,
                'after'      => 'auth_required',
            ];
        }

        if (!$this->db->fieldExists('auth_max_allowed', 'sales_orders_sap')) {
            $fieldsToAdd['auth_max_allowed'] = [
                'type'       => 'DECIMAL',
                'constraint' => '10,4',
                'null'       => true,
                'after'      => 'auth_whs_code',
            ];
        }

        if (!$this->db->fieldExists('auth_max_applied', 'sales_orders_sap')) {
            $fieldsToAdd['auth_max_applied'] = [
                'type'       => 'DECIMAL',
                'constraint' => '10,4',
                'null'       => true,
                'after'      => 'auth_max_allowed',
            ];
        }

        if (!$this->db->fieldExists('authorized_by', 'sales_orders_sap')) {
            $fieldsToAdd['authorized_by'] = [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => true,
                'after'      => 'auth_max_applied',
            ];
        }

        if (!$this->db->fieldExists('authorized_by_name', 'sales_orders_sap')) {
            $fieldsToAdd['authorized_by_name'] = [
                'type'       => 'VARCHAR',
                'constraint' => 150,
                'null'       => true,
                'after'      => 'authorized_by',
            ];
        }

        if (!$this->db->fieldExists('authorized_at', 'sales_orders_sap')) {
            $fieldsToAdd['authorized_at'] = [
                'type' => 'DATETIME',
                'null' => true,
                'after' => 'authorized_by_name',
            ];
        }

        if (!$this->db->fieldExists('auth_notes', 'sales_orders_sap')) {
            $fieldsToAdd['auth_notes'] = [
                'type' => 'TEXT',
                'null' => true,
                'after' => 'authorized_at',
            ];
        }

        if (!empty($fieldsToAdd)) {
            $this->forge->addColumn('sales_orders_sap', $fieldsToAdd);
        }
    }

    public function down()
    {
        if (!$this->db->tableExists('sales_orders_sap')) {
            return;
        }

        $cols = [
            'auth_required',
            'auth_whs_code',
            'auth_max_allowed',
            'auth_max_applied',
            'authorized_by',
            'authorized_by_name',
            'authorized_at',
            'auth_notes',
        ];

        foreach ($cols as $col) {
            if ($this->db->fieldExists($col, 'sales_orders_sap')) {
                $this->forge->dropColumn('sales_orders_sap', $col);
            }
        }
    }
}