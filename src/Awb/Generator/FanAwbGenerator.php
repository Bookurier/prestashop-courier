<?php

namespace Bookurier\Awb\Generator;

use Bookurier\Awb\AwbGenerationException;
use Bookurier\DTO\Fan\CreateAwbRequestDto;

class FanAwbGenerator extends AwbGenerator
{
    public function generate($order, $lockerId = 0)
    {
        $shop = new \Shop((int) $order->id_shop);
        if (!\Validate::isLoadedObject($shop)) {
            throw new AwbGenerationException('Order shop is missing.');
        }
        if ((int) $this->getConfig(\Bookurier::CONFIG_FAN_ENABLED, $shop) !== 1) {
            throw new AwbGenerationException('FAN Courier integration is disabled.');
        }
        $data = $this->buildRequestData($order, $shop);
        $client = $this->module->getFanClientForOrder($order);
        $requestPayload = '';
        $responsePayload = '';
        try {
            $county = $this->matchName($client->getCounties(), $data['county'], 'county');
            $city = $this->matchName($client->getLocalities($county), $data['locality'], 'locality');
            $data['county'] = $county;
            $data['locality'] = $city;
            $service = $this->matchName($client->getServices(), $data['service'], 'service');
            $data['service'] = $service;
            $request = CreateAwbRequestDto::fromArray($data);
            $requestPayload = (string) json_encode($request->toApiArray());
            $response = $client->createAwb($request);
            $responsePayload = (string) json_encode($response->getRawResponse());
            if (!$response->isSuccess()) {
                throw new AwbGenerationException($response->getMessage(), $requestPayload, $responsePayload, 0,
                    new \Bookurier\Awb\CourierFailure($response->getMessage(), 'uncertain'));
            }
            return array(
                'courier' => 'fan',
                'awb_code' => $response->getAwbNumber(),
                'locker_id' => 0,
                'request_payload' => $requestPayload,
                'response_payload' => $responsePayload,
            );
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

    private function buildRequestData($order, $shop)
    {
        $address = new \Address((int) $order->id_address_delivery);
        if (!\Validate::isLoadedObject($address)) {
            throw new AwbGenerationException('Delivery address is missing.');
        }
        if ((int) $address->id_country !== (int) \Country::getByIso('RO')) {
            throw new AwbGenerationException('FAN Courier address delivery currently supports Romanian destinations only.');
        }
        $state = new \State((int) $address->id_state);
        if (!\Validate::isLoadedObject($state) || (int) $state->id_country !== (int) $address->id_country
            || trim((string) $state->name) === '') {
            throw new AwbGenerationException('Delivery county is missing or invalid.');
        }
        $name = trim((string) $address->firstname . ' ' . (string) $address->lastname);
        $phone = $this->resolvePhone($address, $order);
        $street = trim(trim((string) $address->address1) . ' ' . trim((string) $address->address2));
        if ($name === '' || $phone === '' || $street === '' || trim((string) $address->city) === '') {
            throw new AwbGenerationException('Delivery name, phone, locality and address are required.');
        }
        $dimensions = array(
            'length' => (float) $this->getConfig(\Bookurier::CONFIG_FAN_LENGTH, $shop),
            'width' => (float) $this->getConfig(\Bookurier::CONFIG_FAN_WIDTH, $shop),
            'height' => (float) $this->getConfig(\Bookurier::CONFIG_FAN_HEIGHT, $shop),
        );
        foreach ($dimensions as $dimension) {
            if (!is_finite($dimension) || $dimension <= 0 || $dimension > 999) {
                throw new AwbGenerationException('FAN Courier parcel dimensions must be between 0 and 999 cm, excluding zero.');
            }
        }
        $cod = $this->isCodOrder($order);
        if ($cod) {
            $currency = new \Currency((int) $order->id_currency);
            if (!\Validate::isLoadedObject($currency) || strtoupper((string) $currency->iso_code) !== 'RON') {
                throw new AwbGenerationException('FAN Courier domestic cash on delivery requires an order in RON.');
            }
        }
        $company = trim((string) $address->company);
        $customer = new \Customer((int) $order->id_customer);
        return array(
            'service' => $cod ? 'Cont Colector' : 'Standard',
            'weight' => $this->resolveOrderWeight($order),
            'cod_amount' => $cod ? (float) $order->total_paid : 0.0,
            'order_id' => (int) $order->id,
            'dimensions' => $dimensions,
            'name' => $name,
            'company' => $company,
            'phone' => $phone,
            'email' => (string) ($customer->email ?? ''),
            'county' => trim((string) $state->name),
            'locality' => trim((string) $address->city),
            'street' => $street,
            'postcode' => trim((string) $address->postcode),
        );
    }

    private function matchName(array $rows, $name, $field)
    {
        $matches = array();
        foreach ($rows as $row) {
            $candidate = (string) ($row['name'] ?? '');
            if ($this->normalizeName($candidate) === $this->normalizeName($name)) {
                $matches[] = $candidate;
            }
        }
        if (!$matches && $field === 'service') {
            throw new \Bookurier\Awb\CourierFailure('FAN Courier service is not available on this account.', 'rejected');
        }
        if (count($matches) !== 1) {
            throw new AwbGenerationException('FAN Courier ' . $field . ' could not be uniquely matched. Check the configuration and delivery address.');
        }
        return $matches[0];
    }

    private function normalizeName($name)
    {
        $name = strtr((string) $name, array('Ă'=>'a','Â'=>'a','Î'=>'i','Ș'=>'s','Ş'=>'s','Ț'=>'t','Ţ'=>'t','ă'=>'a','â'=>'a','î'=>'i','ș'=>'s','ş'=>'s','ț'=>'t','ţ'=>'t'));
        return strtolower(trim(preg_replace('/[\s-]+/u', ' ', $name)));
    }

    private function getConfig($key, $shop)
    {
        return \Configuration::get($key, null, (int) $shop->id_shop_group, (int) $shop->id);
    }
}
