<?php

namespace julio101290\boilerplateservicelayer\Models;

use CodeIgniter\Model;

class InvoicesSAPLogModel extends Model
{
    protected $table            = 'invoices_sap_logs';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;

    protected $allowedFields = [
        'idInvoice',
        'uuidInvoice',
        'sapObjType',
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

    public function record(array $data): void
    {
        $request = service('request');

        $this->insert([
            'idInvoice'    => (int) ($data['idInvoice'] ?? 0),
            'uuidInvoice'  => $data['uuidInvoice'] ?? null,
            'sapObjType'   => !empty($data['sapObjType']) ? (int) $data['sapObjType'] : null,
            'sapDocEntry'  => !empty($data['sapDocEntry']) ? (int) $data['sapDocEntry'] : null,
            'sapDocNum'    => !empty($data['sapDocNum']) ? (int) $data['sapDocNum'] : null,
            'action'       => strtoupper((string) ($data['action'] ?? 'INFO')),
            'description'  => (string) ($data['description'] ?? ''),
            'changes_json' => isset($data['changes']) ? json_encode($data['changes'], JSON_UNESCAPED_UNICODE) : null,
            'payload_json' => isset($data['payload']) ? json_encode($data['payload'], JSON_UNESCAPED_UNICODE) : null,
            'user_id'      => $data['user_id'] ?? (function_exists('user') && user() ? (int) user()->id : null),
            'username'     => $data['username'] ?? (function_exists('user') && user() ? (string) user()->username : 'system'),
            'ip_address'   => $request ? $request->getIPAddress() : null,
            'created_at'   => date('Y-m-d H:i:s'),
        ]);
    }
}