<?php

namespace Bookurier\Awb\Generator;

use Bookurier\Awb\AwbGenerationException;
use Bookurier\DTO\Gls\CreateAwbRequestDto;

class GlsAwbGenerator extends AwbGenerator
{
    public function generate($order, $lockerId = 0)
    {
        $shop = new \Shop((int) $order->id_shop);
        if (!\Validate::isLoadedObject($shop)) {
            throw new AwbGenerationException('Order shop is missing.');
        }
        $getConfig = function ($key) use ($shop) {
            return (string) \Configuration::get($key, null, (int) $shop->id_shop_group, (int) $shop->id);
        };
        if ((int) $getConfig(\Bookurier::CONFIG_GLS_ENABLED) !== 1) {
            throw new AwbGenerationException('GLS integration is disabled.');
        }
        $clientNumber = trim($getConfig(\Bookurier::CONFIG_GLS_CLIENT_NUMBER));
        if (!preg_match('/^[1-9][0-9]*$/', $clientNumber) || (float) $clientNumber > 2147483647) {
            throw new AwbGenerationException('A valid GLS client number is required.');
        }
        $pickupAddress = array(
            'name' => trim($getConfig(\Bookurier::CONFIG_GLS_PICKUP_NAME)),
            'street' => trim($getConfig(\Bookurier::CONFIG_GLS_PICKUP_STREET)),
            'city' => trim($getConfig(\Bookurier::CONFIG_GLS_PICKUP_CITY)),
            'postcode' => trim($getConfig(\Bookurier::CONFIG_GLS_PICKUP_POSTCODE)),
            'phone' => trim($getConfig(\Bookurier::CONFIG_GLS_PICKUP_PHONE)),
        );
        foreach ($pickupAddress as $value) {
            if ($value === '') {
                throw new AwbGenerationException('GLS pickup name, address, locality, postcode and phone are required.');
            }
        }
        $address = new \Address((int) $order->id_address_delivery);
        if (!\Validate::isLoadedObject($address)) {
            throw new AwbGenerationException('Delivery address is missing.');
        }
        if ((int) $address->id_country !== (int) \Country::getByIso('RO')) {
            throw new AwbGenerationException('GLS address delivery currently supports Romanian destinations only.');
        }
        $name = trim((string) $address->firstname . ' ' . (string) $address->lastname);
        $deliveryAddress = array(
            'name' => trim((string) $address->company) !== '' ? trim((string) $address->company) : $name,
            'contact_name' => $name,
            'street' => trim((string) $address->address1),
            'address_extra' => trim((string) $address->address2),
            'city' => trim((string) $address->city),
            'postcode' => trim((string) $address->postcode),
            'phone' => $this->resolvePhone($address, $order),
        );
        foreach (array('name', 'street', 'city', 'postcode', 'phone') as $key) {
            if ($deliveryAddress[$key] === '') {
                throw new AwbGenerationException('Delivery name, address, locality, postcode and phone are required.');
            }
        }
        $customer = new \Customer((int) $order->id_customer);
        $deliveryAddress['email'] = (string) ($customer->email ?? '');
        $cod = $this->isCodOrder($order);
        if ($cod) {
            $currency = new \Currency((int) $order->id_currency);
            if (!\Validate::isLoadedObject($currency) || strtoupper((string) $currency->iso_code) !== 'RON') {
                throw new AwbGenerationException('GLS domestic cash on delivery requires an order in RON.');
            }
            if (!is_finite((float) $order->total_paid) || (float) $order->total_paid < 0) {
                throw new AwbGenerationException('Invalid cash on delivery amount.');
            }
        }
        $request = new CreateAwbRequestDto(array(
            'client_number' => (int) $clientNumber,
            'shop_id' => (int) $shop->id,
            'order_id' => (int) $order->id,
            'order_reference' => (string) $order->reference,
            'cod_amount' => $cod ? (float) $order->total_paid : 0,
            'pickup_address' => $pickupAddress,
            'delivery_address' => $deliveryAddress,
        ));
        $requestPayload = (string) json_encode($request->toApiArray());
        $responsePayload = '';
        try {
            $response = $this->module->getGlsClientForOrder($order)->createAwb($request);
            $responsePayload = (string) json_encode($response->getRawResponse());
            if (!$response->isSuccess()) {
                throw new AwbGenerationException($response->getMessage(), $requestPayload, $responsePayload, 0,
                    new \Bookurier\Awb\CourierFailure($response->getMessage(), $response->isValidationFailure() ? 'error' : 'uncertain'));
            }
            // An issued parcel stays created even if GLS omitted the PDF; never reissue it to download a label.
            return array(
                'courier' => 'gls', 'awb_code' => $response->getAwbNumber(), 'locker_id' => 0,
                'request_payload' => $requestPayload, 'response_payload' => $responsePayload,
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
}
