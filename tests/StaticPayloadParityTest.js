#!/usr/bin/env node
'use strict';

/**
 * Automated parity & UI guard regression tests for src/dist/js/qr-preview.js:
 *  1. Byte-for-byte payload parity across all 22 static QR types against
 *     src/lib/StaticQrcode/StaticQrcode.php (executed via PHP CLI).
 *  2. Effective ECC auto-upgrade reporting in #preview-ecc-label, canvas aria-label,
 *     and #qr-preview-status when preset emblems or custom logos are active.
 *  3. Context-aware fidelity badges, notices, and #btn-download-preview guards
 *     across dynamic forms, incomplete/invalid static forms, complete static forms,
 *     and oversized payload errors.
 *
 * Usage: node tests/StaticPayloadParityTest.js
 */

const fs = require('fs');
const os = require('os');
const path = require('path');
const vm = require('vm');
const assert = require('assert');
const { execFileSync } = require('child_process');

const repoRoot = path.resolve(__dirname, '..');
const qrPreviewPath = path.join(repoRoot, 'src/dist/js/qr-preview.js');
const qrPreviewSource = fs.readFileSync(qrPreviewPath, 'utf8');

// ---------------------------------------------------------------------------
// Harness to load qr-preview.js in a Node VM with DOM/jQuery state inspection
// ---------------------------------------------------------------------------
function createPreviewHarness(options = {}) {
    const formId = options.formId || 'static_form';
    const activeTab = options.activeTab || 'sepa';

    const state = {
        activeTab,
        foreground: '#000000',
        background: '#ffffff',
        level: options.level || 'M',
        size: '300',
        format: 'svg',
        roundBlock: 'margin',
        logoScale: '20',
        presetLogo: '',
        logoShape: 'circle',
        gradientType: 'none',
        gradientColor: '#007bff',
        gradientAngle: '45',
        gradientBalance: '50',
        gradientDirection: 'vertical',
        customEyesEnabled: false,
        eyeOuter: '#0056b3',
        eyeInner: '#006e25',
        fields: Object.assign({}, options.fields || {}),
    };

    const ui = {
        eccLabel: '',
        sizeLabel: '',
        payloadText: '',
        badgeText: '',
        badgeClasses: '',
        noticeText: '',
        noticeVisible: false,
        downloadDisabled: true,
        downloadHelpText: '',
        downloadClicked: 0,
    };

    const canvasEl = {
        width: 240,
        height: 240,
        attrs: {},
        dataset: {},
        getContext() {
            return {
                fillStyle: '',
                strokeStyle: '',
                lineWidth: 0,
                font: '',
                textAlign: '',
                textBaseline: '',
                fillRect() {},
                strokeRect() {},
                fillText() {},
                beginPath() {},
                arc() {},
                fill() {},
                save() {},
                restore() {},
                clip() {},
                drawImage() {},
                roundRect() {},
                createLinearGradient() { return { addColorStop() {} }; },
                createRadialGradient() { return { addColorStop() {} }; },
            };
        },
        setAttribute(k, v) { this.attrs[k] = String(v); },
        getAttribute(k) { return this.attrs[k] || ''; },
        toDataURL() { return 'data:image/png;base64,iVBORw0KGgo='; },
    };

    const errorEl = { textContent: '', className: '' };
    const statusEl = { textContent: '' };

    let readyCallback = null;
    let pendingRenderTimer = null;
    let pendingStatusTimer = null;
    const documentHandlers = [];
    const formHandlers = [];
    const clickHandlers = {};

    function wrapElement(el) {
        return {
            length: 1,
            attr(name, val) {
                if (arguments.length === 1) return (el.attrs && el.attrs[name]) || '';
                el.attrs = el.attrs || {};
                el.attrs[name] = val;
                return this;
            },
            val(v) {
                if (arguments.length === 0) return el.value || '';
                el.value = v;
                return this;
            },
            is(sel) {
                if (sel === ':checked') return Boolean(el.checked);
                return false;
            },
            prop(name) {
                if (name === 'disabled') return Boolean(el.disabled);
                return undefined;
            },
            closest(sel) {
                if (sel === 'form') return makeJQ('#' + formId);
                return makeJQ(sel);
            },
            next() { return makeJQ('.custom-file-label'); },
            addClass() { return this; },
            removeClass() { return this; },
            removeAttr() { return this; },
            text() { return this; },
        };
    }

    function makeJQ(selector) {
        if (selector && typeof selector === 'object' && selector !== sandbox.document) {
            return wrapElement(selector);
        }

        const isDoc = selector === sandbox.document;
        const nameMatch = typeof selector === 'string' && selector.match(/\[name="([^"]+)"\]/);

        const jq = {
            length: 0,
            val(v) {
                if (arguments.length === 0) {
                    if (selector === '.input-foreground') return state.foreground;
                    if (selector === '.input-background') return state.background;
                    if (selector === '.select-level') return state.level;
                    if (selector === '.select-size') return state.size;
                    if (selector === '.select-format') return state.format;
                    if (selector === '.select-round-block') return state.roundBlock;
                    if (selector === '.input-logo-scale') return state.logoScale;
                    if (selector === '.input-preset-logo') return state.presetLogo;
                    if (selector === '.select-logo-shape') return state.logoShape;
                    if (selector === '.select-gradient-type') return state.gradientType;
                    if (selector === '.input-gradient-color') return state.gradientColor;
                    if (selector === '.input-gradient-angle') return state.gradientAngle;
                    if (selector === '.input-gradient-balance') return state.gradientBalance;
                    if (selector === '.select-gradient-direction') return state.gradientDirection;
                    if (selector === '.input-eye-outer') return state.eyeOuter;
                    if (selector === '.input-eye-inner') return state.eyeInner;
                    if (nameMatch) {
                        const fieldName = nameMatch[1];
                        return Object.prototype.hasOwnProperty.call(state.fields, fieldName)
                            ? state.fields[fieldName]
                            : '';
                    }
                    return '';
                }
                if (selector === '.select-level') state.level = v;
                if (selector === '.input-preset-logo') state.presetLogo = v;
                return jq;
            },
            attr(k) {
                if (selector === '.tab-content .tab-pane.active' && k === 'id') return state.activeTab;
                if (selector === '#' + formId && k === 'id') return formId;
                return '';
            },
            is(sel) {
                if (selector === '.toggle-custom-eyes' && sel === ':checked') return state.customEyesEnabled;
                if (selector === '#btn-download-preview' && sel === ':disabled') return ui.downloadDisabled;
                return false;
            },
            find(s) { return makeJQ(s); },
            closest(s) { return makeJQ(s); },
            not() { return jq; },
            first() { return jq; },
            each() { return jq; },
            on(events, childSelector, handler) {
                const fn = typeof childSelector === 'function' ? childSelector : handler;
                const sel = typeof childSelector === 'string' ? childSelector : null;
                if (isDoc) {
                    documentHandlers.push({ events, selector: sel, handler: fn });
                } else if (selector === '#dynamic_form, #static_form') {
                    formHandlers.push({ events, selector: sel, handler: fn });
                } else if (events === 'click' && typeof selector === 'string') {
                    clickHandlers[selector] = fn;
                }
                return jq;
            },
            text(v) {
                if (arguments.length === 0) return '';
                if (selector === '#preview-ecc-label') ui.eccLabel = String(v);
                if (selector === '#preview-size-label') ui.sizeLabel = String(v);
                if (selector === '#preview-data-label') ui.payloadText = String(v);
                if (selector === '#qr-preview-badge') ui.badgeText = String(v);
                if (selector === '#qr-preview-notice') ui.noticeText = String(v);
                if (selector === '#preview-download-help') ui.downloadHelpText = String(v);
                if (selector === '<div>') {
                    jq._escaped = String(v)
                        .replace(/&/g, '&amp;')
                        .replace(/</g, '&lt;')
                        .replace(/>/g, '&gt;');
                }
                return jq;
            },
            html(v) {
                if (arguments.length === 0) return jq._escaped || '';
                if (selector === '#qr-preview-badge') {
                    ui.badgeText = String(v).replace(/<[^>]+>/g, '').trim();
                }
                if (selector === '#qr-preview-notice') {
                    ui.noticeText = String(v);
                }
                if (selector === '#preview-download-help') {
                    ui.downloadHelpText = String(v);
                }
                return jq;
            },
            css() { return jq; },
            prop(name, val) {
                if (selector === '#btn-download-preview' && name === 'disabled') {
                    if (arguments.length === 1) return ui.downloadDisabled;
                    ui.downloadDisabled = Boolean(val);
                }
                return jq;
            },
            show() {
                if (selector === '#qr-preview-notice') ui.noticeVisible = true;
                return jq;
            },
            hide() {
                if (selector === '#qr-preview-notice') ui.noticeVisible = false;
                return jq;
            },
            addClass(c) {
                if (selector === '#qr-preview-badge') ui.badgeClasses = c;
                return jq;
            },
            removeClass() { return jq; },
            removeAttr() { return jq; },
            hasClass() { return false; },
            data() { return null; },
            ready(cb) {
                readyCallback = cb;
                return jq;
            },
        };

        if (
            selector === '#qr-preview-canvas' ||
            selector === '#' + formId ||
            selector === '#qr-preview-badge' ||
            selector === '#qr-preview-notice' ||
            selector === '#btn-download-preview' ||
            selector === '#preview-download-help' ||
            (formId === 'static_form' && selector === '.tab-content .tab-pane.active')
        ) {
            jq.length = 1;
        }
        return jq;
    }

    const jQuery = (sel) => makeJQ(sel);
    jQuery.fn = { colorpicker() {} };

    function MockImage() {
        this.crossOrigin = '';
        this.complete = true;
        this.naturalWidth = 64;
        this.onload = null;
        this.onerror = null;
        this._src = '';
    }
    Object.defineProperty(MockImage.prototype, 'src', {
        get() { return this._src; },
        set(v) {
            this._src = v;
            if (this.onload) this.onload();
        },
    });

    function MockFileReader() {
        this.onload = null;
    }
    MockFileReader.prototype.readAsDataURL = function (file) {
        if (this.onload) this.onload({ target: { result: file.dataUrl } });
    };

    const sandbox = {
        window: null,
        document: {
            body: {
                appendChild() {},
                removeChild() {},
            },
            getElementById(id) {
                if (id === 'qr-preview-canvas') return canvasEl;
                if (id === 'qr-preview-error') return errorEl;
                if (id === 'qr-preview-status') return statusEl;
                return null;
            },
            createElement(tag) {
                if (tag === 'a') {
                    return {
                        download: '',
                        href: '',
                        click() { ui.downloadClicked++; },
                    };
                }
                return {};
            },
        },
        jQuery,
        $: jQuery,
        Image: MockImage,
        FileReader: MockFileReader,
        alert(msg) { throw new Error('Unexpected alert: ' + msg); },
        setTimeout(fn, delay) {
            if (delay === 60) { pendingRenderTimer = fn; return 1; }
            if (delay === 350) { pendingStatusTimer = fn; return 2; }
            return 3;
        },
        clearTimeout() {},
    };
    sandbox.window = sandbox;

    vm.runInNewContext(qrPreviewSource, sandbox);
    assert.strictEqual(typeof readyCallback, 'function', 'Expected $(document).ready callback');
    readyCallback();

    function flushRender() {
        if (pendingRenderTimer) {
            const fn = pendingRenderTimer;
            pendingRenderTimer = null;
            fn();
        }
    }

    function flushStatus() {
        if (pendingStatusTimer) {
            const fn = pendingStatusTimer;
            pendingStatusTimer = null;
            fn();
        }
    }

    function triggerPresetClick(presetName) {
        const entry = documentHandlers.find((h) => h.events.includes('click') && h.selector === '.btn-preset-logo');
        assert(entry, 'Expected .btn-preset-logo click handler');
        entry.handler.call({ attrs: { 'data-preset': presetName } }, { preventDefault() {}, stopPropagation() {} });
    }

    function triggerLogoUpload(dataUrl) {
        const entry = documentHandlers.find((h) => h.events.includes('change') && h.selector === '.input-logo-file');
        assert(entry, 'Expected .input-logo-file change handler');
        entry.handler.call({ name: 'logo_file' }, {
            target: { files: [{ name: 'logo.png', size: 512, type: 'image/png', dataUrl }] },
        });
    }

    function triggerDownloadClick() {
        const fn = clickHandlers['#btn-download-preview'];
        assert(fn, 'Expected #btn-download-preview click handler');
        fn.call({ disabled: ui.downloadDisabled }, { preventDefault() {} });
    }

    return {
        sandbox,
        state,
        ui,
        canvasEl,
        errorEl,
        statusEl,
        flushRender,
        flushStatus,
        triggerPresetClick,
        triggerLogoUpload,
        triggerDownloadClick,
    };
}

