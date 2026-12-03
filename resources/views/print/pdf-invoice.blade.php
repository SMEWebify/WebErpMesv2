<!doctype html>
<html lang="en">
    <head>
        <meta charset="UTF-8">
        <title>{{ $typeDocumentName}} - #{{ $Document->code }}</title>
        <style type="text/css">
            @page {
                margin: 390px 25px 50px 25px;
            }
            body {
                margin: 0px; 
                border: 1px solid {{ $Factory->pdf_header_font_color }};
            }
            * {
                font-family: Verdana, Arial, sans-serif;
            }
            a {
                color: #000;
                text-decoration: none;
            }
            table {
                font-size: smaller;
                border-collapse:collapse;
            }
            tfoot tr td {
                font-weight: bold;
                font-size: smaller;
            }
            table th
            {
                padding: 10px;
                margin-top:30px;
            }
            header { position: fixed; top: -390px; left: 0px; right: 0px; height: 390px; }
            footer { position: fixed; bottom: -50px; left: 0px; right: 0px; background-color: {{ $Factory->pdf_header_font_color }}; height: 50px; }
            footer .pagenum:before {
                content: counter(page);
            }
        </style>
        @include('print.partials.custom-styles')
    </head>
    <body>
        <header>
            <table width="100%; border: none; ">
                <tr>
                    <td align="left" style="width: 50%; background-color: {{ $Factory->pdf_header_font_color }}">
                        @if($image)
                            <img src="data:image/png;base64,{{ $image }}" alt="Logo" style="{{ \App\Support\PdfLogo::style($image, 300, 95) }}"/>
                        @endif
                    </td>
                    <td colspan="2" align="center" style="width: 400%; background-color: {{ $Factory->pdf_header_font_color }}">
                        <h2>{{ $typeDocumentName }}</h2>
                        <h3>{{ $Document->code }}</h3>
                    </td>
                </tr>
                <tr>
                    <td align="left" style="width: 40%;">
                        <h3>{{ $Factory->name }}</h3>
                        <pre>
{{ $Factory->address }}
{{ $Factory->zipcode }} {{ $Factory->city }}
{{ __('general_content.phone_trans_key') }} : {{ $Factory->phone_number }}
{{ __('general_content.email_trans_key') }} : {{ $Factory->mail }}
<br />
<br />
{{ __('general_content.date_trans_key') }} : {{ $Document->created_at?->format('Y-m-d') ?? date('Y-m-d') }}{{ ($dueDate = \App\Services\Documents\InvoicePrintMentions::dueDate($Document)) ? ' — ' . __('invoice_print.due_date') . ' : ' . $dueDate : '' }}
                        </pre>
                    </td>
                    <td align="left" style="width: 50%;">
                        @if($Document->type == 1 || empty($Document->type))
                            <h3>{{ optional($Document->companie)['label'] }} </h3>
                            <pre>
{{ optional($Document->contact)['civility'] }} {{ optional($Document->contact)['first_name'] }} {{ optional($Document->contact)['name'] }}
{{ optional($Document->adresse)['adress'] }}
{{ optional($Document->adresse)['zipcode'] }} {{ optional($Document->adresse)['city'] }} {{ optional($Document->adresse)['province'] ?? '' }}
{{ optional($Document->adresse)['country'] }}
{{ __('general_content.phone_trans_key') }} : {{ optional($Document->contact)['number'] }}
{{ __('general_content.email_trans_key') }} : {{ optional($Document->contact)['mail'] }}
<br />
{{ __('general_content.identifier_trans_key') }}: {{ $Document->Lines->first()?->OrderLine?->order?->customer_reference ?? '' }}
{{ __('general_content.delivery_notes_trans_key') }}: {{ $Document->Lines->first()?->deliveryLine?->delivery?->code ?? '' }}
                            </pre>
                        @else
