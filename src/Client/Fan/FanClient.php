<?php

namespace Bookurier\Client\Fan;

use Bookurier\DTO\Fan\CreateAwbRequestDto;
use Bookurier\DTO\Fan\CreateAwbResponseDto;
use Bookurier\Client\AbstractApiClient;
use Bookurier\Exception\ApiException;

class FanClient extends AbstractApiClient
{
    const BASE_URL = 'https://api.fancourier.ro';

    private $username;
    private $password;
    private $clientId;
    private $token = '';
    private $expiresAt = 0;

    public function __construct($username, $password, $clientId)
    {
        $this->username = trim((string) $username);
        $this->password = (string) $password;
        $this->clientId = (int) $clientId;
        $this->initializeHttpClient();
    }

    public function isConfigured()
    {
        return $this->username !== '' && $this->password !== '' && $this->clientId > 0;
    }

    public function getServices()
    {
        return $this->getList('/reports/services');
    }

    public function getCounties()
    {
        return $this->getList('/reports/counties');
    }

    public function getLocalities($county)
    {
        return $this->getList('/reports/localities', array('county' => (string) $county));
    }

    public function createAwb(CreateAwbRequestDto $request)
    {
        return CreateAwbResponseDto::fromApiResponse($this->decode($this->request('POST', '/intern-awb', array('json' => array(
            'clientId' => $this->clientId,
            'shipments' => array($request->toApiArray()),
        ))), '/intern-awb'));
    }

    public function downloadAwbPdf($awbCode)
    {
        $response = $this->request('GET', '/awb/label', array('query' => array(
            'clientId' => $this->clientId,
            'awbs' => array((string) $awbCode),
            'pdf' => 1,
            'format' => 'A4',
            'language' => 'ro',
        )));
        $body = (string) $response->getBody();
        if ((int) $response->getStatusCode() === 200 && strpos($body, '%PDF-') === 0) {
            return $body;
        }
        $this->decode($response, '/awb/label');
        throw new ApiException('FAN Courier did not return a PDF label.');
    }

    public function getAwbStatus($awbCode)
    {
        $rows = $this->getList('/reports/awb/tracking', array(
            'clientId' => $this->clientId,
            'awb' => array((string) $awbCode),
            'language' => 'ro',
        ));
        foreach ($rows as $row) {
            if ((string) ($row['awbNumber'] ?? '') !== (string) $awbCode) {
                continue;
            }
            $events = $row['events'] ?? array();
            if (!is_array($events) || empty($events)) {
                return trim((string) ($row['message'] ?? ''));
            }
            usort($events, function ($a, $b) {
                return strcmp((string) ($a['date'] ?? ''), (string) ($b['date'] ?? ''));
            });
            $last = end($events);
            return trim((string) ($last['name'] ?? ''));
        }
        throw new ApiException('FAN Courier tracking response does not match the requested AWB.');
    }

    private function getList($endpoint, array $query = array())
    {
        $response = $this->decode($this->request('GET', $endpoint, array('query' => $query)), $endpoint);
        if (!isset($response['data']) || !is_array($response['data'])) {
            throw new ApiException('FAN Courier response is missing its data list.');
        }
        return $response['data'];
    }

    private function authenticate()
    {
        if (!$this->isConfigured()) {
            throw new ApiException('FAN Courier credentials and client ID are required.');
        }
        $response = $this->requestOrFail('FAN Courier', 'POST', self::BASE_URL . '/login', array(
            'form_params' => array('username' => $this->username, 'password' => $this->password),
            'timeout' => 30,
            'connect_timeout' => 15,
        ));
        $data = $this->decodeJsonOrFail('FAN Courier', $response, '/login', false);
        if (($data['status'] ?? '') !== 'success' || empty($data['data']['token'])) {
            throw new ApiException('FAN Courier authentication failed.');
        }
        $this->token = (string) $data['data']['token'];
        $this->expiresAt = strtotime((string) ($data['data']['expiresAt'] ?? '')) ?: time() + 300;
    }

    private function request($method, $endpoint, array $options)
    {
        if ($this->token === '' || $this->expiresAt <= time() + 60) {
            $this->authenticate();
        }
        $options['headers'] = array('Authorization' => 'Bearer ' . $this->token);
        $options['awb_creation'] = $method === 'POST' && $endpoint === '/intern-awb';
        $options['timeout'] = 60;
        $options['connect_timeout'] = 15;
        $response = $this->requestOrFail('FAN Courier', $method, self::BASE_URL . $endpoint, $options);
        if ((int) $response->getStatusCode() === 401) {
            // Invalidate for the next call; never automatically resend an AWB request.
            $this->token = '';
            $this->expiresAt = 0;
        }
        return $response;
    }

    private function decode($response, $endpoint)
    {
        $data = $this->decodeJsonOrFail('FAN Courier', $response, $endpoint, false);
        $data = $this->redact($data);
        if (isset($data['status']) && $data['status'] !== 'success') {
            $message = is_string($data['message'] ?? null) ? $data['message'] : 'Request rejected.';
            throw new ApiException('FAN Courier: ' . $message);
        }
        return $data;
    }

    private function redact(array $data)
    {
        foreach ($data as $key => $value) {
            if (in_array(strtolower((string) $key), array('username', 'password', 'token', 'authorization'), true)) {
                $data[$key] = '[redacted]';
            } elseif (is_array($value)) {
                $data[$key] = $this->redact($value);
            } elseif (is_string($value)) {
                $data[$key] = str_replace(array_filter(array($this->username, $this->password, $this->token)), '[redacted]', $value);
            }
        }
        return $data;
    }
}
