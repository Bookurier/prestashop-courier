<?php

namespace Bookurier\Awb\Generator;

use Bookurier\Awb\AwbGenerationException;
use Bookurier\DTO\Dragon\CreateAwbRequestDto;

class DragonAwbGenerator extends AwbGenerator
{
    public function generate($order, $lockerId = 0)
    {
        $shop = new \Shop((int) $order->id_shop);
        if (!\Validate::isLoadedObject($shop)) {
            throw new AwbGenerationException('Order shop is missing.');
        }
        if ((int) $this->getConfig(\Bookurier::CONFIG_DRAGON_ENABLED, $shop) !== 1) {
            throw new AwbGenerationException('Dragon integration is disabled.');
        }
        $data = $this->buildRequestData($order, $shop);
        $client = $this->module->getDragonClientForOrder($order);
        $requestPayload = '';
        $responsePayload = '';
        try {
            $county = $this->matchName($client->getCounties(), $data['county'], 'county');
            $city = $this->matchName($client->getLocalities($county), $data['locality'], 'locality');
            $data['county'] = $county;
            $data['locality'] = $city;
            if ($data['branch_id'] > 0) {
                $branchFound = false;
                foreach ($client->getBranches() as $branch) {
                    if ((int) ($branch['branchId'] ?? 0) === $data['branch_id']) {
                        $branchFound = true;
                        break;
                    }
                }
                if (!$branchFound) {
                    throw new AwbGenerationException('Dragon sender branch does not belong to this account.');
                }
            }
            $request = new CreateAwbRequestDto($data);
            $requestPayload = (string) json_encode($request->toApiArray());
            $response = $client->createAwb($request);
            $responsePayload = (string) json_encode($response->getRawResponse());
            if (!$response->isSuccess()) {
                throw new AwbGenerationException($response->getMessage(), $requestPayload, $responsePayload, 0,
                    new \Bookurier\Awb\CourierFailure($response->getMessage(), 'uncertain'));
            }
            return array(
                'courier' => 'dragon',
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
            throw new AwbGenerationException('Dragon address delivery currently supports Romanian destinations only.');
        }
        $state = new \State((int) $address->id_state);
        if (!\Validate::isLoadedObject($state) || (int) $state->id_country !== (int) $address->id_country
            || trim((string) $state->name) === '') {
            throw new AwbGenerationException('Delivery county is missing or invalid.');
        }
        $name = trim((string) $address->firstname . ' ' . (string) $address->lastname);
        $phone = $this->resolvePhone($address, $order);
        $street = trim(trim((string) $address->address1) . ' ' . trim((string) $address->address2));
        if ($name === '' || $street === '' || trim((string) $address->city) === '') {
            throw new AwbGenerationException('Delivery name, locality and address are required.');
        }
        $weight = $this->resolveOrderWeight($order);
        if (!is_finite($weight) || $weight < 0) {
            throw new AwbGenerationException('Invalid parcel weight.');
        }
        if ($weight > 9999) {
            throw new \Bookurier\Awb\CourierFailure('Dragon parcel weight must not exceed 9999 kg.', 'rejected');
        }
        $branchId = trim((string) $this->getConfig(\Bookurier::CONFIG_DRAGON_BRANCH_ID, $shop));
        if ($branchId !== '' && (!preg_match('/^[0-9]+$/', $branchId) || (float) $branchId > 2147483647)) {
            throw new AwbGenerationException('Dragon sender branch ID must be a non-negative integer.');
        }
        $codPaymentType = (string) $this->getConfig(\Bookurier::CONFIG_DRAGON_COD_PAYMENT_TYPE, $shop) ?: 'cash';
        $cod = $this->isCodOrder($order);
        if ($cod) {
            $currency = new \Currency((int) $order->id_currency);
            if (!\Validate::isLoadedObject($currency) || strtoupper((string) $currency->iso_code) !== 'RON') {
                throw new AwbGenerationException('Dragon domestic cash on delivery requires an order in RON.');
            }
        }
        $codAmount = $cod ? (float) $order->total_paid : 0.0;
        if (!is_finite($codAmount) || $codAmount < 0 ) {
            throw new AwbGenerationException('Dragon cash on delivery must be between 0 and 15000 RON.');
        }
        if ($codAmount > 15000) {
            throw new \Bookurier\Awb\CourierFailure('Dragon cash on delivery must not exceed 15000 RON.', 'rejected');
        }
        if ($cod && !in_array($codPaymentType, array('cash', 'bankOrder', 'cheque', 'account'), true)) {
            throw new AwbGenerationException('Invalid Dragon cash on delivery payment type.');
        }
        $company = trim((string) $address->company);
        $customer = new \Customer((int) $order->id_customer);
        return array(
            'weight' => $weight,
            'branch_id' => (int) $branchId,
            'cod_amount' => $codAmount,
            'cod_payment_type' => $codPaymentType,
            'order_id' => (int) $order->id,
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
            $candidate = is_string($row) ? $row : '';
            if ($this->normalizeName($candidate) === $this->normalizeName($name)) {
                $matches[] = $candidate;
            }
        }
        if (count($matches) !== 1) {
            throw new AwbGenerationException('Dragon ' . $field . ' could not be uniquely matched. Check the configuration and delivery address.');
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
