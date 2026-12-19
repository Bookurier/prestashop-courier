<?php

namespace Bookurier\Awb\Generator;

use Bookurier\Awb\AwbGenerationException;

class DpdAwbGenerator extends AwbGenerator
{
    public function generate($order, $lockerId = 0)
    {
        $shop = new \Shop((int) $order->id_shop);
        if (!\Validate::isLoadedObject($shop)) {
            throw new AwbGenerationException('Order shop is missing.');
        }
        if ((int) \Configuration::get(\Bookurier::CONFIG_DPD_ENABLED, null, (int) $shop->id_shop_group, (int) $shop->id) !== 1) {
            throw new AwbGenerationException('DPD integration is disabled.');
        }
        $address = new \Address((int) $order->id_address_delivery);
        $payload = $this->buildPayload($order, $address);
        $client = $this->module->getDpdClientForOrder($order);
        $requestPayload = '';
        $responsePayload = '';
        try {
            $state = new \State((int) $address->id_state);
            $payload['recipient']['address']['siteId'] = $this->resolveSiteId($client, $address->city, $state->name);
            $payload['service']['serviceId'] = $this->resolveServiceId($client);
            $requestPayload = (string) json_encode($payload);
            $response = $client->createShipment($payload);
            $responsePayload = (string) json_encode($response);
            $awbCode = trim((string) ($response['id'] ?? ''));
            if ($awbCode === '' || !empty($response['error'])) {
                throw new AwbGenerationException('DPD shipment number is missing.', $requestPayload, $responsePayload);
            }
            return array(
                'courier' => 'dpd',
                'awb_code' => $awbCode,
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

    private function buildPayload($order, $address)
    {
        if (!\Validate::isLoadedObject($address)) {
            throw new AwbGenerationException('Delivery address is missing.');
        }
        if ((int) $address->id_country !== (int) \Country::getByIso('RO')) {
            throw new AwbGenerationException('DPD address delivery currently supports Romanian destinations only.');
        }
        $state = new \State((int) $address->id_state);
        if (!\Validate::isLoadedObject($state) || (int) $state->id_country !== (int) $address->id_country
            || trim((string) $state->name) === '') {
            throw new AwbGenerationException('Delivery county is missing or invalid.');
        }
        $name = trim((string) $address->firstname . ' ' . (string) $address->lastname);
        $street = trim(trim((string) $address->address1) . ' ' . trim((string) $address->address2));
        $phone = $this->resolvePhone($address, $order);
        if ($name === '' || $street === '' || $phone === '' || trim((string) $address->city) === '') {
            throw new AwbGenerationException('Delivery name, phone, locality and address are required.');
        }
        $company = trim((string) $address->company);
        $customer = new \Customer((int) $order->id_customer);
        $recipient = array(
            'privatePerson' => $company === '',
            'clientName' => $company !== '' ? $company : $name,
            'phone1' => array('number' => $phone),
            'email' => (string) ($customer->email ?? ''),
            'address' => array(
                'countryId' => 642,
                'postCode' => trim((string) $address->postcode),
                'addressNote' => $street,
            ),
        );
        if ($company !== '') {
            $recipient['contactName'] = $name;
        }
        $service = array('autoAdjustPickupDate' => true);
        if ($this->isCodOrder($order)) {
            $currency = new \Currency((int) $order->id_currency);
            if (!\Validate::isLoadedObject($currency) || strtoupper((string) $currency->iso_code) !== 'RON') {
                throw new AwbGenerationException('DPD domestic cash on delivery requires an order in RON.');
            }
            $service['additionalServices'] = array('cod' => array(
                'amount' => (float) $order->total_paid,
                'currencyCode' => 'RON',
                'includeShippingPrice' => false,
            ));
        }
        // Omitted sender uses the account's registered sender and pickup address.
        return array(
            'recipient' => $recipient,
            'service' => $service,
            'content' => array(
                'parcelsCount' => 1,
                'totalWeight' => $this->resolveOrderWeight($order),
                'contents' => 'Order #' . (int) $order->id,
                'package' => 'BOX',
            ),
            'payment' => array('courierServicePayer' => 'SENDER'),
            'ref1' => 'PS-' . (int) $order->id_shop . '-' . (int) $order->id,
        );
    }

    private function resolveServiceId($client)
    {
        foreach ($client->getServices() as $service) {
            if (strtoupper(trim((string) ($service['name'] ?? ''))) === 'DPD STANDARD' && (int) ($service['id'] ?? 0) > 0) {
                return (int) $service['id'];
            }
        }
        throw new AwbGenerationException('DPD STANDARD is not available on this account.');
    }

    private function resolveSiteId($client, $city, $county)
    {
        $matches = array();
        foreach ($client->findSites(trim((string) $city)) as $site) {
            if ((int) ($site['countryId'] ?? 0) === 642 && (int) ($site['id'] ?? 0) > 0
                && $this->normalizeName($site['name'] ?? '') === $this->normalizeName($city)
                && $this->normalizeName($site['region'] ?? '') === $this->normalizeName($county)) {
                $matches[(int) $site['id']] = (int) $site['id'];
            }
        }
        if (count($matches) !== 1) {
            throw new AwbGenerationException('DPD locality could not be uniquely matched to the delivery county. Check the delivery address.');
        }
        return reset($matches);
    }

    private function normalizeName($name)
    {
        $name = strtr((string) $name, array('Ă'=>'a','Â'=>'a','Î'=>'i','Ș'=>'s','Ş'=>'s','Ț'=>'t','Ţ'=>'t','ă'=>'a','â'=>'a','î'=>'i','ș'=>'s','ş'=>'s','ț'=>'t','ţ'=>'t'));
        return strtolower(trim(preg_replace('/[\s-]+/u', ' ', $name)));
    }
}
