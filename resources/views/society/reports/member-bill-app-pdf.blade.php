{{-- ELT Society app: one member bill as a PDF, with the SAME layout as the website's Print Bill (bill + receipt,
     _member_bill_body + _bill_styles). Small overrides below only make the browser layout work in DomPDF. --}}
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
@include('society.reports._bill_styles')
<style>
    @page { margin: 22px 24px; }
    body { margin: 0; }
    .bill-report, .bill-report table { font-family: 'DejaVu Sans', Helvetica, Arial, sans-serif; font-size: 9.5px; color: #222; line-height: 1.35; }
    .bill-report h5 { font-size: 13px; margin: 6px 0 2px; }
    .bill-report .address-heading { font-size: 9.5px; }
    .bill-report .bill, .bill-report .receipt-title { font-size: 12px; margin: 4px 0; }
    /* bootstrap grid without box-sizing: no side padding so the columns fit on one line */
    .bill-report .row { margin-left: 0; margin-right: 0; }
    /* DomPDF mixes up nested floats: lay the grid columns out as inline blocks instead */
    .bill-report [class*="col-md-"], .bill-report [class*="col-sm-"], .bill-report [class*="col-xs-"] { float: none !important; display: inline-block; vertical-align: top; padding-left: 4px; padding-right: 4px; }
    .bill-report .pull-right { float: none; display: block; text-align: right; }
    .bill-report .col-md-12, .bill-report .col-xs-12 { width: 98%; }
    .bill-report .col-md-9, .bill-report .col-xs-9 { width: 72%; } .bill-report .col-md-3, .bill-report .col-xs-3, .bill-report .col-sm-3 { width: 23%; }
    .bill-report .col-md-8, .bill-report .col-xs-8 { width: 64%; } .bill-report .col-md-4, .bill-report .col-xs-4, .bill-report .col-sm-4 { width: 31%; }
    .bill-report .col-md-7, .bill-report .col-xs-7 { width: 56%; } .bill-report .col-md-5, .bill-report .col-xs-5, .bill-report .col-sm-5 { width: 39%; }
    .bill-report .col-md-6 { width: 47%; }
    .bill-report .bill-outer-border { border: 1px solid #515151; overflow: visible; padding: 0 0 6px; }
    .bill-report .table-bordered, .bill-report .table-bordered th, .bill-report .table-bordered td { border: 1px solid #8a8a8a; }
    .bill-report table th, .bill-report table td { padding: 2px 4px !important; vertical-align: top; }
    .bill-report table th { background: #f2f2f2; font-weight: bold; }
    .bill-report .society-print-bill { margin: 0; page-break-after: auto; }
    .bill-report .simple-border-dotted { border-top: 1px dashed #8a8a8a; border-bottom: 0; border-left: 0; border-right: 0; margin: 8px 0; }
    /* DomPDF has no :after clearfix - start the tables and lines below the floated header blocks */
    .bill-report table, .bill-report .simple-border, .bill-report .simple-border-dotted, .bill-report .clearfix, .bill-report .receipt-title { clear: both; }
    .bill-report, .bill-report * { font-family: 'DejaVu Sans', Helvetica, Arial, sans-serif !important; }
    .bill-report h5 { font-weight: bold; }
    .bill-report table { width: 99.4%; margin: 0 auto; }
    .bill-report img { display: none; } /* signature image path is a website file; not loaded in the PDF */
</style>
</head>
<body>
<div class="bill-report">
    @include('society.reports._member_bill_body')
</div>
</body>
</html>
