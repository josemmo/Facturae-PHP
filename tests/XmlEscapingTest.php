<?php
namespace josemmo\Facturae\Tests;

use josemmo\Facturae\Facturae;
use josemmo\Facturae\FacturaeCentre;
use josemmo\Facturae\FacturaeFile;
use josemmo\Facturae\FacturaeParty;
use josemmo\Facturae\Tests\Face\MockFaceClient;
use josemmo\Facturae\Tests\Face\MockFaceb2bClient;

final class XmlEscapingTest extends AbstractTest {

  public function testEscapesInvoiceBatchIdentifierAndPartyFields() {
    $fac = $this->getBaseInvoice();
    $fac->setNumber('A&B<1>', '001&2');
    $fac->setSeller(new FacturaeParty([
      "taxNumber" => "A000&0000",
      "name" => "Perico & Palotes S.A.",
      "address" => "C/ Falsa, 123",
      "postCode" => "28&01",
      "town" => "Madrid",
      "province" => "Madrid",
      "book" => "Libro <1> & A",
      "registerOfCompaniesLocation" => "Madrid & Provincia",
      "sheet" => "M-1&2",
      "folio" => "10<20>",
      "section" => "8 & 9",
      "volume" => "100&200",
      "additionalRegistrationData" => "Tomo 1 & Folio <2>"
    ]));
    $fac->setBuyer(new FacturaeParty([
      "taxNumber" => "B00000000",
      "name" => "Buyer & Co.",
      "address" => "Rua 1 & 2",
      "postCode" => "3030&<775>",
      "town" => "Coimbra & Norte",
      "province" => "Beira",
      "countryCode" => "P&T",
      "centres" => [
        new FacturaeCentre([
          "code" => "DIR3&<01>",
          "role" => "01&02",
          "name" => "Centro & Gestión",
          "address" => "Av. Central",
          "postCode" => "12&34",
          "town" => "Lisboa",
          "province" => "Lisboa",
          "countryCode" => "P&T"
        ]),
        new FacturaeCentre([
          "code" => "DIR3&<02>",
          "role" => "02&03",
          "name" => "Centro España",
          "address" => "C/ Mayor, 1",
          "postCode" => "28&02",
          "town" => "Madrid",
          "province" => "Madrid",
          "countryCode" => "ESP"
        ])
      ]
    ]));
    $fac->addItem("Producto", 100, 1, Facturae::TAX_IVA, 21);

    $xml = new \SimpleXMLElement($fac->export());

    $this->assertEquals('A000&0000001&2A&B<1>', (string) $xml->FileHeader->Batch->BatchIdentifier);

    $regData = $xml->Parties->SellerParty->LegalEntity->RegistrationData;
    $this->assertEquals('Libro <1> & A', (string) $regData->Book);
    $this->assertEquals('Madrid & Provincia', (string) $regData->RegisterOfCompaniesLocation);
    $this->assertEquals('M-1&2', (string) $regData->Sheet);
    $this->assertEquals('10<20>', (string) $regData->Folio);
    $this->assertEquals('8 & 9', (string) $regData->Section);
    $this->assertEquals('100&200', (string) $regData->Volume);
    $this->assertEquals('Tomo 1 & Folio <2>', (string) $regData->AdditionalRegistrationData);
    $this->assertEquals('28&01', (string) $xml->Parties->SellerParty->LegalEntity->AddressInSpain->PostCode);

    $buyerAddress = $xml->Parties->BuyerParty->LegalEntity->OverseasAddress;
    $this->assertEquals('3030&<775> Coimbra & Norte', (string) $buyerAddress->PostCodeAndTown);
    $this->assertEquals('P&T', (string) $buyerAddress->CountryCode);

    $centre = $xml->Parties->BuyerParty->AdministrativeCentres->AdministrativeCentre[0];
    $this->assertEquals('DIR3&<01>', (string) $centre->CentreCode);
    $this->assertEquals('01&02', (string) $centre->RoleTypeCode);
    $this->assertEquals('12&34 Lisboa', (string) $centre->OverseasAddress->PostCodeAndTown);
    $this->assertEquals('P&T', (string) $centre->OverseasAddress->CountryCode);

    $spanishCentre = $xml->Parties->BuyerParty->AdministrativeCentres->AdministrativeCentre[1];
    $this->assertEquals('28&02', (string) $spanishCentre->AddressInSpain->PostCode);
  }


