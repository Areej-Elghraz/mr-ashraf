{{-- Catalog document head. $css is the committed design CSS (trusted file content, fonts inlined). --}}
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=794, initial-scale=1.0" />
    <title>{{ $title }}</title>
    <style>
{!! $css !!}
    </style>
    {{-- The platform logo, embedded once and shown by every page header (partials/header). --}}
    <style>
.catalog-header__logo { background: url('{{ $logo }}') center / 100% 100% no-repeat; }
    </style>
</head>
<body>
