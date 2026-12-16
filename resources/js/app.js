import './bootstrap';
import { createRoot } from 'react-dom/client';
import React from 'react';
import { installRowLinks } from './lib/rowLink.js';
import { bindBladeRewriteButtons, bindRichRewriteButtons } from './lib/aiRewrite.js';
import { bindReadAloudButtons } from './lib/readAloud.js';

// Tableaux Blade : <tr data-row-href="…"> s'ouvre au clic sur la ligne
installRowLinks();
// « Réécrire sans fautes » des champs <x-FormTextareaComment rewrite>.
bindBladeRewriteButtons();
// … et sous les éditeurs riches (include/ai-rewrite-rich).
bindRichRewriteButtons();
// « Lire à voix haute » (include/read-aloud-button, lecture facilitée).
bindReadAloudButtons();

function parseJsonAttribute(value) {
    if (!value) return null;
    try {
        return JSON.parse(value);
    } catch (error) {
        console.warn('Unable to parse JSON attribute', value, error);
        return null;
    }
}

async function mountKanbanBoard() {
    const element = document.getElementById('card');
    if (!element) return;

    const { default: KanbanBoard } = await import('./components/KanbanBoard.jsx');
    const initialData = element.dataset.initialData
        ? JSON.parse(element.dataset.initialData)
        : [];
    const releaseTrans = element.dataset.releaseTrans
        ? JSON.parse(element.dataset.releaseTrans)
        : {};

    createRoot(element).render(
        React.createElement(KanbanBoard, { initialData, releaseTrans })
    );
}

async function mountDocumentTable() {
    const element = document.getElementById('document-table-app');
    if (!element) return;

    const { default: DocumentTable } = await import('./components/DocumentTable.jsx');
    const initialDocuments = element.dataset.documents
        ? JSON.parse(element.dataset.documents)
        : [];
    const translations = element.dataset.translations
        ? JSON.parse(element.dataset.translations)
        : {};

    createRoot(element).render(
        React.createElement(DocumentTable, { initialDocuments, translations })
    );
}

async function mountWhiteboard() {
    const element = document.getElementById('whiteboard-app');
    if (!element) return;

    const { default: Whiteboard } = await import('./components/Whiteboard.jsx');

    const props = {};

    if (element.hasAttribute('data-initial-whiteboard-id')) {
        const id = element.getAttribute('data-initial-whiteboard-id');
        if (id !== null && id !== '' && id !== 'null' && id !== 'undefined') {
            const numericId = Number(id);
            if (!Number.isNaN(numericId)) {
                props.initialWhiteboardId = numericId;
            }
        }
    }

    if (element.dataset.initialWhiteboard) {
        props.initialWhiteboard = parseJsonAttribute(element.dataset.initialWhiteboard);
    }
    if (element.dataset.initialSnapshots) {
        props.initialSnapshots = parseJsonAttribute(element.dataset.initialSnapshots) || [];
    }
    if (element.dataset.initialFiles) {
        props.initialFiles = parseJsonAttribute(element.dataset.initialFiles) || [];
    }
    if (element.dataset.endpoints) {
        props.endpoints = parseJsonAttribute(element.dataset.endpoints) || {};
    }

    createRoot(element).render(React.createElement(Whiteboard, props));
}

async function mountNestingPage() {
    const element = document.getElementById('nesting-app');
    if (!element) return;

    const { default: NestingPage } = await import('./components/NestingPage.jsx');
    createRoot(element).render(React.createElement(NestingPage, {
        engineEnabled: element.dataset.engineEnabled === '1',
        remnantsEnabled: element.dataset.remnantsEnabled === '1',
        defaultSpacing: Number(element.dataset.defaultSpacing ?? 5),
        commercial: parseJsonAttribute(element.dataset.commercial) || {},
        reorderUrl: element.dataset.reorderUrl || null,
    }));
}

async function mountToolConfigurator() {
    const element = document.getElementById('tool-configurator-app');
    if (!element) return;

    const { default: ToolConfigurator } = await import('./components/ToolConfigurator.jsx');
    createRoot(element).render(React.createElement(ToolConfigurator, {
        storeUrl: element.dataset.storeUrl,
        indexUrl: element.dataset.indexUrl,
        currency: element.dataset.currency,
        stockOptions: parseJsonAttribute(element.dataset.stockOptions) || {},
    }));
}

async function mountReorderPage() {
    const element = document.getElementById('reorder-app');
    if (!element) return;

    const { default: ReorderPage } = await import('./components/ReorderPage.jsx');
    createRoot(element).render(React.createElement(ReorderPage, {
        endpoints: parseJsonAttribute(element.dataset.endpoints) || {},
        scope:     element.dataset.scope,
        products:  parseJsonAttribute(element.dataset.products) || [],
        quantities: parseJsonAttribute(element.dataset.quantities) || {},
        currency:  element.dataset.currency,
        trans:     parseJsonAttribute(element.dataset.trans) || {},
    }));
}

async function mountQuotesIndex() {
    const element = document.getElementById('quotes-index-app');
    if (!element) return;

    const { default: QuotesIndex } = await import('./components/QuotesIndex.jsx');
    const parse = (attr) => {
        try { return JSON.parse(element.dataset[attr] ?? 'null'); } catch { return null; }
    };

    createRoot(element).render(
        React.createElement(QuotesIndex, {
            kpi:           parse('kpi')          ?? {},
            chartData:     parse('chart')        ?? {},
            topCustomers:  parse('topCustomers') ?? [],
            quotesByUser:  parse('quotesByUser') ?? {},
            endpoints:     parse('endpoints')    ?? {},
            trans:         parse('trans')        ?? {},
            companieId:    parse('companieId')   ?? null,
        })
    );
}

async function mountLeadsIndex() {
    const element = document.getElementById('leads-index-app');
    if (!element) return;

    const { default: LeadsIndex } = await import('./components/LeadsIndex.jsx');
    const parse = (attr) => {
        try { return JSON.parse(element.dataset[attr] ?? 'null'); } catch { return null; }
    };

    createRoot(element).render(
        React.createElement(LeadsIndex, {
            kpi:        parse('kpi')        ?? {},
            chart:      parse('chart')      ?? [],
            byCompany:  parse('byCompany')  ?? [],
            byPriority: parse('byPriority') ?? [],
            byUser:     parse('byUser')     ?? [],
            endpoints:  parse('endpoints')  ?? {},
            trans:      parse('trans')      ?? {},
            companieId: parse('companieId') ?? null,
        })
    );
}

async function mountOpportunitiesIndex() {
    const element = document.getElementById('opportunities-index-app');
    if (!element) return;

    const { default: OpportunitiesIndex } = await import('./components/OpportunitiesIndex.jsx');
    const parse = (attr) => {
        try { return JSON.parse(element.dataset[attr] ?? 'null'); } catch { return null; }
    };

    createRoot(element).render(
        React.createElement(OpportunitiesIndex, {
            kpi:        parse('kpi')        ?? {},
            chart:      parse('chart')      ?? [],
            activities: parse('activities') ?? [],
            byCompany:  parse('byCompany')  ?? [],
            byAmount:   parse('byAmount')   ?? [],
            endpoints:  parse('endpoints')  ?? {},
            trans:      parse('trans')      ?? {},
            companieId: parse('companieId') ?? null,
        })
    );
}

async function mountOrdersIndex() {
    const element = document.getElementById('orders-index-app');
    if (!element) return;

    const { default: OrdersIndex } = await import('./components/OrdersIndex.jsx');
    const parse = (attr) => {
        try { return JSON.parse(element.dataset[attr] ?? 'null'); } catch { return null; }
    };

    createRoot(element).render(
        React.createElement(OrdersIndex, {
            kpi:          parse('kpi')          ?? {},
            chartData:    parse('chart')        ?? {},
            topCustomers: parse('topCustomers') ?? [],
            endpoints:    parse('endpoints')    ?? {},
            trans:        parse('trans')        ?? {},
            companieId:   parse('companieId')   ?? null,
        })
    );
}

async function mountPurchasesIndex() {
    const element = document.getElementById('purchases-index-app');
    if (!element) return;

    const { default: PurchasesIndex } = await import('./components/PurchasesIndex.jsx');
    const parse = (attr) => {
        try { return JSON.parse(element.dataset[attr] ?? 'null'); } catch { return null; }
    };

    createRoot(element).render(
        React.createElement(PurchasesIndex, {
            kpi:                   parse('kpi')                   ?? {},
            chartData:             parse('chart')                 ?? {},
            topSuppliers:          parse('topSuppliers')          ?? [],
            fastestSuppliers:      parse('fastestSuppliers')      ?? [],
            slowestSuppliers:      parse('slowestSuppliers')      ?? [],
            compositeIndicators:   parse('compositeIndicators')   ?? [],
            suppliersToRequalify:  parse('suppliersToRequalify')  ?? [],
            onTimeDelivery:        parse('onTimeDelivery')        ?? null,
            topProducts:           parse('topProducts')           ?? [],
            endpoints:             parse('endpoints')             ?? {},
            trans:                 parse('trans')                 ?? {},
            companieId:            parse('companieId')            ?? null,
        })
    );
}