// ---------------------------------------------------------------------------
// Part 1: Byte-for-byte parity across all 22 static QR types vs PHP backend
// ---------------------------------------------------------------------------
(function testAll22StaticTypesParity() {
    const cases = [
        {
            name: 'text',
            type: 'text',
            values: { text: 'Hello QR World! Line 2' },
        },
        {
            name: 'email',
            type: 'email',
            values: { email: 'alice@example.com', subject: 'Invoice #42', message: 'See attached.' },
        },
        {
            name: 'phone',
            type: 'phone',
            values: { country_code: '+49', phone_number: '1701234567' },
        },
        {
            name: 'sms',
            type: 'sms',
            values: { country_code: '+1', phone_number: '5551234567', message: 'Hello there' },
        },
        {
            name: 'whatsapp',
            type: 'whatsapp',
            values: { country_code: '39', phone_number: '3401234567', message: 'Ciao & welcome!' },
        },
        {
            name: 'skype',
            type: 'skype',
            values: { skype_username: 'live:acme.support' },
        },
        {
            name: 'location',
            type: 'location',
            values: { latitude: '48.1351', longitude: '11.5820' },
        },
        {
            name: 'vcard',
            type: 'vcard',
            values: {
                full_name: 'Jane Doe',
                nickname: 'Janie',
                email: 'jane@acme.test',
                website: 'https://acme.test',
                phone: '+49170111222',
                home_phone: '+4989111222',
                work_phone: '+4989333444',
                company: 'Acme GmbH',
                role: 'CTO',
                categories: 'Tech,Engineering',
                note: 'VIP contact',
                photo: 'https://acme.test/jane.jpg',
                address: 'Hauptstr 1',
                city: 'Munich',
                post_code: '80331',
                state: 'Bavaria',
            },
        },
        {
            name: 'event',
            type: 'event',
            values: {
                title: 'Quarterly Review',
                start: '2026-05-10 09:30 AM',
                end: '2026-05-10 11:00 AM',
                timezone: 'Europe/Berlin',
                location: 'Room 402',
                description: 'Q2 planning & roadmap',
                url: 'https://acme.test/q2',
            },
            isEvent: true,
        },
        {
            name: 'bookmark',
            type: 'bookmark',
            values: { url: 'https://example.org/docs', title: 'Project Docs' },
        },
        {
            name: 'wifi_wpa',
            type: 'wifi',
            values: { encryption: 'WPA', ssid: 'Acme;Office:5G', password: 'p@ss\\word,1' },
        },
        {
            name: 'wifi_nopass',
            type: 'wifi',
            values: { encryption: 'nopass', ssid: 'GuestNet', password: 'ignored' },
        },
        {
            name: 'paypal_buynow',
            type: 'paypal',
            values: {
                payment_type: '_xclick',
                email: 'billing@acme.test',
                item_name: 'Pro License',
                item_id: 'PRO-01',
                amount: '49.99',
                currency: 'EUR',
                shipping: '5.00',
                tax_rate: '19',
            },
        },
        {
            name: 'bitcoin',
            type: 'bitcoin',
            values: {
                address: '1A1zP1eP5QGefi2DMPTfTL5SLmv7DivfNa',
                amount: '0.015',
                label: 'Acme Treasury',
                message: 'Donation #7',
            },
        },
        {
            name: '2fa_totp',
            type: '2fa',
            values: {
                algorithms: 'totp',
                label: 'Acme:alice@example.com',
                secret: 'jbsw y3dp ehpk 3pxp',
                issuer: 'Acme Corp',
            },
        },
        {
            name: '2fa_hotp',
            type: '2fa',
            values: {
                algorithms: 'hotp',
                label: 'HardwareKey',
                secret: 'JBSWY3DPEHPK3PXP',
                issuer: 'Acme',
            },
        },
        {
            name: 'telegram',
            type: 'telegram',
            values: { username: '@acme_bot', message: 'Hello bot!' },
        },
        {
            name: 'social_instagram',
            type: 'social',
            values: { platform: 'instagram', username: '@acmestudio', custom_url: '' },
        },
        {
            name: 'social_youtube',
            type: 'social',
            values: { platform: 'youtube', username: 'AcmeChannel', custom_url: '' },
        },
        {
            name: 'crypto_ethereum',
            type: 'crypto',
            values: {
                currency: 'ethereum',
                address: '0x71C7656EC7ab88b098defB751B7401B5f6d8976F',
                amount: '0.5',
                message: 'Invoice 12',
            },
        },
        {
            name: 'sepa_full',
            type: 'sepa',
            values: {
                name: 'Acme Studio GmbH',
                iban: 'DE89 3704 0044 0532 0130 00',
                bic: 'COBADEFFXXX',
                amount: '149.50',
                remittance: 'Invoice 2026-041',
            },
        },
        {
            name: 'sepa_no_bic_no_amount',
            type: 'sepa',
            values: {
                name: 'Acme Studio GmbH',
                iban: 'DE89370400440532013000',
                bic: '',
                amount: '',
                remittance: 'Support',
            },
        },
        {
            name: 'pix_full',
            type: 'pix',
            values: {
                pix_key: 'pagamentos@acme.com.br',
                merchant_name: 'José Café Ltda',
                merchant_city: 'São Paulo',
                amount: '89,90',
                txid: 'INV2026041',
            },
        },
        {
            name: 'meeting_zoom',
            type: 'meeting',
            values: { platform: 'zoom', meeting_id: '842 1903 4421', password: 'abc 123', url: '' },
        },
        {
            name: 'meeting_facetime',
            type: 'meeting',
            values: { platform: 'facetime', meeting_id: '+15551234567', password: '', url: '' },
        },
        {
            name: 'meeting_teams',
            type: 'meeting',
            values: { platform: 'teams', meeting_id: '', password: '', url: 'https://teams.microsoft.com/l/meetup-join/abc123' },
        },
        {
            name: 'mecard',
            type: 'mecard',
            values: {
                name: 'Yamada,Taro',
                reading: 'やまだたろう',
                tel: '+819012345678',
                email: 'taro@example.jp',
                memo: 'Note;with:special\\chars',
                address: 'Tokyo, Japan',
                url: 'https://example.jp',
            },
        },
        {
            name: 'medical',
            type: 'medical',
            values: {
                name: 'Alex Morgan',
                blood_type: 'O+',
                allergies: 'Penicillin',
                medications: 'None',
                emergency_contact: 'Sam Morgan +15550001111',
                notes: 'Asthma inhaler in bag',
            },
        },
    ];

    // Create a minimal DB-free stub directory so StaticQrcode.php loads cleanly
    const stubDir = fs.mkdtempSync(path.join(os.tmpdir(), 'qr-parity-stub-'));
    let phpStdout = '';
    try {
        fs.mkdirSync(path.join(stubDir, 'config'), { recursive: true });
        fs.mkdirSync(path.join(stubDir, 'lib', 'ICS'), { recursive: true });
        fs.mkdirSync(path.join(stubDir, 'lib', 'vCard'), { recursive: true });
        fs.mkdirSync(path.join(stubDir, 'lib', 'Qrcode'), { recursive: true });
        fs.writeFileSync(path.join(stubDir, 'lib', 'Qrcode', 'AbstractQrcodeModel.php'), `<?php require_once ${JSON.stringify(path.join(repoRoot, 'src/lib/Qrcode/AbstractQrcodeModel.php'))};`);

        const srcDir = path.join(repoRoot, 'src');
        fs.writeFileSync(
            path.join(stubDir, 'config', 'config.php'),
            `<?php\ndefine('BASE_PATH', ${JSON.stringify(stubDir)});\ndefine('QRCODE_GENERATOR', 'external-api.qrserver.com');\n`
        );
        fs.writeFileSync(
            path.join(stubDir, 'lib', 'ICS', 'ICS.php'),
            `<?php require_once ${JSON.stringify(path.join(srcDir, 'lib/ICS/ICS.php'))};\n`
        );
        fs.writeFileSync(
            path.join(stubDir, 'lib', 'vCard', 'vCard.php'),
            `<?php require_once ${JSON.stringify(path.join(srcDir, 'lib/vCard/vCard.php'))};\n`
        );
        fs.writeFileSync(
            path.join(stubDir, 'lib', 'Qrcode', 'Qrcode.php'),
            `<?php
class Qrcode {
    public static $lastData = null;
    public function __construct($type = 'static') {}
    public function sanitizeFilename($name) { return (string)$name; }
    public function setFormRecoveryContext(...$args) {}
    public function addQrcode($input_data, $data_to_db, $data_to_qrcode) {
        self::$lastData = urldecode($data_to_qrcode);
    }
    public function failure($msg) {
        throw new RuntimeException('StaticQrcode failure: ' . $msg);
    }
}
`
        );

        const phpRunner = `
            chdir(${JSON.stringify(stubDir)});
            $_SESSION = ['type' => 'super', 'user_id' => 1];
            $_POST = ['filename' => 'test', 'format' => 'png', 'id_owner' => 1];
            require_once ${JSON.stringify(path.join(srcDir, 'lib/StaticQrcode/StaticQrcode.php'))};

            $cases = json_decode(stream_get_contents(STDIN), true);
            $sq = new StaticQrcode();
            $out = [];
            foreach ($cases as $c) {
                Qrcode::$lastData = null;
                $v = $c['values'];
                switch ($c['type']) {
                    case 'text': $sq->textQrcode($v['text']); break;
                    case 'email': $sq->emailQrcode($v['email'], $v['subject'], $v['message']); break;
                    case 'phone': $sq->phoneQrcode($v['country_code'], $v['phone_number']); break;
                    case 'sms': $sq->smsQrcode($v['country_code'], $v['phone_number'], $v['message']); break;
                    case 'whatsapp': $sq->whatsappQrcode($v['country_code'], $v['phone_number'], $v['message']); break;
                    case 'skype': $sq->skypeQrcode($v['skype_username']); break;
                    case 'location': $sq->locationQrcode($v['latitude'], $v['longitude']); break;
                    case 'vcard':
                        $sq->vcardQrcode(
                            $v['full_name'], $v['nickname'], $v['email'], $v['website'],
                            $v['phone'], $v['home_phone'], $v['work_phone'], $v['company'],
                            $v['role'], $v['categories'], $v['note'], $v['photo'],
                            $v['address'], $v['city'], $v['post_code'], $v['state']
                        );
                        break;
                    case 'event':
                        $sq->eventQrcode($v['title'], $v['start'], $v['end'], $v['timezone'], $v['location'], $v['description'], $v['url']);
                        break;
                    case 'bookmark': $sq->bookmarkQrcode($v['url'], $v['title']); break;
                    case 'wifi': $sq->wifiQrcode($v['encryption'], $v['ssid'], $v['password']); break;
                    case 'paypal':
                        $sq->paypalQrcode($v['payment_type'], $v['email'], $v['item_name'], $v['item_id'], $v['amount'], $v['currency'], $v['shipping'], $v['tax_rate']);
                        break;
                    case 'bitcoin': $sq->bitcoinQrcode($v['address'], $v['amount'], $v['label'], $v['message']); break;
                    case '2fa':
                        $sq->twofaQrcode($v['algorithms'], $v['secret'], rawurlencode($v['label']), rawurlencode($v['issuer']));
                        break;
                    case 'telegram': $sq->telegramQrcode($v['username'], $v['message']); break;
                    case 'social': $sq->socialQrcode($v['platform'], $v['username'], $v['custom_url']); break;
                    case 'crypto': $sq->cryptoQrcode($v['currency'], $v['address'], $v['amount'], $v['message']); break;
                    case 'sepa': $sq->sepaQrcode($v['name'], $v['iban'], $v['bic'], $v['amount'], $v['remittance']); break;
                    case 'pix': $sq->pixQrcode($v['pix_key'], $v['merchant_name'], $v['merchant_city'], $v['amount'], $v['txid']); break;
                    case 'meeting': $sq->meetingQrcode($v['platform'], $v['meeting_id'], $v['password'], $v['url']); break;
                    case 'mecard': $sq->mecardQrcode($v['name'], $v['reading'], $v['tel'], $v['email'], $v['memo'], $v['address'], $v['url']); break;
                    case 'medical': $sq->medicalQrcode($v['name'], $v['blood_type'], $v['allergies'], $v['medications'], $v['emergency_contact'], $v['notes']); break;
                    default: throw new RuntimeException('Unknown type: ' . $c['type']);
                }
                $out[$c['name']] = Qrcode::$lastData;
            }
            echo json_encode($out, JSON_UNESCAPED_UNICODE);
        `;

        phpStdout = execFileSync('php', ['-r', phpRunner], {
            input: JSON.stringify(cases),
            encoding: 'utf8',
        });
    } finally {
        fs.rmSync(stubDir, { recursive: true, force: true });
    }
    const phpPayloads = JSON.parse(phpStdout);

    const h = createPreviewHarness();
    const builders = h.sandbox.window.QrPreviewBuilders;
    assert(builders && typeof builders.buildStaticPayload === 'function', 'Expected window.QrPreviewBuilders.buildStaticPayload');

    const normalizeEvent = (ics) =>
        ics
            .replace(/^DTSTAMP:\d{8}T\d{6}Z$/gm, 'DTSTAMP:<STAMP>')
            .replace(/^UID:[A-Za-z0-9._-]+$/gm, 'UID:<UID>');

    for (const c of cases) {
        const res = builders.buildStaticPayload(c.type, c.values);
        assert.strictEqual(res.isComplete, true, `Case ${c.name} should be marked isComplete=true (reason: ${res.reason})`);
        const expected = phpPayloads[c.name];
        if (c.isEvent) {
            assert.match(res.payload, /^DTSTAMP:\d{8}T\d{6}Z$/m, 'Event ICS must include valid DTSTAMP');
            assert.match(res.payload, /^UID:\S+$/m, 'Event ICS must include UID');
            assert.strictEqual(
                normalizeEvent(res.payload),
                normalizeEvent(expected),
                `Event ICS parity mismatch for ${c.name}`
            );
        } else {
            assert.strictEqual(
                res.payload,
                expected,
                `Payload parity mismatch for ${c.name}:\n  JS:  ${JSON.stringify(res.payload)}\n  PHP: ${JSON.stringify(expected)}`
            );
        }
    }

    // Verify all 22 static types were covered
    const coveredTypes = new Set(cases.map((c) => c.type));
    assert.strictEqual(coveredTypes.size, 22, `Expected 22 static types covered, got ${coveredTypes.size}`);
    console.log(`PASS: Part 1 - Byte-for-byte payload parity verified across all 22 static QR types (${cases.length} cases)`);
})();

