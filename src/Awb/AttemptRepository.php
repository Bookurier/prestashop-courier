<?php

namespace Bookurier\Awb;

class AttemptRepository
{
    const TABLE = 'bookurier_awb_attempt';

    public function ensureTable()
    {
        if (!\Db::getInstance()->execute('CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . self::TABLE . '` (
            id_attempt INT UNSIGNED NOT NULL AUTO_INCREMENT,
            id_order INT UNSIGNED NOT NULL,
            courier VARCHAR(32) NOT NULL,
            delivery_type VARCHAR(16) NOT NULL,
            status VARCHAR(16) NOT NULL,
            message TEXT NULL,
            awb_code VARCHAR(64) NOT NULL DEFAULT \'\',
            id_employee INT UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id_attempt), KEY idx_order (id_order)
        ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4')) {
            throw new \RuntimeException('Could not prepare AWB attempt history.');
        }
    }

    public function lock($idOrder)
    {
        $this->ensureTable();
        if ((int) \Db::getInstance()->getValue("SELECT GET_LOCK('" . pSQL($this->lockName($idOrder)) . "', 0)", false) !== 1) {
            throw new \RuntimeException('AWB generation is already running for this order.');
        }
    }

    public function unlock($idOrder)
    {
        \Db::getInstance()->getValue("SELECT RELEASE_LOCK('" . pSQL($this->lockName($idOrder)) . "')", false);
    }

    private function lockName($idOrder)
    {
        return 'bookurier-awb-' . sha1(_DB_NAME_ . ':' . _DB_PREFIX_ . ':' . (int) $idOrder);
    }

    public function forOrder($idOrder)
    {
        $this->ensureTable();
        $rows = \Db::getInstance()->executeS('SELECT * FROM `' . _DB_PREFIX_ . self::TABLE . '` WHERE id_order = '
            . (int) $idOrder . ' ORDER BY id_attempt', true, false);
        if (!is_array($rows)) {
            throw new \RuntimeException('Could not read AWB attempt history.');
        }
        return $rows;
    }

    public function blocked($idOrder)
    {
        foreach ($this->forOrder($idOrder) as $row) {
            if (in_array($row['status'], array('pending', 'uncertain'), true)) {
                return $row;
            }
        }
        return null;
    }

    public function start($idOrder, $courier, $deliveryType)
    {
        if (!\Db::getInstance()->insert(self::TABLE, array(
            'id_order' => (int) $idOrder, 'courier' => pSQL($courier), 'delivery_type' => pSQL($deliveryType),
            'status' => 'pending', 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s'),
        ))) {
            throw new \RuntimeException('Could not record AWB attempt. No request was sent.');
        }
        $id = (int) \Db::getInstance()->Insert_ID();
        if ($id <= 0) {
            throw new \RuntimeException('Could not identify AWB attempt. No request was sent.');
        }
        return $id;
    }

    public function finish($id, $status, $message = '', $awbCode = '', $employee = 0)
    {
        if (!\Db::getInstance()->update(self::TABLE, array(
            'status' => pSQL($status), 'message' => pSQL(\Tools::substr($message, 0, 2000), true),
            'awb_code' => pSQL($awbCode), 'id_employee' => (int) $employee, 'updated_at' => date('Y-m-d H:i:s'),
        ), 'id_attempt = ' . (int) $id)) {
            throw new \RuntimeException('Could not save AWB attempt outcome. Check the courier before retrying.');
        }
    }
}