async function mountPurchaseInvoicesIndex() {
    const element = document.getElementById('purchase-invoices-index-app');
    if (!element) return;

    const { default: PurchaseInvoicesIndex } = await import('./components/PurchaseInvoicesIndex.jsx');
    const parse = (attr) => {
        try { return JSON.parse(element.dataset[attr] ?? 'null'); } catch { return null; }
    };
    createRoot(element).render(
        React.createElement(PurchaseInvoicesIndex, {
            kpi:       parse('kpi')       ?? {},
            chartData: parse('chart')     ?? {},
            endpoints: parse('endpoints') ?? {},
            trans:     parse('trans')     ?? {},
        })
    );
}

async function mountQuoteLinesIndex() {
    const element = document.getElementById('quote-lines-index-app');
    if (!element) return;

    const { default: QuoteLinesIndex } = await import('./components/QuoteLinesIndex.jsx');
    const parse = (attr) => {
        try { return JSON.parse(element.dataset[attr] ?? 'null'); } catch { return null; }
    };
    createRoot(element).render(
        React.createElement(QuoteLinesIndex, {
            endpoints: parse('endpoints') ?? {},
            trans:     parse('trans')     ?? {},
        })
    );
}

async function mountOrderLinesIndex() {
    const element = document.getElementById('order-lines-index-app');
    if (!element) return;

    const { default: OrderLinesIndex } = await import('./components/OrderLinesIndex.jsx');
    const parse = (attr) => {
        try { return JSON.parse(element.dataset[attr] ?? 'null'); } catch { return null; }
    };
    createRoot(element).render(
        React.createElement(OrderLinesIndex, {
            endpoints: parse('endpoints') ?? {},
            trans:     parse('trans')     ?? {},
            release:   parse('release'),
        })
    );
}

async function mountPurchasesQuotationIndex() {
    const element = document.getElementById('purchases-quotation-index-app');
    if (!element) return;

    const { default: PurchasesQuotationIndex } = await import('./components/PurchasesQuotationIndex.jsx');
    const parse = (attr) => {
        try { return JSON.parse(element.dataset[attr] ?? 'null'); } catch { return null; }
    };

    createRoot(element).render(
        React.createElement(PurchasesQuotationIndex, {
            endpoints:  parse('endpoints')  ?? {},
            trans:      parse('trans')      ?? {},
            initialKpi: parse('kpi')        ?? null,
        })
    );
}

async function mountPurchasesQuotationShow() {
    const element = document.getElementById('purchases-quotation-show-app');
    if (!element) return;

    const { default: PurchasesQuotationShow } = await import('./components/PurchasesQuotationShow.jsx');
    const parse = (attr) => {
        try { return JSON.parse(element.dataset[attr] ?? 'null'); } catch { return null; }
    };

    createRoot(element).render(
        React.createElement(PurchasesQuotationShow, {
            initialQuotation:  parse('quotation')  ?? {},
            offers:            parse('offers')     ?? [],
            suppliers:         parse('suppliers')  ?? [],
            supplierQualification: parse('supplierQualification'),
            initialAddresses:  parse('addresses')  ?? [],
            initialContacts:   parse('contacts')   ?? [],
            affairOptions:     parse('affairOptions') ?? [],
            currency:          element.dataset.currency ?? 'EUR',
            pdfLanguages:      parse('pdfLanguages'),
            endpoints:         parse('endpoints')  ?? {},
            trans:             parse('trans')       ?? {},
        })
    );
}

async function mountPurchasesRequest() {
    const element = document.getElementById('purchases-request-app');
    if (!element) return;

    const { default: PurchasesRequest } = await import('./components/PurchasesRequest.jsx');
    const parse = (attr) => {
        try { return JSON.parse(element.dataset[attr] ?? 'null'); } catch { return null; }
    };

    createRoot(element).render(
        React.createElement(PurchasesRequest, {
            lastPurchaseCode:  element.dataset.lastPurchaseCode  ?? '',
            lastQuotationCode: element.dataset.lastQuotationCode ?? '',
            suppliers:         parse('suppliers')  ?? [],
            supplierQualification: parse('supplierQualification'),
            endpoints:         parse('endpoints')  ?? {},
            trans:             parse('trans')       ?? {},
        })
    );
}

async function mountDeliverysRequest() {
    const element = document.getElementById('deliverys-request-app');
    if (!element) return;

    const { default: DeliverysRequest } = await import('./components/DeliverysRequest.jsx');
    const parse = (attr) => {
        try { return JSON.parse(element.dataset[attr] ?? 'null'); } catch { return null; }
    };

    createRoot(element).render(
        React.createElement(DeliverysRequest, {
            initialCode:    element.dataset.code        ?? '',
            userId:         element.dataset.userId      ? parseInt(element.dataset.userId, 10) : null,
            users:          parse('users')              ?? [],
            companies:      parse('companies')          ?? [],
            canManageStock: element.dataset.canManageStock === 'true',
            endpoints:      parse('endpoints')          ?? {},
            trans:          parse('trans')              ?? {},
        })
    );
}

async function mountInvoicesRequest() {
    const element = document.getElementById('invoices-request-app');
    if (!element) return;

    const { default: InvoicesRequest } = await import('./components/InvoicesRequest.jsx');
    const parse = (attr) => {
        try { return JSON.parse(element.dataset[attr] ?? 'null'); } catch { return null; }
    };

    createRoot(element).render(
        React.createElement(InvoicesRequest, {
            initialCode: element.dataset.code   ?? '',
            userId:      element.dataset.userId ? parseInt(element.dataset.userId, 10) : null,
            users:       parse('users')         ?? [],
            companies:   parse('companies')     ?? [],
            endpoints:   parse('endpoints')     ?? {},
            trans:       parse('trans')         ?? {},
        })
    );
}

async function mountDeliverysIndex() {
    const element = document.getElementById('deliverys-index-app');
    if (!element) return;

    const { default: DeliverysIndex } = await import('./components/DeliverysIndex.jsx');
    const parse = (attr) => {
        try { return JSON.parse(element.dataset[attr] ?? 'null'); } catch { return null; }
    };

    createRoot(element).render(
        React.createElement(DeliverysIndex, {
            kpi:        parse('kpi')        ?? {},
            chartData:  parse('chart')      ?? {},
            endpoints:  parse('endpoints')  ?? {},
            trans:      parse('trans')      ?? {},
            companieId: parse('companieId') ?? null,
        })
    );
}

async function mountProformasIndex() {
    const element = document.getElementById('proformas-index-app');
    if (!element) return;

    const { default: ProformasIndex } = await import('./components/ProformasIndex.jsx');
    const parse = (attr) => { try { return JSON.parse(element.dataset[attr] ?? 'null'); } catch { return null; } };

    createRoot(element).render(
        React.createElement(ProformasIndex, {
            endpoints: parse('endpoints') ?? {},
            trans:     parse('trans')     ?? {},
        })
    );
}

async function mountProformasRequest() {
    const element = document.getElementById('proformas-request-app');
    if (!element) return;

    const { default: ProformasRequest } = await import('./components/ProformasRequest.jsx');
    const parse = (attr) => { try { return JSON.parse(element.dataset[attr] ?? 'null'); } catch { return null; } };

    createRoot(element).render(
        React.createElement(ProformasRequest, {
            initialCode:  element.dataset.code   ?? '',
            userId:       element.dataset.userId ? parseInt(element.dataset.userId, 10) : null,
            users:        parse('users')         ?? [],
            companies:    parse('companies')     ?? [],
            endpoints:    parse('endpoints')     ?? {},
            trans:        parse('trans')         ?? {},
        })
    );
}

async function mountCreditNotesIndex() {
    const element = document.getElementById('credit-notes-index-app');
    if (!element) return;

    const { default: CreditNotesIndex } = await import('./components/CreditNotesIndex.jsx');
    const parse = (attr) => {
        try { return JSON.parse(element.dataset[attr] ?? 'null'); } catch { return null; }
    };

    createRoot(element).render(
        React.createElement(CreditNotesIndex, {
            chartData: parse('chart')     ?? {},
            endpoints: parse('endpoints') ?? {},
            trans:     parse('trans')     ?? {},
        })
    );
}

async function mountInvoiceReminders() {
    const element = document.getElementById('invoice-reminders-app');
    if (!element) return;

    const { default: InvoiceRemindersApp } = await import('./components/InvoiceRemindersApp.jsx');
    const parse = (attr) => {
        try { return JSON.parse(element.dataset[attr] ?? 'null'); } catch { return null; }
    };

    createRoot(element).render(
        React.createElement(InvoiceRemindersApp, {
            endpoints: parse('endpoints') ?? {},
            trans:     parse('trans')     ?? {},
            canSend:   element.dataset.canSend === '1',
        })
    );
}

async function mountInvoicesIndex() {
    const element = document.getElementById('invoices-index-app');
    if (!element) return;

    const { default: InvoicesIndex } = await import('./components/InvoicesIndex.jsx');
    const parse = (attr) => {
        try { return JSON.parse(element.dataset[attr] ?? 'null'); } catch { return null; }
    };

    createRoot(element).render(
        React.createElement(InvoicesIndex, {
            kpi:        parse('kpi')        ?? {},
            chartData:  parse('chart')      ?? {},
            topClients: parse('topClients') ?? [],
            endpoints:  parse('endpoints')  ?? {},
            trans:      parse('trans')      ?? {},
            companieId: element.dataset.companieId ? parseInt(element.dataset.companieId, 10) : null,
        })
    );
}

