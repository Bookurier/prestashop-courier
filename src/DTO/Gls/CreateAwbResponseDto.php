<?php

namespace Bookurier\DTO\Gls;

class CreateAwbResponseDto
{
    private $response;

    public static function fromApiResponse(array $response)
    {
        $instance = new self();
        // Store the PDF compactly, rather than a JSON array containing every byte.
        $bytes = $response['Labels'] ?? array();
        $pdf = '';
        if (is_array($bytes)) {
            foreach ($bytes as $byte) {
                if (!is_int($byte) || $byte < 0 || $byte > 255) {
                    $pdf = '';
                    break;
                }
                $pdf .= chr($byte);
            }
        }
        unset($response['Labels']);
        $response['label_pdf_base64'] = strpos($pdf, '%PDF-') === 0 ? base64_encode($pdf) : '';
        $instance->response = $response;

        return $instance;
    }

    public function isSuccess()
    {
        $rows = $this->response['PrintLabelsInfoList'] ?? array();
        return is_array($rows) && count($rows) === 1
            && (int) ($rows[0]['ParcelId'] ?? 0) > 0
            && preg_match('/^[1-9][0-9]*$/', $this->getAwbNumber()) === 1;
    }

    public function getAwbNumber()
    {
        return (string) ($this->response['PrintLabelsInfoList'][0]['ParcelNumber'] ?? '');
    }

    public function getMessage()
    {
        $messages = array();
        foreach (($this->response['PrintLabelsErrorList'] ?? array()) as $error) {
            $messages[] = (string) ($error['ErrorCode'] ?? '') . ': ' . (string) ($error['ErrorDescription'] ?? 'Unknown error');
        }
        return $messages ? 'GLS: ' . implode('; ', $messages) : 'GLS parcel number is missing or ambiguous. Check MyGLS before retrying.';
    }

    public function getRawResponse()
    {
        return $this->response;
    }

    public static function getStoredPdf(array $response)
    {
        $pdf = base64_decode((string) ($response['label_pdf_base64'] ?? ''), true);
        if ($pdf === false || strpos($pdf, '%PDF-') !== 0) {
            throw new \RuntimeException('GLS label PDF is unavailable. Retrieve the existing label from MyGLS.');
        }
        return $pdf;
    }
}
