<!DOCTYPE html>
@php
    $legalLinksExternal = \App\Support\LegalLinks::isExternal();
@endphp
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="color-scheme" content="light" />
    <meta name="supported-color-schemes" content="light" />
    <title>@yield('title')</title>
    <style>
        .mail-content p {
            margin: 0 0 16px;
            color: #393d56;
            font-size: 15px;
            line-height: 24px;
        }
        .mail-content h2 {
            margin: 22px 0 10px;
            color: #1d2036;
            font-size: 18px;
            line-height: 24px;
        }
        .mail-content h3 {
            margin: 18px 0 8px;
            color: #292d45;
            font-size: 15px;
            line-height: 22px;
        }
        .mail-content ul,
        .mail-content ol {
            padding-left: 22px;
            color: #393d56;
        }
        .mail-content a {
            color: #7e22ce;
        }
        .digest-table {
            width: 100%;
            margin: 4px 0 20px;
            border-collapse: collapse;
        }
        .digest-table th,
        .digest-table td {
            padding: 10px 8px;
            border-bottom: 1px solid #dcd9e8;
            color: #393d56;
            font-size: 14px;
            line-height: 20px;
            text-align: left;
            vertical-align: top;
        }
        .digest-table th {
            color: #50546d;
            font-weight: 700;
        }
        .digest-monitoring-name {
            color: #1d2036;
        }
        .digest-monitoring-target {
            color: #686b86;
            word-break: break-word;
            overflow-wrap: anywhere;
        }
        .digest-mobile-label {
            display: none;
            color: #686b86;
            font-size: 11px;
            font-weight: 700;
        }
        /* Must outrank ".mail-content a" without !important, which some mail clients drop. */
        .mail-content .mail-button {
            display: inline-block;
            padding: 12px 20px;
            border: 1px solid #7e22ce;
            border-radius: 24px;
            background-color: #7e22ce;
            color: #ffffff;
            font-size: 14px;
            font-weight: 700;
            line-height: 20px;
            text-decoration: none;
        }
        .mail-content .mail-secondary-button {
            display: inline-block;
            padding: 11px 18px;
            border: 1px solid #c5c3d6;
            border-radius: 24px;
            background-color: #ffffff;
            color: #393d56;
            font-size: 14px;
            font-weight: 700;
            line-height: 20px;
            text-decoration: none;
        }
        @media only screen and (max-width: 640px) {
            .mail-frame {
                padding: 16px 8px !important;
            }
            .mail-shell {
                width: 100% !important;
            }
            .mail-header,
            .mail-content-cell,
            .mail-footer {
                padding-left: 20px !important;
                padding-right: 20px !important;
            }
            .mail-title {
                font-size: 28px !important;
                line-height: 34px !important;
            }
            .digest-monitorings-table,
            .digest-monitorings-table thead,
            .digest-monitorings-table tbody,
            .digest-monitorings-table tr,
            .digest-monitorings-table th,
            .digest-monitorings-table td {
                display: block !important;
                width: 100% !important;
            }
            .digest-monitorings-table thead {
                display: none !important;
            }
            .digest-monitoring-row {
                margin-bottom: 12px !important;
                padding: 12px !important;
                border: 1px solid #dcd9e8 !important;
            }
            .digest-monitoring-row td {
                padding: 7px 0 !important;
                border-bottom: 1px solid #dcd9e8 !important;
            }
            .digest-monitoring-row td:last-child {
                border-bottom: 0 !important;
            }
            .digest-mobile-label {
                display: block !important;
                margin-bottom: 2px !important;
            }
            .alert-detail-cell {
                display: block !important;
                width: auto !important;
                border-radius: 8px !important;
            }
        }
    </style>
</head>
<body
    style="
        margin: 0;
        padding: 0;
        background-color: #f5f3fa;
        color: #393d56;
        font-family: Sen, Arial, sans-serif;
        line-height: 1.55;
        -webkit-text-size-adjust: 100%;
    "