async function mountIncomingInvoicesIndex() {
    const element = document.getElementById('incoming-invoices-index-app');
    if (!element) return;

    const { default: IncomingInvoicesIndex } = await import('./components/IncomingInvoicesIndex.jsx');
    const parse = (attr) => {
        try { return JSON.parse(element.dataset[attr] ?? 'null'); } catch { return null; }
    };

    createRoot(element).render(
        React.createElement(IncomingInvoicesIndex, {
            endpoints: parse('endpoints') ?? {},
            locale:    element.dataset.locale   ?? 'fr-FR',
            currency:  element.dataset.currency ?? 'EUR',
            trans:     parse('trans')           ?? {},
        })
    );
}

async function mountProductsIndex() {
    const element = document.getElementById('products-index-app');
    if (!element) return;

    const { default: ProductsIndex } = await import('./components/ProductsIndex.jsx');
    const parse = (attr) => {
        try { return JSON.parse(element.dataset[attr] ?? 'null'); } catch { return null; }
    };

    createRoot(element).render(
        React.createElement(ProductsIndex, {
            kpi:       parse('kpi')       ?? {},
            chartData: parse('chart')     ?? {},
            endpoints: parse('endpoints') ?? {},
            trans:     parse('trans')     ?? {},
            canMerge:  element.dataset.canMerge === 'true',
        })
    );
}

async function mountProductHistory() {
    const element = document.getElementById('product-history-app');
    if (!element) return;

    const { default: ProductHistory } = await import('./components/ProductHistory.jsx');
    const parse = (attr) => {
        try { return JSON.parse(element.dataset[attr] ?? 'null'); } catch { return null; }
    };

    createRoot(element).render(
        React.createElement(ProductHistory, {
            endpoint:    element.dataset.endpoint    ?? '',
            trans:       parse('trans')              ?? {},
            canPurchases: element.dataset.canPurchases === 'true',
        })
    );
}

async function mountOrderPurchaseHistory() {
    const element = document.getElementById('order-purchase-history-app');
    if (!element) return;

    const { default: ProductHistory } = await import('./components/ProductHistory.jsx');

    createRoot(element).render(
        React.createElement(ProductHistory, {
            endpoint:     element.dataset.endpoint ?? '',
            canPurchases: true,
        })
    );
}

async function mountProductPriceHistory() {
    const element = document.getElementById('product-price-history-app');
    if (!element) return;

    const { default: ProductPriceHistory } = await import('./components/ProductPriceHistory.jsx');

    createRoot(element).render(
        React.createElement(ProductPriceHistory, {
            endpoint:    element.dataset.endpoint ?? '',
            currency:    element.dataset.currency ?? '€',
            canPurchases: element.dataset.canPurchases === 'true',
            trans:       (() => { try { return JSON.parse(element.dataset.trans ?? 'null') ?? {}; } catch { return {}; } })(),
        })
    );
}

async function mountCompaniesIndex() {
    const element = document.getElementById('companies-index-app');
    if (!element) return;

    const { default: CompaniesIndex } = await import('./components/CompaniesIndex.jsx');
    const parse = (attr) => {
        try { return JSON.parse(element.dataset[attr] ?? 'null'); } catch { return null; }
    };

    createRoot(element).render(
        React.createElement(CompaniesIndex, {
            kpi:       parse('kpi')       ?? {},
            chartData: parse('chart')     ?? {},
            endpoints: parse('endpoints') ?? {},
            trans:     parse('trans')     ?? {},
        })
    );
}

async function mountCompanyForm() {
    const element = document.getElementById('company-form-app');
    if (!element) return;

    const { default: CompanyForm } = await import('./components/CompanyForm.jsx');
    const parse = (attr) => {
        try { return JSON.parse(element.dataset[attr] ?? 'null'); } catch { return null; }
    };

    createRoot(element).render(
        React.createElement(CompanyForm, {
            company:      parse('company') ?? {},
            users:        parse('users')   ?? [],
            vatRegimes:   parse('vatRegimes') ?? [],
            paymentOptions: parse('paymentOptions') ?? { conditions: [], methods: [] },
            endpoint:     element.dataset.endpoint ?? '',
            pdpLookupUrl: element.dataset.pdpLookupUrl ?? '',
            registryUrl:  element.dataset.registryUrl ?? '',
            trans:        parse('trans')   ?? {},
        })
    );
}

async function mountCompanyDashboard() {
    const element = document.getElementById('company-dashboard-app');
    if (!element) return;

    const { default: CompanyDashboard } = await import('./components/CompanyDashboard.jsx');
    const parse = (attr) => {
        try { return JSON.parse(element.dataset[attr] ?? 'null'); } catch { return null; }
    };

    createRoot(element).render(
        React.createElement(CompanyDashboard, {
            kpi:    parse('kpi')    ?? {},
            charts: parse('charts') ?? {},
            trans:  parse('trans')  ?? {},
        })
    );
}

async function mountCompanyAddresses() {
    const element = document.getElementById('company-addresses-app');
    if (!element) return;

    const { default: CompanyAddresses } = await import('./components/CompanyAddresses.jsx');
    const parse = (attr) => {
        try { return JSON.parse(element.dataset[attr] ?? 'null'); } catch { return null; }
    };

    createRoot(element).render(
        React.createElement(CompanyAddresses, {
            initialAddresses:     parse('addresses') ?? [],
            storeUrl:             element.dataset.storeUrl          ?? '',
            updateBaseUrl:        element.dataset.updateBaseUrl      ?? '',
            companieId:           element.dataset.companieId ? parseInt(element.dataset.companieId, 10) : null,
            trans:                parse('trans') ?? {},
            initialDocDefaults:   parse('documentDefaults') ?? {},
            syncAddressBaseUrl:   element.dataset.syncAddressBaseUrl ?? '',
        })
    );
}

async function mountCompanyContacts() {
    const element = document.getElementById('company-contacts-app');
    if (!element) return;

    const { default: CompanyContacts } = await import('./components/CompanyContacts.jsx');
    const parse = (attr) => {
        try { return JSON.parse(element.dataset[attr] ?? 'null'); } catch { return null; }
    };

    createRoot(element).render(
        React.createElement(CompanyContacts, {
            initialContacts:     parse('contacts') ?? [],
            storeUrl:            element.dataset.storeUrl           ?? '',
            updateBaseUrl:       element.dataset.updateBaseUrl       ?? '',
            companieId:          element.dataset.companieId ? parseInt(element.dataset.companieId, 10) : null,
            trans:               parse('trans') ?? {},
            initialDocDefaults:  parse('documentDefaults') ?? {},
            syncContactBaseUrl:  element.dataset.syncContactBaseUrl ?? '',
        })
    );
}

async function mountCompanyTimeline() {
    const element = document.getElementById('company-timeline-app');
    if (!element) return;

    const { default: CompanyTimeline } = await import('./components/CompanyTimeline.jsx');
    createRoot(element).render(
        React.createElement(CompanyTimeline, {
            endpoint: element.dataset.endpoint ?? '',
            trans:    (() => { try { return JSON.parse(element.dataset.trans ?? 'null') ?? {}; } catch { return {}; } })(),
        })
    );
}

async function mountSetupWizard() {
    const element = document.getElementById('setup-wizard-app');
    if (!element) return;

    const { default: SetupWizard } = await import('./components/SetupWizard.jsx');
    const parse = (attr) => {
        try { return JSON.parse(element.dataset[attr] ?? 'null'); } catch { return null; }
    };

    createRoot(element).render(
        React.createElement(SetupWizard, {
            endpoints: parse('endpoints') ?? {},
            initial:   parse('initial')   ?? {},
            trans:     parse('trans')     ?? {},
        })
    );
}

async function mountQualityIndex() {
    const element = document.getElementById('quality-index-app');
    if (!element) return;

    const { default: QualityIndex } = await import('./components/QualityIndex.jsx');
    const parse = (attr) => {
        try { return JSON.parse(element.dataset[attr] ?? 'null'); } catch { return null; }
    };

    createRoot(element).render(
        React.createElement(QualityIndex, {
            kpi:                  parse('kpi')                 ?? {},
            rates:                parse('rates')               ?? {},
            statusCounts:         parse('statusCounts')        ?? {},
            topGenerators:        parse('topGenerators')       ?? {},
            calibrationAlerts:    parse('calibrationAlerts')   ?? {},
            initialFailures:      parse('initialFailures')     ?? [],
            initialCauses:        parse('initialCauses')       ?? [],
            initialCorrections:   parse('initialCorrections')  ?? [],
            endpoints:            parse('endpoints')           ?? {},
            trans:                parse('trans')               ?? {},
        })
    );
}

async function mountQuoteLinesPage() {
    const element = document.getElementById('quote-lines-page-app');
    if (!element) return;

    const { default: QuoteLinesPage } = await import('./components/QuoteLinesPage.jsx');
    const parse = (attr) => {
        try { return JSON.parse(element.dataset[attr] ?? 'null'); } catch { return null; }
    };

    createRoot(element).render(
        React.createElement(QuoteLinesPage, {
            quoteId:    parseInt(element.dataset.quoteId, 10),
            quoteStatu: parseInt(element.dataset.quoteStatu, 10),
            endpoints:  parse('endpoints') ?? {},
            trans:      parse('trans') ?? {},
        })
    );
}

