<?php

namespace Bookurier\Awb\Generator;

use Bookurier\Awb\AwbGenerationException;
use Bookurier\DTO\Bookurier\CreateAwbRequestDto as BookurierCreateAwbRequestDto;

class BookurierAwbGenerator extends AwbGenerator
{
    public function generate($order, $lockerId = 0)
    {
        $payload = $this->buildBookurierPayload($order);
        $requestPayload = (string) json_encode($payload);
        $responsePayload = '';

        try {
            $response = $this->module->getBookurierClient()->createAwb(
                BookurierCreateAwbRequestDto::fromArray($payload)
            );

            $responsePayload = (string) json_encode($response->getRawResponse());
            $awbCode = trim((string) ($response->getAwbCodes()[0] ?? ''));
            if (!$response->isSuccess() || $awbCode === '') {
                throw new AwbGenerationException(
                    'Bookurier AWB missing. message=' . (string) $response->getMessage()
                    . ' response=' . $responsePayload,
                    $requestPayload,
                    $responsePayload,
                    0, new \Bookurier\Awb\CourierFailure('AWB response is incomplete. Check the courier before retrying.', 'uncertain')
                );
            }
        } catch (\Exception $exception) {
            if ($exception instanceof AwbGenerationException) {
                throw $exception;
            }

            throw new AwbGenerationException(
                $exception->getMessage(),
                $requestPayload,
                $responsePayload,
                (int) $exception->getCode(),
                $exception
            );
        }

        return array(
            'courier' => 'bookurier',
            'awb_code' => $awbCode,
            'locker_id' => 0,
            'request_payload' => $requestPayload,
            'response_payload' => $responsePayload,
        );
    }

    private function buildBookurierPayload($order)
    {
        $address = new \Address((int) $order->id_address_delivery);
        if (!\Validate::isLoadedObject($address)) {
            throw new \RuntimeException('Delivery address is missing.');
        }

        $customer = new \Customer((int) $order->id_customer);
        $pickupPoint = (int) \Configuration::get(\Bookurier::CONFIG_DEFAULT_PICKUP_POINT);
        if ($pickupPoint <= 0) {
            throw new \RuntimeException('Bookurier default pickup point is missing.');
        }

        $phone = $this->resolvePhone($address, $order);
        if ($phone === '') {
            throw new \RuntimeException('Recipient phone is missing.');
        }

        $name = trim((string) $address->firstname . ' ' . (string) $address->lastname);
        if ($name === '') {
            $name = trim((string) ($customer->firstname ?? '') . ' ' . (string) ($customer->lastname ?? ''));
        }
        if ($name === '') {
            $name = 'Client';
        }

        $service = (int) \Configuration::get(\Bookurier::CONFIG_DEFAULT_SERVICE);
        if ($service <= 0) {
            $service = 9;
        }

        return array(
            'pickup_point' => (string) $pickupPoint,
            'unq' => 'PS-' . (int) $order->id . '-' . date('YmdHis'),
            'recv' => $name,
            'phone' => $phone,
            'email' => (string) ($customer->email ?? ''),
            'country' => 'Romania',
            'city' => trim((string) $address->city),
            'zip' => trim((string) $address->postcode),
            'district' => $this->resolveDistrict($address),
            'street' => trim((string) $address->address1),
            'no' => trim((string) $address->address2),
            'service' => (string) $service,
            'packs' => '1',
            'weight' => number_format($this->resolveOrderWeight($order), 2, '.', ''),
            'rbs_val' => number_format($this->isCodOrder($order) ? (float) $order->total_paid : 0.0, 2, '.', ''),
            'insurance_val' => '0',
            'ret_doc' => '0',
            'weekend' => '0',
            'unpack' => '0',
            'exchange_pack' => '0',
            'confirmation' => '0',
            'notes' => 'Order #' . (int) $order->id,
            'ref1' => (string) $order->reference,
            'ref2' => (string) $order->id,
        );
    }

    private function resolveDistrict(\Address $address)
    {
        if ((int) $address->id_state > 0) {
            $state = new \State((int) $address->id_state);
            if (\Validate::isLoadedObject($state) && trim((string) $state->name) !== '') {
                return trim((string) $state->name);
            }
        }

        $city = trim((string) $address->city);
        if ($city === '') {
            return '';
        }

        $normalized = strtolower(str_replace(array('ă', 'â', 'î', 'ș', 'ş', 'ț', 'ţ'), array('a', 'a', 'i', 's', 's', 't', 't'), $city));
        $map = array(
            'cluj-napoca' => 'Cluj',
            'cluj napoca' => 'Cluj',
            'bucuresti' => 'Bucuresti',
            'sector 1' => 'Bucuresti',
            'sector 2' => 'Bucuresti',
            'sector 3' => 'Bucuresti',
            'sector 4' => 'Bucuresti',
            'sector 5' => 'Bucuresti',
            'sector 6' => 'Bucuresti',
            'targu mures' => 'Mures',
            'tirgu mures' => 'Mures',
            'baia mare' => 'Maramures',
            'piatra neamt' => 'Neamt',
        );

        if (isset($map[$normalized])) {
            return $map[$normalized];
        }

        if (strpos($city, '-') !== false) {
            $parts = explode('-', $city);
            if (!empty($parts[0]) && trim((string) $parts[0]) !== '') {
                return trim((string) $parts[0]);
            }
        }

        return $city;
    }
}