// ---------------------------------------------------------------------------
// Part 2: Effective ECC auto-upgrade reporting & emblem announcements
// ---------------------------------------------------------------------------
(function testEffectiveEccAutoUpgradeReporting() {
    const h = createPreviewHarness({
        formId: 'static_form',
        activeTab: 'sepa',
        level: 'M',
        fields: {
            name: 'Acme Studio GmbH',
            iban: 'DE89 3704 0044 0532 0130 00',
            bic: 'COBADEFFXXX',
            amount: '149.50',
            remittance: 'Invoice 2026-041',
        },
    });
    h.flushRender();
    h.flushStatus();

    assert.strictEqual(h.ui.eccLabel, 'Medium (15%)', 'Without emblem, ECC label should show Medium (15%)');
    assert(h.canvasEl.getAttribute('aria-label').includes('Medium (15%)'), 'Canvas aria-label should include Medium (15%)');
    assert(h.statusEl.textContent.includes('Medium (15%)'), 'Status live region should include Medium (15%)');

    // Select preset emblem -> effective ECC upgrades to H without clobbering dropdown
    h.triggerPresetClick('bank');
    h.flushRender();
    h.flushStatus();

    assert.strictEqual(h.state.level, 'M', 'Selecting emblem must preserve user-selected ECC dropdown value');
    assert.strictEqual(h.ui.eccLabel, 'Best (30%, auto-upgraded for emblem)', 'ECC label must show auto-upgraded emblem text');
    assert(
        h.canvasEl.getAttribute('aria-label').includes('Best (30%, auto-upgraded for emblem)'),
        'Canvas aria-label must report auto-upgraded ECC for emblem'
    );
    assert(
        h.statusEl.textContent.includes('Best (30%, auto-upgraded for emblem)'),
        'Status live region must announce auto-upgraded ECC for emblem'
    );

    // Clear preset and upload custom logo -> same auto-upgrade reporting
    h.triggerPresetClick('');
    h.triggerLogoUpload('data:image/png;base64,iVBORw0KGgo=');
    h.flushRender();
    h.flushStatus();

    assert.strictEqual(h.ui.eccLabel, 'Best (30%, auto-upgraded for emblem)', 'Custom logo must also report auto-upgraded ECC');

    // If user explicitly chooses H, it should report plain Best (30%) (no auto-upgrade suffix)
    h.state.level = 'H';
    h.sandbox.window.updateQrGradientVisibility();
    h.flushRender();
    h.flushStatus();

    assert.strictEqual(h.ui.eccLabel, 'Best (30%)', 'When ECC is already H, label should show Best (30%)');
    console.log('PASS: Part 2 - Effective ECC auto-upgrade reporting verified for visible label, aria-label, and status');
})();

