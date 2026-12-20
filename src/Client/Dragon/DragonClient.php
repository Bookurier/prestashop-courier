<?php

namespace Bookurier\Client\Dragon;

use Bookurier\Client\AbstractApiClient;
use Bookurier\DTO\Dragon\CreateAwbRequestDto;
use Bookurier\DTO\Dragon\CreateAwbResponseDto;
use Bookurier\Exception\ApiException;

class DragonClient extends AbstractApiClient
{
    const BASE_URL = 'https://api.curierdragonstar.ro/v1';

    private $apiKey;

    public function __construct($apiKey)
    {
        $this->apiKey = trim((string) $apiKey);
        $this->initializeHttpClient();
    }

    public function getCounties()
    {
        return $this->getList('/counties');
    }

    public function getLocalities($county)
    {
        return $this->getList('/counties/' . rawurlencode($county) . '/localities');
    }

    public function getBranches()
    {
        return $this->getList('/branches');
    }

    public function createAwb(CreateAwbRequestDto $request)
    {
        $payload = $request->toApiArray();
        $endpoint = isset($payload['pcId']) ? '/awb/branch' : '/awb';
        return CreateAwbResponseDto::fromApiResponse($this->decodeResponse(
            $this->request('POST', $endpoint, array('json' => $payload)), $endpoint
        ));
    }

    public function downloadAwbPdf($awbCode)
    {
        $endpoint = '/awb/' . rawurlencode($awbCode) . '/label';
        $response = $this->request('GET', $endpoint, array('headers' => array('Accept' => 'application/pdf')));
        $body = (string) $response->getBody();
        if ((int) $response->getStatusCode() === 200 && strpos($body, '%PDF-') === 0) {
            return $body;
        }
        $this->decodeResponse($response, $endpoint);
        throw new ApiException('Dragon did not return a PDF label.');
    }

    public function getAwbStatus($awbCode)
    {
        $endpoint = '/awb/' . rawurlencode($awbCode);
        $data = $this->decodeResponse($this->request('GET', $endpoint, array('query' => array('events' => 'false'))), $endpoint);
        return trim((string) ($data['status']['descriptionRo'] ?? $data['status']['description'] ?? ''));
    }

    private function getList($endpoint)
    {
        $data = $this->decodeResponse($this->request('GET', $endpoint), $endpoint);
        if (!isset($data['data']) || !is_array($data['data'])) {
            throw new ApiException('Dragon list is missing from ' . $endpoint . '.');
        }
        return $data['data'];
    }

    private function request($method, $endpoint, array $options = array())
    {
        if ($this->apiKey === '' || preg_match('/[\r\n]/', $this->apiKey)) {
            throw new ApiException('A valid Dragon API key is required.');
        }
        $options['headers']['X-Api-Key'] = $this->apiKey;
        $options['headers']['Accept'] = $options['headers']['Accept'] ?? 'application/json';
        $options['awb_creation'] = $method === 'POST' && in_array($endpoint, array('/awb', '/awb/branch'), true);
        $options['timeout'] = 60;
        $options['connect_timeout'] = 15;
        // Creation is never retried automatically: a timeout may still have created an AWB.
        return $this->requestOrFail('Dragon', $method, self::BASE_URL . $endpoint, $options);
    }

    private function decodeResponse($response, $endpoint)
    {
        $data = json_decode((string) $response->getBody(), true);
        if (is_array($data)) {
            $data = $this->redactKey($data);
        }
        $status = (int) $response->getStatusCode();
        if ($status < 200 || $status >= 300) {
            $details = array();
            foreach (array('code', 'detail') as $key) {
                if (isset($data[$key]) && is_string($data[$key])) {
                    $details[] = $data[$key];
                }
            }
            foreach ((array) ($data['errors'] ?? array()) as $field => $messages) {
                foreach ((array) $messages as $message) {
                    if (is_string($message)) {
                        $details[] = $field . ': ' . $message;
                    }
                }
            }
            throw new ApiException('Dragon HTTP ' . $status . ': ' . ($details ? implode('; ', $details) : 'Request rejected.'));
        }
        if (!is_array($data)) {
            throw new ApiException('Dragon response from ' . $endpoint . ' is not valid JSON.');
        }
        return $data;
    }

    private function redactKey(array $data)
    {
        foreach ($data as $key => $value) {
            if (in_array(strtolower((string) $key), array('authorization', 'x-api-key', 'apikey', 'api_key'), true)) {
                $data[$key] = '[redacted]';
            } elseif (is_array($value)) {
                $data[$key] = $this->redactKey($value);
            } elseif (is_string($value)) {
                $data[$key] = str_replace($this->apiKey, '[redacted]', $value);
            }
        }
        return $data;
    }
}