  public function testEscapesFb2bExtensionFields() {
    $fac = $this->getBaseInvoice();
    $fac->addItem("Producto", 100, 1, Facturae::TAX_IVA, 21);

    $b2b = $fac->getExtension('Fb2b');
    $b2b->setPublicOrganismCode('ORG&<01>');
    $b2b->setContractReference('CONT/2026 & <A>');
    $b2b->setReceiver(new FacturaeCentre([
      "code" => "REC&<01>",
      "name" => "Departamento I+D & <Compras>"
    ]));
    $b2b->addCentre(new FacturaeCentre([
      "code" => "BUY&<02>",
      "name" => "Compras & Finanzas",
      "role" => "Buyer & <Role>"
    ]), true);
    $b2b->addCentre(new FacturaeCentre([
      "code" => "SEL&<03>",
      "name" => "Ventas & Soporte",
      "role" => "Seller & <Role>"
    ]), false);

    $xml = new \SimpleXMLElement($fac->export());
    $fb2bNodes = $xml->xpath('//*[local-name()="FaceB2BExtension"]');
    $this->assertCount(1, $fb2bNodes);

    $fb2b = $fb2bNodes[0];
    $this->assertEquals('ORG&<01>', (string) $fb2b->publicSectorInformation->publicOrganismCode);
    $this->assertEquals('CONT/2026 & <A>', (string) $fb2b->publicSectorInformation->contractReference);
    $this->assertEquals('REC&<01>', (string) $fb2b->buyerCentres->receiverAdministrativeCentre->code);
    $this->assertEquals('Departamento I+D & <Compras>', (string) $fb2b->buyerCentres->receiverAdministrativeCentre->name);
    $this->assertEquals('BUY&<02>', (string) $fb2b->buyerCentres->administrativeCentres->centre[0]->code);
    $this->assertEquals('Compras & Finanzas', (string) $fb2b->buyerCentres->administrativeCentres->centre[0]->name);
    $this->assertEquals('Buyer & <Role>', (string) $fb2b->buyerCentres->administrativeCentres->centre[0]->role);
    $this->assertEquals('SEL&<03>', (string) $fb2b->sellerCentres->administrativeCentres->centre[0]->code);
    $this->assertEquals('Ventas & Soporte', (string) $fb2b->sellerCentres->administrativeCentres->centre[0]->name);
    $this->assertEquals('Seller & <Role>', (string) $fb2b->sellerCentres->administrativeCentres->centre[0]->role);
  }


  public function testEscapesFaceSoapRequests() {
    $client = new MockFaceClient();
    $payload = 'A & B <injected>evil</injected>';

    $body = $client->getUnits($payload);
    $this->assertEquals($payload, (string) $body->xpath('//codigoDir')[0]);

    $body = $client->getNifs($payload);
    $this->assertEquals($payload, (string) $body->xpath('//codigoDir')[0]);

    $body = $client->getInvoices($payload);
    $this->assertEquals($payload, (string) $body->xpath('//numeroRegistro')[0]);

    $body = $client->getInvoices([$payload, 'REG&2']);
    $this->assertEquals($payload, (string) $body->xpath('//numeroRegistro')[0]);
    $this->assertEquals('REG&2', (string) $body->xpath('//numeroRegistro')[1]);

    $invoice = new FacturaeFile();
    $invoice->loadData('<xml/>', 'factura A&B <1>.xsig');
    $attachment = new FacturaeFile();
    $attachment->loadData('hello', 'adjunto A&B <2>.txt');
    $body = $client->sendInvoice('a&b<x>@example.com', $invoice, [$attachment]);
    $this->assertEquals('a&b<x>@example.com', (string) $body->xpath('//correo')[0]);
    $this->assertEquals('factura A&B <1>.xsig', (string) $body->xpath('//factura/nombre')[0]);
    $this->assertEquals('adjunto A&B <2>.txt', (string) $body->xpath('//anexo/nombre')[0]);
    $this->assertStringNotContainsString('<injected>', $client->lastRequestBody);

    $body = $client->cancelInvoice('REG&<1>', $payload);
    $this->assertEquals('REG&<1>', (string) $body->xpath('//numeroRegistro')[0]);
    $this->assertEquals($payload, (string) $body->xpath('//motivo')[0]);
    $this->assertStringNotContainsString('<injected>', $client->lastRequestBody);
  }


