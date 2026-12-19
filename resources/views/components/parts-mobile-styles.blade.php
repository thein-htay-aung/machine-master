<style>
    .parts-stock-badge {
        font-size: 0.7em;
        justify-self: start;
        align-self: center;
    }

    @media (max-width: 767.98px) {
        .parts-mobile-page #appMain .container-fluid {
            padding-left: 0.5rem !important;
            padding-right: 0.5rem !important;
        }

        .parts-mobile-page .card-header {
            flex-wrap: wrap;
            gap: 0.75rem;
        }

        .parts-mobile-page .card-body {
            padding: 0.75rem;
        }

        .parts-mobile-page form[method="GET"] > [class*="col-md-"] {
            width: 50%;
            min-width: 0;
        }

        .parts-mobile-page form[method="GET"] > [class*="col-md-"]:last-child {
            width: 100%;
        }

        .parts-mobile-page .form-control,
        .parts-mobile-page .form-select {
            min-width: 0;
            max-width: 100%;
        }

        .parts-mobile-page .parts-mobile-ready {
            overflow-x: visible;
            max-height: none !important;
        }

        .parts-mobile-page .parts-mobile-table,
        .parts-mobile-page .parts-mobile-table tbody,
        .parts-mobile-page .parts-mobile-table tfoot,
        .parts-mobile-page .parts-mobile-table tr,
        .parts-mobile-page .parts-mobile-table td {
            display: block;
            width: 100%;
            min-width: 0;
        }

        .parts-mobile-page .parts-mobile-table thead {
            display: none;
        }

        .parts-mobile-page .parts-mobile-table tr {
            border: 1px solid #dee2e6;
            border-radius: 0.375rem;
            margin-bottom: 0.75rem;
            padding: 0.5rem 0.75rem;
        }

        .parts-mobile-page .parts-mobile-table td {
            border: 0;
            box-shadow: none;
            padding: 0.35rem 0;
            overflow-wrap: anywhere;
        }

        .parts-mobile-page .parts-mobile-list td[data-mobile-label] {
            display: grid;
            grid-template-columns: minmax(5rem, 38%) minmax(0, 1fr);
            gap: 0.5rem;
            text-align: left !important;
        }

        .parts-mobile-page .parts-mobile-list td[data-mobile-label]::before,
        .parts-mobile-page .parts-mobile-entry td[data-mobile-label]::before {
            content: attr(data-mobile-label);
            color: #6c757d;
            font-size: 0.875rem;
            font-weight: 500;
        }

        .parts-mobile-page .parts-mobile-entry td[data-mobile-label]::before {
            display: block;
            margin-bottom: 0.25rem;
            text-align: left;
        }

        .parts-mobile-page .parts-mobile-entry td {
            text-align: left !important;
        }

        .parts-mobile-page .parts-mobile-table tfoot th {
            display: block;
            width: 100%;
            border: 0;
            box-shadow: none;
            padding: 0.35rem 0;
            text-align: left !important;
        }

        .parts-mobile-page .parts-mobile-table tfoot th:empty {
            display: none;
        }

        .parts-mobile-page .parts-mobile-list .d-flex {
            justify-content: flex-start !important;
        }

        .parts-mobile-page .parts-mobile-list .btn,
        .parts-mobile-page .parts-mobile-entry .remove-item-row {
            padding: 0.35rem !important;
        }

        .parts-mobile-page .pagination {
            flex-wrap: wrap;
        }

        .parts-mobile-page .table-responsive:not(.parts-mobile-ready) th,
        .parts-mobile-page .table-responsive:not(.parts-mobile-ready) td {
            overflow-wrap: anywhere;
        }
    }
</style>
