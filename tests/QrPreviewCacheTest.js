'use strict';

/**
 * Regression test for live QR preview caching, input filtering, and colorpicker deduplication.
 *
 * Verifies:
 * 1. QRCodeModel.make() matrix cache hits across style updates and invalidation on payload or effective ECC changes
 * 2. Cached error state for oversized payloads redraws with updated colors and clears cleanly on valid payloads
 * 3. Logo Image cache reuse, stale onload sequence guard, onerror eviction, and custom data: URL cleanup
 * 4. Input listener scoping to #dynamic_form, #static_form and filtering of non-preview fields
 * 5. Single .my-colorpicker2 initialization without destroy/re-init, and no duplicate PHP colorpicker handlers
 */

const assert = require('assert');
const crypto = require('crypto');
const fs = require('fs');
const path = require('path');
const vm = require('vm');

const repoRoot = path.resolve(__dirname, '..');
const qrPreviewPath = path.join(repoRoot, 'src/dist/js/qr-preview.js');
const dynamicPhpPath = path.join(repoRoot, 'src/dynamic_qrcode.php');
const staticPhpPath = path.join(repoRoot, 'src/static_qrcode.php');

function createHarness(options) {
    const opts = options || {};
    const formId = opts.formId || 'static_form';
    const rawSource = fs.readFileSync(qrPreviewPath, 'utf8');
    const instrumentedSource = rawSource
        .replace(
            'make: function () {',
            'make: function () { __metrics.makeCalls++;'
        )
        .replace(
            'var customLogoDataUrl = null;',
            'window.__qrExports = { QRCodeModel: QRCodeModel, QRErrorCorrectLevel: QRErrorCorrectLevel }; var customLogoDataUrl = null;'
        );

    const state = {
        foreground: '#000000',
        background: '#ffffff',
        level: 'M',
        size: '300',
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
        eyeOuter: '#111111',
        eyeInner: '#222222',
        payload: 'https://example.com/initial',
        downloadDisabled: false,
    };

    const metrics = {
        makeCalls: 0,
        renderScheduled: 0,
        drawImageCalls: [],
        fillRectCalls: [],
        fillTextCalls: [],
        fillStyleSets: [],
        beginPathCalls: 0,
        fillCalls: 0,
        moveToCalls: 0,
        arcCalls: 0,
        rectCalls: 0,
        roundRectCalls: 0,
        pathOps: [],
        createdImages: [],
        colorpickerInitCalls: 0,
        colorpickerDestroyCalls: 0,
    };

    const colorpickerNodes = [
        { id: 'cp-fg', group: 'base', dataMap: {} },
        { id: 'cp-bg', group: 'base', dataMap: {} },
        { id: 'cp-grad', group: 'gradient', dataMap: {} },
        { id: 'cp-eye-outer', group: 'eyes', dataMap: {} },
        { id: 'cp-eye-inner', group: 'eyes', dataMap: {} },
    ];

    let currentFillStyle = '';
    const canvasCtx = {
        get fillStyle() {
            return currentFillStyle;
        },
        set fillStyle(val) {
            currentFillStyle = val;
            metrics.fillStyleSets.push(val);
        },
        font: '',
        textAlign: '',
        textBaseline: '',
        fillRect(x, y, w, h) {
            metrics.fillRectCalls.push({ x, y, w, h, fillStyle: this.fillStyle });
        },
        fillText(text, x, y) {
            metrics.fillTextCalls.push({ text, x, y, fillStyle: this.fillStyle });
        },
        beginPath() {
            metrics.beginPathCalls++;
            metrics.pathOps.push('beginPath');
        },
        moveTo(x, y) {
            metrics.moveToCalls++;
            metrics.pathOps.push('moveTo');
        },
        arc(x, y, r, s, e) {
            metrics.arcCalls++;
            metrics.pathOps.push('arc');
        },
        rect(x, y, w, h) {
            metrics.rectCalls++;
            metrics.pathOps.push('rect');
        },
        fill() {
            metrics.fillCalls++;
            metrics.pathOps.push('fill');
        },
        roundRect(x, y, w, h, r) {
            metrics.roundRectCalls++;
            metrics.pathOps.push('roundRect');
        },
        drawImage(img, x, y, w, h) {
            metrics.drawImageCalls.push({ img, src: img.src, x, y, w, h });
        },
        createLinearGradient() {
            return { addColorStop() {} };
        },
        createRadialGradient() {
            return { addColorStop() {} };
        },
    };
    if (opts.disableRoundRect) {
        delete canvasCtx.roundRect;
    }

    const canvasEl = {
        width: 0,
        height: 0,
        dataset: {},
        attrs: {},
        getContext() {
            return canvasCtx;
        },
        setAttribute(k, v) {
            this.attrs[k] = v;
        },
    };

    const errorEl = { textContent: '', className: '' };
    const statusEl = { textContent: '' };

    const documentHandlers = [];
    const formHandlers = [];
    let readyCallback = null;
    let pendingRenderTimer = null;
    let pendingStatusTimer = null;

    function wrapElement(el) {
        return {
            length: 1,
            0: el,
            data(key, val) {
                if (arguments.length === 1) {
                    return el.dataMap ? el.dataMap[key] : undefined;
                }
                el.dataMap = el.dataMap || {};
                el.dataMap[key] = val;
                return this;
            },
            colorpicker(cmd) {
                if (cmd === 'destroy') {
                    metrics.colorpickerDestroyCalls++;
                    if (el.dataMap) delete el.dataMap.colorpicker;
                } else if (!cmd) {
                    metrics.colorpickerInitCalls++;
                    el.dataMap = el.dataMap || {};
                    el.dataMap.colorpicker = { initialized: true };
                }
                return this;
            },
            hasClass(cls) {
                return Boolean(el.classes && el.classes.indexOf(cls) !== -1);
            },
            attr(name, val) {
                if (arguments.length === 1) {
                    return el.attrs ? el.attrs[name] : undefined;
                }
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
            closest(sel) {
                if (sel === '.card-body') return makeJQ('.card-body');
                if (sel === '.preset-logo-group') return makeJQ('.preset-logo-group');
                if (sel === 'form') return makeJQ('#' + formId);
                return makeJQ(sel);
            },
            next() {
                return makeJQ('.custom-file-label');
            },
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
        const nodes = [];
        if (selector === '.my-colorpicker2') {
            nodes.push(...colorpickerNodes);
        } else if (selector === '.gradient-color-group .my-colorpicker2') {
            nodes.push(...colorpickerNodes.filter((n) => n.group === 'gradient'));
        } else if (selector === '.custom-eyes-group .my-colorpicker2') {
            nodes.push(...colorpickerNodes.filter((n) => n.group === 'eyes'));
        } else if (selector === '.select-gradient-type') {
            nodes.push({ value: state.gradientType });
        } else if (selector === '.toggle-custom-eyes') {
            nodes.push({ checked: state.customEyesEnabled });
        }

        const jq = {
            length: nodes.length,
            val(v) {
                if (arguments.length === 0) {
                    if (selector === '.input-foreground') return state.foreground;
                    if (selector === '.input-background') return state.background;
                    if (selector === '.select-level') return state.level;
                    if (selector === '.select-size') return state.size;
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
                    if (selector === 'textarea[name="text"]' || selector === 'input[name="link"]') return state.payload;
                    return '';
                }
                if (selector === '.select-level') state.level = v;
                if (selector === '.input-preset-logo') state.presetLogo = v;
                return jq;
            },
            attr(k) {
                if (selector === '.tab-content .tab-pane.active' && k === 'id') return 'text';
                if (selector === '#' + formId && k === 'id') return formId;
                return '';
            },
            is(sel) {
                if (selector === '.toggle-custom-eyes' && sel === ':checked') return state.customEyesEnabled;
                return false;
            },
            find(s) { return makeJQ(s); },
            closest(s) { return makeJQ(s); },
            not() { return jq; },
            first() { return jq; },
            each(cb) {
                nodes.forEach((n, idx) => cb.call(n, idx, n));
                return jq;
            },
            on(events, childSelector, handler) {
                const fn = typeof childSelector === 'function' ? childSelector : handler;
                const sel = typeof childSelector === 'string' ? childSelector : null;
                if (isDoc) {
                    documentHandlers.push({ events, selector: sel, handler: fn });
                } else if (selector === '#dynamic_form, #static_form') {
                    formHandlers.push({ events, selector: sel, handler: fn });
                }
                return jq;
            },
            text() { return jq; },
            html() { return jq; },
            css() { return jq; },
            prop(name, val) {
                if (selector === '#btn-download-preview' && name === 'disabled') {
                    state.downloadDisabled = Boolean(val);
                }
                return jq;
            },
            show() { return jq; },
            hide() { return jq; },
            addClass() { return jq; },
            removeClass() { return jq; },
            removeAttr() { return jq; },
            first() { return jq; },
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
            (formId === 'static_form' && selector === '.tab-content .tab-pane.active')
        ) {
            jq.length = 1;
        }
        return jq;
    }

    const jQuery = function (sel) {
        return makeJQ(sel);
    };
    jQuery.fn = {
        colorpicker: function () {},
    };

    function MockImage() {
        this.crossOrigin = '';
        this.complete = false;
        this.naturalWidth = 0;
        this.onload = null;
        this.onerror = null;
        this._src = '';
        metrics.createdImages.push(this);
    }
    Object.defineProperty(MockImage.prototype, 'src', {
        get() { return this._src; },
        set(val) { this._src = val; },
    });

    function MockFileReader() {
        this.onload = null;
    }
    MockFileReader.prototype.readAsDataURL = function (file) {
        if (this.onload) {
            this.onload({ target: { result: file.dataUrl } });
        }
    };

    const sandbox = {
        window: null,
        document: {
            getElementById(id) {
                if (id === 'qr-preview-canvas') return canvasEl;
                if (id === 'qr-preview-error') return errorEl;
                if (id === 'qr-preview-status') return statusEl;
                return null;
            },
        },
        jQuery,
        $: jQuery,
        Image: MockImage,
        FileReader: MockFileReader,
        alert(msg) {
            throw new Error('Unexpected alert: ' + msg);
        },
        setTimeout(fn, delay) {
            if (delay === 60) {
                metrics.renderScheduled++;
                pendingRenderTimer = fn;
                return 1;
            }
            if (delay === 350) {
                pendingStatusTimer = fn;
                return 2;
            }
            return 3;
        },
        clearTimeout() {},
        __metrics: metrics,
    };
    sandbox.window = sandbox;

    vm.runInNewContext(instrumentedSource, sandbox);
    assert.strictEqual(typeof readyCallback, 'function', 'Expected $(document).ready callback to be registered');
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
        const btn = { attrs: { 'data-preset': presetName } };
        entry.handler.call(btn, { preventDefault() {}, stopPropagation() {} });
    }

    function triggerLogoUpload(dataUrl) {
        const entry = documentHandlers.find((h) => h.events.includes('change') && h.selector === '.input-logo-file');
        assert(entry, 'Expected .input-logo-file change handler');
        const inputEl = { name: 'logo_file', classes: ['input-logo-file'] };
        entry.handler.call(inputEl, {
            target: {
                files: [{ name: 'logo.png', size: 1024, type: 'image/png', dataUrl }],
            },
        });
    }

    function triggerFormInput(eventName, el) {
        formHandlers.forEach((h) => {
            if (h.events.split(/\s+/).includes(eventName)) {
                h.handler.call(el, {});
            }
        });
    }

    function resetCanvasMetrics() {
        metrics.fillRectCalls.length = 0;
        metrics.fillTextCalls.length = 0;
        metrics.fillStyleSets.length = 0;
        metrics.beginPathCalls = 0;
        metrics.fillCalls = 0;
        metrics.moveToCalls = 0;
        metrics.arcCalls = 0;
        metrics.rectCalls = 0;
        metrics.roundRectCalls = 0;
        metrics.pathOps.length = 0;
    }

    return {
        sandbox,
        state,
        metrics,
        canvasEl,
        errorEl,
        statusEl,
        documentHandlers,
        formHandlers,
        flushRender,
        flushStatus,
        resetCanvasMetrics,
        triggerPresetClick,
        triggerLogoUpload,
        triggerFormInput,
    };
}

// ---------------------------------------------------------------------------
// Test 1: Matrix cache hits across style updates & invalidation on payload/ECC
// ---------------------------------------------------------------------------
(function testMatrixCacheHitsAndInvalidation() {
    const h = createHarness();
    h.flushRender();
    assert.strictEqual(h.metrics.makeCalls, 1, 'Initial render should call QRCodeModel.make() once');

    // Style-only changes must reuse cached matrix
    h.state.foreground = '#123456';
    h.sandbox.window.updateQrGradientVisibility();
    h.flushRender();

    h.state.background = '#f0f0f0';
    h.state.gradientType = 'linear';
    h.state.gradientColor = '#ff00aa';
    h.state.roundBlock = 'dots';
    h.state.customEyesEnabled = true;
    h.sandbox.window.updateQrGradientVisibility();
    h.flushRender();

    h.state.logoScale = '25';
    h.sandbox.window.updateQrGradientVisibility();
    h.flushRender();

    assert.strictEqual(h.metrics.makeCalls, 1, 'Style-only updates must reuse cached QR matrix');

    // Payload change must invalidate cache
    h.state.payload = 'https://example.com/updated-payload';
    h.sandbox.window.updateQrGradientVisibility();
    h.flushRender();
    assert.strictEqual(h.metrics.makeCalls, 2, 'Payload change must recompute QR matrix');

    // ECC level change must invalidate cache
    h.state.level = 'Q';
    h.sandbox.window.updateQrGradientVisibility();
    h.flushRender();
    assert.strictEqual(h.metrics.makeCalls, 3, 'ECC level change must recompute QR matrix');

    // Adding a preset logo elevates effective ECC to H -> cache miss
    h.triggerPresetClick('github');
    h.flushRender();
    assert.strictEqual(h.metrics.makeCalls, 4, 'Adding emblem (effective ECC -> H) must recompute QR matrix');

    // Style update while emblem is active -> cache hit
    h.state.foreground = '#654321';
    h.sandbox.window.updateQrGradientVisibility();
    h.flushRender();
    assert.strictEqual(h.metrics.makeCalls, 4, 'Style change with active emblem must hit matrix cache');

    // Removing emblem and restoring ECC to M -> cache miss
    h.state.level = 'M';
    h.triggerPresetClick('');
    h.flushRender();
    assert.strictEqual(h.metrics.makeCalls, 5, 'Removing emblem (effective ECC H -> M) must recompute QR matrix');

    console.log('PASS: Test 1 - Matrix cache hits and payload/ECC invalidation');
})();

// ---------------------------------------------------------------------------
// Test 2: Oversized payload error caching, redraw with new colors, and recovery
// ---------------------------------------------------------------------------
(function testOversizedPayloadErrorCachingAndRecovery() {
    const h = createHarness();
    h.flushRender();
    assert.strictEqual(h.metrics.makeCalls, 1);

    // Oversized payload (> max capacity of QR version 40)
    h.state.payload = 'X'.repeat(5000);
    h.state.foreground = '#112233';
    h.state.background = '#ddeeff';
    h.sandbox.window.updateQrGradientVisibility();
    h.flushRender();

    assert.strictEqual(h.metrics.makeCalls, 2, 'Oversized payload should attempt make() once');
    assert.strictEqual(h.canvasEl.dataset.hasError, 'true', 'Canvas should mark hasError=true');
    assert.strictEqual(h.state.downloadDisabled, true, 'Download button must be disabled on error');
    assert(h.errorEl.textContent.includes('Payload exceeds preview size'), 'Error alert text should be set');

    // Change colors while still on oversized payload -> cached error, redrawn with updated colors
    h.metrics.fillRectCalls.length = 0;
    h.metrics.fillTextCalls.length = 0;
    h.state.foreground = '#990000';
    h.state.background = '#ffffcc';
    h.sandbox.window.updateQrGradientVisibility();
    h.flushRender();

    assert.strictEqual(h.metrics.makeCalls, 2, 'Cached error must not re-run QRCodeModel.make() on color change');
    assert.strictEqual(h.state.downloadDisabled, true, 'Download button must remain disabled');
    assert.strictEqual(h.metrics.fillRectCalls[0].fillStyle, '#ffffcc', 'Error background must use updated background color');
    assert.strictEqual(h.metrics.fillTextCalls[0].fillStyle, '#990000', 'Error text must use updated foreground color');

    // Recover with a valid payload
    h.state.payload = 'https://example.com/recovered';
    h.sandbox.window.updateQrGradientVisibility();
    h.flushRender();
    h.flushStatus();

    assert.strictEqual(h.metrics.makeCalls, 3, 'Valid payload after error must recompute matrix');
    assert.strictEqual(h.canvasEl.dataset.hasError, undefined, 'hasError must be cleared on valid render');
    assert.strictEqual(h.state.downloadDisabled, false, 'Download button must be re-enabled on valid render');
    assert.strictEqual(h.errorEl.textContent, '', 'Error alert must be cleared on valid render');
    assert(h.statusEl.textContent.includes('QR preview updated for https://example.com/recovered'), 'Polite status should update');

    console.log('PASS: Test 2 - Oversized payload error caching and recovery');
})();

// ---------------------------------------------------------------------------
// Test 3: Logo Image cache reuse, stale onload guard, onerror eviction, custom data URL cleanup
// ---------------------------------------------------------------------------
(function testLogoImageCachingAndEdgeCases() {
    const h = createHarness();
    h.flushRender();

    // 1. Select preset logo 'github' -> creates 1 Image
    h.triggerPresetClick('github');
    h.flushRender();
    assert.strictEqual(h.metrics.createdImages.length, 1, 'First preset logo render should create 1 Image');
    const githubImg = h.metrics.createdImages[0];
    assert(githubImg.src.includes('dist/img/presets/github.svg'), 'Image src should point to github preset');

    // Complete load
    githubImg.complete = true;
    githubImg.naturalWidth = 128;
    githubImg.onload();
    assert.strictEqual(h.metrics.drawImageCalls.length, 1, 'Loaded logo should be drawn once');

    // 2. Re-render with different foreground -> must reuse cached Image synchronously
    h.state.foreground = '#00aa55';
    h.sandbox.window.updateQrGradientVisibility();
    h.flushRender();
    assert.strictEqual(h.metrics.createdImages.length, 1, 'Cached logo must not allocate a new Image');
    assert.strictEqual(h.metrics.drawImageCalls.length, 2, 'Cached logo must draw synchronously on style update');
    assert.strictEqual(h.metrics.drawImageCalls[1].img, githubImg, 'Cached Image instance should be drawn');

    // 3. Rapid logo switch: 'twitter' (pending) -> 'youtube' (pending); stale 'twitter' onload must be ignored
    h.triggerPresetClick('twitter');
    h.flushRender();
    const twitterImg = h.metrics.createdImages[1];
    h.triggerPresetClick('youtube');
    h.flushRender();
    const youtubeImg = h.metrics.createdImages[2];

    const drawsBeforeStale = h.metrics.drawImageCalls.length;
    twitterImg.complete = true;
    twitterImg.naturalWidth = 128;
    twitterImg.onload();
    assert.strictEqual(h.metrics.drawImageCalls.length, drawsBeforeStale, 'Stale onload callback must be ignored');

    youtubeImg.complete = true;
    youtubeImg.naturalWidth = 128;
    youtubeImg.onload();
    assert.strictEqual(h.metrics.drawImageCalls.length, drawsBeforeStale + 1, 'Active logo onload must draw');
    assert.strictEqual(h.metrics.drawImageCalls[drawsBeforeStale].img, youtubeImg);

    // 4. onerror eviction: failed logo must be evicted and retried on next render
    h.triggerPresetClick('broken');
    h.flushRender();
    const brokenImg1 = h.metrics.createdImages[3];
    brokenImg1.onerror();

    h.state.foreground = '#333333';
    h.sandbox.window.updateQrGradientVisibility();
    h.flushRender();
    assert.strictEqual(h.metrics.createdImages.length, 5, 'Evicted failed logo must create a fresh Image on next render');
    assert.notStrictEqual(h.metrics.createdImages[4], brokenImg1);

    // 5. Custom data: URL replacement must evict the previous custom data: URL from cache
    const customUrlA = 'data:image/png;base64,AAAA';
    const customUrlB = 'data:image/png;base64,BBBB';
    h.triggerLogoUpload(customUrlA);
    h.flushRender();
    const customImgA1 = h.metrics.createdImages[5];
    assert.strictEqual(customImgA1.src, customUrlA);
    customImgA1.complete = true;
    customImgA1.naturalWidth = 64;
    customImgA1.onload();

    // Upload B -> should evict A
    h.triggerLogoUpload(customUrlB);
    h.flushRender();
    const customImgB = h.metrics.createdImages[6];
    assert.strictEqual(customImgB.src, customUrlB);

    // Re-uploading A should create a new Image (proving A was evicted when B replaced it)
    h.triggerLogoUpload(customUrlA);
    h.flushRender();
    assert.strictEqual(h.metrics.createdImages.length, 8, 'Previous custom data: URL must be evicted when replaced');
    assert.notStrictEqual(h.metrics.createdImages[7], customImgA1);

    console.log('PASS: Test 3 - Logo Image cache reuse, stale onload guard, onerror eviction, and custom data URL cleanup');
})();

// ---------------------------------------------------------------------------
// Test 4: Input filtering and scoping to #dynamic_form, #static_form
// ---------------------------------------------------------------------------
(function testInputFilteringAndScoping() {
    const h = createHarness();
    h.flushRender();

    // Ensure no generic document-level input/textarea/select listener remains
    const genericDocListener = h.documentHandlers.find(
        (entry) => entry.selector === 'input, textarea, select'
    );
    assert.strictEqual(genericDocListener, undefined, 'Generic document-level input/textarea/select listener must be removed');

    // Ensure form-scoped listener only listens to input and change (not keyup)
    assert.strictEqual(h.formHandlers.length, 1, 'Expected 1 form-scoped delegated input listener');
    assert.strictEqual(h.formHandlers[0].events, 'input change', 'Form listener must be scoped to input and change only');
    assert.strictEqual(h.formHandlers[0].selector, 'input, textarea, select');

    const beforeCount = h.metrics.renderScheduled;
    const ignoredFields = [
        { name: 'filename', classes: ['input-filename'] },
        { name: 'format', classes: [] },
        { name: 'id_owner', classes: [] },
        { name: 'csrf_token', classes: [] },
        { name: 'MAX_FILE_SIZE', classes: [] },
        { name: 'logo_file', classes: ['input-logo-file'] },
    ];

    ignoredFields.forEach((field) => {
        h.triggerFormInput('input', field);
        h.triggerFormInput('change', field);
    });
    assert.strictEqual(h.metrics.renderScheduled, beforeCount, 'Non-preview fields must not schedule renders');

    // Preview field must schedule render
    h.triggerFormInput('input', { name: 'text', classes: [] });
    assert.strictEqual(h.metrics.renderScheduled, beforeCount + 1, 'Preview field input must schedule render');

    // keyup must not schedule render
    h.triggerFormInput('keyup', { name: 'text', classes: [] });
    assert.strictEqual(h.metrics.renderScheduled, beforeCount + 1, 'keyup must not schedule render');

    console.log('PASS: Test 4 - Input listener scoping and non-preview field filtering');
})();

// ---------------------------------------------------------------------------
// Test 5: Single colorpicker initialization and deduplicated handlers
// ---------------------------------------------------------------------------
(function testSingleColorpickerInitAndNoDuplicateHandlers() {
    const h = createHarness();
    h.flushRender();

    assert.strictEqual(h.metrics.colorpickerInitCalls, 5, 'All 5 .my-colorpicker2 widgets should be initialized once on ready');
    assert.strictEqual(h.metrics.colorpickerDestroyCalls, 0, 'colorpicker("destroy") must never be called');

    // Repeated visibility toggles must not destroy or re-init colorpickers
    h.state.gradientType = 'linear';
    h.state.customEyesEnabled = true;
    h.sandbox.window.updateQrGradientVisibility();

    h.state.gradientType = 'radial';
    h.sandbox.window.updateQrGradientVisibility();

    h.state.gradientType = 'none';
    h.state.customEyesEnabled = false;
    h.sandbox.window.updateQrGradientVisibility();

    assert.strictEqual(h.metrics.colorpickerInitCalls, 5, 'Colorpickers must not be re-initialized on visibility toggles');
    assert.strictEqual(h.metrics.colorpickerDestroyCalls, 0, 'Colorpickers must not be destroyed on visibility toggles');

    // Exactly one .select-gradient-type, .toggle-custom-eyes binding
    const gradientBindings = h.documentHandlers.filter(
        (entry) => entry.selector === '.select-gradient-type, .toggle-custom-eyes'
    );
    assert.strictEqual(gradientBindings.length, 1, 'Expected exactly 1 delegated handler for .select-gradient-type, .toggle-custom-eyes');

    // Verify PHP pages no longer contain duplicate .my-colorpicker2 init or colorpickerChange handlers
    [dynamicPhpPath, staticPhpPath].forEach((phpFile) => {
        const content = fs.readFileSync(phpFile, 'utf8');
        assert(
            !content.includes("'.my-colorpicker2'"),
            path.basename(phpFile) + ' must not contain duplicate .my-colorpicker2 initialization or colorpickerChange handlers'
        );
    });

    console.log('PASS: Test 5 - Single colorpicker initialization and deduplicated handlers');
})();

// ---------------------------------------------------------------------------
// Test 6: Bit-for-bit QR matrix parity across ECC levels L, M, Q, H & versions
// ---------------------------------------------------------------------------
(function testMatrixBitParity() {
    const h = createHarness();
    const { QRCodeModel, QRErrorCorrectLevel } = h.sandbox.__qrExports;

    const goldenCases = [
        {
            name: 'short_L_v1',
            ecc: 'L',
            payload: 'https://ex.co',
            expectedVersion: 1,
            expectedCount: 21,
            expectedSha256: '6bf292a03e5ae9c6bafa2f6a5014c92ee9c1185abce030779a71fa17f17ae778',
        },
        {
            name: 'utf8_Q',
            ecc: 'Q',
            payload: 'Café QR — 日本語テスト 🚀',
            expectedVersion: 4,
            expectedCount: 33,
            expectedSha256: '3cb81ff77c9e248e2e884118d35b5838526448cbcde430dc1cbc74ce6dd71ca0',
        },
        {
            name: 'wifi_75b_M',
            ecc: 'M',
            payload: 'WIFI:T:WPA;S:CorporateGuestNetwork-5GHz;P:Str0ngP@ssw0rd!2026#SecureWiFi;;x',
            expectedVersion: 5,
            expectedCount: 37,
            expectedSha256: 'eaa640681baab4f3e7914072c487e757d12681c0ed500ec9a1b20288798b3a1c',
        },
        {
            name: 'v10_boundary_L',
            ecc: 'L',
            payload: 'A'.repeat(235),
            expectedVersion: 10,
            expectedCount: 57,
            expectedSha256: 'e381d6a8516df69cbf6145ea90726b7b516cbca3e55e9fda20ba185351d8835c',
        },
        {
            name: 'vcard_312b_H',
            ecc: 'H',
            payload: (
                'BEGIN:VCARD\nVERSION:3.0\nN:Doe;Jane;;;\nFN:Jane Doe\n' +
                'ORG:Acme Dynamic QR Systems Inc.\nTITLE:Principal Solutions Architect\n' +
                'TEL;TYPE=WORK,VOICE:+1-415-555-0199\nEMAIL;TYPE=PREF,INTERNET:jane.doe@example.com\n' +
                'URL:https://example.com/team/jane-doe\n' +
                'ADR;TYPE=WORK:;;123 Market Street Suite 400;San Francisco;CA;94105;USA\nEND:VCARD'
            ).padEnd(312, ' ').slice(0, 312),
            expectedVersion: 19,
            expectedCount: 93,
            expectedSha256: '2004089cc22f5a2b74f480d5cb6f7d71c139e6d68e89a49f202bd1edd2a1a435',
        },
        {
            name: 'event_654b_M',
            ecc: 'M',
            payload: (
                'BEGIN:VEVENT\nSUMMARY:Annual Global Developer & QR Architecture Summit 2026\n' +
                'DTSTART:20261015T090000Z\nDTEND:20261015T180000Z\n' +
                'LOCATION:Moscone West Convention Center, 800 Howard St, San Francisco, CA 94103\n' +
                'DESCRIPTION:Join engineering leads for deep-dive sessions on real-time client-side encoding, ' +
                'canvas batching, zero-dependency rendering, and high-throughput QR analytics. Registration opens ' +
                'at 08:00 AM in the main lobby with keynote sessions starting promptly at 09:00 AM. Please bring ' +
                'your badge and confirmation code for express check-in at the North Entrance.\n' +
                'URL:https://events.example.com/2026/qr-architecture-summit?ref=badge&track=perf\nEND:VEVENT'
            ).padEnd(654, ' ').slice(0, 654),
            expectedVersion: 20,
            expectedCount: 97,
            expectedSha256: 'b912a19b2b5cab209cff98361c382560b36ee6cb066427878cfbdcd1a40b1d4a',
        },
    ];

    goldenCases.forEach((tc) => {
        const qr = new QRCodeModel(0, QRErrorCorrectLevel[tc.ecc]);
        qr.addData(tc.payload);
        qr.make();

        assert.strictEqual(qr.typeNumber, tc.expectedVersion, tc.name + ' typeNumber mismatch');
        assert.strictEqual(qr.getModuleCount(), tc.expectedCount, tc.name + ' moduleCount mismatch');

        let bits = '';
        for (let r = 0; r < tc.expectedCount; r++) {
            for (let c = 0; c < tc.expectedCount; c++) {
                const dark = qr.isDark(r, c);
                assert.strictEqual(typeof dark, 'boolean', 'isDark must return a boolean');
                bits += dark ? '1' : '0';
            }
        }
        const actualHash = crypto.createHash('sha256').update(bits).digest('hex');
        assert.strictEqual(actualHash, tc.expectedSha256, tc.name + ' matrix bit hash mismatch');
    });

    // Out-of-bounds isDark must still throw
    const sampleQr = new QRCodeModel(0, QRErrorCorrectLevel.M);
    sampleQr.addData('bounds-check');
    sampleQr.make();
    assert.throws(() => sampleQr.isDark(-1, 0), 'Negative row must throw');
    assert.throws(() => sampleQr.isDark(0, sampleQr.getModuleCount()), 'Out-of-range col must throw');

    console.log('PASS: Test 6 - Bit-for-bit QR matrix parity across ECC L/M/Q/H and versions 1-20');
})();

// ---------------------------------------------------------------------------
// Test 7: Batched canvas path drawing, bounded fillStyle/fill counts, fallbacks
// ---------------------------------------------------------------------------
(function testBatchedCanvasDrawing() {
    const modes = ['dots', 'shrink', 'rounded', 'enlarge', 'margin'];
    const h = createHarness();
    h.state.payload = 'WIFI:T:WPA;S:BatchCanvasTest;P:SuperSecret12345;;';
    h.flushRender();

    modes.forEach((mode) => {
        // 1. customEyesEnabled = false -> <= 1 dark-module fillStyle set & <= 1 fill()
        h.state.roundBlock = mode;
        h.state.customEyesEnabled = false;
        h.resetCanvasMetrics();
        h.sandbox.window.updateQrGradientVisibility();
        h.flushRender();

        // First fillStyle set is canvas background; dark-module sets are the remainder
        const darkFillStyleSets = h.metrics.fillStyleSets.length - 1;
        assert.strictEqual(darkFillStyleSets, 1, mode + ' (no custom eyes): expected 1 dark-module fillStyle set, got ' + darkFillStyleSets);
        assert.strictEqual(h.metrics.fillCalls, 1, mode + ' (no custom eyes): expected 1 fill() call, got ' + h.metrics.fillCalls);
        assert.strictEqual(h.metrics.beginPathCalls, 1, mode + ' (no custom eyes): expected 1 beginPath() call');
        assert.strictEqual(h.metrics.fillRectCalls.length, 1, mode + ' (no custom eyes): only background fillRect should be called');

        if (mode === 'dots' || mode === 'shrink') {
            assert(h.metrics.arcCalls > 100, mode + ': expected >100 arc subpaths');
            assert.strictEqual(h.metrics.moveToCalls, h.metrics.arcCalls, mode + ': moveTo count must match arc count');
            for (let i = 0; i < h.metrics.pathOps.length; i++) {
                if (h.metrics.pathOps[i] === 'arc') {
                    assert.strictEqual(h.metrics.pathOps[i - 1], 'moveTo', mode + ': every arc must be preceded by moveTo');
                }
            }
        } else if (mode === 'rounded') {
            assert(h.metrics.roundRectCalls > 100, 'rounded: expected >100 roundRect subpaths');
        } else {
            assert(h.metrics.rectCalls > 100, mode + ': expected >100 batched rect subpaths');
        }

        // 2. customEyesEnabled = true -> <= 3 dark-module fillStyle sets & <= 3 fill()
        h.state.customEyesEnabled = true;
        h.state.eyeOuter = '#aa0000';
        h.state.eyeInner = '#00aa00';
        h.resetCanvasMetrics();
        h.sandbox.window.updateQrGradientVisibility();
        h.flushRender();

        const darkFillStyleSetsCustom = h.metrics.fillStyleSets.length - 1;
        assert(darkFillStyleSetsCustom <= 3 && darkFillStyleSetsCustom >= 1, mode + ' (custom eyes): expected 1..3 dark-module fillStyle sets, got ' + darkFillStyleSetsCustom);
        assert(h.metrics.fillCalls <= 3 && h.metrics.fillCalls >= 1, mode + ' (custom eyes): expected 1..3 fill() calls, got ' + h.metrics.fillCalls);
        assert.strictEqual(h.metrics.beginPathCalls, h.metrics.fillCalls, mode + ' (custom eyes): beginPath count must match fill count');
        assert.strictEqual(h.metrics.fillRectCalls.length, 1, mode + ' (custom eyes): only background fillRect should be called');
    });

    // 3. Fallback when ctx.roundRect is unavailable in rounded mode -> batched ctx.rect
    const hFallback = createHarness({ disableRoundRect: true });
    hFallback.state.roundBlock = 'rounded';
    hFallback.state.customEyesEnabled = true;
    hFallback.state.eyeOuter = '#aa0000';
    hFallback.state.eyeInner = '#00aa00';
    hFallback.resetCanvasMetrics();
    hFallback.sandbox.window.updateQrGradientVisibility();
    hFallback.flushRender();

    assert.strictEqual(hFallback.metrics.roundRectCalls, 0, 'Fallback must not call roundRect');
    assert(hFallback.metrics.rectCalls > 100, 'Fallback must batch dark modules via ctx.rect');
    assert(hFallback.metrics.fillStyleSets.length - 1 <= 3, 'Fallback dark-module fillStyle sets must be <= 3');
    assert(hFallback.metrics.fillCalls <= 3 && hFallback.metrics.fillCalls >= 1, 'Fallback fill() calls must be 1..3');

    console.log('PASS: Test 7 - Batched canvas path drawing, bounded fillStyle/fill counts, and roundRect fallback');
})();

console.log('ALL TESTS PASSED: QrPreviewCacheTest.js');
