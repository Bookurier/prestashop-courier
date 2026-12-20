<?php

namespace Bookurier\Client\Gls;

use Bookurier\Client\AbstractApiClient;
use Bookurier\DTO\Gls\CreateAwbRequestDto;
use Bookurier\DTO\Gls\CreateAwbResponseDto;
use Bookurier\Exception\ApiException;

class GlsClient extends AbstractApiClient
{
    private $username;
    private $password;
    private $environment;

    public function __construct($username, $password, $environment = 'prod')
    {
        $this->username = trim((string) $username);
        $this->password = (string) $password;
        if (!in_array($environment, array('prod', 'demo'), true)) {
            throw new ApiException('Invalid GLS environment.');
        }
        $this->environment = $environment;
        $this->initializeHttpClient();
    }

    public function createAwb(CreateAwbRequestDto $request)
    {
        return CreateAwbResponseDto::fromApiResponse($this->request('PrintLabels', $request->toApiArray()));
    }

    public function getAwbStatus($awbNumber)
    {
        if (!preg_match('/^[1-9][0-9]*$/', (string) $awbNumber)) {
            throw new ApiException('Invalid GLS parcel number.');
        }
        $response = $this->request('GetParcelStatuses', array(
            'ParcelNumber' => (int) $awbNumber,
            'ReturnPOD' => false,
            'LanguageIsoCode' => 'RO',
        ));
        if (!empty($response['GetParcelStatusErrors'])) {
            throw new ApiException('GLS parcel status could not be retrieved.');
        }
        if ((string) ($response['ParcelNumber'] ?? '') !== (string) $awbNumber) {
            throw new ApiException('GLS tracking parcel number does not match.');
        }
        $latestDate = null;
        $status = '';
        foreach (($response['ParcelStatusList'] ?? array()) as $event) {
            if (preg_match('~^/Date\((-?[0-9]+)(?:[+-][0-9]{4})?\)/$~', (string) ($event['StatusDate'] ?? ''), $matches)) {
                $date = (float) $matches[1];
                if ($latestDate === null || $date >= $latestDate) {
                    $latestDate = $date;
                    $status = (string) ($event['StatusDescription'] ?? '');
                }
            }
        }
        return $status;
    }

    private function request($endpoint, array $payload)
    {
        if ($this->username === '' || $this->password === '') {
            throw new ApiException('GLS API username and password are required.');
        }
        $payload['Username'] = $this->username;
        $payload['Password'] = array_values(unpack('C*', hash('sha512', $this->password, true)));
        $baseUrl = $this->environment === 'demo'
            ? 'https://api.test.mygls.ro/ParcelService.svc/json/'
            : 'https://api.mygls.ro/ParcelService.svc/json/';
        $response = $this->requestOrFail('GLS', 'POST', $baseUrl . $endpoint, array(
            'awb_creation' => $endpoint === 'PrintLabels',
            'json' => $payload, 'timeout' => 60, 'connect_timeout' => 15,
        ));
        return $this->redact($this->decodeJsonOrFail('GLS', $response, $endpoint, false));
    }

    private function redact(array $data)
    {
        foreach ($data as $key => $value) {
            if (in_array(strtolower((string) $key), array('username', 'password'), true)) {
                $data[$key] = '[redacted]';
            } elseif (is_array($value)) {
                $data[$key] = $this->redact($value);
            } elseif (is_string($value)) {
                $data[$key] = str_replace(array($this->username, $this->password), '[redacted]', $value);
            }
        }
        return $data;
    }
}
