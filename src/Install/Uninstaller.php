<?php

namespace Bookurier\Install;

use Bookurier\Install\SamedayLockerStorage;
use Bookurier\Install\SamedayLockerSelectionStorage;
use Bookurier\Install\AwbStorage;

class Uninstaller
{
    public function uninstall()
    {
        if (!$this->uninstallCarrier()) {
            return false;
        }

        foreach (array(
            \Bookurier::CONFIG_DRAGON_ENABLED,
            \Bookurier::CONFIG_DRAGON_API_KEY,
            \Bookurier::CONFIG_DRAGON_BRANCH_ID,
            \Bookurier::CONFIG_DRAGON_COD_PAYMENT_TYPE,
            \Bookurier::CONFIG_GLS_ENABLED,
            \Bookurier::CONFIG_GLS_ENV,
            \Bookurier::CONFIG_GLS_API_USERNAME,
            \Bookurier::CONFIG_GLS_API_PASSWORD,
            \Bookurier::CONFIG_GLS_CLIENT_NUMBER,
            \Bookurier::CONFIG_GLS_PICKUP_NAME,
            \Bookurier::CONFIG_GLS_PICKUP_STREET,
            \Bookurier::CONFIG_GLS_PICKUP_CITY,
            \Bookurier::CONFIG_GLS_PICKUP_POSTCODE,
            \Bookurier::CONFIG_GLS_PICKUP_PHONE,
            \Bookurier::CONFIG_FAN_ENABLED,
            \Bookurier::CONFIG_FAN_API_USERNAME,
            \Bookurier::CONFIG_FAN_API_PASSWORD,
            \Bookurier::CONFIG_FAN_CLIENT_ID,
            \Bookurier::CONFIG_FAN_LENGTH,
            \Bookurier::CONFIG_FAN_WIDTH,
            \Bookurier::CONFIG_FAN_HEIGHT,
            \Bookurier::CONFIG_DPD_ENABLED,
            \Bookurier::CONFIG_DPD_API_USERNAME,
            \Bookurier::CONFIG_DPD_API_PASSWORD,
            \Bookurier::CONFIG_LOG_LEVEL,
            \Bookurier\Routing\CourierRules::CONFIG_KEY,
            \Bookurier\Routing\CourierRules::DEFAULT_KEY,
            \Bookurier::CONFIG_SAMEDAY_ENV,
            \Bookurier::CONFIG_API_USER,
            \Bookurier::CONFIG_API_PASSWORD,
            \Bookurier::CONFIG_API_KEY,
            \Bookurier::CONFIG_DEFAULT_PICKUP_POINT,
            \Bookurier::CONFIG_DEFAULT_SERVICE,
            \Bookurier::CONFIG_AUTO_AWB_ENABLED,
            \Bookurier::CONFIG_AUTO_AWB_ALLOWED_STATUSES,
            \Bookurier::CONFIG_SAMEDAY_ENABLED,
            \Bookurier::CONFIG_SAMEDAY_API_USERNAME,
            \Bookurier::CONFIG_SAMEDAY_API_PASSWORD,
            \Bookurier::CONFIG_SAMEDAY_PICKUP_POINT,
            \Bookurier::CONFIG_SAMEDAY_PICKUP_POINTS_CACHE,
            \Bookurier::CONFIG_SAMEDAY_SERVICES_CACHE,
            \Bookurier::CONFIG_SAMEDAY_PACKAGE_TYPE,
            \Bookurier::CONFIG_BOOKURIER_CARRIER_REFERENCE,
            \Bookurier::CONFIG_CARRIER_REFERENCE,
        ) as $configKey) {
            \Configuration::deleteByName($configKey);
        }

        return $this->uninstallDatabase();
    }

    private function uninstallCarrier()
    {
        return $this->uninstallCarrierByConfigKey(\Bookurier::CONFIG_BOOKURIER_CARRIER_REFERENCE)
            && $this->uninstallCarrierByConfigKey(\Bookurier::CONFIG_CARRIER_REFERENCE);
    }

    private function uninstallCarrierByConfigKey($configKey)
    {
        $idReference = (int) \Configuration::get($configKey);
        if ($idReference <= 0) {
            return true;
        }

        $rows = \Db::getInstance()->executeS(
            'SELECT id_carrier FROM ' . _DB_PREFIX_ . 'carrier WHERE id_reference = ' . (int) $idReference . ' AND deleted = 0'
        );

        if (!is_array($rows)) {
            return false;
        }

        $carrierIds = $this->extractCarrierIds($rows);

        foreach ($carrierIds as $idCarrier) {
            $carrier = new \Carrier($idCarrier);
            if (!\Validate::isLoadedObject($carrier)) {
                continue;
            }

            $carrier->deleted = 1;
            if (!$carrier->update()) {
                return false;
            }
        }

        return true;
    }

    private function extractCarrierIds(array $rows)
    {
        $carrierIds = array();

        foreach ($rows as $row) {
            $idCarrier = (int) ($row['id_carrier'] ?? 0);
            if ($idCarrier > 0) {
                $carrierIds[] = $idCarrier;
            }
        }

        return array_values(array_unique($carrierIds));
    }

    private function uninstallDatabase()
    {
        return SamedayLockerSelectionStorage::dropTable()
            && SamedayLockerStorage::dropTable()
            && AwbStorage::dropTable()
            && \Db::getInstance()->execute('DROP TABLE IF EXISTS `' . _DB_PREFIX_ . \Bookurier\Awb\AttemptRepository::TABLE . '`');
    }
}
