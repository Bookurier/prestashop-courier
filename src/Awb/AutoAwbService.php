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

        if ($this->awbRepository->hasCreatedAwb($idOrder)) {
            $existing = $this->awbRepository->findByOrderId($idOrder);
            if (is_array($existing)) {
                $this->syncPrestaShopTrackingNumber($order, (string) ($existing['awb_code'] ?? ''));
            }

            return $existing;
        }

        $idCart = (int) $idCart > 0 ? (int) $idCart : (int) $order->id_cart;
        $carrierReference = (int) $carrierReference > 0 ? (int) $carrierReference : $this->resolveCarrierReference($order);
        $courier = $this->resolveCourier($carrierReference);
        if ($courier === '') {
            return null;
        }

        $lockerId = $this->resolveLockerId($idOrder, $idCart);
        $requestPayload = '';
        $responsePayload = '';

        try {
            $deliveryType = $courier === self::COURIER_SAMEDAY
                ? AwbGeneratorFactory::DELIVERY_LOCKER
                : AwbGeneratorFactory::DELIVERY_ADDRESS;
            if ($deliveryType === AwbGeneratorFactory::DELIVERY_ADDRESS) {
                $courier = (new CourierRules())->forOrder($order);
            }
            $generator = $this->generatorFactory->create($courier, $deliveryType);
            $result = $generator->generate($order, $lockerId);

            $requestPayload = (string) ($result['request_payload'] ?? '');
            $responsePayload = (string) ($result['response_payload'] ?? '');

            $this->awbRepository->saveSuccess(
                $idOrder,
                $idCart,
                (string) ($result['courier'] ?? $courier),
                (string) ($result['awb_code'] ?? ''),
                (int) ($result['locker_id'] ?? $lockerId),
                $requestPayload,
                $responsePayload
            );

            $this->syncPrestaShopTrackingNumber($order, (string) ($result['awb_code'] ?? ''));

            return $this->awbRepository->findByOrderId($idOrder);
        } catch (\Exception $exception) {
            if ($exception instanceof AwbGenerationException) {
                $requestPayload = $exception->getRequestPayload();
                $responsePayload = $exception->getResponsePayload();
            }

            $this->awbRepository->saveError(
                $idOrder,
                $idCart,
                $courier,
                $lockerId,
                $requestPayload,
                $responsePayload,
                $exception->getMessage()
            );

            throw $exception;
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
