@php
    // E-Rechnung nach EN 16931 (CII), die Reihenfolge der Elemente ist vom Standard vorgegeben
    $betrag = fn ($wert) => number_format((float) $wert, 2, '.', '');
    $tag = fn (string $iso) => date('Ymd', strtotime($iso));
    $firma = $rechnung->company;
    $kunde = $rechnung->kontakt;
    // shortcut: 0 % is always "exempt" (E), which fits § 19 UStG; reverse charge (AE) and exports need the VAT id of the customer and a choice of reason
    $kategorie = (float) $rechnung->steuersatz === 0.0 ? 'E' : 'S';
    $einheiten = ['stunden' => 'HUR', 'tage' => 'DAY', 'anzahl' => 'H87', 'pauschal' => 'LS'];
@endphp
{!! '<'.'?xml version="1.0" encoding="UTF-8"?'.'>' !!}
<rsm:CrossIndustryInvoice xmlns:rsm="urn:un:unece:uncefact:data:standard:CrossIndustryInvoice:100" xmlns:ram="urn:un:unece:uncefact:data:standard:ReusableAggregateBusinessInformationEntity:100" xmlns:udt="urn:un:unece:uncefact:data:standard:UnqualifiedDataType:100">
  <rsm:ExchangedDocumentContext>
    <ram:GuidelineSpecifiedDocumentContextParameter><ram:ID>urn:cen.eu:en16931:2017</ram:ID></ram:GuidelineSpecifiedDocumentContextParameter>
  </rsm:ExchangedDocumentContext>
  <rsm:ExchangedDocument>
    <ram:ID>{{ $rechnung->rechnungsnummer }}</ram:ID>
    <ram:TypeCode>380</ram:TypeCode>
    <ram:IssueDateTime><udt:DateTimeString format="102">{{ $tag($rechnung->rechnungsdatum) }}</udt:DateTimeString></ram:IssueDateTime>
  </rsm:ExchangedDocument>
  <rsm:SupplyChainTradeTransaction>
@foreach ($rechnung->zeilen->sortBy('id')->values() as $zeile)
    <ram:IncludedSupplyChainTradeLineItem>
      <ram:AssociatedDocumentLineDocument><ram:LineID>{{ $loop->iteration }}</ram:LineID></ram:AssociatedDocumentLineDocument>
      <ram:SpecifiedTradeProduct>
        <ram:Name>{{ $zeile->titel }}</ram:Name>
@if (filled($zeile->beschreibung))
        <ram:Description>{{ $zeile->beschreibung }}</ram:Description>
@endif
      </ram:SpecifiedTradeProduct>
      <ram:SpecifiedLineTradeAgreement><ram:NetPriceProductTradePrice><ram:ChargeAmount>{{ $betrag($zeile->einzelpreis) }}</ram:ChargeAmount></ram:NetPriceProductTradePrice></ram:SpecifiedLineTradeAgreement>
      <ram:SpecifiedLineTradeDelivery><ram:BilledQuantity unitCode="{{ $einheiten[$zeile->typ] }}">{{ $betrag($zeile->menge) }}</ram:BilledQuantity></ram:SpecifiedLineTradeDelivery>
      <ram:SpecifiedLineTradeSettlement>
        <ram:ApplicableTradeTax>
          <ram:TypeCode>VAT</ram:TypeCode>
          <ram:CategoryCode>{{ $kategorie }}</ram:CategoryCode>
          <ram:RateApplicablePercent>{{ $betrag($rechnung->steuersatz) }}</ram:RateApplicablePercent>
        </ram:ApplicableTradeTax>
        <ram:SpecifiedTradeSettlementLineMonetarySummation><ram:LineTotalAmount>{{ $betrag($zeile->gesamt()) }}</ram:LineTotalAmount></ram:SpecifiedTradeSettlementLineMonetarySummation>
      </ram:SpecifiedLineTradeSettlement>
    </ram:IncludedSupplyChainTradeLineItem>
@endforeach
    <ram:ApplicableHeaderTradeAgreement>
      <ram:SellerTradeParty>
        <ram:ID>{{ $firma->ustid ?: $firma->steuernummer }}</ram:ID>
        <ram:Name>{{ $firma->firmenname }}</ram:Name>
        <ram:DefinedTradeContact>
          <ram:PersonName>{{ $firma->inhaber_name }}</ram:PersonName>
@if (filled($firma->telefon))
          <ram:TelephoneUniversalCommunication><ram:CompleteNumber>{{ $firma->telefon }}</ram:CompleteNumber></ram:TelephoneUniversalCommunication>
@endif
          <ram:EmailURIUniversalCommunication><ram:URIID>{{ $firma->email }}</ram:URIID></ram:EmailURIUniversalCommunication>
        </ram:DefinedTradeContact>
        <ram:PostalTradeAddress>
          <ram:PostcodeCode>{{ $firma->plz }}</ram:PostcodeCode>
          <ram:LineOne>{{ $firma->strasse }}</ram:LineOne>
          <ram:CityName>{{ $firma->ort }}</ram:CityName>
          <ram:CountryID>{{ $firma->land }}</ram:CountryID>
        </ram:PostalTradeAddress>
        <ram:URIUniversalCommunication><ram:URIID schemeID="EM">{{ $firma->email }}</ram:URIID></ram:URIUniversalCommunication>
@if (filled($firma->steuernummer))
        <ram:SpecifiedTaxRegistration><ram:ID schemeID="FC">{{ $firma->steuernummer }}</ram:ID></ram:SpecifiedTaxRegistration>
