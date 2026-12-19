<?php

namespace Bookurier\Awb\Generator;

use Bookurier\Admin\Config\SamedayLockerRepository;
use Bookurier\Awb\AwbGenerationException;
use Bookurier\DTO\Sameday\CreateAwbRequestDto as SamedayCreateAwbRequestDto;

class SamedayLockerAwbGenerator extends AwbGenerator
{
    const SAMEDAY_LOCKER_SERVICE = 15;
    const SAMEDAY_PUDO_SERVICE = 17;

    private $lockerRepository;
    private $samedayServiceIdsCache;

    public function __construct($module, ?SamedayLockerRepository $lockerRepository = null)
    {
        parent::__construct($module);
        $this->lockerRepository = $lockerRepository ?: new SamedayLockerRepository();
        $this->samedayServiceIdsCache = null;
    }

    public function generate($order, $lockerId = 0)
    {
        if ((int) \Configuration::get(\Bookurier::CONFIG_SAMEDAY_ENABLED) !== 1) {
            throw new AwbGenerationException('SameDay integration is disabled.');
        }

        $lockerId = (int) $lockerId;
        if ($lockerId <= 0) {
            throw new AwbGenerationException('No SameDay locker selected for order.');
        }

        $locker = $this->lockerRepository->findActiveLockerById($lockerId);
        if (!is_array($locker)) {
            throw new AwbGenerationException('Selected locker is not active.');
        }

        $serviceCandidates = $this->resolveSamedayServiceCandidates($locker);
        $lastException = null;

        foreach ($serviceCandidates as $index => $serviceId) {
            $isLastCandidate = $index === count($serviceCandidates) - 1;
            $payload = $this->buildSamedayPayload($order, $lockerId, $locker, (int) $serviceId);
            $requestPayload = (string) json_encode($payload);
            $responsePayload = '';

            try {
                $response = $this->module->getSamedayClient()->createAwb(
                    SamedayCreateAwbRequestDto::fromArray($payload)
                );

                $responsePayload = (string) json_encode($response->getRawResponse());
                $awbCode = trim((string) $response->getAwbNumber());
                if (!$response->isSuccess() || $awbCode === '') {
                    throw new AwbGenerationException(
                        'SameDay AWB missing. message=' . (string) $response->getMessage()
                        . ' response=' . $responsePayload,
                        $requestPayload,
                        $responsePayload
                    );
                }

                return array(
                    'courier' => 'sameday',
                    'awb_code' => $awbCode,
                    'locker_id' => $lockerId,
                    'request_payload' => $requestPayload,
                    'response_payload' => $responsePayload,
                );
            } catch (\Exception $exception) {
                $lastException = $exception;

                if ($isLastCandidate || !$this->isSamedayValidationFailure($exception)) {
                    throw new AwbGenerationException(
                        $exception->getMessage(),
                        $requestPayload,
                        $responsePayload,
                        (int) $exception->getCode(),
                        $exception
                    );
                }
            }
        }

        if ($lastException instanceof \Exception) {
            if ($lastException instanceof AwbGenerationException) {
                throw $lastException;
            }

            throw new AwbGenerationException($lastException->getMessage(), '', '', (int) $lastException->getCode(), $lastException);
        }

        throw new AwbGenerationException('SameDay AWB could not be generated.');
    }

    private function buildSamedayPayload($order, $lockerId, array $locker, $serviceId = self::SAMEDAY_LOCKER_SERVICE)
    {
        $address = new \Address((int) $order->id_address_delivery);
        if (!\Validate::isLoadedObject($address)) {
            throw new \RuntimeException('Delivery address is missing.');
        }

        $customer = new \Customer((int) $order->id_customer);
        $phone = $this->resolvePhone($address, $order);
        if ($phone === '') {
            throw new \RuntimeException('Recipient phone is missing.');
        }

        $pickupPoint = (int) \Configuration::get(\Bookurier::CONFIG_SAMEDAY_PICKUP_POINT);
        if ($pickupPoint <= 0) {
            throw new \RuntimeException('SameDay pickup point is missing.');
        }

        $packageType = (int) \Configuration::get(\Bookurier::CONFIG_SAMEDAY_PACKAGE_TYPE);
        if (!in_array($packageType, array(0, 1, 2), true)) {
            $packageType = 0;
        }

        $name = trim((string) $address->firstname . ' ' . (string) $address->lastname);
        if ($name === '') {
            $name = trim((string) ($customer->firstname ?? '') . ' ' . (string) ($customer->lastname ?? ''));
        }
        if ($name === '') {
            $name = 'Client';
        }

        return array(
            'pickupPoint' => $pickupPoint,
            'packageType' => $packageType,
            'packageNumber' => 1,
            'packageWeight' => (float) $this->resolveOrderWeight($order),
            'service' => (int) $serviceId,
            'awbPayment' => 1,
            'cashOnDelivery' => $this->isCodOrder($order) ? (float) $order->total_paid : 0.0,
            'cashOnDeliveryReturns' => 0.0,
            'insuredValue' => 0.0,
            'thirdPartyPickup' => 0,
            'lockerLastMile' => (int) $lockerId,
            'awbRecipient' => array(
                'name' => $name,
                'phoneNumber' => $phone,
                'personType' => 0,
                'postalCode' => trim((string) ($locker['postal_code'] ?? $address->postcode)),
                'cityString' => trim((string) ($locker['city'] ?? $address->city)),
                'countyString' => trim((string) ($locker['county'] ?? $address->city)),
                'address' => trim((string) ($locker['address'] ?? $address->address1)),
                'email' => (string) ($customer->email ?? ''),
            ),
            'observation' => 'Order #' . (int) $order->id,
            'clientInternalReference' => 'PS-' . (int) $order->id . '-' . date('YmdHis'),
            'parcels' => array(
                array('weight' => (float) $this->resolveOrderWeight($order)),
            ),
        );
    }

