<?php

namespace Bookurier\Awb;

use Bookurier\Admin\Config\SamedayLockerRepository;
use Bookurier\Checkout\SamedayLockerSelectionRepository;
use Bookurier\Awb\Generator\AwbGeneratorFactory;
use Bookurier\Routing\CourierRules;

class AutoAwbService
{
    const COURIER_BOOKURIER = 'bookurier';
    const COURIER_SAMEDAY = 'sameday';
    const SAMEDAY_LOCKER_SERVICE = \Bookurier\Awb\Generator\SamedayLockerAwbGenerator::SAMEDAY_LOCKER_SERVICE;
    const SAMEDAY_PUDO_SERVICE = \Bookurier\Awb\Generator\SamedayLockerAwbGenerator::SAMEDAY_PUDO_SERVICE;

    private $module;
    private $awbRepository;
    private $lockerSelectionRepository;
    private $generatorFactory;
    private $columnExistsCache;

    public function __construct(
        $module,
        ?AwbRepository $awbRepository = null,
        ?SamedayLockerSelectionRepository $lockerSelectionRepository = null,
        ?SamedayLockerRepository $lockerRepository = null,
        ?AwbGeneratorFactory $generatorFactory = null
    ) {
        $this->module = $module;
        $this->awbRepository = $awbRepository ?: new AwbRepository();
        $this->lockerSelectionRepository = $lockerSelectionRepository ?: new SamedayLockerSelectionRepository();
        $this->generatorFactory = $generatorFactory ?: new AwbGeneratorFactory($module, $lockerRepository);
        $this->columnExistsCache = array();
    }

    public function generateForOrder($order, $idCart = 0, $carrierReference = 0)
    {
        if (!is_object($order) || !\Validate::isLoadedObject($order)) {
            return null;
        }

        $idOrder = (int) $order->id;
        if ($idOrder <= 0) {
            return null;
        }

        $attempts = new AttemptRepository();
        $attempts->lock($idOrder);
        try {
            return $this->generateLocked($order, $idCart, $carrierReference, $attempts);
        } finally {
            $attempts->unlock($idOrder);
        }
    }

