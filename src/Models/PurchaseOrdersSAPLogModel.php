<?php

namespace julio101290\boilerplateservicelayer\Models;

use CodeIgniter\Model;

class PurchaseOrdersSAPLogModel extends Model {

    protected $table = 'purchase_orders_sap_logs';
    protected $primaryKey = 'id';
    protected $useAutoIncrement = true;
    protected $returnType = 'array';
    protected $useSoftDeletes = false;
    protected $allowedFields = [
        'idOrder',
        'uuidOrder',
        'idEmpresa',
        'sapDocEntry',
        'sapDocNum',
        'action',
        'description',
        'changes_json',
        'payload_json',
        'user_id',
        'username',
        'ip_address',
        'created_at',
    ];
    protected $useTimestamps = false;

    public function record(array $data): bool {
        $request = service('request');
        $currentUser = function_exists('user') ? user() : null;

        $row = [
            'idOrder' => (int) ($data['idOrder'] ?? 0),
            'uuidOrder' => $data['uuidOrder'] ?? null,
            'idEmpresa' => (int) ($data['idEmpresa'] ?? 1),
            'sapDocEntry' => (int) ($data['sapDocEntry'] ?? 0),
            'sapDocNum' => (int) ($data['sapDocNum'] ?? 0),
            'action' => strtoupper(trim((string) ($data['action'] ?? 'INFO'))),
            'description' => (string) ($data['description'] ?? ''),
            'changes_json' => isset($data['changes']) ? json_encode($data['changes'], JSON_UNESCAPED_UNICODE) : null,
            'payload_json' => isset($data['payload']) ? json_encode($data['payload'], JSON_UNESCAPED_UNICODE) : null,
            'user_id' => $currentUser ? (int) ($currentUser->id ?? 0) : null,
            'username' => $currentUser ? (string) ($currentUser->username ?? '') : 'system',
            'ip_address' => $request ? (string) $request->getIPAddress() : '',
            'created_at' => date('Y-m-d H:i:s'),
        ];

        return (bool) $this->insert($row);
    }
}