<h1>{{ __('general_content.internal_order_trans_key') }}</h1>
                        @endif
                    </td>
                </tr>
            </table>
        </header>

        <footer>
            <div>
                <table width="100%">
                    <tr>
                        <td align="left" style="width: 40%;">
                            &copy; {{ date('Y') }} - {{ $Factory->name }}
                        </td>
                        <td align="right" style="width: 40%;">
                            <div class="pagenum-container">Page <span class="pagenum"></span></div>
                        </td>
                    </tr>
                </table>
            </div>
        </footer>

        <main>
            <table style="width: 100%; " >
                <thead >
                    <tr style="background-color: grey;">
                        <th align="center">{{ __('general_content.order_trans_key') }}</th>
                        <th align="center">{{ __('general_content.description_trans_key') }}</th>
                        <th align="center">{{ __('general_content.qty_trans_key') }}</th>
                        <th align="center">{{ __('general_content.unit_trans_key') }}</th>
                        <th align="center">{{ __('general_content.price_trans_key') }}</th>
                        <th align="center">{{ __('general_content.discount_trans_key') }}</th>
                        <th align="center">{{ __('general_content.delivery_date_trans_key') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($Document->Lines as $DocumentLine)
                    <tr>
                        <td align="center">{{ $DocumentLine->deliveryLine?->delivery?->code ?? $DocumentLine->OrderLine?->order['code'] ?? '-' }}</td>
                        <td>
                            {{ $DocumentLine->display_label }}<br>
                            <span style="color: #6c757d">{{ $DocumentLine->display_code }}@if(!empty($DocumentLine->display_ind)) · {{ __('general_content.plan_index_short_trans_key') }} {{ $DocumentLine->display_ind }}@endif</span>
                        </td>
                        <td>{{ $DocumentLine->qty }}</td>
                        <td>{{ $DocumentLine->display_unit_label }}</td>
                        <td>{{ $normalizeCurrency($DocumentLine->formatted_selling_price) }}</td>
                        <td align="center">{{ $DocumentLine->resolved_discount }} %</td>
                        @if($DocumentLine->OrderLine?->delivery_date )
                        <td align="center">{{ $DocumentLine->OrderLine->delivery_date }}</td>
                        @else
                        <td align="center">-</td>
                        @endif
                    </tr>
                    @empty
                        <x-EmptyDataLine col="7" text="{{ __('general_content.no_data_trans_key') }}"  />
                    @endforelse
                </tbody>
            </table>
            <hr style="color: #6c757d">
            <table width="100%">
                <tr>
                    <td align="left" style="width: 50%;">
                        @if($Document->type == 1)
                        <p class="lead"><strong>{{ __('general_content.payment_methods_trans_key') }}:</strong> {{ optional($Document->payment_method)['label'] }}</p>
                        <p class="lead"><strong>{{ __('general_content.payment_conditions_trans_key') }}:</strong> {{ optional($Document->payment_condition)['label'] }}</p>
                        @endif
                        @if($Document->comment)
                        <p class="lead"><strong>{{ __('general_content.comment_trans_key') }} :</strong></p>
                        <p class="text-muted well well-sm shadow-none" style="margin-top: 10px;">
                            {{  $Document->comment }}
                        </p>
                        @endif
                    </td>
                    <td align="right" style="width: 50%;">
                        <table width="80%">
                            <tr>
                                <th align="right" style="width:50%">{{ __('general_content.sub_total_trans_key') }}:</th> 
                                <td align="right" style="width:30%">{{ $normalizeCurrency($formattedSubPrice) }} </td>
                            </tr>
                            @forelse($vatPrice as $key => $value)
                            <tr>
                                <td align="right" style="width:50%">{{ __('general_content.tax_trans_key') }} {{ number_format((float) $vatPrice[$key][0], 2, '.', '') }} %</td>
                                <td align="right" style="width:30%">{{ $normalizeCurrency(number_format((float) $vatPrice[$key][1], 2, '.', '')) }}</td>
                            </tr>
                            @empty
                            <tr>
                                <td align="right" style="width:50%">{{ __('general_content.no_tax_trans_key') }}</td> 
                                <td align="right" style="width:30%"> </td>
                            </tr>
                            @endforelse
                            <tr  style=" background-color: {{ $Factory->pdf_header_font_color }}">
                                <th align="right" style="width:50%">{{ __('general_content.total_trans_key') }} :</th> 
                                <td align="right" style="width:30%">{{ $normalizeCurrency($formattedTotalPrice) }}</td>
                            </tr>
                        </table>
                    </td>
                </tr>
            </table>
            @include('print.partials.invoice-mentions')
        </main>
    </body>
</html>
