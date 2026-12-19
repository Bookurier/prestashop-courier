<?php
/**
 * DTO for DPD AWB creation response.
 */

namespace Bookurier\DTO\Dpd;

class CreateAwbResponseDto
{
    /**
     * @var bool
     */
    private $success;

    /**
     * @var string
     */
    private $awbNumber;

    /**
     * @var string
     */
    private $message;

    /**
     * @var array<string, mixed>
     */
    private $rawResponse;

    /**
     * @param bool $success
     * @param string $awbNumber
     * @param string $message
     * @param array<string, mixed> $rawResponse
     */
    public function __construct($success, $awbNumber, $message, array $rawResponse = array())
    {
        $this->success = (bool) $success;
        $this->awbNumber = (string) $awbNumber;
        $this->message = (string) $message;
        $this->rawResponse = $rawResponse;
    }

    /**
     * @param array<string, mixed> $response
     *
     * @return self
     */
    public static function fromApiResponse(array $response)
    {
        $awbNumber = trim((string) ($response['id'] ?? ''));
        $success = $awbNumber !== '' && empty($response['error']);
        $message = $success ? '' : 'DPD shipment number is missing.';

        return new self($success, $awbNumber, $message, $response);
    }

    /**
     * @return bool
     */
    public function isSuccess()
    {
        return $this->success;
    }

    /**
     * @return string
     */
    public function getAwbNumber()
    {
        return $this->awbNumber;
    }

    /**
     * @return string
     */
    public function getMessage()
    {
        return $this->message;
    }

    /**
     * @return array<string, mixed>
     */
    public function getRawResponse()
    {
        return $this->rawResponse;
    }
}
