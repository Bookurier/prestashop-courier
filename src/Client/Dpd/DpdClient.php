<?php

namespace Bookurier\Client\Dpd;

use Bookurier\DTO\Dpd\CreateAwbRequestDto;
use Bookurier\DTO\Dpd\CreateAwbResponseDto;
use Bookurier\Client\AbstractApiClient;
use Bookurier\Exception\ApiException;

class DpdClient extends AbstractApiClient
{
    const BASE_URL = 'https://api.dpd.ro/v1';

    private $username;
    private $password;

    public function __construct($username, $password)
    {
        $this->username = trim((string) $username);
        $this->password = (string) $password;
        $this->initializeHttpClient();
    }

    public function isConfigured()
    {
        return $this->username !== '' && $this->password !== '';
    }

    public function getServices()
    {
        $response = $this->requestJson('/services');
        if (!isset($response['services']) || !is_array($response['services'])) {
            throw new ApiException('DPD service list is missing.');
        }
        return $response['services'];
    }

    public function findSites($city)
    {
        $response = $this->requestJson('/location/site', array('countryId' => 642, 'name' => (string) $city, 'language' => 'RO'));
        if (!isset($response['sites']) || !is_array($response['sites'])) {
            throw new ApiException('DPD locality list is missing.');
        }
        return $response['sites'];
    }

    public function createShipment(CreateAwbRequestDto $request)
    {
        return CreateAwbResponseDto::fromApiResponse($this->requestJson('/shipment', $request->toApiArray()));
    }

    public function downloadAwbPdf($awbCode)
    {
        $response = $this->request('/print', array(
            'format' => 'pdf',
            'paperSize' => 'A4',
            'parcels' => array(array('parcel' => array('id' => (string) $awbCode))),
        ));
        $body = (string) $response->getBody();
        if ((int) $response->getStatusCode() === 200 && strpos($body, '%PDF-') === 0) {
            return $body;
        }
        $this->decodeResponse($response, '/print');
        throw new ApiException('DPD did not return a PDF label.');
    }

    public function getAwbStatus($awbCode)
    {
        $response = $this->requestJson('/track', array(
            'parcels' => array(array('id' => (string) $awbCode)),
            'lastOperationOnly' => true,
        ));
        $parcel = $response['parcels'][0] ?? array();
        $this->checkError($parcel);
        if ((string) ($parcel['parcelId'] ?? '') !== (string) $awbCode) {
            throw new ApiException('DPD tracking response does not match the requested parcel.');
        }
        $operations = $parcel['operations'] ?? array();
        $last = !empty($operations) && is_array($operations) ? end($operations) : array();
        return trim((string) ($last['description'] ?? ''));
    }

    private function requestJson($endpoint, array $payload = array())
    {
        return $this->decodeResponse($this->request($endpoint, $payload), $endpoint);
    }

    private function request($endpoint, array $payload)
    {
        if (!$this->isConfigured()) {
            throw new ApiException('DPD API credentials are missing.');
        }
        // Authentication is added only at the transport boundary, never to the saved AWB payload.
        $payload['userName'] = $this->username;
        $payload['password'] = $this->password;
        $payload['language'] = $payload['language'] ?? 'EN';
        return $this->requestOrFail('DPD', 'POST', self::BASE_URL . $endpoint, array(
            'awb_creation' => $endpoint === '/shipment',
            'json' => $payload,
            'timeout' => 60,
            'connect_timeout' => 15,
        ));
    }

    private function decodeResponse($response, $endpoint)
    {
        $decoded = $this->decodeJsonOrFail('DPD', $response, $endpoint, false);
        $decoded = $this->redactCredentials($decoded);
        $this->checkError($decoded, $endpoint === '/shipment');
        return $decoded;
    }

    private function checkError(array $response, $creating = false)
    {
        if (!empty($response['error'])) {
            $error = $response['error'];
            $message = is_array($error) ? (string) ($error['message'] ?? 'Request rejected.') : 'Request rejected.';
            if ($creating && (string) ($error['code'] ?? '') === '400' && empty($response['id']) && empty($response['parcels'])) {
                throw new \Bookurier\Awb\CourierFailure('DPD: ' . $message, 'rejected');
            }
            throw new ApiException('DPD: ' . $message);
        }
    }

    private function redactCredentials(array $data)
    {
        foreach ($data as $key => $value) {
            if (in_array(strtolower((string) $key), array('username', 'password'), true)) {
                $data[$key] = '[redacted]';
            } elseif (is_array($value)) {
                $data[$key] = $this->redactCredentials($value);
            } elseif (is_string($value)) {
                $data[$key] = str_replace(array($this->username, $this->password), '[redacted]', $value);
            }
        }
        return $data;
    }
}