    private function generateLocked($order, $idCart, $carrierReference, AttemptRepository $attempts)
    {
        $idOrder = (int) $order->id;
        $existing = $this->awbRepository->findByOrderId($idOrder);
        if (is_array($existing) && trim((string) ($existing['awb_code'] ?? '')) !== '') {
            $this->syncPrestaShopTrackingNumber($order, (string) $existing['awb_code']);
            return $existing;
        }
        // Old releases did not record submission certainty. Never silently retry a saved failed request after an upgrade.
        if (is_array($existing) && trim((string) ($existing['request_payload'] ?? '')) !== ''
            && !$attempts->forOrder($idOrder)) {
            $legacyId = $attempts->start($idOrder, (string) $existing['courier'],
                (int) ($existing['locker_id'] ?? 0) > 0 ? AwbGeneratorFactory::DELIVERY_LOCKER : AwbGeneratorFactory::DELIVERY_ADDRESS);
            $attempts->finish($legacyId, 'uncertain', (string) ($existing['error_message'] ?? '') . ' Previous AWB attempt needs verification.');
        }
        if ($attempts->blocked($idOrder)) {
            throw new \RuntimeException('An AWB attempt needs verification. Check the courier and resolve it in the order panel before retrying.');
        }
        $idCart = (int) $idCart > 0 ? (int) $idCart : (int) $order->id_cart;
        $carrierReference = (int) $carrierReference > 0 ? (int) $carrierReference : $this->resolveCarrierReference($order);
        $courier = $this->resolveCourier($carrierReference);
        if ($courier === '') {
            return null;
        }
        $deliveryType = $courier === self::COURIER_SAMEDAY
            ? AwbGeneratorFactory::DELIVERY_LOCKER : AwbGeneratorFactory::DELIVERY_ADDRESS;
        $couriers = $deliveryType === AwbGeneratorFactory::DELIVERY_LOCKER
            ? array($courier) : (new CourierRules())->couriersForOrder($order);
        $lockerId = $deliveryType === AwbGeneratorFactory::DELIVERY_LOCKER ? $this->resolveLockerId($idOrder, $idCart) : 0;
        foreach ($couriers as $index => $courier) {
            $attemptId = $attempts->start($idOrder, $courier, $deliveryType);
            try {
                $result = $this->generatorFactory->create($courier, $deliveryType)->generate($order, $lockerId);
                if (trim((string) ($result['awb_code'] ?? '')) === '') {
                    throw new CourierFailure('Courier returned no AWB. Check the courier before retrying.', 'uncertain');
                }
            } catch (\Throwable $exception) {
                $outcome = $exception instanceof \Error ? 'uncertain' : CourierFailure::outcome($exception);
                $request = $exception instanceof AwbGenerationException ? $exception->getRequestPayload() : '';
                $response = $exception instanceof AwbGenerationException ? $exception->getResponsePayload() : '';
                if (!$this->awbRepository->saveError($idOrder, $idCart, $courier, $lockerId, $request, $response, $exception->getMessage())) {
                    // Leave the durable pending marker in place when persistence fails.
                    throw new \RuntimeException('Could not save the AWB outcome. Check the courier before retrying.', 0, $exception);
                }
                $attempts->finish($attemptId, $outcome, $exception->getMessage());
                if ($outcome === 'rejected' && isset($couriers[$index + 1])) {
                    continue;
                }
                throw $exception;
            }
            // Never catch persistence/tracking failures as a courier refusal after an AWB was issued.
            if (!$this->awbRepository->saveSuccess($idOrder, $idCart, $courier, (string) $result['awb_code'],
                (int) ($result['locker_id'] ?? $lockerId), (string) ($result['request_payload'] ?? ''), (string) ($result['response_payload'] ?? ''))) {
                $attempts->finish($attemptId, 'uncertain', 'AWB issued but could not be saved. Check the courier.', (string) $result['awb_code']);
                throw new \RuntimeException('AWB issued but could not be saved. Do not reissue it.');
            }
            $attempts->finish($attemptId, 'created', '', (string) $result['awb_code']);
            $this->syncPrestaShopTrackingNumber($order, (string) $result['awb_code']);
            return $this->awbRepository->findByOrderId($idOrder);
        }
        return null;
    }

    public function resolveUncertain($order, $attemptId, $awbCode, $employeeId)
    {
        $attempts = new AttemptRepository();
        $attempts->lock($order->id);
        try {
            $pending = $attempts->blocked($order->id);
            if (!$pending || (int) $pending['id_attempt'] !== (int) $attemptId || $this->awbRepository->hasCreatedAwb($order->id)) {
                throw new \RuntimeException('This attempt no longer needs resolution. Reload the order.');
            }
            $awbCode = trim($awbCode);
            if ($awbCode !== '') {
                if (!preg_match('/^[a-zA-Z0-9-]{1,64}$/', $awbCode)) {
                    throw new \RuntimeException('Invalid AWB number.');
                }
                $lockerId = $pending['delivery_type'] === AwbGeneratorFactory::DELIVERY_LOCKER
                    ? $this->resolveLockerId($order->id, $order->id_cart) : 0;
                $existing = $this->awbRepository->findByOrderId($order->id);
                if (!$this->awbRepository->saveSuccess($order->id, $order->id_cart, $pending['courier'], $awbCode, $lockerId,
                    (string) ($existing['request_payload'] ?? ''), (string) ($existing['response_payload'] ?? ''))) {
                    throw new \RuntimeException('Could not save the existing AWB.');
                }
                $attempts->finish($attemptId, 'created', $pending['message'] . ' Existing AWB confirmed after verification.', $awbCode, $employeeId);
                $this->syncPrestaShopTrackingNumber($order, $awbCode);
            } else {
                if (!empty($pending['awb_code'])) {
                    throw new \RuntimeException('An AWB number was already returned. Record the existing AWB instead.');
                }
                $attempts->finish($attemptId, 'not_created', $pending['message'] . ' Confirmed with the courier that no AWB was created. Retry is now allowed.', '', $employeeId);
            }
        } finally {
            $attempts->unlock($order->id);
        }
    }