@endif
@if (filled($firma->ustid))
        <ram:SpecifiedTaxRegistration><ram:ID schemeID="VA">{{ $firma->ustid }}</ram:ID></ram:SpecifiedTaxRegistration>
@endif
      </ram:SellerTradeParty>
      <ram:BuyerTradeParty>
        <ram:ID>{{ $kunde->kontaktnummer }}</ram:ID>
        <ram:Name>{{ $kunde->firmenname ?: $kunde->ansprechpartner }}</ram:Name>
@if (filled($kunde->firmenname) && filled($kunde->ansprechpartner))
        <ram:DefinedTradeContact><ram:PersonName>{{ $kunde->ansprechpartner }}</ram:PersonName></ram:DefinedTradeContact>
@endif
        <ram:PostalTradeAddress>
          <ram:PostcodeCode>{{ $kunde->plz }}</ram:PostcodeCode>
          <ram:LineOne>{{ $kunde->strasse }}</ram:LineOne>
          <ram:CityName>{{ $kunde->ort }}</ram:CityName>
          <ram:CountryID>{{ $kunde->land }}</ram:CountryID>
        </ram:PostalTradeAddress>
@if (filled($kunde->email))
        <ram:URIUniversalCommunication><ram:URIID schemeID="EM">{{ $kunde->email }}</ram:URIID></ram:URIUniversalCommunication>
@endif
      </ram:BuyerTradeParty>
    </ram:ApplicableHeaderTradeAgreement>
    <ram:ApplicableHeaderTradeDelivery>
      <ram:ActualDeliverySupplyChainEvent><ram:OccurrenceDateTime><udt:DateTimeString format="102">{{ $tag($rechnung->leistungsdatum_bis ?? $rechnung->leistungsdatum_von) }}</udt:DateTimeString></ram:OccurrenceDateTime></ram:ActualDeliverySupplyChainEvent>
    </ram:ApplicableHeaderTradeDelivery>
    <ram:ApplicableHeaderTradeSettlement>
      <ram:PaymentReference>{{ $rechnung->rechnungsnummer }}</ram:PaymentReference>
      <ram:InvoiceCurrencyCode>EUR</ram:InvoiceCurrencyCode>
      <ram:SpecifiedTradeSettlementPaymentMeans>
        <ram:TypeCode>58</ram:TypeCode>
        <ram:PayeePartyCreditorFinancialAccount><ram:IBANID>{{ str_replace(' ', '', $firma->iban) }}</ram:IBANID></ram:PayeePartyCreditorFinancialAccount>
        <ram:PayeeSpecifiedCreditorFinancialInstitution><ram:BICID>{{ $firma->bic }}</ram:BICID></ram:PayeeSpecifiedCreditorFinancialInstitution>
      </ram:SpecifiedTradeSettlementPaymentMeans>
      <ram:ApplicableTradeTax>
        <ram:CalculatedAmount>{{ $betrag($rechnung->steuer_betrag) }}</ram:CalculatedAmount>
        <ram:TypeCode>VAT</ram:TypeCode>
@if ($kategorie === 'E')
        <ram:ExemptionReason>{{ $rechnung->steuer_hinweis ?: 'Steuerfrei' }}</ram:ExemptionReason>
@endif
        <ram:BasisAmount>{{ $betrag($rechnung->netto_betrag) }}</ram:BasisAmount>
        <ram:CategoryCode>{{ $kategorie }}</ram:CategoryCode>
        <ram:RateApplicablePercent>{{ $betrag($rechnung->steuersatz) }}</ram:RateApplicablePercent>
      </ram:ApplicableTradeTax>
@if ($rechnung->leistungsdatum_bis)
      <ram:BillingSpecifiedPeriod>
        <ram:StartDateTime><udt:DateTimeString format="102">{{ $tag($rechnung->leistungsdatum_von) }}</udt:DateTimeString></ram:StartDateTime>
        <ram:EndDateTime><udt:DateTimeString format="102">{{ $tag($rechnung->leistungsdatum_bis) }}</udt:DateTimeString></ram:EndDateTime>
      </ram:BillingSpecifiedPeriod>
@endif
      <ram:SpecifiedTradePaymentTerms><ram:DueDateDateTime><udt:DateTimeString format="102">{{ $tag($rechnung->faelligkeitsdatum) }}</udt:DateTimeString></ram:DueDateDateTime></ram:SpecifiedTradePaymentTerms>
      <ram:SpecifiedTradeSettlementHeaderMonetarySummation>
        <ram:LineTotalAmount>{{ $betrag($rechnung->netto_betrag) }}</ram:LineTotalAmount>
        <ram:TaxBasisTotalAmount>{{ $betrag($rechnung->netto_betrag) }}</ram:TaxBasisTotalAmount>
        <ram:TaxTotalAmount currencyID="EUR">{{ $betrag($rechnung->steuer_betrag) }}</ram:TaxTotalAmount>
        <ram:GrandTotalAmount>{{ $betrag($rechnung->brutto_betrag) }}</ram:GrandTotalAmount>
        <ram:DuePayableAmount>{{ $betrag($rechnung->brutto_betrag) }}</ram:DuePayableAmount>
      </ram:SpecifiedTradeSettlementHeaderMonetarySummation>
    </ram:ApplicableHeaderTradeSettlement>
  </rsm:SupplyChainTradeTransaction>
</rsm:CrossIndustryInvoice>