>
    <table
        role="presentation"
        width="100%"
        cellpadding="0"
        cellspacing="0"
        border="0"
        bgcolor="#f5f3fa"
        style="width: 100%; background-color: #f5f3fa"
    >
        <tr>
            <td class="mail-frame" align="center" style="padding: 32px 16px">
                <table
                    class="mail-shell"
                    role="presentation"
                    width="600"
                    cellpadding="0"
                    cellspacing="0"
                    border="0"
                    style="width: 100%; max-width: 600px; margin: 0 auto"
                >
                    <tr>
                        <td
                            class="mail-header"
                            bgcolor="#1d2036"
                            style="padding: 28px 32px 30px; background-color: #1d2036; border-radius: 14px 14px 0 0"
                        >
                            <a
                                href="{{ rtrim((string) config('app.url'), '/') }}"
                                style="color: #fbfaff; text-decoration: none"
                            >
                                <span
                                    class="mail-logo-mark"
                                    style="
                                        display: inline-block;
                                        width: 38px;
                                        height: 38px;
                                        border-radius: 10px;
                                        background-color: #7e22ce;
                                        color: #ffffff;
                                        font-size: 15px;
                                        font-weight: 800;
                                        line-height: 38px;
                                        text-align: center;
                                        vertical-align: middle;
                                    "
                                >WG</span>
                                <span
                                    class="mail-brand-copy"
                                    style="display: inline-block; margin-left: 10px; vertical-align: middle"
                                >
                                    <span
                                        class="mail-brand-name"
                                        style="
                                            display: block;
                                            color: #fbfaff;
                                            font-size: 17px;
                                            font-weight: 700;
                                            line-height: 22px;
                                        "
                                    >{{ __('app.name') }}</span>
                                    <span
                                        class="mail-brand-subtitle"
                                        style="display: block; color: #dcd9e8; font-size: 11px; line-height: 16px"
                                    >{{ __('mail.general.brand_subtitle') }}</span>
                                </span>
                            </a>
                            @hasSection('eyebrow')
                                <p
                                    class="mail-eyebrow"
                                    style="
                                        margin: 22px 0 8px;
                                        color: #c5c3d6;
                                        font-size: 12px;
                                        font-weight: 700;
                                        line-height: 18px;
                                    "
                                >
                                    @yield('eyebrow')
                                </p>
                            @endif
                            <h1
                                class="mail-title"
                                style="margin: 0; color: #fbfaff; font-size: 32px; font-weight: 750; line-height: 38px"
                            >
                                @hasSection('headline')
                                    @yield('headline')
                                @else
                                    @yield('title')
                                @endif
                            </h1>
                        </td>
                    </tr>
                    <tr>
                        <td
                            class="mail-content-cell"
                            bgcolor="#ffffff"
                            style="
                                padding: 30px 32px;
                                background-color: #ffffff;
                                border: 1px solid #dcd9e8;
                                border-top: 0;
                                @yield('content-cell-style')
                            "
                        >
                            <div class="mail-content" style="color: #393d56; font-size: 15px; line-height: 1.6">
                                @yield('content')
                            </div>
                        </td>
                    </tr>
                    <tr>
                        <td
                            class="mail-footer"
                            align="center"
                            style="padding: 20px 24px 0; color: #686b86; font-size: 12px; line-height: 19px"
                        >
                            <p style="margin: 0 0 8px; color: #686b86">
                                &copy; {{ date('Y') }} {{ __('app.name') }}. {{ __('app.legal.footer_content') }}
                            </p>
                            <p class="mail-legal-links" style="margin: 0 0 8px">
                                @if (config('app.marketing_url'))
                                    <a
                                        href="{{ config('app.marketing_url') }}"
                                        target="_blank"
                                        rel="noopener"
                                        style="margin: 0 5px; color: #50546d; text-decoration: underline"
                                    >{{ __('app.marketing_site') }}</a>
                                @endif
                                <a
                                    href="{{ \App\Support\LegalLinks::imprint() }}"
                                    @if ($legalLinksExternal) target="_blank" rel="noopener" @endif
                                    style="margin: 0 5px; color: #50546d; text-decoration: underline"
                                >{{ __('app.legal.imprint') }}</a>
                                <a
                                    href="{{ \App\Support\LegalLinks::termsOfUse() }}"
                                    @if ($legalLinksExternal) target="_blank" rel="noopener" @endif
                                    style="margin: 0 5px; color: #50546d; text-decoration: underline"
                                >{{ __('app.legal.terms_of_use') }}</a>
                                <a
                                    href="{{ \App\Support\LegalLinks::privacyPolicy() }}"
                                    @if ($legalLinksExternal) target="_blank" rel="noopener" @endif
                                    style="margin: 0 5px; color: #50546d; text-decoration: underline"
                                >{{ __('app.legal.privacy_policy') }}</a>
                            </p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