    private function resolveSamedayServiceCandidates(array $locker)
    {
        $serviceIds = $this->resolveSamedayServiceIdMap();
        $lockerService = (int) ($serviceIds['LN'] ?? self::SAMEDAY_LOCKER_SERVICE);
        $homeService = (int) ($serviceIds['LH'] ?? self::SAMEDAY_PUDO_SERVICE);
        $boxesCount = (int) ($locker['boxes_count'] ?? 0);

        $candidates = $boxesCount > 0
            ? array($lockerService, $homeService)
            : array($homeService, $lockerService);

        $resolved = array();
        foreach ($candidates as $candidate) {
            $candidate = (int) $candidate;
            if ($candidate > 0 && !in_array($candidate, $resolved, true)) {
                $resolved[] = $candidate;
            }
        }

        if (empty($resolved)) {
            return array(self::SAMEDAY_LOCKER_SERVICE, self::SAMEDAY_PUDO_SERVICE);
        }

        return $resolved;
    }

    private function isSamedayValidationFailure(\Exception $exception)
    {
        $message = strtolower((string) $exception->getMessage());

        return strpos($message, 'http 400') !== false
            && strpos($message, 'validation failed') !== false;
    }

    private function resolveSamedayServiceIdMap()
    {
        if (is_array($this->samedayServiceIdsCache)) {
            return $this->samedayServiceIdsCache;
        }

        $defaults = array(
            'LN' => self::SAMEDAY_LOCKER_SERVICE,
            'LH' => self::SAMEDAY_PUDO_SERVICE,
        );

        $decoded = json_decode((string) \Configuration::get(\Bookurier::CONFIG_SAMEDAY_SERVICES_CACHE), true);
        if (is_array($decoded)) {
            $hasLn = isset($decoded['LN']) && (int) $decoded['LN'] > 0;
            $hasLh = isset($decoded['LH']) && (int) $decoded['LH'] > 0;
            if (!$hasLn || !$hasLh) {
                return $this->fetchAndCacheSamedayServiceIdMap($defaults);
            }

            $resolved = array();
            foreach ($defaults as $code => $fallbackId) {
                $candidate = (int) ($decoded[$code] ?? 0);
                $resolved[$code] = $candidate > 0 ? $candidate : $fallbackId;
            }

            $this->samedayServiceIdsCache = $resolved;

            return $this->samedayServiceIdsCache;
        }

        return $this->fetchAndCacheSamedayServiceIdMap($defaults);
    }

    private function fetchAndCacheSamedayServiceIdMap(array $defaults)
    {
        $resolved = $defaults;

        try {
            $services = $this->module->getSamedayClient()->getServices(1, 500);
            foreach ($services as $service) {
                if (!is_array($service)) {
                    continue;
                }

                $serviceId = (int) ($service['id'] ?? 0);
                if ($serviceId <= 0) {
                    continue;
                }

                $serviceCode = strtoupper(trim((string) ($service['serviceCode'] ?? $service['code'] ?? '')));
                if (!isset($resolved[$serviceCode])) {
                    continue;
                }

                $resolved[$serviceCode] = $serviceId;
            }

            \Configuration::updateValue(\Bookurier::CONFIG_SAMEDAY_SERVICES_CACHE, json_encode($resolved));
        } catch (\Exception $exception) {
            if (is_object($this->module) && method_exists($this->module, 'getLogger')) {
                $this->module->getLogger()->warning('Could not refresh SameDay services cache.', array(
                    'message' => $exception->getMessage(),
                ));
            }
        }

        $this->samedayServiceIdsCache = $resolved;

        return $this->samedayServiceIdsCache;
    }
}
