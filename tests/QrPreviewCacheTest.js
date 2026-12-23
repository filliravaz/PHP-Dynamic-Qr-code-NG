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
    const instrumentedSource = rawSource.replace(
        'make: function () {',
        'make: function () { __metrics.makeCalls++;'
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

    const canvasCtx = {
        fillStyle: '',
        font: '',
        textAlign: '',
        textBaseline: '',
        fillRect(x, y, w, h) {
            metrics.fillRectCalls.push({ x, y, w, h, fillStyle: this.fillStyle });
        },
        fillText(text, x, y) {
            metrics.fillTextCalls.push({ text, x, y, fillStyle: this.fillStyle });
        },
        beginPath() {},
        arc() {},
        fill() {},
        roundRect() {},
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
// Test 5: Native color inputs (no legacy colorpicker plugin init) and deduplicated handlers
// ---------------------------------------------------------------------------
(function testNativeColorInputsAndNoDuplicateHandlers() {
    const h = createHarness();
    h.flushRender();

    assert.strictEqual(h.metrics.colorpickerInitCalls, 0, 'Legacy jQuery colorpicker() plugin must not be initialized on native color inputs');
    assert.strictEqual(h.metrics.colorpickerDestroyCalls, 0, 'colorpicker("destroy") must never be called');

    // Repeated visibility toggles must not invoke legacy colorpicker plugin
    h.state.gradientType = 'linear';
    h.state.customEyesEnabled = true;
    h.sandbox.window.updateQrGradientVisibility();

    h.state.gradientType = 'radial';
    h.sandbox.window.updateQrGradientVisibility();

    h.state.gradientType = 'none';
    h.state.customEyesEnabled = false;
    h.sandbox.window.updateQrGradientVisibility();

    assert.strictEqual(h.metrics.colorpickerInitCalls, 0, 'Legacy colorpicker() must not be initialized on visibility toggles');
    assert.strictEqual(h.metrics.colorpickerDestroyCalls, 0, 'Legacy colorpicker("destroy") must not be called on visibility toggles');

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

    console.log('PASS: Test 5 - Native color inputs (no legacy colorpicker plugin) and deduplicated handlers');
})();

console.log('ALL TESTS PASSED: QrPreviewCacheTest.js');