    private function syncPrestaShopTrackingNumber($order, $awbCode)
    {
        $awbCode = trim((string) $awbCode);
        if ($awbCode === '' || !is_object($order) || !\Validate::isLoadedObject($order)) {
            return;
        }

        $idOrder = (int) $order->id;
        if ($idOrder <= 0) {
            return;
        }

        $idCarrier = (int) $order->id_carrier;
        $db = \Db::getInstance();
        $escapedAwb = pSQL($awbCode);
        $ok = true;
        $didUpdate = false;

        if ($this->hasColumn('orders', 'shipping_number')) {
            $didUpdate = true;
            $ok = $ok && (bool) $db->update('orders', array(
                'shipping_number' => $escapedAwb,
            ), 'id_order = ' . $idOrder);
        }

        if ($this->hasColumn('order_carrier', 'tracking_number')) {
            $didUpdate = true;
            $carrierWhere = 'id_order = ' . $idOrder;
            if ($idCarrier > 0) {
                $carrierWhere .= ' AND id_carrier = ' . $idCarrier;
            }

            $ok = $ok && (bool) $db->update('order_carrier', array(
                'tracking_number' => $escapedAwb,
            ), $carrierWhere);
        }

        if (!$didUpdate) {
            return;
        }

        if ($ok) {
            if (property_exists($order, 'shipping_number')) {
                $order->shipping_number = $awbCode;
            }

            return;
        }

        if (is_object($this->module) && method_exists($this->module, 'getLogger')) {
            $this->module->getLogger()->warning('Could not sync AWB into PrestaShop tracking fields.', array(
                'id_order' => $idOrder,
                'id_carrier' => $idCarrier,
                'awb_code' => $awbCode,
            ));
        }
    }

    private function hasColumn($baseTableName, $columnName)
    {
        $baseTableName = trim((string) $baseTableName);
        $columnName = trim((string) $columnName);
        if ($baseTableName === '' || $columnName === '') {
            return false;
        }

        $cacheKey = $baseTableName . '.' . $columnName;
        if (isset($this->columnExistsCache[$cacheKey])) {
            return (bool) $this->columnExistsCache[$cacheKey];
        }

        $tableName = _DB_PREFIX_ . pSQL($baseTableName);
        $exists = (int) \Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM information_schema.COLUMNS'
            . ' WHERE TABLE_SCHEMA = DATABASE()'
            . ' AND TABLE_NAME = \'' . pSQL($tableName) . '\''
            . ' AND COLUMN_NAME = \'' . pSQL($columnName) . '\''
        ) > 0;
        $this->columnExistsCache[$cacheKey] = $exists;

        return $exists;
    }

    private function resolveCourier($carrierReference)
    {
        $carrierReference = (int) $carrierReference;
        if ($carrierReference === (int) \Configuration::get(\Bookurier::CONFIG_BOOKURIER_CARRIER_REFERENCE)) {
            return self::COURIER_BOOKURIER;
        }

        if (
            $carrierReference === (int) \Configuration::get(\Bookurier::CONFIG_CARRIER_REFERENCE)
            && (int) \Configuration::get(\Bookurier::CONFIG_SAMEDAY_ENABLED) === 1
        ) {
            return self::COURIER_SAMEDAY;
        }

        return '';
    }

    private function resolveCarrierReference($order)
    {
        $carrier = new \Carrier((int) $order->id_carrier);

        return \Validate::isLoadedObject($carrier) ? (int) $carrier->id_reference : 0;
    }

    private function resolveLockerId($idOrder, $idCart)
    {
        $lockerId = $this->lockerSelectionRepository->getLockerIdByOrder((int) $idOrder);
        if ($lockerId > 0) {
            return $lockerId;
        }

        return $this->lockerSelectionRepository->getLockerIdByCart((int) $idCart);
    }
}