async function mountOrderLinesPage() {
    const element = document.getElementById('order-lines-page-app');
    if (!element) return;

    const { default: OrderLinesPage } = await import('./components/OrderLinesPage.jsx');
    const parse = (attr) => {
        try { return JSON.parse(element.dataset[attr] ?? 'null'); } catch { return null; }
    };

    createRoot(element).render(
        React.createElement(OrderLinesPage, {
            orderId:        parseInt(element.dataset.orderId, 10),
            orderStatu:     parseInt(element.dataset.orderStatu, 10),
            orderType:      parseInt(element.dataset.orderType, 10),
            canManageStock: element.dataset.canManageStock === 'true',
            endpoints:      parse('endpoints') ?? {},
            trans:          parse('trans') ?? {},
        })
    );
}

async function mountPurchaseLinesPage() {
    const element = document.getElementById('purchase-lines-page-app');
    if (!element) return;

    const { default: PurchaseLinesPage } = await import('./components/PurchaseLinesPage.jsx');
    const parse = (attr) => {
        try { return JSON.parse(element.dataset[attr] ?? 'null'); } catch { return null; }
    };

    createRoot(element).render(
        React.createElement(PurchaseLinesPage, {
            purchaseId:    parseInt(element.dataset.purchaseId, 10),
            purchaseStatu: parseInt(element.dataset.purchaseStatu, 10),
            endpoints:     parse('endpoints') ?? {},
            ack:           parse('ack'),
            trans:         parse('trans') ?? {},
        })
    );
}

async function mountPurchaseReceiptLinesPage() {
    const element = document.getElementById('purchase-receipt-lines-page-app');
    if (!element) return;

    const { default: PurchaseReceiptLinesPage } = await import('./components/PurchaseReceiptLinesPage.jsx');
    const parse = (attr) => {
        try { return JSON.parse(element.dataset[attr] ?? 'null'); } catch { return null; }
    };

    createRoot(element).render(
        React.createElement(PurchaseReceiptLinesPage, {
            receiptId:    parseInt(element.dataset.receiptId, 10),
            receiptCode:  element.dataset.receiptCode ?? '',
            receiptStatu: parseInt(element.dataset.receiptStatu, 10),
            userId:       parseInt(element.dataset.userId, 10),
            endpoints:    parse('endpoints') ?? {},
            documentCheck: parse('documentCheck') ?? {},
            batchTexts:   parse('batchTexts') ?? {},
            trans:        parse('trans') ?? {},
        })
    );
}

async function mountReceiptDocumentCheck() {
    const element = document.getElementById('receipt-document-check-app');
    if (!element) return;

    const { default: ReceiptDocumentCheckApp } = await import('./components/purchases/ReceiptDocumentCheckApp.jsx');
    createRoot(element).render(
        React.createElement(ReceiptDocumentCheckApp, {
            endpoints: parseJsonAttribute(element.dataset.endpoints) ?? {},
            config:    parseJsonAttribute(element.dataset.documentCheck) ?? {},
        })
    );
}

async function mountReceiptSupplierRating() {
    const element = document.getElementById('receipt-supplier-rating-app');
    if (!element) return;

    const { default: ReceiptSupplierRating } = await import('./components/purchases/ReceiptSupplierRating.jsx');
    createRoot(element).render(
        React.createElement(ReceiptSupplierRating, {
            endpoint: element.dataset.endpoint,
            autoOpen: element.dataset.autoOpen === '1',
            state:    parseJsonAttribute(element.dataset.state) ?? {},
            texts:    parseJsonAttribute(element.dataset.texts) ?? {},
        })
    );
}

async function mountLoadPlanningIndex() {
    const element = document.getElementById('load-planning-app');
    if (!element) return;

    const { default: LoadPlanningIndex } = await import('./components/LoadPlanningIndex.jsx');
    const parse = (attr) => {
        try { return JSON.parse(element.dataset[attr] ?? 'null'); } catch { return null; }
    };

    createRoot(element).render(
        React.createElement(LoadPlanningIndex, {
            initial:          parse('initial')         ?? null,
            startDate:        element.dataset.startDate ?? '',
            endDate:          element.dataset.endDate   ?? '',
            displayHoursDiff: element.dataset.displayHoursDiff === 'true',
            granularity:      element.dataset.granularity ?? 'service',
            endpoints:        parse('endpoints')        ?? {},
            trans:            parse('trans')            ?? {},
        })
    );
}

async function mountHomeDashboard() {
    const element = document.getElementById('home-dashboard-app');
    if (!element) return;

    const { default: HomeDashboard } = await import('./components/HomeDashboard.jsx');
    const parse = (attr) => {
        try { return JSON.parse(element.dataset[attr] ?? 'null'); } catch { return null; }
    };

    const props = parse('props') ?? {};
    createRoot(element).render(React.createElement(HomeDashboard, props));
}

async function mountTasksIndex() {
    const element = document.getElementById('tasks-index-app');
    if (!element) return;

    const { default: TasksIndex } = await import('./components/TasksIndex.jsx');
    const parse = (attr) => {
        try { return JSON.parse(element.dataset[attr] ?? 'null'); } catch { return null; }
    };

    createRoot(element).render(
        React.createElement(TasksIndex, {
            tasks:            parse('tasks')           ?? [],
            services:         parse('services')        ?? [],
            statuses:         parse('statuses')        ?? [],
            resources:        parse('resources')       ?? [],
            defaultStatusIds: parse('defaultStatusIds') ?? [],
            trans:            parse('trans')            ?? {},
        })
    );
}

async function mountPurchaseReceiptIndex() {
    const element = document.getElementById('purchase-receipt-index-app');
    if (!element) return;

    const { default: PurchaseReceiptIndex } = await import('./components/PurchaseReceiptIndex.jsx');
    const parse = (attr) => {
        try { return JSON.parse(element.dataset[attr] ?? 'null'); } catch { return null; }
    };

    createRoot(element).render(
        React.createElement(PurchaseReceiptIndex, {
            kpi:       parse('kpi')       ?? {},
            chartData: parse('chart')     ?? {},
            endpoints: parse('endpoints') ?? {},
            trans:     parse('trans')     ?? {},
        })
    );
}

async function mountPurchasesWaitingInvoice() {
    const element = document.getElementById('purchases-waiting-invoice-app');
    if (!element) return;

    const { default: PurchasesWaitingInvoice } = await import('./components/PurchasesWaitingInvoice.jsx');
    const parse = (attr) => {
        try { return JSON.parse(element.dataset[attr] ?? 'null'); } catch { return null; }
    };

    createRoot(element).render(
        React.createElement(PurchasesWaitingInvoice, {
            endpoints:   parse('endpoints')   ?? {},
            trans:       parse('trans')       ?? {},
            initialCode: parse('initialCode') ?? '',
        })
    );
}

async function mountPurchasesWaitingReceipt() {
    const element = document.getElementById('purchases-waiting-receipt-app');
    if (!element) return;

    const { default: PurchasesWaitingReceipt } = await import('./components/PurchasesWaitingReceipt.jsx');
    const parse = (attr) => {
        try { return JSON.parse(element.dataset[attr] ?? 'null'); } catch { return null; }
    };

    createRoot(element).render(
        React.createElement(PurchasesWaitingReceipt, {
            endpoints:   parse('endpoints')   ?? {},
            trans:       parse('trans')       ?? {},
            initialCode: parse('initialCode') ?? '',
        })
    );
}

async function mountConstructionSitePage() {
    const element = document.getElementById('construction-site-app');
    if (!element) return;

    const { default: ConstructionSitePage } = await import('./components/ConstructionSitePage.jsx');
    const parse = (attr) => {
        try { return JSON.parse(element.dataset[attr] ?? 'null'); } catch { return null; }
    };

    createRoot(element).render(
        React.createElement(ConstructionSitePage, {
            quoteId:     parseInt(element.dataset.quoteId, 10),
            saveUrl:     element.dataset.saveUrl ?? '',
            currency:    element.dataset.currency ?? 'EUR',
            initialData: parse('initialData') ?? null,
        })
    );
}

async function mountSerialNumbersIndex() {
    const element = document.getElementById('serial-numbers-index-app');
    if (!element) return;

    const { default: SerialNumbersIndex } = await import('./components/SerialNumbersIndex.jsx');
    const parse = (attr) => {
        try { return JSON.parse(element.dataset[attr] ?? 'null'); } catch { return null; }
    };

    createRoot(element).render(
        React.createElement(SerialNumbersIndex, {
            kpi:       parse('kpi')       ?? {},
            endpoints: parse('endpoints') ?? {},
            trans:     parse('trans')     ?? {},
        })
    );
}

async function mountSerialNumbersEmbedded() {
    const element = document.getElementById('serial-numbers-embedded-app');
    if (!element) return;

    const { default: SerialNumbersIndex } = await import('./components/SerialNumbersIndex.jsx');
    const parse = (attr) => {
        try { return JSON.parse(element.dataset[attr] ?? 'null'); } catch { return null; }
    };

    createRoot(element).render(
        React.createElement(SerialNumbersIndex, {
            kpi:       {},
            endpoints: parse('endpoints') ?? {},
            trans:     parse('trans')     ?? {},
            productId: element.dataset.productId ?? null,
        })
    );
}

