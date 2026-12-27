<?php

namespace Bookurier\Awb\Generator;

use Bookurier\Awb\AwbGenerationException;

class SamedayAwbGenerator extends AbstractSamedayAwbGenerator
{
    public function generate($order, $lockerId = 0)
    {
        $shop = new \Shop((int) $order->id_shop);
        if (!\Validate::isLoadedObject($shop)) {
            throw new \RuntimeException('Order shop is missing.');
        }
        if ((int) $this->getConfig(\Bookurier::CONFIG_SAMEDAY_ENABLED, $shop) !== 1) {
            throw new AwbGenerationException('SameDay integration is disabled.');
        }

        $payload = $this->buildPayload($order, $shop);
        $client = $this->module->getSamedayClientForOrder($order);
        if (!$client->isConfigured()) {
            throw new AwbGenerationException('SameDay API credentials are missing.');
        }

        $requestPayload = '';
        $responsePayload = '';
        try {
            $payload['service'] = $this->resolveServiceId($client);
            $requestPayload = (string) json_encode($payload);
            return $this->sendAwb($client, $payload, 0, $requestPayload, $responsePayload);
        } catch (\Exception $exception) {
            if ($exception instanceof AwbGenerationException) {
                throw $exception;
            }
            throw new AwbGenerationException(
                $exception->getMessage(), $requestPayload, $responsePayload,
                (int) $exception->getCode(), $exception
            );
        }
    }

    private function resolveServiceId($client)
    {
        // Resolve the account/environment-specific ID; locker and return services are separate.
        for ($page = 1; $page <= 100; $page++) {
            $services = $client->getServices($page, 100);
            foreach ($services as $service) {
                if ((string) ($service['serviceCode'] ?? '') === '24' && (int) ($service['id'] ?? 0) > 0) {
                    return (int) $service['id'];
                }
            }
            if (count($services) < 100) {
                throw new \Bookurier\Awb\CourierFailure('SameDay 24H address delivery is not available on this account.', 'rejected');
            }
        }
        throw new AwbGenerationException('SameDay service list could not be fully loaded.');
    }

    private function buildPayload($order, $shop)
    {
        $address = new \Address((int) $order->id_address_delivery);
        if (!\Validate::isLoadedObject($address)) {
            throw new \RuntimeException('Delivery address is missing.');
        }
        if ((int) $address->id_country !== (int) \Country::getByIso('RO')) {
            throw new \RuntimeException('SameDay address delivery currently supports Romanian destinations only.');
        }
        $state = new \State((int) $address->id_state);
        if (!\Validate::isLoadedObject($state) || (int) $state->id_country !== (int) $address->id_country
            || trim((string) $state->name) === '') {
            throw new \RuntimeException('Delivery county is missing or invalid.');
        }
        $city = trim((string) $address->city);
        $street = trim(trim((string) $address->address1) . ' ' . trim((string) $address->address2));
        $phone = $this->resolvePhone($address, $order);
        $name = trim((string) $address->firstname . ' ' . (string) $address->lastname);
        if ($city === '' || $street === '' || $phone === '' || $name === '') {
            throw new \RuntimeException('Delivery name, phone, locality and address are required.');
        }
        $pickupPoint = (int) $this->getConfig(\Bookurier::CONFIG_SAMEDAY_PICKUP_POINT, $shop);
        if ($pickupPoint <= 0) {
            throw new \RuntimeException('SameDay pickup point is missing.');
        }
        $packageType = (int) $this->getConfig(\Bookurier::CONFIG_SAMEDAY_PACKAGE_TYPE, $shop);
        if (!in_array($packageType, array(0, 1, 2), true)) {
            throw new \RuntimeException('SameDay package type is invalid.');
        }
        $cod = $this->isCodOrder($order);
        if ($cod) {
            $currency = new \Currency((int) $order->id_currency);
            if (!\Validate::isLoadedObject($currency) || strtoupper((string) $currency->iso_code) !== 'RON') {
                throw new \RuntimeException('SameDay domestic cash on delivery requires an order in RON.');
            }
        }
        $customer = new \Customer((int) $order->id_customer);
        $weight = $this->resolveOrderWeight($order);
        return array(
            'pickupPoint' => $pickupPoint,
            'packageType' => $packageType,
            'packageNumber' => 1,
            'packageWeight' => $weight,
            'awbPayment' => 1,
            'cashOnDelivery' => $cod ? (float) $order->total_paid : 0.0,
            'cashOnDeliveryReturns' => 0.0,
            'insuredValue' => 0.0,
            'thirdPartyPickup' => 0,
            'awbRecipient' => array(
                'name' => $name,
                'phoneNumber' => $phone,
                'personType' => 0,
                'postalCode' => trim((string) $address->postcode),
                'cityString' => $city,
                'countyString' => trim((string) $state->name),
                'address' => $street,
                'email' => (string) ($customer->email ?? ''),
            ),
            'observation' => 'Order #' . (int) $order->id,
            'clientInternalReference' => 'PS-' . (int) $order->id . '-' . date('YmdHis'),
            'parcels' => array(array('weight' => $weight)),
        );
    }

    private function getConfig($key, $shop)
    {
        return \Configuration::get($key, null, (int) $shop->id_shop_group, (int) $shop->id);
    }
}
