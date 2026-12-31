<?php
namespace josemmo\Facturae\Tests;

use josemmo\Facturae\Facturae;
use josemmo\Facturae\FacturaeItem;

final class PrecisionTest extends AbstractTest {
  /**
   * @param string $schema    Invoice schema
   * @param string $precision Rounding precision mode
   */
  private function runTestWithParams($schema, $precision) {
    $fac = $this->getBaseInvoice($schema);
    $fac->setPrecision($precision);

    // Add items
    $items = [
      ['unitPriceWithoutTax'=>16.90,  'quantity'=>3.40,  'tax'=>10, 'discount'=>0],
      ['unitPriceWithoutTax'=>5.90,   'quantity'=>1.20,  'tax'=>10, 'discount'=>0],
      ['unitPriceWithoutTax'=>8.90,   'quantity'=>1.00,  'tax'=>10, 'discount'=>0],
      ['unitPriceWithoutTax'=>8.90,   'quantity'=>1.75,  'tax'=>10, 'discount'=>0],
      ['unitPriceWithoutTax'=>6.90,   'quantity'=>2.65,  'tax'=>10, 'discount'=>0],
      ['unitPriceWithoutTax'=>5.90,   'quantity'=>1.80,  'tax'=>10, 'discount'=>0],
      ['unitPriceWithoutTax'=>8.90,   'quantity'=>1.95,  'tax'=>10, 'discount'=>0],
      ['unitPriceWithoutTax'=>3.00,   'quantity'=>11.30, 'tax'=>10, 'discount'=>0],
      ['unitPriceWithoutTax'=>5.90,   'quantity'=>46.13, 'tax'=>10, 'discount'=>0],
      ['unitPriceWithoutTax'=>37.76,  'quantity'=>1,     'tax'=>21, 'discount'=>0],
      ['unitPriceWithoutTax'=>13.40,  'quantity'=>2,     'tax'=>21, 'discount'=>0],
      ['unitPriceWithoutTax'=>5.50,   'quantity'=>1,     'tax'=>21, 'discount'=>0],
      ['unitPriceWithoutTax'=>849.15, 'quantity'=>3.90,  'tax'=>21, 'discount'=>40],
      ['unitPriceWithoutTax'=>12.35,  'quantity'=>2.50,  'tax'=>10, 'discount'=>15]
    ];
    foreach ($items as $i=>$item) {
      $fac->addItem(new FacturaeItem([
        "name" => "Línea de producto #$i",
        "unitPriceWithoutTax" => $item['unitPriceWithoutTax'],
        "quantity" => $item['quantity'],
        "taxes" => [
          Facturae::TAX_IVA => $item['tax']
        ],
        "discounts" => [
          [
            "reason" => "Descuento",
            "rate" => $item['discount']
          ]
        ]
      ]));
    }

    // Generate invoice
    $invoiceXml = new \SimpleXMLElement($fac->export());
    $invoiceXml = $invoiceXml->Invoices->Invoice[0];

    // Validate <InvoiceTotals />
    $beforeTaxes = floatval($invoiceXml->InvoiceTotals->TotalGrossAmountBeforeTaxes);
    $taxOutputs = floatval($invoiceXml->InvoiceTotals->TotalTaxOutputs);
    $taxesWithheld = floatval($invoiceXml->InvoiceTotals->TotalTaxesWithheld);
    $invoiceTotal = floatval($invoiceXml->InvoiceTotals->InvoiceTotal);
    $actualTotal = floatval($beforeTaxes + $taxOutputs - $taxesWithheld);
    $this->assertEqualsWithDelta($actualTotal, $invoiceTotal, 0.000000001, 'Incorrect invoice totals element');

    // Validate <InvoiceLine /> items
    if ($precision === Facturae::PRECISION_LINE) {
      foreach ($invoiceXml->Items->InvoiceLine as $line) {
        $expectedGross = (float) $line->TotalCost;
        foreach ($line->DiscountsAndRebates->Discount as $discount) {
          $expectedGross -= (float) $discount->DiscountAmount;
        }
        $this->assertEqualsWithDelta($expectedGross, (float) $line->GrossAmount, 0.000000001, 'Incorrect line gross amount');
      }
    }

    // Calculate expected invoice totals
    $expectedTotal = 0;
    $expectedTaxes = [];
    $decimals = ($precision === Facturae::PRECISION_INVOICE) ? 15 : 2;
    foreach ($items as $item) {
      if (!isset($expectedTaxes[$item['tax']])) {
        $expectedTaxes[$item['tax']] = [
          "base" => 0,
          "amount" => 0
        ];
      }
      $totalCost = round($item['unitPriceWithoutTax'] * $item['quantity'], $decimals);
      $discount = round($totalCost * ($item['discount']/100), $decimals);
      $taxableBase = round($totalCost - $discount, $decimals);
      $taxAmount = round($taxableBase * ($item['tax']/100), $decimals);
      $expectedTotal += $taxableBase + $taxAmount;
      $expectedTaxes[$item['tax']]['base'] += $taxableBase;
      $expectedTaxes[$item['tax']]['amount'] += $taxAmount;
    }
    foreach ($expectedTaxes as $key=>$value) {
      $expectedTaxes[$key]['base'] = round($value['base'], 2);
      $expectedTaxes[$key]['amount'] = round($value['amount'], 2);
    }
    $expectedTotal = round($expectedTotal, 2);

    // Validate invoice total
    // NOTE: When in invoice precision mode, we use a 1 cent tolerance as this mode prioritizes accurate invoice total
    // over invoice lines totals. This is the maximum tolerance allowed by the FacturaE specification.
    $tolerance = ($precision === Facturae::PRECISION_INVOICE) ? 0.01 : 0.000000001;
    $this->assertEqualsWithDelta($expectedTotal, $invoiceTotal, $tolerance, 'Incorrect total invoice amount');

    // Validate tax totals
    foreach ($invoiceXml->TaxesOutputs->Tax as $taxNode) {
      $rate = (float) $taxNode->TaxRate;
      $actualBase = (float) $taxNode->TaxableBase->TotalAmount;
      $actualAmount = (float) $taxNode->TaxAmount->TotalAmount;
      $expectedBase = $expectedTaxes[$rate]['base'];
      $expectedAmount = $expectedTaxes[$rate]['amount'];
      $this->assertEqualsWithDelta($expectedBase, $actualBase, 0.000000001, "Incorrect taxable base for $rate% rate");
      $this->assertEqualsWithDelta($expectedAmount, $actualAmount, 0.000000001, "Incorrect tax amount for $rate% rate");
    }
  }


