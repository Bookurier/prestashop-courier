<?php

namespace Bookurier\DTO\Dragon;

class CreateAwbResponseDto
{
    private $response;

    public static function fromApiResponse(array $response)
    {
        $instance = new self();
        $instance->response = $response;
        return $instance;
    }

    public function isSuccess()
    {
        return preg_match('/^[1-9][0-9]*$/', $this->getAwbNumber()) === 1;
    }

    public function getAwbNumber()
    {
        $awb = $this->response['awb'] ?? '';
        return is_int($awb) || is_string($awb) ? (string) $awb : '';
    }

    public function getMessage()
    {
        return 'Dragon AWB number is missing. Check myDSC before retrying.';
    }

    public function getRawResponse()
    {
        return $this->response;
    }
}
