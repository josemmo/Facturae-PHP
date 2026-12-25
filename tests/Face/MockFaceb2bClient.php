<?php
namespace josemmo\Facturae\Tests\Face;

use josemmo\Facturae\Face\Traits\Faceb2bTrait;

class MockFaceb2bClient {
  use Faceb2bTrait;

  /** @var string|null */
  public $lastRequestBody = null;

  /**
   * Capture SOAP request body without performing network I/O
   * @param  string            $body Request body
   * @return \SimpleXMLElement       Parsed body wrapped in <soapenv:Body>
   */
  protected function request($body) {
    $this->lastRequestBody = $body;
    $xml = '<soapenv:Body xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/" xmlns:web="' .
      $this->getWebNamespace() . '">' . $body . '</soapenv:Body>';
    return new \SimpleXMLElement($xml);
  }
}