async function mountMethodsOverview() {
    const element = document.getElementById('methods-overview-app');
    if (!element) return;

    const { default: MethodsOverview } = await import('./components/MethodsOverview.jsx');
    const parse = (attr) => {
        try { return JSON.parse(element.dataset[attr] ?? 'null'); } catch { return null; }
    };

    createRoot(element).render(
        React.createElement(MethodsOverview, {
            sections: parse('sections') ?? [],
            services: parse('services') ?? [],
            trans:    parse('trans')    ?? {},
        })
    );
}

async function mountGanttChart() {
    const element = document.getElementById('gantt-chart-app');
    if (!element) return;

    const { default: GanttChart } = await import('./components/GanttChart.jsx');
    const parse = (attr) => {
        try { return JSON.parse(element.dataset[attr] ?? 'null'); } catch { return null; }
    };

    createRoot(element).render(
        React.createElement(GanttChart, {
            orderId:  element.dataset.orderId ? parseInt(element.dataset.orderId, 10) : null,
            apiBase:  element.dataset.apiBase ?? '/production/gantt/order',
            trans:    parse('trans') ?? {},
        })
    );
}

async function mountTaskStatuApp() {
    const element = document.getElementById('task-statu-app');
    if (!element) return;

    const { default: TaskStatuApp } = await import('./components/TaskStatuApp.jsx');
    const parse = (attr) => {
        try { return JSON.parse(element.dataset[attr] ?? 'null'); } catch { return null; }
    };

    const taskId = element.dataset.taskId ? parseInt(element.dataset.taskId, 10) : null;

    createRoot(element).render(
        React.createElement(TaskStatuApp, {
            kpi:                  parse('kpi')              ?? {},
            userProductivity:     parse('userProductivity') ?? [],
            resourceHours:        parse('resourceHours')    ?? [],
            initialTaskId:        Number.isNaN(taskId) ? null : taskId,
            pageTitle:            element.dataset.pageTitle            ?? '',
            baseStatuUrl:         element.dataset.baseStatuUrl         ?? '',
            apiBaseUrl:           element.dataset.apiBaseUrl           ?? '',
            andonStoreUrl:        element.dataset.andonStoreUrl        ?? '',
            purchasesRequestUrl:  element.dataset.purchasesRequestUrl  ?? '',
            productionSheetUrl:   element.dataset.productionSheetUrl   ?? '',
            ncCreateUrl:          element.dataset.ncCreateUrl          ?? '',
            cutDeclarationUrl:    element.dataset.cutDeclarationUrl    ?? '',
            workshop:             element.dataset.workshop === '1',
            trans:                parse('trans')            ?? {},
            fileTrans:            parse('fileTrans')        ?? {},
        })
    );
}

async function mountScanStation() {
    const element = document.getElementById('scan-station-app');
    if (!element) return;

    const { default: ScanStation } = await import('./components/workshop/ScanStation.jsx');
    let trans = {};
    try { trans = JSON.parse(element.dataset.trans ?? '{}'); } catch { trans = {}; }

    createRoot(element).render(
        React.createElement(ScanStation, {
            scanUrl:   element.dataset.scanUrl ?? '',
            modeLabel: element.dataset.modeLabel ?? '',
            badgeRequired:    element.dataset.badgeRequired === '1',
            badgeIdleMinutes: parseInt(element.dataset.badgeIdleMinutes ?? '15', 10) || 15,
            trans,
        })
    );
}

async function mountNonConformitiesIndex() {
    const element = document.getElementById('non-conformities-index-app');
    if (!element) return;

    const { default: NonConformitiesIndex } = await import('./components/NonConformitiesIndex.jsx');
    const parse = (attr) => {
        try { return JSON.parse(element.dataset[attr] ?? 'null'); } catch { return null; }
    };

    createRoot(element).render(
        React.createElement(NonConformitiesIndex, {
            endpoints:   parse('endpoints')   ?? {},
            nextCode:    element.dataset.nextCode ?? '',
            users:       parse('users')       ?? [],
            services:    parse('services')    ?? [],
            companies:   parse('companies')   ?? [],
            failures:    parse('failures')    ?? [],
            causes:      parse('causes')      ?? [],
            corrections: parse('corrections') ?? [],
            trans:       parse('trans')       ?? {},
            currency:    element.dataset.currency || 'EUR',
        })
    );
}

async function mountGmaoDashboard() {
    const element = document.getElementById('gmao-dashboard-app');
    if (!element) return;

    const { default: GmaoDashboard } = await import('./components/GmaoDashboard.jsx');
    const parse = (attr) => {
        try { return JSON.parse(element.dataset[attr] ?? 'null'); } catch { return null; }
    };

    createRoot(element).render(
        React.createElement(GmaoDashboard, {
            kpis:                  parse('kpis')               ?? [],
            workOrdersCount:       parse('workOrdersCount')    ?? {},
            recentWorkOrders:      parse('recentWorkOrders')   ?? [],
            maintenancePlansCount: element.dataset.maintenancePlansCount
                                   ? parseInt(element.dataset.maintenancePlansCount, 10)
                                   : 0,
            endpoints:             parse('endpoints')          ?? {},
            labels:                parse('labels')             ?? {},
        })
    );
}

// Plans de contrôle : liste « Plans qualité », bulleur, onglet de la fiche article.
async function mountQualityPlans() {
    const mounts = [
        ['quality-plans-app', () => import('./components/inspection/QualityPlansIndex.jsx'), (d) => ({})],
        ['plan-bubbler-app', () => import('./components/inspection/Bubbler.jsx'), (d, parse) => ({
            planId: parseInt(d.planId, 10), canApprove: parse('canApprove') ?? false, aiReading: parse('aiReading') ?? false,
        })],
        ['product-control-plans-app', () => import('./components/inspection/ProductControlPlans.jsx'), (d) => ({
            productId: parseInt(d.productId, 10),
        })],
        // Contrôle libre : même saisie que l'onglet Contrôle de l'écran tâche.
        ['inspection-dossier-app', () => import('./components/inspection/TaskInspection.jsx'), (d) => ({
            baseUrl: d.baseUrl,
        })],
        ['inspection-report-app', () => import('./components/inspection/InspectionReport.jsx'), (d) => ({
            dossierId: parseInt(d.dossierId, 10),
        })],
    ];

    for (const [id, load, extra] of mounts) {
        const element = document.getElementById(id);
        if (!element) continue;

        const { default: Component } = await load();
        const parse = (attr) => {
            try { return JSON.parse(element.dataset[attr] ?? 'null'); } catch { return null; }
        };

        createRoot(element).render(
            React.createElement(Component, {
                endpoints: parse('endpoints') ?? {},
                trans:     parse('trans') ?? {},
                canEdit:   parse('canEdit') ?? false,
                ...extra(element.dataset, parse),
            })
        );
    }
}

async function mountTaskManagePage() {
    const element = document.getElementById('task-manage-app');
    if (!element) return;

    const { default: TaskManagePage } = await import('./components/TaskManagePage.jsx');
    const parse = (attr) => {
        try { return JSON.parse(element.dataset[attr] ?? 'null'); } catch { return null; }
    };

    createRoot(element).render(
        React.createElement(TaskManagePage, {
            context: {
                idType:   element.dataset.idType   ?? '',
                idPage:   element.dataset.idPage   ?? '',
                idLine:   element.dataset.idLine   ?? '',
                statu:    parseInt(element.dataset.statu ?? '0', 10),
                currency: element.dataset.currency ?? '€',
            },
            endpoints:   parse('endpoints') ?? {},
            trans:       parse('trans') ?? {},
            filesConfig: parse('filesConfig') ?? null,
        })
    );
}

async function mountProcessDiagramApp() {
    const element = document.getElementById('process-diagram-app');
    if (!element) return;

    const { default: ProcessDiagramApp } = await import('./components/ProcessDiagramApp.jsx');
    const parse = (attr) => {
        try { return JSON.parse(element.dataset[attr] ?? 'null'); } catch { return null; }
    };

    createRoot(element).render(
        React.createElement(ProcessDiagramApp, {
            endpoints: parse('endpoints') ?? {},
        })
    );
}

async function mountQuoteChartsTab() {
    const element = document.getElementById('quote-charts-tab-app');
    if (!element) return;

    const { default: QuoteChartsTab } = await import('./components/QuoteChartsTab.jsx');
    const parse = (attr) => {
        try { return JSON.parse(element.dataset[attr] ?? 'null'); } catch { return null; }
    };

    createRoot(element).render(
        React.createElement(QuoteChartsTab, {
            productTime: parse('productTime') ?? {},
            settingTime: parse('settingTime') ?? {},
            cost:        parse('cost')        ?? {},
            price:       parse('price')       ?? {},
            currency:    element.dataset.currency ?? '€',
            trans:       parse('trans')       ?? {},
        })
    );
}