// ---------------------------------------------------------------------------
// Part 3: Fidelity badges, notices, and #btn-download-preview guards
// ---------------------------------------------------------------------------
(function testFidelityBadgesAndDownloadGuards() {
    // 3a. Dynamic form: disabled download + Dynamic Target Preview badge + notice
    const dyn = createPreviewHarness({
        formId: 'dynamic_form',
        fields: { link: 'https://example.com/landing' },
    });
    dyn.flushRender();
    assert.strictEqual(dyn.ui.badgeText, 'Dynamic Target Preview', 'Dynamic form badge mismatch');
    assert.strictEqual(dyn.ui.noticeVisible, true, 'Dynamic form notice must be visible');
    assert.strictEqual(dyn.ui.downloadDisabled, true, 'Dynamic form must disable #btn-download-preview');
    assert.strictEqual(dyn.canvasEl.dataset.downloadAllowed, 'false', 'Dynamic form must mark downloadAllowed=false');
    dyn.triggerDownloadClick();
    assert.strictEqual(dyn.ui.downloadClicked, 0, 'Clicking disabled dynamic preview download must be a no-op');

    // 3b. Incomplete static form (empty SEPA): disabled download + Incomplete Static Preview badge
    const inc = createPreviewHarness({
        formId: 'static_form',
        activeTab: 'sepa',
        fields: { name: '', iban: '' },
    });
    inc.flushRender();
    assert.strictEqual(inc.ui.badgeText, 'Incomplete Static Preview', 'Incomplete SEPA badge mismatch');
    assert.strictEqual(inc.ui.noticeVisible, true, 'Incomplete SEPA notice must be visible');
    assert.strictEqual(inc.ui.downloadDisabled, true, 'Incomplete SEPA must disable #btn-download-preview');
    inc.triggerDownloadClick();
    assert.strictEqual(inc.ui.downloadClicked, 0, 'Clicking disabled incomplete static download must be a no-op');

    // 3c. Invalid IBAN on SEPA: still disabled
    inc.state.fields = { name: 'Acme GmbH', iban: 'DE00INVALID1234', bic: '', amount: '10.00', remittance: '' };
    inc.sandbox.window.updateQrGradientVisibility();
    inc.flushRender();
    assert.strictEqual(inc.ui.badgeText, 'Incomplete Static Preview', 'Invalid IBAN must keep Incomplete Static Preview');
    assert.strictEqual(inc.ui.downloadDisabled, true, 'Invalid IBAN must keep #btn-download-preview disabled');

    // 3d. Valid complete SEPA: enabled download + Exact Static Preview badge + hidden notice
    inc.state.fields = {
        name: 'Acme Studio GmbH',
        iban: 'DE89 3704 0044 0532 0130 00',
        bic: 'COBADEFFXXX',
        amount: '149.50',
        remittance: 'Invoice 2026-041',
    };
    inc.sandbox.window.updateQrGradientVisibility();
    inc.flushRender();
    assert.strictEqual(inc.ui.badgeText, 'Exact Static Preview', 'Valid SEPA must show Exact Static Preview');
    assert.strictEqual(inc.ui.noticeVisible, false, 'Valid SEPA must hide warning notice');
    assert.strictEqual(inc.ui.downloadDisabled, false, 'Valid SEPA must enable #btn-download-preview');
    assert(inc.ui.payloadText.startsWith('BCD\n002\n1\nSCT\nCOBADEFFXXX\nAcme Studio GmbH\nDE89370400440532013000\nEUR149.50'), 'Payload strip must display real SEPA EPC069-08 payload');
    inc.triggerDownloadClick();
    assert.strictEqual(inc.ui.downloadClicked, 1, 'Clicking enabled static preview download must trigger PNG export');

    // 3e. Oversized payload error: disabled download + Preview Unavailable badge
    const ovf = createPreviewHarness({
        formId: 'static_form',
        activeTab: 'text',
        fields: { text: 'X'.repeat(4000) },
    });
    ovf.flushRender();
    assert.strictEqual(ovf.ui.badgeText, 'Preview Unavailable', 'Oversized payload must show Preview Unavailable badge');
    assert.strictEqual(ovf.ui.downloadDisabled, true, 'Oversized payload must disable #btn-download-preview');
    assert.strictEqual(ovf.canvasEl.dataset.downloadAllowed, 'false', 'Oversized payload must mark downloadAllowed=false');
    ovf.triggerDownloadClick();
    assert.strictEqual(ovf.ui.downloadClicked, 0, 'Clicking disabled oversized preview download must be a no-op');

    console.log('PASS: Part 3 - Fidelity badges, notices, and #btn-download-preview guards verified');
})();

console.log('ALL TESTS PASSED: StaticPayloadParityTest.js');
