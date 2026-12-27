<?php

namespace Bookurier\Routing;

class CourierRules
{
    const CONFIG_KEY = 'BOOKURIER_COURIER_RULES';
    const DEFAULT_KEY = 'BOOKURIER_DEFAULT_COURIER';

    public static function availableCouriers()
    {
        return \Bookurier\Awb\Generator\AwbGeneratorFactory::availableAddressCouriers();
    }

    public function getRules()
    {
        $rules = json_decode((string) \Configuration::get(self::CONFIG_KEY), true);
        return is_array($rules) ? array_map(function ($rule) {
            $rule['couriers'] = $this->ruleCouriers($rule);
            return $rule;
        }, $rules) : array();
    }

    public function getDefaultCourier($shop = null)
    {
        return $this->getDefaultCouriers($shop)[0];
    }

    public function getDefaultCouriers($shop = null)
    {
        $value = $shop
            ? \Configuration::get(self::DEFAULT_KEY, null, (int) $shop->id_shop_group, (int) $shop->id)
            : \Configuration::get(self::DEFAULT_KEY);
        if ($value === false || $value === '') {
            return array('bookurier');
        }
        $decoded = json_decode((string) $value, true);
        return $this->validateCouriers(is_array($decoded) ? $decoded : array((string) $value));
    }

    public function validateDefaultCourier($courier)
    {
        return $this->validateCouriers(array($courier))[0];
    }

    public function validateCouriers($couriers)
    {
        if (!is_array($couriers) || !$couriers) {
            throw new \InvalidArgumentException('Select at least one courier.');
        }
        $seen = array();
        foreach ($couriers as $courier) {
            if (!is_string($courier) || !isset(self::availableCouriers()[$courier])) {
                throw new \InvalidArgumentException('The selected courier is not available for address delivery.');
            }
            if (isset($seen[$courier])) {
                throw new \InvalidArgumentException('A courier can only appear once in each list.');
            }
            $seen[$courier] = true;
        }
        return array_values($couriers);
    }

    private function ruleCouriers(array $rule)
    {
        return $this->validateCouriers(isset($rule['couriers']) ? $rule['couriers'] : array($rule['courier'] ?? ''));
    }

    public function getCounties()
    {
        return \State::getStatesByIdCountry((int) \Country::getByIso('RO'));
    }

    public function validate($rows)
    {
        if (!is_array($rows)) {
            throw new \InvalidArgumentException('Invalid courier rules.');
        }
        $counties = array_column($this->getCounties(), 'id_state');
        $rules = array();
        $seen = array();
        foreach ($rows as $row) {
            if (!is_array($row) || !isset($row['state'], $row['city'])
                || !is_scalar($row['state']) || !is_string($row['city'])) {
                throw new \InvalidArgumentException('Invalid courier rules.');
            }
            $state = (int) $row['state'];
            $city = trim($row['city']);
            if (!in_array($state, array_map('intval', $counties), true)) {
                throw new \InvalidArgumentException('Select a Romanian county for every rule.');
            }
            if (\Tools::strlen($city) > 64 || !\Validate::isCityName($city === '' ? 'City' : $city)) {
                throw new \InvalidArgumentException('Invalid locality in courier rules.');
            }
            $orderedCouriers = $this->ruleCouriers($row);
            $key = $state . ':' . self::normalizeCity($city);
            if (isset($seen[$key])) {
                throw new \InvalidArgumentException('Only one rule is allowed for the same county and locality.');
            }
            $seen[$key] = true;
            $rules[] = array('state' => $state, 'city' => $city, 'courier' => $orderedCouriers[0], 'couriers' => $orderedCouriers);
        }
        return $rules;
    }

    public function resolve(array $rules, $idState, $city, $defaultCourier = 'bookurier')
    {
        return $this->resolveCouriers($rules, $idState, $city, array($defaultCourier))[0];
    }

    public function resolveCouriers(array $rules, $idState, $city, array $defaults)
    {
        $countyCourier = $this->validateCouriers($defaults);
        $city = self::normalizeCity($city);
        foreach ($rules as $rule) {
            if ((int) $rule['state'] !== (int) $idState) {
                continue;
            }
            $ruleCity = self::normalizeCity($rule['city']);
            if ($ruleCity !== '' && $ruleCity === $city) {
                return $this->ruleCouriers($rule);
            }
            if ($ruleCity === '') {
                $countyCourier = $this->ruleCouriers($rule);
            }
        }
        return $countyCourier;
    }

    public function forOrder($order)
    {
        return $this->couriersForOrder($order)[0];
    }

    public function couriersForOrder($order)
    {
        $address = new \Address((int) $order->id_address_delivery);
        if (!\Validate::isLoadedObject($address)) {
            throw new \RuntimeException('Delivery address is missing.');
        }
        // Use the order's shop, including when invoked from an all-shops admin context.
        $shop = new \Shop((int) $order->id_shop);
        $defaultCourier = $this->getDefaultCouriers($shop);
        if ((int) $address->id_country !== (int) \Country::getByIso('RO')) {
            return $defaultCourier;
        }
        $rules = json_decode((string) \Configuration::get(self::CONFIG_KEY, null, (int) $shop->id_shop_group, (int) $shop->id), true);
        return $this->resolveCouriers(is_array($rules) ? $rules : array(), $address->id_state, $address->city, $defaultCourier);
    }

    private static function normalizeCity($city)
    {
        $city = strtr((string) $city, array('Ă'=>'a','Â'=>'a','Î'=>'i','Ș'=>'s','Ş'=>'s','Ț'=>'t','Ţ'=>'t','ă'=>'a','â'=>'a','î'=>'i','ș'=>'s','ş'=>'s','ț'=>'t','ţ'=>'t'));
        return \Tools::strtolower(trim(preg_replace('/\s+/u', ' ', $city)));
    }
}