async function mountOrderChartsTab() {
    const element = document.getElementById('order-charts-tab-app');
    if (!element) return;

    const { default: QuoteChartsTab } = await import('./components/QuoteChartsTab.jsx');
    const parse = (attr) => {
        try { return JSON.parse(element.dataset[attr] ?? 'null'); } catch { return null; }
    };

    createRoot(element).render(
        React.createElement(QuoteChartsTab, {
            productTime: parse('productTime') ?? {},
            settingTime: parse('settingTime') ?? {},
            cost:        parse('cost')        ?? {},
            price:       parse('price')       ?? {},
            currency:    element.dataset.currency ?? '€',
            trans:       parse('trans')       ?? {},
        })
    );
}

async function mountUserProfilePage() {
    const el = document.getElementById('user-profile-app');
    if (!el) return;

    const { default: UserProfilePage } = await import('./components/UserProfilePage.jsx');
    const parse = (attr) => { try { return JSON.parse(el.dataset[attr] ?? 'null'); } catch { return null; } };
    createRoot(el).render(
        React.createElement(UserProfilePage, {
            initial:   parse('initial')   ?? {},
            endpoints: parse('endpoints') ?? {},
            trans:     parse('trans')     ?? {},
        })
    );
}

async function mountNotificationLinePage() {
    const el = document.getElementById('notification-line-app');
    if (!el) return;

    const { default: NotificationLinePage } = await import('./components/NotificationLinePage.jsx');
    const parse = (attr) => { try { return JSON.parse(el.dataset[attr] ?? 'null'); } catch { return null; } };
    createRoot(el).render(
        React.createElement(NotificationLinePage, {
            initialNotifications: parse('notifications') ?? [],
            endpoints:            parse('endpoints')     ?? {},
            trans:                parse('trans')         ?? {},
        })
    );
}

async function mountUserAutoEmailReportsPage() {
    const el = document.getElementById('user-auto-email-reports-app');
    if (!el) return;

    const { default: UserAutoEmailReportsPage } = await import('./components/UserAutoEmailReportsPage.jsx');
    const parse = (attr) => { try { return JSON.parse(el.dataset[attr] ?? 'null'); } catch { return null; } };
    createRoot(el).render(
        React.createElement(UserAutoEmailReportsPage, {
            initialReports: parse('reports')     ?? {},
            reportTypes:    parse('reportTypes') ?? {},
            endpoints:      parse('endpoints')   ?? {},
            trans:          parse('trans')       ?? {},
        })
    );
}

async function mountAuditPlannerApp() {
    const el = document.getElementById('audit-planner-app');
    if (!el) return;

    const { default: AuditPlannerApp } = await import('./components/AuditPlannerApp.jsx');
    const parse = (attr) => { try { return JSON.parse(el.dataset[attr] ?? 'null'); } catch { return null; } };
    createRoot(el).render(
        React.createElement(AuditPlannerApp, {
            endpoints:  parse('endpoints')  ?? {},
            users:      parse('users')      ?? [],
            processes:  parse('processes')  ?? [],
            checklists: parse('checklists') ?? [],
            kpi:        parse('kpi')        ?? {},
            canAdmin:   parse('canAdmin')   ?? false,
        })
    );
}

async function mountEstimatedBudgetsIndex() {
    const element = document.getElementById('estimated-budgets-app');
    if (!element) return;

    const { default: EstimatedBudgetsIndex } = await import('./components/EstimatedBudgetsIndex.jsx');
    const parse = (attr) => {
        try { return JSON.parse(element.dataset[attr] ?? 'null'); } catch { return null; }
    };

    createRoot(element).render(
        React.createElement(EstimatedBudgetsIndex, {
            endpoints: parse('endpoints') ?? {},
            trans:     parse('trans')     ?? {},
        })
    );
}

async function mountStockDetailPage() {
    const el = document.getElementById('stock-detail-app');
    if (!el) return;

    const { default: StockDetailPage } = await import('./components/StockDetailPage.jsx');
    const parse = (attr) => { try { return JSON.parse(el.dataset[attr] ?? 'null'); } catch { return null; } };

    createRoot(el).render(
        React.createElement(StockDetailPage, {
            initial:   parse('initial')   ?? {},
            endpoints: parse('endpoints') ?? {},
            trans:     parse('trans')     ?? {},
        })
    );
}

async function mountWorkshopReportsApp() {
    const el = document.getElementById('workshop-reports-app');
    if (!el) return;

    const { default: WorkshopReportsApp } = await import('./components/WorkshopReportsApp.jsx');
    const parse = (attr) => { try { return JSON.parse(el.dataset[attr] ?? 'null'); } catch { return null; } };

    createRoot(el).render(
        React.createElement(WorkshopReportsApp, {
            initial:   parse('initial'),
            endpoints: parse('endpoints') ?? {},
            trans:     parse('trans') ?? {},
        })
    );
}