  public function testEscapesFaceb2bSoapRequests() {
    $client = new MockFaceb2bClient();
    $payload = 'A & B <injected>evil</injected>';

    $invoice = new FacturaeFile();
    $invoice->loadData('<xml/>', 'factura A&B <1>.xsig');
    $attachment = new FacturaeFile();
    $attachment->loadData('hello', 'adjunto A&B <2>.txt');
    $body = $client->sendInvoice($invoice, $attachment);
    $this->assertEquals('factura A&B <1>.xsig', (string) $body->xpath('//invoiceFile/name')[0]);
    $this->assertEquals('adjunto A&B <2>.txt', (string) $body->xpath('//attachmentFile/name')[0]);

    $body = $client->getInvoiceDetails($payload);
    $this->assertEquals($payload, (string) $body->xpath('//registryNumber')[0]);

    $body = $client->requestInvoiceCancellation('REG&<1>', 'C&<1>', $payload);
    $this->assertEquals('REG&<1>', (string) $body->xpath('//registryNumber')[0]);
    $this->assertEquals('C&<1>', (string) $body->xpath('//reason')[0]);
    $this->assertEquals($payload, (string) $body->xpath('//comment')[0]);
    $this->assertStringNotContainsString('<injected>', $client->lastRequestBody);

    $body = $client->getRegisteredInvoices($payload);
    $this->assertEquals($payload, (string) $body->xpath('//receivingUnit')[0]);

    $body = $client->downloadInvoice($payload);
    $this->assertEquals($payload, (string) $body->xpath('//registryNumber')[0]);

    $body = $client->confirmInvoiceDownload($payload);
    $this->assertEquals($payload, (string) $body->xpath('//registryNumber')[0]);

    $body = $client->rejectInvoice('REG&<1>', 'R&<1>', $payload);
    $this->assertEquals('REG&<1>', (string) $body->xpath('//registryNumber')[0]);
    $this->assertEquals('R&<1>', (string) $body->xpath('//reason')[0]);
    $this->assertEquals($payload, (string) $body->xpath('//comment')[0]);

    $body = $client->markInvoiceAsPaid($payload);
    $this->assertEquals($payload, (string) $body->xpath('//registryNumber')[0]);

    $body = $client->acceptInvoiceCancellation($payload);
    $this->assertEquals($payload, (string) $body->xpath('//registryNumber')[0]);

    $body = $client->rejectInvoiceCancellation('REG&<1>', $payload);
    $this->assertEquals('REG&<1>', (string) $body->xpath('//registryNumber')[0]);
    $this->assertEquals($payload, (string) $body->xpath('//comment')[0]);

    $body = $client->validateInvoiceSignature('REG&<1>', $invoice);
    $this->assertEquals('REG&<1>', (string) $body->xpath('//registryNumber')[0]);
    $this->assertEquals('factura A&B <1>.xsig', (string) $body->xpath('//invoiceFile/name')[0]);

    $body = $client->getCodes($payload);
    $this->assertEquals($payload, (string) $body->xpath('//codeType')[0]);
  }

}