  /**
   * Test line precision
   */
  public function testLinePrecision() {
    foreach ([Facturae::SCHEMA_3_2, Facturae::SCHEMA_3_2_1, Facturae::SCHEMA_3_2_2] as $schema) {
      $this->runTestWithParams($schema, Facturae::PRECISION_LINE);
    }
  }


  /**
   * Test invoice precision
   */
  public function testInvoicePrecision() {
    foreach ([Facturae::SCHEMA_3_2, Facturae::SCHEMA_3_2_1, Facturae::SCHEMA_3_2_2] as $schema) {
      $this->runTestWithParams($schema, Facturae::PRECISION_INVOICE);
    }
  }


  /**
   * Test half cent rounding
   */
  public function testHalfCentRounding() {
    $fac = $this->getBaseInvoice();
    $fac->setPrecision(Facturae::PRECISION_INVOICE);
    $fac->addItem(new FacturaeItem([
      "name" => "Línea de producto #1",
      "unitPriceWithoutTax" => 1.00,
      "taxes" => [Facturae::TAX_IVA => 21]
    ]));
    $fac->addItem(new FacturaeItem([
      "name" => "Línea de producto #2",
      "unitPriceWithoutTax" => 8.50,
      "taxes" => [Facturae::TAX_IVA => 21]
    ]));

    $invoiceXml = new \SimpleXMLElement($fac->export());
    $invoiceXml = $invoiceXml->Invoices->Invoice[0];
    $this->assertEquals('2.00', (string) $invoiceXml->TaxesOutputs->Tax->TaxAmount->TotalAmount);
    $this->assertEquals('2.00', (string) $invoiceXml->InvoiceTotals->TotalTaxOutputs);
    $this->assertEquals('11.50', (string) $invoiceXml->InvoiceTotals->InvoiceTotal);
  }


  /**
   * Test withholding rounding
   */
  public function testWithholdingRounding() {
    $cases = [
      // [unit price, withholding value, is percentage, expected withheld amount, expected executable amount]
      [100.10, 5, true, '5.01', '95.09'],
      [-100.10, 5, true, '-5.01', '-95.09'],
      [100.10, 5.005, false, '5.01', '95.09'],
      [100.00, 5, true, '5.00', '95.00']
    ];
    foreach ([Facturae::SCHEMA_3_2, Facturae::SCHEMA_3_2_1, Facturae::SCHEMA_3_2_2] as $schema) {
      foreach ([Facturae::PRECISION_LINE, Facturae::PRECISION_INVOICE] as $precision) {
        foreach ($cases as $case) {
          $fac = $this->getBaseInvoice($schema);
          $fac->setPrecision($precision);
          $fac->addItem(new FacturaeItem([
            "name" => "Línea de producto",
            "unitPriceWithoutTax" => $case[0],
            "taxes" => [Facturae::TAX_IVA => 0]
          ]));
          $fac->addWithholding('Retención de garantía', $case[1], $case[2]);

          $invoiceXml = new \SimpleXMLElement($fac->export());
          $batchXml = $invoiceXml->FileHeader->Batch;
          $totalsXml = $invoiceXml->Invoices->Invoice[0]->InvoiceTotals;
          $this->assertEquals($case[3], (string) $totalsXml->AmountsWithheld->WithholdingAmount);
          $this->assertEquals($case[4], (string) $totalsXml->TotalExecutableAmount);
          $this->assertEquals($case[4], (string) $batchXml->TotalExecutableAmount->TotalAmount);
        }
      }
    }
  }
}