async function mountChatWidget() {
    // Le widget est global : il crée son propre container sur document.body
    // et s'affiche uniquement si l'utilisateur est authentifié (présence du meta csrf-token)
    const hasCsrf = !!document.querySelector('meta[name="csrf-token"]');
    if (!hasCsrf) return;

    // Détecte le locale depuis l'URL (/fr/..., /en/...) — mcamara/laravel-localization
    const localeMatch = window.location.pathname.match(/^\/([a-z]{2})\//);
    const locale = localeMatch ? localeMatch[1] : 'fr';

    // Lit les permissions depuis la meta tag injectée par le backend
    const permMeta = document.querySelector('meta[name="user-permissions"]');
    const permissions = permMeta ? JSON.parse(permMeta.content) : [];

    const { default: ChatWidget } = await import('./components/ai/ChatWidget.jsx');
    const container = document.createElement('div');
    container.id = 'ai-chat-widget-root';
    document.body.appendChild(container);
    createRoot(container).render(React.createElement(ChatWidget, { locale, permissions }));
}

async function mountDeliveryLinesTab() {
    const element = document.getElementById('delivery-lines-tab-app');
    if (!element) return;

    const { default: DeliveryLinesTab } = await import('./components/DeliveryLinesTab.jsx');
    const parse = (attr) => {
        try { return JSON.parse(element.dataset[attr] ?? 'null'); } catch { return null; }
    };

    createRoot(element).render(
        React.createElement(DeliveryLinesTab, {
            lines:            parse('lines')           ?? [],
            deliveryId:       Number(element.dataset.deliveryId ?? 0),
            nonConformities:  parse('nonConformities') ?? [],
            endpoints:        parse('endpoints')       ?? {},
            trans:            parse('trans')           ?? {},
        })
    );
}

async function mountReturnsIndex() {
    const element = document.getElementById('returns-index-app');
    if (!element) return;

    const { default: ReturnsIndex } = await import('./components/ReturnsIndex.jsx');
    const parse = (attr) => {
        try { return JSON.parse(element.dataset[attr] ?? 'null'); } catch { return null; }
    };

    createRoot(element).render(
        React.createElement(ReturnsIndex, {
            endpoints: parse('endpoints') ?? {},
            props:     parse('props')     ?? {},
            trans:     parse('trans')     ?? {},
        })
    );
}

// --- Bootstrap : montage de tous les composants ---
mountSetupWizard();
mountCompanyDashboard();
mountCompanyForm();
mountCompanyAddresses();
mountCompanyContacts();
mountCompanyTimeline();
mountKanbanBoard();
mountDocumentTable();
mountCompaniesIndex();
mountWhiteboard();
mountNestingPage();
mountToolConfigurator();
mountReorderPage();
mountQuotesIndex();
mountLeadsIndex();
mountOpportunitiesIndex();
mountOrdersIndex();
mountPurchasesIndex();
mountPurchaseInvoicesIndex();
mountQuoteLinesIndex();
mountOrderLinesIndex();
mountDeliverysIndex();
mountCreditNotesIndex();
mountDeliverysRequest();
mountInvoicesRequest();
mountPurchasesQuotationIndex();
mountPurchasesQuotationShow();
mountPurchasesRequest();
mountInvoicesIndex();
mountInvoiceReminders();
mountIncomingInvoicesIndex();
mountProductsIndex();
mountQualityIndex();
mountQuoteLinesPage();
mountOrderLinesPage();
mountPurchaseLinesPage();
mountPurchaseReceiptLinesPage();
mountReceiptDocumentCheck();
mountReceiptSupplierRating();
mountLoadPlanningIndex();
mountConstructionSitePage();
mountHomeDashboard();
mountTasksIndex();
mountPurchaseReceiptIndex();
mountPurchasesWaitingReceipt();
mountPurchasesWaitingInvoice();
mountSerialNumbersIndex();
mountSerialNumbersEmbedded();
mountMethodsOverview();
mountTaskStatuApp();
mountScanStation();
mountGanttChart();
mountNonConformitiesIndex();
mountGmaoDashboard();
mountQualityPlans();
mountTaskManagePage();
mountProcessDiagramApp();
mountQuoteChartsTab();
mountOrderChartsTab();
mountUserProfilePage();
mountNotificationLinePage();
mountUserAutoEmailReportsPage();
mountAuditPlannerApp();
mountEstimatedBudgetsIndex();
mountChatWidget();
mountProductHistory();
mountOrderPurchaseHistory();
mountProductPriceHistory();
mountStockDetailPage();
mountWorkshopReportsApp();
mountProformasIndex();
mountProformasRequest();
mountInventoriesIndex();
mountInventoryShow();

async function mountInventoriesIndex() {
    const element = document.getElementById('inventories-index-app');
    if (!element) return;

    const { default: InventoriesIndex } = await import('./components/inventories/InventoriesIndex.jsx');
    const parse = (attr) => {
        try { return JSON.parse(element.dataset[attr] ?? 'null'); } catch { return null; }
    };

    createRoot(element).render(
        React.createElement(InventoriesIndex, {
            endpoints:      parse('endpoints')      ?? {},
            trans:          parse('trans')          ?? {},
            stockLocations: parse('stockLocations') ?? [],
            categories:     parse('categories')     ?? [],
        })
    );
}

async function mountInventoryShow() {
    const element = document.getElementById('inventory-show-app');
    if (!element) return;

    const { default: InventoryShow } = await import('./components/inventories/InventoryShow.jsx');
    const parse = (attr) => {
        try { return JSON.parse(element.dataset[attr] ?? 'null'); } catch { return null; }
    };

    createRoot(element).render(
        React.createElement(InventoryShow, {
            endpoints: parse('endpoints') ?? {},
            trans:     parse('trans')     ?? {},
        })
    );
}

async function mountKanbanSetting() {
    const el = document.getElementById('kanban-setting-app');
    if (!el) return;
    const { default: KanbanSetting } = await import('./components/KanbanSetting.jsx');
    const endpoints = JSON.parse(el.dataset.endpoints);
    const trans     = JSON.parse(el.dataset.trans);
    createRoot(el).render(
        React.createElement(KanbanSetting, { endpoints, trans })
    );
}

async function mountOrderConfirmationsIndex() {
    const element = document.getElementById('order-confirmations-index-app');
    if (!element) return;

    const { default: OrderConfirmationsIndex } = await import('./components/OrderConfirmationsIndex.jsx');
    const parse = (attr) => {
        try { return JSON.parse(element.dataset[attr] ?? 'null'); } catch { return null; }
    };

    createRoot(element).render(
        React.createElement(OrderConfirmationsIndex, {
            endpoints: parse('endpoints') ?? {},
            trans:     parse('trans')     ?? {},
        })
    );
}

mountReturnsIndex();
mountOrderConfirmationsIndex();
mountDeliveryLinesTab();

async function mountTaskLines() {
    const el = document.getElementById('task-lines-app');
    if (!el) return;
    const { default: TaskLines } = await import('./components/TaskLines.jsx');
    createRoot(el).render(
        React.createElement(TaskLines, {
            endpoints:        JSON.parse(el.dataset.endpoints),
            services:         JSON.parse(el.dataset.services),
            statuses:         JSON.parse(el.dataset.statuses),
            resources:        JSON.parse(el.dataset.resources),
            defaultStatusIds: JSON.parse(el.dataset.defaultStatusIds),
            trans:            JSON.parse(el.dataset.trans ?? '{}'),
        })
    );
}

async function mountReturnShow() {
    const el = document.getElementById('return-show-app');
    if (!el) return;
    const { default: ReturnShow } = await import('./components/ReturnShow.jsx');
    createRoot(el).render(
        React.createElement(ReturnShow, {
            initial:   JSON.parse(el.dataset.initial),
            endpoints: JSON.parse(el.dataset.endpoints),
            trans:     JSON.parse(el.dataset.trans),
        })
    );
}

async function mountGtdBoard() {
    const el = document.getElementById('gtd-board-app');
    if (!el) return;
    const { default: GtdBoard } = await import('./components/GtdBoard.jsx');
    createRoot(el).render(
        React.createElement(GtdBoard, { endpoints: JSON.parse(el.dataset.endpoints) })
    );
}

async function mountImportWizard() {
    const el = document.getElementById('import-wizard-app');
    if (!el) return;
    const { default: ImportWizard } = await import('./components/imports/ImportWizard.jsx');
    const props = JSON.parse(el.dataset.props ?? '{}');
    createRoot(el).render(React.createElement(ImportWizard, props));
}

async function mountFecExportLines() {
    const el = document.getElementById('fec-export-lines-app');
    if (!el) return;
    const { default: FecExportLines } = await import('./components/FecExportLines.jsx');
    createRoot(el).render(
        React.createElement(FecExportLines, {
            endpoints:        JSON.parse(el.dataset.endpoints),
            trans:            JSON.parse(el.dataset.trans),
            initialStartDate: el.dataset.startDate,
            initialEndDate:   el.dataset.endDate,
        })
    );
}

async function mountInvoiceExportLines() {
    const el = document.getElementById('invoice-export-lines-app');
    if (!el) return;
    const { default: InvoiceExportLines } = await import('./components/InvoiceExportLines.jsx');
    const endpoints = JSON.parse(el.dataset.endpoints);
    const trans     = JSON.parse(el.dataset.trans);
    createRoot(el).render(
        React.createElement(InvoiceExportLines, { endpoints, trans })
    );
}
async function mountLogsViewer() {
    const el = document.getElementById('logs-viewer-app');
    if (!el) return;
    const { default: LogsViewer } = await import('./components/LogsViewer.jsx');
    const endpoints    = JSON.parse(el.dataset.endpoints);
    const trans        = JSON.parse(el.dataset.trans);
    const subjectType  = el.dataset.subjectType || null;
    const subjectId    = el.dataset.subjectId   ? Number(el.dataset.subjectId) : null;
    createRoot(el).render(
        React.createElement(LogsViewer, { endpoints, trans, subjectType, subjectId })
    );
}

// Journal des consultations (Admin) : admin/access-log.blade.php.
async function mountAccessLogApp() {
    const el = document.getElementById('access-log-app');
    if (!el) return;
    const { default: AccessLogApp } = await import('./components/admin/AccessLogApp.jsx');
    const parse = (key, fallback) => { try { return JSON.parse(el.dataset[key] ?? 'null') ?? fallback; } catch { return fallback; } };
    createRoot(el).render(
        React.createElement(AccessLogApp, {
            endpoints: parse('endpoints', {}),
            trans:     parse('trans', {}),
            users:     parse('users', []),
            types:     parse('types', {}),
        })
    );
}

// Unified document manager: one drop area and one multi-format viewer, mounted
// from include/file-manager-mount.blade.php on any entity that owns files.
async function mountFileManagers() {
    const els = document.querySelectorAll('[data-react="file-manager"]');
    if (!els.length) return;
    const { default: FileManager } = await import('./components/files/FileManager.jsx');
    els.forEach(el => {
        const parse = (key) => { try { return JSON.parse(el.dataset[key] ?? 'null'); } catch { return null; } };
        createRoot(el).render(
            React.createElement(FileManager, {
                endpoints: parse('endpoints') ?? {},
                target:    { type: el.dataset.fileableType, id: Number(el.dataset.fileableId) },
                roles:     parse('roles')     ?? {},
                trans:     parse('trans')     ?? {},
                accept:    el.dataset.accept  ?? '',
                canEdit:   el.dataset.canEdit !== '0',
                defaultRevision: el.dataset.defaultRevision ?? '',
            })
        );
    });
}

// Bouton « Simuler le pliage » (NEST2BEND en iframe) d'une ligne de devis.
async function mountBendingSimulations() {
    const els = document.querySelectorAll('[data-react="bending-simulation"]');
    if (!els.length) return;
    const { default: BendingSimulationButton } = await import('./components/bending/BendingSimulationButton.jsx');
    els.forEach(el => {
        const parse = (key) => { try { return JSON.parse(el.dataset[key] ?? 'null'); } catch { return null; } };
        createRoot(el).render(
            React.createElement(BendingSimulationButton, {
                sessionUrl: el.dataset.sessionUrl,
                resultUrl:  el.dataset.resultUrl,
                sheetUrl:   el.dataset.sheetUrl,
                last:       parse('last'),
                active:     el.dataset.active === '1',
                expired:    el.dataset.expired === '1',
                hasStep:    el.dataset.hasStep === '1',
                stepName:   el.dataset.stepName || null,
                warning:    el.dataset.warning || null,
                appUrl:     el.dataset.appUrl || null,
                target:     { type: el.dataset.fileableType, id: Number(el.dataset.fileableId) },
                trans:      parse('trans') ?? {},
            })
        );
    });
}

// Phone-first on-site visit screen (opportunity-visit.blade.php).
async function mountOpportunityVisit() {
    const el = document.querySelector('[data-react="opportunity-visit"]');
    if (!el) return;
    const { default: OpportunityVisitApp } = await import('./components/visits/OpportunityVisitApp.jsx');
    let props = {};
    try { props = JSON.parse(el.dataset.props ?? '{}'); } catch { props = {}; }
    createRoot(el).render(React.createElement(OpportunityVisitApp, props));
}

async function mountAffairSummary() {
    const els = document.querySelectorAll('[data-react="affair-summary"]');
    if (!els.length) return;
    const { default: AffairSummary } = await import('./components/affairs/AffairSummary.jsx');
    els.forEach(el => {
        const parse = (k) => { try { return JSON.parse(el.dataset[k] ?? 'null'); } catch { return null; } };
        createRoot(el).render(
            React.createElement(AffairSummary, {
                endpoints: parse('endpoints') ?? {},
                trans:     parse('trans')     ?? {},
                locale:    el.dataset.locale   || 'fr',
                currency:  el.dataset.currency || 'EUR',
            })
        );
    });
}

// Onglet « Risques » de la fiche opportunité (workflow/opportunities-show).
async function mountAffairRisks() {
    const el = document.querySelector('[data-react="affair-risks"]');
    if (!el) return;
    const { default: AffairRisks } = await import('./components/affairs/AffairRisks.jsx');
    const parse = (k) => { try { return JSON.parse(el.dataset[k] ?? 'null'); } catch { return null; } };
    createRoot(el).render(
        React.createElement(AffairRisks, {
            endpoints: parse('endpoints') ?? {},
            trans:     parse('trans')     ?? {},
            users:     parse('users')     ?? [],
            canEdit:   el.dataset.canEdit === '1',
            locale:    el.dataset.locale || 'fr',
        })
    );
}

// Déclarer une découpe (products/cut-declaration), bureau et atelier.
async function mountCutDeclaration() {
    const el = document.querySelector('[data-react="cut-declaration"]');
    if (!el) return;
    const { default: CutDeclarationApp } = await import('./components/stock/CutDeclarationApp.jsx');
    const parse = (k) => { try { return JSON.parse(el.dataset[k] ?? 'null'); } catch { return null; } };
    createRoot(el).render(
        React.createElement(CutDeclarationApp, {
            endpoints: parse('endpoints') ?? {},
            trans:     parse('trans')     ?? {},
            initial:   parse('initial'),
            workshop:  el.dataset.workshop === '1',
        })
    );
}

// Catalogues standard (products/catalog) : tôles, tubes, visserie aux codes de Nest4Quote.
async function mountProductCatalog() {
    const el = document.querySelector('[data-react="product-catalog"]');
    if (!el) return;
    const { default: ProductCatalogApp } = await import('./components/products/ProductCatalogApp.jsx');
    const parse = (k) => { try { return JSON.parse(el.dataset[k] ?? 'null'); } catch { return null; } };
    createRoot(el).render(
        React.createElement(ProductCatalogApp, {
            endpoints: parse('endpoints') ?? {},
            trans:     parse('trans')     ?? {},
        })
    );
}

// Onglet « Revue de contrat » de la fiche commande (workflow/orders-show).
async function mountContractReview() {
    const el = document.querySelector('[data-react="contract-review"]');
    if (!el) return;
    const { default: ContractReview } = await import('./components/orders/ContractReview.jsx');
    const parse = (k) => { try { return JSON.parse(el.dataset[k] ?? 'null'); } catch { return null; } };
    createRoot(el).render(
        React.createElement(ContractReview, {
            state:     parse('state')     ?? {},
            endpoints: parse('endpoints') ?? {},
            users:     parse('users')     ?? [],
            trans:     parse('trans')     ?? {},
        })
    );
}

async function mountAffairTimeline() {
    const els = document.querySelectorAll('[data-react="affair-timeline"]');
    if (!els.length) return;
    const { default: AffairTimeline } = await import('./components/affairs/AffairTimeline.jsx');
    els.forEach(el => {
        const parse = (k) => { try { return JSON.parse(el.dataset[k] ?? 'null'); } catch { return null; } };
        createRoot(el).render(
            React.createElement(AffairTimeline, {
                endpoint: el.dataset.endpoint ?? '',
                trans:    parse('trans')     ?? {},
                locale:   el.dataset.locale   || 'fr',
                currency: el.dataset.currency || 'EUR',
            })
        );
    });
}

async function mountArrowSteps() {
    const els = document.querySelectorAll('[data-react="arrow-steps"]');
    if (!els.length) return;
    const { default: ArrowSteps } = await import('./components/ArrowSteps.jsx');
    els.forEach(el => {
        const parse = (k) => { try { return JSON.parse(el.dataset[k] ?? 'null'); } catch { return null; } };
        createRoot(el).render(
            React.createElement(ArrowSteps, {
                steps:        parse('steps')   ?? [],
                currentStatu: parseInt(el.dataset.statu ?? '0', 10),
                endpoint:     el.dataset.endpoint ?? '',
                redirectUrl:  el.dataset.redirect  ?? '',
                loss:         parse('loss'),
                ...(el.dataset.errorText ? { errorText: el.dataset.errorText } : {}),
            })
        );
    });
}

async function mountChatLive() {
    const elements = document.querySelectorAll('[data-react="chat-live"]');
    if (!elements.length) return;

    const { default: ChatLive } = await import('./components/ChatLive.jsx');

    elements.forEach((el) => {
        const parse = (k) => { try { return JSON.parse(el.dataset[k] ?? 'null'); } catch { return null; } };
        createRoot(el).render(
            React.createElement(ChatLive, {
                endpoints: parse('endpoints') ?? {},
                trans:     parse('trans')     ?? {},
            })
        );
    });
}

async function mountStockValuationApp() {
    const el = document.getElementById('stock-valuation-app');
    if (!el) return;
    const { default: StockValuationApp } = await import('./components/StockValuationApp.jsx');
    const parse = (attr) => { try { return JSON.parse(el.dataset[attr] ?? 'null'); } catch { return null; } };
    createRoot(el).render(
        React.createElement(StockValuationApp, {
            endpoints: parse('endpoints') ?? {},
            trans:     parse('trans')     ?? {},
        })
    );
}

async function mountStockShortagesApp() {
    const el = document.getElementById('stock-shortages-app');
    if (!el) return;
    const { default: StockShortagesApp } = await import('./components/StockShortagesApp.jsx');
    const parse = (attr) => { try { return JSON.parse(el.dataset[attr] ?? 'null'); } catch { return null; } };
    createRoot(el).render(
        React.createElement(StockShortagesApp, {
            endpoints: parse('endpoints') ?? {},
            trans:     parse('trans')     ?? {},
        })
    );
}

async function mountAccountingPeriodsApp() {
    const el = document.getElementById('accounting-periods-app');
    if (!el) return;
    const { default: AccountingPeriodsApp } = await import('./components/AccountingPeriodsApp.jsx');
    const parse = (attr) => { try { return JSON.parse(el.dataset[attr] ?? 'null'); } catch { return null; } };
    createRoot(el).render(
        React.createElement(AccountingPeriodsApp, {
            endpoints: parse('endpoints') ?? {},
        })
    );
}

async function mountInvoicePaymentsTab() {
    const el = document.getElementById('invoice-payments-tab-app');
    if (!el) return;
    const { default: InvoicePaymentsTab } = await import('./components/InvoicePaymentsTab.jsx');
    const parse = (attr) => { try { return JSON.parse(el.dataset[attr] ?? 'null'); } catch { return null; } };
    createRoot(el).render(
        React.createElement(InvoicePaymentsTab, {
            endpoints:      parse('endpoints')      ?? {},
            paymentMethods: parse('paymentMethods') ?? [],
            invoiceId:      Number(el.dataset.invoiceId),
            trans:          parse('trans')          ?? {},
        })
    );
}

async function mountApiTokensPage() {
    const el = document.getElementById('api-tokens-app');
    if (!el) return;
    const { default: ApiTokensPage } = await import('./components/ApiTokensPage.jsx');
    const parse = (attr) => { try { return JSON.parse(el.dataset[attr] ?? 'null'); } catch { return null; } };
    createRoot(el).render(
        React.createElement(ApiTokensPage, {
            initialTokens:   parse('tokens')    ?? [],
            users:           parse('users')     ?? [],
            abilities:       parse('abilities') ?? [],
            durations:       parse('durations') ?? [],
            defaultDuration: el.dataset.defaultDuration ?? 'year',
            labels:          parse('labels')    ?? {},
            endpoints:       parse('endpoints') ?? {},
        })
    );
}

mountApiTokensPage();
mountKanbanSetting();
mountInvoiceExportLines();
mountFecExportLines();
mountImportWizard();
mountGtdBoard();
mountReturnShow();
mountTaskLines();
mountLogsViewer();
mountAccessLogApp();
mountFileManagers();
mountBendingSimulations();
mountOpportunityVisit();
mountAffairSummary();
mountAffairRisks();
mountAffairTimeline();
mountContractReview();
mountCutDeclaration();
mountProductCatalog();
mountArrowSteps();
mountChatLive();
mountStockValuationApp();
mountStockShortagesApp();
mountAccountingPeriodsApp();
mountInvoicePaymentsTab();
mountInvoiceLinesDraft();

async function mountInvoiceLinesDraft() {
    const el = document.getElementById('invoice-lines-draft-app');
    if (!el) return;
    const { default: InvoiceLinesDraft } = await import('./components/InvoiceLinesDraft.jsx');
    const parse = (attr) => { try { return JSON.parse(el.dataset[attr] ?? 'null'); } catch { return null; } };
    createRoot(el).render(
        React.createElement(InvoiceLinesDraft, {
            invoiceId: Number(el.dataset.invoiceId),
            statu:     Number(el.dataset.statu),
            lines:     parse('lines')     ?? [],
            endpoints: parse('endpoints') ?? {},
            currency:  el.dataset.currency ?? 'EUR',
            vats:      parse('vats')      ?? [],
            units:     parse('units')     ?? [],
            trans:     parse('trans')     ?? {},
        })
    );
}
