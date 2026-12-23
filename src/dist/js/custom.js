/**
 * Theme & UI Customization with Dark Mode & Presets
 * Persists user preferences via localStorage
 */
(function ($) {
  'use strict';

  var STORAGE_KEY = 'qr_app_theme_settings';

  var navbar_dark_skins = [
    'navbar-primary',
    'navbar-secondary',
    'navbar-info',
    'navbar-success',
    'navbar-danger',
    'navbar-indigo',
    'navbar-purple',
    'navbar-pink',
    'navbar-navy',
    'navbar-lightblue',
    'navbar-cyan',
    'navbar-dark',
    'navbar-gray-dark',
    'navbar-gray'
  ];

  var navbar_light_skins = [
    'navbar-light',
    'navbar-warning',
    'navbar-white',
    'navbar-orange',
    'navbar-teal'
  ];

  var navbar_all_colors = navbar_dark_skins.concat(navbar_light_skins);

  var sidebar_colors = [
    'bg-primary',
    'bg-warning',
    'bg-info',
    'bg-danger',
    'bg-success',
    'bg-indigo',
    'bg-lightblue',
    'bg-navy',
    'bg-purple',
    'bg-fuchsia',
    'bg-pink',
    'bg-maroon',
    'bg-orange',
    'bg-lime',
    'bg-teal',
    'bg-olive'
  ];

  var accent_colors = [
    'accent-primary',
    'accent-warning',
    'accent-info',
    'accent-danger',
    'accent-success',
    'accent-indigo',
    'accent-lightblue',
    'accent-navy',
    'accent-purple',
    'accent-fuchsia',
    'accent-pink',
    'accent-maroon',
    'accent-orange',
    'accent-lime',
    'accent-teal',
    'accent-olive'
  ];

  var sidebar_skins = [];
  sidebar_colors.forEach(function (c) {
    var raw = c.replace('bg-', '');
    sidebar_skins.push('sidebar-dark-' + raw);
    sidebar_skins.push('sidebar-light-' + raw);
  });

  // Presets definition
  var PRESETS = {
    'dark-full': {
      label: 'Full Dark (Default)',
      icon: 'fas fa-moon text-info',
      darkMode: true,
      navbarSkin: 'navbar-dark navbar-gray-dark',
      sidebarSkin: 'sidebar-dark-primary',
      accentSkin: 'accent-primary'
    },
    'dark-midnight': {
      label: 'Midnight Blue',
      icon: 'fas fa-cloud-moon text-primary',
      darkMode: true,
      navbarSkin: 'navbar-dark navbar-navy',
      sidebarSkin: 'sidebar-dark-lightblue',
      accentSkin: 'accent-lightblue'
    },
    'dark-emerald': {
      label: 'Emerald Teal',
      icon: 'fas fa-leaf text-success',
      darkMode: true,
      navbarSkin: 'navbar-light navbar-teal',
      sidebarSkin: 'sidebar-dark-teal',
      accentSkin: 'accent-teal'
    },
    'dark-sunset': {
      label: 'Sunset Amber',
      icon: 'fas fa-fire text-warning',
      darkMode: true,
      navbarSkin: 'navbar-light navbar-orange',
      sidebarSkin: 'sidebar-dark-warning',
      accentSkin: 'accent-warning'
    },
    'dark-purple': {
      label: 'Cyberpunk Purple',
      icon: 'fas fa-bolt text-purple',
      darkMode: true,
      navbarSkin: 'navbar-dark navbar-purple',
      sidebarSkin: 'sidebar-dark-purple',
      accentSkin: 'accent-purple'
    },
    'light-clean': {
      label: 'Clean Light',
      icon: 'fas fa-sun text-warning',
      darkMode: false,
      navbarSkin: 'navbar-white navbar-light',
      sidebarSkin: 'sidebar-dark-primary',
      accentSkin: ''
    }
  };

  function getSavedSettings() {
    try {
      var raw = localStorage.getItem(STORAGE_KEY);
      return raw ? JSON.parse(raw) : null;
    } catch (e) {
      return null;
    }
  }

  function saveSettings(settings) {
    try {
      var current = getSavedSettings() || {};
      var merged = Object.assign({}, current, settings);
      localStorage.setItem(STORAGE_KEY, JSON.stringify(merged));
    } catch (e) {}
  }

  function applyNavbarSkin(skinClass) {
    var $header = $('.main-header');
    if (!$header.length || !skinClass) return;

    $header.removeClass('navbar-dark navbar-light');
    navbar_all_colors.forEach(function (c) {
      $header.removeClass(c);
    });

    var parts = skinClass.split(' ');
    parts.forEach(function (p) {
      if (p) $header.addClass(p);
    });

    if (skinClass.indexOf('navbar-dark') === -1 && skinClass.indexOf('navbar-light') === -1) {
      var hasDark = navbar_dark_skins.some(function (d) { return skinClass.indexOf(d) > -1; });
      $header.addClass(hasDark ? 'navbar-dark' : 'navbar-light');
    }
  }

  function applySidebarSkin(skinClass) {
    var $sidebar = $('.main-sidebar');
    if (!$sidebar.length || !skinClass) return;

    sidebar_skins.forEach(function (s) {
      $sidebar.removeClass(s);
    });
    $sidebar.addClass(skinClass);
  }

  function applyAccentSkin(accentClass) {
    var $body = $('body');
    accent_colors.forEach(function (a) {
      $body.removeClass(a);
    });
    if (accentClass) {
      $body.addClass(accentClass);
    }
  }

  function dispatchThemeChanged(enabled) {
    var detail = { darkMode: !!enabled };
    var evt;
    if (typeof window.CustomEvent === 'function') {
      evt = new CustomEvent('theme:changed', { bubbles: true, detail: detail });
    } else if (document.createEvent) {
      evt = document.createEvent('CustomEvent');
      evt.initCustomEvent('theme:changed', true, false, detail);
    }
    if (evt) {
      document.dispatchEvent(evt);
    }
  }

  window.getChartThemeColors = function () {
    var body = document.body;
    var isDark = body && body.classList ? body.classList.contains('dark-mode') : false;
    var styles = (body && window.getComputedStyle) ? window.getComputedStyle(body) : null;

    function readToken(name, fallback) {
      if (!styles) return fallback;
      var value = styles.getPropertyValue(name);
      value = value ? value.trim() : '';
      return value || fallback;
    }

    return {
      isDark: isDark,
      createdTicks: readToken('--chart-created-ticks', isDark ? '#e9ecef' : '#495057'),
      createdDynamic: readToken('--chart-created-dynamic', isDark ? '#66b2ff' : '#0062cc'),
      createdStatic: readToken('--chart-created-static', isDark ? '#c2c9d1' : '#596068'),
      createdGrid: readToken('--chart-created-grid', isDark ? 'rgba(255, 255, 255, 0.15)' : 'rgba(0, 0, 0, 0.2)'),
      scanLine: readToken('--chart-scan-line', '#ffffff'),
      scanTicks: readToken('--chart-scan-ticks', '#ffffff'),
      scanGrid: readToken('--chart-scan-grid', 'rgba(255, 255, 255, 0.35)')
    };
  };

  function setDarkMode(enabled) {
    var $body = $('body');
    if (enabled) {
      $body.addClass('dark-mode');
    } else {
      $body.removeClass('dark-mode');
    }
    dispatchThemeChanged(enabled);
  }

  function applyAllSettings(settings) {
    if (!settings) return;

    if (typeof settings.darkMode === 'boolean') {
      setDarkMode(settings.darkMode);
    }
    if (settings.navbarSkin) {
      applyNavbarSkin(settings.navbarSkin);
    }
    if (settings.sidebarSkin) {
      applySidebarSkin(settings.sidebarSkin);
    }
    if (typeof settings.accentSkin === 'string') {
      applyAccentSkin(settings.accentSkin);
    }
    if (typeof settings.noNavbarBorder === 'boolean') {
      $('.main-header').toggleClass('border-bottom-0', settings.noNavbarBorder);
    }
    if (typeof settings.bodySmallText === 'boolean') {
      $('body').toggleClass('text-sm', settings.bodySmallText);
    }
    if (typeof settings.navbarSmallText === 'boolean') {
      $('.main-header').toggleClass('text-sm', settings.navbarSmallText);
    }
    if (typeof settings.sidebarSmallText === 'boolean') {
      $('.nav-sidebar').toggleClass('text-sm', settings.sidebarSmallText);
    }
    if (typeof settings.footerSmallText === 'boolean') {
      $('.main-footer').toggleClass('text-sm', settings.footerSmallText);
    }
    if (typeof settings.flatSidebar === 'boolean') {
      $('.nav-sidebar').toggleClass('nav-flat', settings.flatSidebar);
    }
    if (typeof settings.legacySidebar === 'boolean') {
      $('.nav-sidebar').toggleClass('nav-legacy', settings.legacySidebar);
    }
    if (typeof settings.compactSidebar === 'boolean') {
      $('.nav-sidebar').toggleClass('nav-compact', settings.compactSidebar);
    }
    if (typeof settings.childIndentSidebar === 'boolean') {
      $('.nav-sidebar').toggleClass('nav-child-indent', settings.childIndentSidebar);
    }
    if (typeof settings.noExpandSidebar === 'boolean') {
      $('.main-sidebar').toggleClass('sidebar-no-expand', settings.noExpandSidebar);
    }
    if (typeof settings.brandSmallText === 'boolean') {
      $('.brand-link').toggleClass('text-sm', settings.brandSmallText);
    }
  }

  // Apply saved theme immediately on script execution
  var initialSettings = getSavedSettings();
  if (initialSettings) {
    applyAllSettings(initialSettings);
  }

  $(function () {
    // Re-apply once DOM is fully ready
    if (initialSettings) {
      applyAllSettings(initialSettings);
    }

    // Ensure AdminLTE treeview is initialized on DOM ready without waiting for window.load
    var $treeview = $('[data-widget="treeview"]');
    function syncTreeviewAriaExpanded() {
      $treeview.find('.has-treeview').each(function () {
        var $item = $(this);
        $item.children('a.nav-link').attr('aria-expanded', $item.hasClass('menu-open') ? 'true' : 'false');
      });
    }
    if ($.fn.Treeview) {
      $(window).off('load.lte.treeview');
      $treeview.each(function () {
        var $el = $(this);
        if (!$el.data('lte.treeview')) {
          $el.Treeview('init');
        }
      });
    }
    syncTreeviewAriaExpanded();
    $treeview.on('expanded.lte.treeview collapsed.lte.treeview', syncTreeviewAriaExpanded);

    // Sync aria-expanded on pushmenu and control-sidebar toggles
    var $pushmenuToggle = $('[data-widget="pushmenu"]');
    if ($pushmenuToggle.length) {
      var isSidebarCollapsed = $('body').hasClass('sidebar-collapse') || ($(window).width() <= 991 && !$('body').hasClass('sidebar-open'));
      $pushmenuToggle.attr('aria-expanded', isSidebarCollapsed ? 'false' : 'true');
      $pushmenuToggle.on('shown.lte.pushmenu', function () {
        $pushmenuToggle.attr('aria-expanded', 'true');
      });
      $pushmenuToggle.on('collapsed.lte.pushmenu', function () {
        $pushmenuToggle.attr('aria-expanded', 'false');
      });
    }

    var $controlSidebarToggle = $('[data-widget="control-sidebar"]');
    if ($controlSidebarToggle.length) {
      $controlSidebarToggle.on('expanded.lte.controlsidebar', function () {
        $controlSidebarToggle.attr('aria-expanded', 'true');
      });
      $controlSidebarToggle.on('collapsed.lte.controlsidebar', function () {
        $controlSidebarToggle.attr('aria-expanded', 'false');
      });
    }

    // Shared AdminLTE widget ARIA sync (pushmenu, control-sidebar, cardwidget)
    function syncWidgetAriaState() {
      var $body = $('body');
      var isPushmenuExpanded = !$body.hasClass('sidebar-collapse') && !$body.hasClass('sidebar-closed');
      $('[data-widget="pushmenu"]').attr('aria-expanded', isPushmenuExpanded ? 'true' : 'false');

      var isControlSidebarExpanded = $body.hasClass('control-sidebar-slide-open') || $body.hasClass('control-sidebar-open');
      $('[data-widget="control-sidebar"]').attr('aria-expanded', isControlSidebarExpanded ? 'true' : 'false');

      $('[data-card-widget="collapse"]').each(function () {
        var $btn = $(this);
        var $card = $btn.closest('.card');
        var isCardExpanded = !$card.hasClass('collapsed-card');
        $btn.attr('aria-expanded', isCardExpanded ? 'true' : 'false');
      });
    }

    syncWidgetAriaState();

    $(document).on('collapsed.lte.pushmenu', function () {
      $('[data-widget="pushmenu"]').attr('aria-expanded', 'false');
    });

    $(document).on('shown.lte.pushmenu', function () {
      $('[data-widget="pushmenu"]').attr('aria-expanded', 'true');
    });

    $(document).on('collapsed.lte.controlsidebar', function () {
      $('[data-widget="control-sidebar"]').attr('aria-expanded', 'false');
    });

    $(document).on('expanded.lte.controlsidebar', function () {
      $('[data-widget="control-sidebar"]').attr('aria-expanded', 'true');
    });

    $(document).on('collapsed.lte.cardwidget expanded.lte.cardwidget', function (e, card) {
      var isExpanded = e.type === 'expanded';
      var $card = (card && card.length) ? $(card) : $(e.target).closest('.card');
      if ($card.length) {
        $card.children('.card-header').find('[data-card-widget="collapse"]').attr('aria-expanded', isExpanded ? 'true' : 'false');
      } else if ($(e.target).is('[data-card-widget="collapse"]')) {
        $(e.target).attr('aria-expanded', isExpanded ? 'true' : 'false');
      }
    });

    // Enable Space-key activation on role="button" anchor triggers (pushmenu, control-sidebar, dropdowns, treeviews)
    $(document).on('keydown', 'a[role="button"], [data-widget="pushmenu"], [data-widget="control-sidebar"]', function (e) {
      if (e.key === ' ' || e.key === 'Spacebar' || e.keyCode === 32) {
        e.preventDefault();
        $(this).trigger('click');
      }
    });

    // Shared Bootstrap 4 [role="tablist"] roving tabindex & manual-activation keyboard controller
    function syncTablistRovingTabindex($tablist, $activeTab) {
      if (!$tablist || !$tablist.length) return;
      var $tabs = $tablist.find('[role="tab"]');
      if (!$tabs.length) return;

      var $selected = ($activeTab && $activeTab.length)
        ? $activeTab.first()
        : $tabs.filter('[aria-selected="true"]').first();

      if (!$selected.length) {
        $selected = $tabs.filter('.active').first();
      }
      if (!$selected.length) {
        $selected = $tabs.not(':disabled, .disabled, [aria-disabled="true"]').first();
      }

      $tabs.attr('tabindex', '-1');
      if ($selected.length) {
        $selected.attr('tabindex', '0');
      }
    }

    $('[role="tablist"]').each(function () {
      syncTablistRovingTabindex($(this));
    });

    $(document).on('shown.bs.tab', '[role="tablist"] [role="tab"]', function () {
      var $tab = $(this);
      var $tablist = $tab.closest('[role="tablist"]');
      syncTablistRovingTabindex($tablist, $tab);
    });

    $(document).on('keydown', '[role="tablist"] [role="tab"]', function (e) {
      if (e.altKey || e.ctrlKey || e.metaKey) return;

      var $tab = $(this);
      var $tablist = $tab.closest('[role="tablist"]');
      if (!$tablist.length) return;

      var $tabs = $tablist.find('[role="tab"]').filter(function () {
        var $el = $(this);
        return !$el.is(':disabled') && !$el.hasClass('disabled') && $el.attr('aria-disabled') !== 'true';
      });
      if (!$tabs.length) return;

      var key = e.key || '';
      var keyCode = e.keyCode;
      var isVertical = $tablist.attr('aria-orientation') === 'vertical';
      var currentIndex = $tabs.index($tab);
      if (currentIndex === -1) return;

      var nextIndex = null;
      if ((!isVertical && (key === 'ArrowRight' || key === 'Right' || keyCode === 39)) ||
          (isVertical && (key === 'ArrowDown' || key === 'Down' || keyCode === 40))) {
        nextIndex = (currentIndex + 1) % $tabs.length;
      } else if ((!isVertical && (key === 'ArrowLeft' || key === 'Left' || keyCode === 37)) ||
          (isVertical && (key === 'ArrowUp' || key === 'Up' || keyCode === 38))) {
        nextIndex = (currentIndex - 1 + $tabs.length) % $tabs.length;
      } else if (key === 'Home' || keyCode === 36) {
        nextIndex = 0;
      } else if (key === 'End' || keyCode === 35) {
        nextIndex = $tabs.length - 1;
      } else if (key === ' ' || key === 'Spacebar' || keyCode === 32 || key === 'Enter' || keyCode === 13) {
        e.preventDefault();
        if (typeof $tab.tab === 'function') {
          $tab.tab('show');
        } else {
          $tab.trigger('click');
        }
        return;
      }

      if (nextIndex !== null) {
        e.preventDefault();
        var nextEl = $tabs.get(nextIndex);
        if (nextEl && typeof nextEl.focus === 'function') {
          nextEl.focus();
        }
      }
    });

    var $sidebar = $('.control-sidebar');
    if (!$sidebar.length) return;

    var $container = $('<div />', {
      class: 'p-3 control-sidebar-content'
    });
    $sidebar.append($container);

    // Header & Reset
    var $headerRow = $('<div class="d-flex justify-content-between align-items-center mb-2">' +
      '<h2 class="h5 m-0">Customize</h2>' +
      '<button type="button" class="btn btn-link btn-sm text-xs text-muted sidebar-link-btn" id="reset-theme-btn" title="Reset to Defaults"><i class="fas fa-undo mr-1" aria-hidden="true"></i>Reset</button>' +
      '</div><hr class="mb-3"/>');
    $container.append($headerRow);

    // 1. Dark Mode Switch
    var isDark = $('body').hasClass('dark-mode');
    var $darkModeSwitch = $('<div class="mb-3 p-2 border rounded" style="background: rgba(255,255,255,0.05);">' +
      '<div class="custom-control custom-switch">' +
      '<input type="checkbox" class="custom-control-input" id="dark-mode-toggle" ' + (isDark ? 'checked' : '') + '>' +
      '<label class="custom-control-label font-weight-bold" for="dark-mode-toggle">' +
      '<i class="fas fa-moon mr-1 text-warning"></i> Dark Mode' +
      '</label>' +
      '</div>' +
      '<small class="text-muted d-block mt-1">Switch entire page to dark theme</small>' +
      '</div>');

    $darkModeSwitch.find('#dark-mode-toggle').on('change', function () {
      var enabled = $(this).is(':checked');
      setDarkMode(enabled);
      var currentHeader = getSavedSettings() && getSavedSettings().navbarSkin;
      var newHeader = currentHeader;
      if (enabled) {
        if (!newHeader || newHeader.indexOf('navbar-light') > -1 || newHeader.indexOf('navbar-white') > -1) {
          newHeader = 'navbar-dark navbar-gray-dark';
          applyNavbarSkin(newHeader);
        }
      } else {
        if (newHeader && newHeader.indexOf('navbar-gray-dark') > -1) {
          newHeader = 'navbar-white navbar-light';
          applyNavbarSkin(newHeader);
        }
      }
      saveSettings({ darkMode: enabled, navbarSkin: newHeader });
      updateActivePreset();
      syncSwatchStates();
    });

    $container.append($darkModeSwitch);

    // 2. Presets Section
    $container.append('<h3 class="h6 mt-3 mb-2 font-weight-bold"><i class="fas fa-palette mr-1 text-primary" aria-hidden="true"></i> Theme Presets</h3>');
    var $presetsContainer = $('<div class="mb-3" id="presets-list"></div>');

    Object.keys(PRESETS).forEach(function (presetKey) {
      var p = PRESETS[presetKey];
      var $btn = $('<button type="button" class="theme-preset-btn" data-preset="' + presetKey + '" aria-pressed="false">' +
        '<span class="preset-icon"><i class="' + p.icon + '" aria-hidden="true"></i></span>' +
        '<span>' + p.label + '</span>' +
        '</button>');

      $btn.on('click', function () {
        setDarkMode(p.darkMode);
        applyNavbarSkin(p.navbarSkin);
        applySidebarSkin(p.sidebarSkin);
        applyAccentSkin(p.accentSkin);

        $('#dark-mode-toggle').prop('checked', p.darkMode);

        saveSettings({
          activePreset: presetKey,
          darkMode: p.darkMode,
          navbarSkin: p.navbarSkin,
          sidebarSkin: p.sidebarSkin,
          accentSkin: p.accentSkin
        });

        updateActivePreset(presetKey);
        syncSwatchStates();
      });

      $presetsContainer.append($btn);
    });

    $container.append($presetsContainer);

    function updateActivePreset(activeKey) {
      $presetsContainer.find('.theme-preset-btn').removeClass('active').attr('aria-pressed', 'false');
      if (activeKey) {
        $presetsContainer.find('[data-preset="' + activeKey + '"]').addClass('active').attr('aria-pressed', 'true');
      }
    }

    var saved = getSavedSettings();
    if (saved && saved.activePreset) {
      updateActivePreset(saved.activePreset);
    }

    // Reset button handler
    $('#reset-theme-btn').on('click', function () {
      localStorage.removeItem(STORAGE_KEY);
      location.reload();
    });

    // 3. Layout Options Checkboxes
    $container.append('<h3 class="h6 mt-4 mb-2 font-weight-bold">Layout Options</h3>');

    function createCheckbox(label, checked, onChange) {
      var id = 'chk_' + Math.random().toString(36).substring(2, 9);
      var $cb = $('<input />', {
        type: 'checkbox',
        id: id,
        class: 'mr-1',
        checked: checked
      }).on('change', function () {
        onChange($(this).is(':checked'));
      });
      return $('<div class="mb-1"></div>').append($cb).append($('<label />', { for: id, class: 'font-weight-normal m-0' }).text(label));
    }

    $container.append(createCheckbox('No Navbar border', $('.main-header').hasClass('border-bottom-0'), function (val) {
      $('.main-header').toggleClass('border-bottom-0', val);
      saveSettings({ noNavbarBorder: val });
    }));

    $container.append(createCheckbox('Body small text', $('body').hasClass('text-sm'), function (val) {
      $('body').toggleClass('text-sm', val);
      saveSettings({ bodySmallText: val });
    }));

    $container.append(createCheckbox('Navbar small text', $('.main-header').hasClass('text-sm'), function (val) {
      $('.main-header').toggleClass('text-sm', val);
      saveSettings({ navbarSmallText: val });
    }));

    $container.append(createCheckbox('Sidebar nav small text', $('.nav-sidebar').hasClass('text-sm'), function (val) {
      $('.nav-sidebar').toggleClass('text-sm', val);
      saveSettings({ sidebarSmallText: val });
    }));

    $container.append(createCheckbox('Footer small text', $('.main-footer').hasClass('text-sm'), function (val) {
      $('.main-footer').toggleClass('text-sm', val);
      saveSettings({ footerSmallText: val });
    }));

    $container.append(createCheckbox('Sidebar nav flat style', $('.nav-sidebar').hasClass('nav-flat'), function (val) {
      $('.nav-sidebar').toggleClass('nav-flat', val);
      saveSettings({ flatSidebar: val });
    }));

    $container.append(createCheckbox('Sidebar nav legacy style', $('.nav-sidebar').hasClass('nav-legacy'), function (val) {
      $('.nav-sidebar').toggleClass('nav-legacy', val);
      saveSettings({ legacySidebar: val });
    }));

    $container.append(createCheckbox('Sidebar nav compact', $('.nav-sidebar').hasClass('nav-compact'), function (val) {
      $('.nav-sidebar').toggleClass('nav-compact', val);
      saveSettings({ compactSidebar: val });
    }));

    $container.append(createCheckbox('Sidebar nav child indent', $('.nav-sidebar').hasClass('nav-child-indent'), function (val) {
      $('.nav-sidebar').toggleClass('nav-child-indent', val);
      saveSettings({ childIndentSidebar: val });
    }));

    $container.append(createCheckbox('Main Sidebar disable hover expand', $('.main-sidebar').hasClass('sidebar-no-expand'), function (val) {
      $('.main-sidebar').toggleClass('sidebar-no-expand', val);
      saveSettings({ noExpandSidebar: val });
    }));

    $container.append(createCheckbox('Brand small text', $('.brand-link').hasClass('text-sm'), function (val) {
      $('.brand-link').toggleClass('text-sm', val);
      saveSettings({ brandSmallText: val });
    }));

    // 4. Color Swatches
    function formatColorLabel(color) {
      var raw = (typeof color === 'object' ? color.join(' ') : String(color || ''))
        .replace(/^(navbar|accent|bg|sidebar-dark|sidebar-light)-/, '');
      if (raw === 'lightblue') {
        return 'Light Blue';
      }
      return raw.split('-').map(function (part) {
        return part ? part.charAt(0).toUpperCase() + part.slice(1) : '';
      }).join(' ');
    }

    function extractNavbarColorToken(skinClass) {
      if (!skinClass || typeof skinClass !== 'string') return '';
      var tokens = skinClass.trim().split(/\s+/).filter(function (token) {
        return navbar_all_colors.indexOf(token) !== -1;
      });
      if (!tokens.length) return '';
      for (var i = 0; i < tokens.length; i++) {
        if (tokens[i] !== 'navbar-dark' && tokens[i] !== 'navbar-light') {
          return tokens[i];
        }
      }
      return tokens[0];
    }

    function setGroupPressed($block, activeColor) {
      if (!$block || !$block.length) return;
      $block.find('.theme-swatch-btn').each(function () {
        var isPressed = Boolean(activeColor) && $(this).data('color') === activeColor;
        $(this).attr('aria-pressed', isPressed ? 'true' : 'false');
      });
    }

    function createSkinBlock(colors, callback, sectionLabel, colorFormatter) {
      var formatter = colorFormatter || formatColorLabel;
      var $block = $('<div />', {
        class: 'd-flex flex-wrap mb-3',
        role: 'group',
        'aria-label': sectionLabel || 'Color Variants'
      });

      colors.forEach(function (color) {
        var colorName = formatter(color);
        var accessibleLabel = sectionLabel ? (sectionLabel + ': ' + colorName) : colorName;
        var $color = $('<button />', {
          type: 'button',
          class: (typeof color === 'object' ? color.join(' ') : color)
            .replace('navbar-', 'bg-')
            .replace('accent-', 'bg-') + ' theme-swatch-btn',
          'aria-label': accessibleLabel,
          title: accessibleLabel,
          'aria-pressed': 'false'
        });

        $block.append($color);
        $color.data('color', color);

        if (callback) {
          $color.on('click', callback);
        }
      });

      return $block;
    }

    var $navbarBlock;
    var $accentBlock;
    var $darkSidebarBlock;
    var $lightSidebarBlock;
    var $brandBlock;

    function syncSwatchStates() {
      var currentSaved = getSavedSettings();

      var navbarSource = (currentSaved && currentSaved.navbarSkin) || ($('.main-header').attr('class') || '');
      var activeNavbarColor = extractNavbarColorToken(navbarSource);
      setGroupPressed($navbarBlock, activeNavbarColor);

      var activeAccentColor = '';
      var $body = $('body');
      for (var i = 0; i < accent_colors.length; i++) {
        if ($body.hasClass(accent_colors[i])) {
          activeAccentColor = accent_colors[i];
          break;
        }
      }
      setGroupPressed($accentBlock, activeAccentColor);

      var activeDarkSidebarColor = '';
      var activeLightSidebarColor = '';
      var $mainSidebar = $('.main-sidebar');
      for (var j = 0; j < sidebar_colors.length; j++) {
        var rawColor = sidebar_colors[j].replace('bg-', '');
        if ($mainSidebar.hasClass('sidebar-dark-' + rawColor)) {
          activeDarkSidebarColor = sidebar_colors[j];
          break;
        }
        if ($mainSidebar.hasClass('sidebar-light-' + rawColor)) {
          activeLightSidebarColor = sidebar_colors[j];
          break;
        }
      }
      setGroupPressed($darkSidebarBlock, activeDarkSidebarColor);
      setGroupPressed($lightSidebarBlock, activeLightSidebarColor);

      var activeBrandColor = extractNavbarColorToken($('.brand-link').attr('class') || '');
      setGroupPressed($brandBlock, activeBrandColor);
    }

    $container.append('<h3 class="mt-4 mb-2 font-weight-bold">Navbar Variants</h3>');
    $navbarBlock = createSkinBlock(navbar_all_colors, function () {
      var color = $(this).data('color');
      applyNavbarSkin(color);
      saveSettings({ navbarSkin: color, activePreset: null });
      updateActivePreset(null);
      syncSwatchStates();
    }, 'Navbar Variants', formatColorLabel);
    $container.append($navbarBlock);

    $container.append('<h3 class="mt-3 mb-2 font-weight-bold">Accent Color Variants</h3>');
    $accentBlock = createSkinBlock(accent_colors, function () {
      var color = $(this).data('color');
      applyAccentSkin(color);
      saveSettings({ accentSkin: color, activePreset: null });
      updateActivePreset(null);
      syncSwatchStates();
    }, 'Accent Color Variants', formatColorLabel);
    $container.append($accentBlock);

    $container.append('<h3 class="mt-3 mb-2 font-weight-bold">Dark Sidebar Variants</h3>');
    $darkSidebarBlock = createSkinBlock(sidebar_colors, function () {
      var color = $(this).data('color');
      var skin = 'sidebar-dark-' + color.replace('bg-', '');
      applySidebarSkin(skin);
      saveSettings({ sidebarSkin: skin, activePreset: null });
      updateActivePreset(null);
      syncSwatchStates();
    }, 'Dark Sidebar Variants', formatColorLabel);
    $container.append($darkSidebarBlock);

    $container.append('<h3 class="mt-3 mb-2 font-weight-bold">Light Sidebar Variants</h3>');
    $lightSidebarBlock = createSkinBlock(sidebar_colors, function () {
      var color = $(this).data('color');
      var skin = 'sidebar-light-' + color.replace('bg-', '');
      applySidebarSkin(skin);
      saveSettings({ sidebarSkin: skin, activePreset: null });
      updateActivePreset(null);
      syncSwatchStates();
    }, 'Light Sidebar Variants', formatColorLabel);
    $container.append($lightSidebarBlock);

    var logo_skins = navbar_all_colors;
    $container.append('<h3 class="mt-3 mb-2 font-weight-bold">Brand Logo Variants</h3>');
    var $clear_btn = $('<button type="button" class="btn btn-link btn-sm text-xs mb-2 text-muted sidebar-link-btn"><i class="fas fa-times-circle mr-1" aria-hidden="true"></i>Clear brand color</button>');
    $clear_btn.on('click', function () {
      var $logo = $('.brand-link');
      logo_skins.forEach(function (s) { $logo.removeClass(s); });
      saveSettings({ brandSkin: '' });
      syncSwatchStates();
    });
    $container.append($clear_btn);
    $brandBlock = createSkinBlock(logo_skins, function () {
      var color = $(this).data('color');
      var $logo = $('.brand-link');
      logo_skins.forEach(function (s) { $logo.removeClass(s); });
      $logo.addClass(color);
      saveSettings({ brandSkin: color });
      syncSwatchStates();
    }, 'Brand Logo Variants', formatColorLabel);
    $container.append($brandBlock);

    syncSwatchStates();
  });

  // Product image thumb handler
  $('.product-image-thumb').on('click', function () {
    var image_element = $(this).find('img');
    $('.product-image').prop('src', $(image_element).attr('src'));
    $('.product-image-thumb.active').removeClass('active');
    $(this).addClass('active');
  });

  // Reusable keyboard focus trap for Bootstrap modals (WCAG 2.2 SC 2.4.3, G59)
  function bindModalFocusTrap($modal) {
    if (!$modal || !$modal.length) {
      return;
    }

    var modalEl = $modal.get(0);
    var focusableSelector = 'a[href], area[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';
    var eventNamespace = 'keydown.modalFocusTrap.' + (modalEl.id || 'modal');

    function getVisibleFocusableElements() {
      var nodes = modalEl.querySelectorAll(focusableSelector);
      var visible = [];
      for (var i = 0; i < nodes.length; i++) {
        var el = nodes[i];
        if (el.getClientRects().length > 0 && window.getComputedStyle(el).visibility !== 'hidden') {
          visible.push(el);
        }
      }
      return visible;
    }

    $modal.on('shown.bs.modal', function () {
      $(document).off(eventNamespace).on(eventNamespace, function (e) {
        if (e.key !== 'Tab' && e.keyCode !== 9) {
          return;
        }

        var focusable = getVisibleFocusableElements();
        if (!focusable.length) {
          e.preventDefault();
          modalEl.focus();
          return;
        }

        var first = focusable[0];
        var last = focusable[focusable.length - 1];
        var active = document.activeElement;

        if (e.shiftKey) {
          if (active === first || active === modalEl || !modalEl.contains(active)) {
            e.preventDefault();
            last.focus();
          }
        } else {
          if (active === last || !modalEl.contains(active)) {
            e.preventDefault();
            first.focus();
          } else if (active === modalEl) {
            e.preventDefault();
            first.focus();
          }
        }
      });
    });

    $modal.on('hidden.bs.modal', function () {
      $(document).off(eventNamespace);
    });
  }

  // Delete confirmation modal lifecycle & focus management
  var $deleteModal = $('#delete-modal');
  if ($deleteModal.length) {
    // Move modal outside .wrapper so aria-hidden on .wrapper does not hide the dialog
    if ($deleteModal.closest('.wrapper').length) {
      $deleteModal.appendTo(document.body);
    }

    bindModalFocusTrap($deleteModal);

    var lastDeleteTrigger = null;

    $deleteModal.on('show.bs.modal', function (event) {
      var trigger = event.relatedTarget || document.activeElement;
      lastDeleteTrigger = (trigger && trigger !== document.body) ? trigger : null;

      var delId = '';
      if (event.relatedTarget) {
        delId = $(event.relatedTarget).attr('data-del_id') || '';
      }
      var delIdInput = document.getElementById('del_id');
      if (delIdInput) {
        delIdInput.value = delId;
      }

      var $wrapper = $('.wrapper');
      $wrapper.attr('aria-hidden', 'true');
      $wrapper.each(function () {
        if ('inert' in this) {
          this.inert = true;
        }
      });
    });

    $deleteModal.on('hidden.bs.modal', function () {
      var $wrapper = $('.wrapper');
      $wrapper.removeAttr('aria-hidden');
      $wrapper.each(function () {
        if ('inert' in this) {
          this.inert = false;
        }
      });

      if (lastDeleteTrigger && typeof lastDeleteTrigger.focus === 'function' && document.contains(lastDeleteTrigger)) {
        lastDeleteTrigger.focus();
      }
      lastDeleteTrigger = null;
    });
  }

  // Bulk actions handling
  var $bulkSelectAll = $('input[name="bulk-select"]');
  var $rowActionCheckboxes = $('input[name="action[]"]');
  var $bulkDeleteModal = $('#bulk-delete-modal');
  var $bulkClearBtn = $('#bulk-clear-btn');
  var $bulkDownloadBtn = $('#bulk-download-btn');
  var $bulkDeleteBtn = $('#bulk-delete-btn');
  var $bulkDeleteConfirmBtn = $('#bulk-delete-confirm-btn');
  var $bulkDeleteCancelBtn = $('#bulk-delete-cancel-btn');
  var bulkInFlight = false;
  var lastBulkDeleteTrigger = null;

  function getSelectedBulkItems() {
    var checkboxes = document.querySelectorAll('input[name="action[]"]');
    var items = [];
    checkboxes.forEach(function (cb) {
      if (cb.checked) {
        var rawName = (cb.getAttribute('data-filename') || '').trim();
        items.push({
          id: cb.value,
          filename: rawName || ('QR code #' + cb.value)
        });
      }
    });
    return items;
  }

  function formatQrCodeCount(count) {
    return count === 1 ? '1 QR code' : (count + ' QR codes');
  }

  function updateBulkActionVisibility() {
    var bulkActionDiv = document.getElementById('bulk-action-div');
    var selectedCountEl = document.getElementById('bulk-selected-count');
    var checkboxes = document.querySelectorAll('input[name="action[]"]');
    var checkedCount = 0;

    checkboxes.forEach(function (cb) {
      if (cb.checked) {
        checkedCount++;
      }
    });

    if (selectedCountEl) {
      selectedCountEl.textContent = formatQrCodeCount(checkedCount) + ' selected';
    }

    if (bulkActionDiv) {
      bulkActionDiv.style.display = checkedCount > 0 ? 'block' : 'none';
    }

    if ($bulkSelectAll.length) {
      var selectAllEl = $bulkSelectAll.get(0);
      selectAllEl.checked = checkboxes.length > 0 && checkedCount === checkboxes.length;
      selectAllEl.indeterminate = checkedCount > 0 && checkedCount < checkboxes.length;
    }
  }

  if ($bulkSelectAll.length) {
    $bulkSelectAll.on('change', function () {
      if (bulkInFlight) {
        return;
      }
      var isChecked = $(this).prop('checked');
      $('input[name="action[]"]').prop('checked', isChecked);
      updateBulkActionVisibility();
    });
  }

  if ($rowActionCheckboxes.length) {
    $rowActionCheckboxes.on('change', function () {
      if (bulkInFlight) {
        return;
      }
      updateBulkActionVisibility();
    });
    updateBulkActionVisibility();
  }

  if ($bulkClearBtn.length) {
    $bulkClearBtn.on('click', function () {
      if (bulkInFlight) {
        return;
      }
      $('input[name="action[]"]').prop('checked', false);
      $bulkSelectAll.prop('checked', false);
      updateBulkActionVisibility();
    });
  }

  function setBulkAlertMessage(message, type) {
    var $err = $('#err-msg');
    if (!$err.length) {
      return;
    }
    $err.empty();
    if (!message) {
      return;
    }
    var alertType = type || 'danger';
    var iconClass = 'fas fa-exclamation-circle';
    if (alertType === 'warning') {
      iconClass = 'fas fa-exclamation-triangle';
    } else if (alertType === 'success') {
      iconClass = 'fas fa-check-circle';
    } else if (alertType === 'info') {
      iconClass = 'fas fa-info-circle';
    }
    var $alert = $('<div class="alert alert-' + alertType + ' alert-dismissible"></div>');
    var $closeBtn = $('<button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>');
    var $icon = $('<i class="' + iconClass + '" aria-hidden="true"></i>');
    $alert.append($closeBtn, $icon, document.createTextNode(' ' + message));
    $err.append($alert);
  }

  function buildPartialDownloadWarning(res) {
    var included = parseInt(res.included_count, 10) || 0;
    var skipped = parseInt(res.skipped_count, 10) || 0;
    if (skipped <= 0) {
      return '';
    }
    var includedText = formatQrCodeCount(included);
    var skippedText = formatQrCodeCount(skipped);
    var msg = 'Downloaded ' + includedText + ', but skipped ' + skippedText + ' because ' + (skipped === 1 ? 'its image file was' : 'their image files were') + ' missing or unreadable.';

    if (Array.isArray(res.skipped_items) && res.skipped_items.length > 0) {
      var previewLimit = 5;
      var shown = res.skipped_items.slice(0, previewLimit);
      var remaining = skipped - shown.length;
      msg += ' Skipped: ' + shown.join(', ');
      if (remaining > 0) {
        msg += ' (and ' + remaining + ' more)';
      }
      msg += '.';
    }
    return msg;
  }

  function resolveBulkErrorMessage(xhr, textStatus) {
    var res = xhr && xhr.responseJSON ? xhr.responseJSON : null;
    if (!res && xhr && typeof xhr.responseText === 'string' && xhr.responseText.trim() !== '') {
      try {
        var parsed = JSON.parse(xhr.responseText);
        if (parsed && typeof parsed === 'object') {
          res = parsed;
        }
      } catch (e) {}
    }

    if (res && typeof res.csrf_token === 'string' && res.csrf_token) {
      $('input[name=csrf_token]').val(res.csrf_token);
    }

    if (res && typeof res.data === 'string' && res.data.trim() !== '') {
      return res.data.trim();
    }

    if (textStatus === 'timeout') {
      return 'The request timed out. Please try again.';
    }

    var status = xhr ? xhr.status : 0;
    if (status === 0) {
      return 'Unable to reach the server. Check your connection and try again.';
    }
    if (status === 400) {
      return 'The bulk action request could not be processed. Please check your selection and try again.';
    }
    if (status === 401) {
      return 'Your session has expired. Please sign in again.';
    }
    if (status === 403) {
      return 'Your session or security token expired, or you do not have permission for this action. Reload the page and try again.';
    }
    if (status === 404) {
      return 'The bulk action service could not be found. Please reload the page and try again.';
    }
    if (status === 413) {
      return 'The selected QR codes exceed the maximum allowed archive size.';
    }
    if (status >= 500) {
      return 'A server error occurred while processing the bulk action. Please try again.';
    }
    return 'An unexpected error occurred while processing the bulk action. Please try again.';
  }

  function setButtonLoadingState($btn, isLoading, defaultIconClass, defaultLabel, loadingLabel) {
    if (!$btn || !$btn.length) {
      return;
    }
    var $icon = $btn.find('i').first();
    var $label = $btn.find('.bulk-btn-label, .bulk-confirm-label').first();
    if (isLoading) {
      $btn.attr('aria-busy', 'true');
      if ($icon.length) {
        $icon.attr('class', 'fas fa-spinner fa-spin mr-1');
      }
      if ($label.length) {
        $label.text(loadingLabel);
      }
    } else {
      $btn.removeAttr('aria-busy');
      if ($icon.length) {
        $icon.attr('class', defaultIconClass);
      }
      if ($label.length) {
        $label.text(defaultLabel);
      }
    }
  }

  function setBulkInFlight(active, actionType) {
    bulkInFlight = !!active;
    var disabled = bulkInFlight;

    $bulkClearBtn.prop('disabled', disabled);
    $bulkDownloadBtn.prop('disabled', disabled);
    $bulkDeleteBtn.prop('disabled', disabled);
    $bulkSelectAll.prop('disabled', disabled);
    $('input[name="action[]"]').prop('disabled', disabled);
    $bulkDeleteCancelBtn.prop('disabled', disabled);
    $bulkDeleteConfirmBtn.prop('disabled', disabled);
    if ($bulkDeleteModal.length) {
      $bulkDeleteModal.find('.close').prop('disabled', disabled);
    }

    if (bulkInFlight && actionType === 'download') {
      setButtonLoadingState($bulkDownloadBtn, true, 'fas fa-file-archive mr-1', 'Download ZIP', 'Preparing ZIP...');
    } else {
      setButtonLoadingState($bulkDownloadBtn, false, 'fas fa-file-archive mr-1', 'Download ZIP', 'Preparing ZIP...');
    }

    if (bulkInFlight && actionType === 'delete') {
      setButtonLoadingState($bulkDeleteBtn, true, 'fas fa-trash mr-1', 'Delete selected', 'Deleting...');
      setButtonLoadingState($bulkDeleteConfirmBtn, true, 'fas fa-trash mr-1', $bulkDeleteConfirmBtn.data('default-label') || 'Delete selected', 'Deleting...');
    } else {
      setButtonLoadingState($bulkDeleteBtn, false, 'fas fa-trash mr-1', 'Delete selected', 'Deleting...');
      setButtonLoadingState($bulkDeleteConfirmBtn, false, 'fas fa-trash mr-1', $bulkDeleteConfirmBtn.data('default-label') || 'Delete selected', 'Deleting...');
    }
  }

  function populateBulkDeleteModal(items, bulkType) {
    if (!$bulkDeleteModal.length) {
      return;
    }
    var count = items.length;
    var descEl = document.getElementById('bulk-delete-modal-desc');
    var listEl = document.getElementById('bulk-delete-preview-list');
    var moreEl = document.getElementById('bulk-delete-preview-more');

    if (descEl) {
      if (bulkType === 'static') {
        descEl.textContent = count === 1
          ? 'Permanently delete 1 static QR code? Its image file will be permanently removed from the server.'
          : 'Permanently delete ' + count + ' static QR codes? Their image files will be permanently removed from the server.';
      } else {
        descEl.textContent = count === 1
          ? 'Permanently delete 1 dynamic QR code? Its image file will be removed and printed redirect links will stop working.'
          : 'Permanently delete ' + count + ' dynamic QR codes? Their image files will be removed and printed redirect links will stop working.';
      }
    }

    if (listEl) {
      listEl.innerHTML = '';
      var previewLimit = 5;
      var previewItems = items.slice(0, previewLimit);
      previewItems.forEach(function (item) {
        var li = document.createElement('li');
        li.className = 'bulk-delete-preview-item d-flex align-items-center';

        var dot = document.createElement('span');
        dot.className = 'bulk-delete-preview-dot';
        dot.setAttribute('aria-hidden', 'true');

        var nameSpan = document.createElement('span');
        nameSpan.className = 'bulk-delete-preview-name';
        nameSpan.textContent = item.filename;

        li.appendChild(dot);
        li.appendChild(nameSpan);
        listEl.appendChild(li);
      });

      if (moreEl) {
        var remaining = count - previewItems.length;
        if (remaining > 0) {
          moreEl.textContent = 'and ' + remaining + ' more ' + (remaining === 1 ? 'QR code' : 'QR codes');
          moreEl.classList.remove('d-none');
        } else {
          moreEl.textContent = '';
          moreEl.classList.add('d-none');
        }
      }
    }

    var confirmLabel = 'Delete ' + formatQrCodeCount(count);
    $bulkDeleteConfirmBtn.data('default-label', confirmLabel);
    setButtonLoadingState($bulkDeleteConfirmBtn, false, 'fas fa-trash mr-1', confirmLabel, 'Deleting...');
  }

  if ($bulkDeleteModal.length) {
    if ($bulkDeleteModal.closest('.wrapper').length) {
      $bulkDeleteModal.appendTo(document.body);
    }

    bindModalFocusTrap($bulkDeleteModal);

    $bulkDeleteModal.on('show.bs.modal', function () {
      var $wrapper = $('.wrapper');
      $wrapper.attr('aria-hidden', 'true');
      $wrapper.each(function () {
        if ('inert' in this) {
          this.inert = true;
        }
      });
    });

    $bulkDeleteModal.on('hide.bs.modal', function (e) {
      if (bulkInFlight) {
        e.preventDefault();
      }
    });

    $bulkDeleteModal.on('hidden.bs.modal', function () {
      var $wrapper = $('.wrapper');
      $wrapper.removeAttr('aria-hidden');
      $wrapper.each(function () {
        if ('inert' in this) {
          this.inert = false;
        }
      });

      var returnTarget = ($bulkDeleteBtn.length && !$bulkDeleteBtn.prop('disabled') && $bulkDeleteBtn.is(':visible'))
        ? $bulkDeleteBtn.get(0)
        : lastBulkDeleteTrigger;
      if (returnTarget && typeof returnTarget.focus === 'function' && document.contains(returnTarget)) {
        returnTarget.focus();
      }
      lastBulkDeleteTrigger = null;
    });
  }

  function submitBulkAction(actionType) {
    if (bulkInFlight) {
      return;
    }

    var selectedItems = getSelectedBulkItems();
    if (!selectedItems.length) {
      setBulkAlertMessage('Please select at least one QR code.', 'warning');
      return;
    }

    var params = selectedItems.map(function (item) {
      return item.id;
    });
    var csrfToken = $('form#bulk-action input[name=csrf_token]').val() || $('input[name=csrf_token]').first().val() || '';
    var bulkType = $('form#bulk-action input[name=type]').val() || $('form#bulk-action').attr('data-type') || 'dynamic';

    var data = {
      action: actionType,
      params: params,
      type: bulkType,
      csrf_token: csrfToken
    };

    setBulkInFlight(true, actionType);

    $.ajax({
      url: './bulk_action.php',
      method: 'POST',
      headers: {
        'X-CSRF-Token': csrfToken
      },
      data: JSON.stringify(data),
      dataType: 'json',
      contentType: 'application/json',
      success: function (res) {
        if (res && res.csrf_token) {
          $('input[name=csrf_token]').val(res.csrf_token);
        }
        if (res && res.status == 200) {
          if (actionType === 'download') {
            setBulkInFlight(false);
            if (res.data) {
              window.location.href = res.data;
            }
            var warningMsg = buildPartialDownloadWarning(res);
            if (warningMsg) {
              setBulkAlertMessage(warningMsg, 'warning');
            } else {
              setBulkAlertMessage('');
            }
          } else if (actionType === 'delete') {
            window.location.reload();
          }
          return;
        }

        setBulkInFlight(false);
        if ($bulkDeleteModal.length && $bulkDeleteModal.hasClass('show')) {
          $bulkDeleteModal.modal('hide');
        }
        var failureMsg = (res && typeof res.data === 'string' && res.data.trim() !== '')
          ? res.data.trim()
          : 'The bulk action could not be completed. Please try again.';
        setBulkAlertMessage(failureMsg, 'danger');
      },
      error: function (err, textStatus) {
        var errorText = resolveBulkErrorMessage(err, textStatus);
        setBulkInFlight(false);
        if ($bulkDeleteModal.length && $bulkDeleteModal.hasClass('show')) {
          $bulkDeleteModal.modal('hide');
        }
        setBulkAlertMessage(errorText, 'danger');
      }
    });
  }

  var bulk_form = $('form#bulk-action');
  if (bulk_form.length) {
    bulk_form.on('submit', function (e) {
      e.preventDefault();
      return false;
    });
  }

  if ($bulkDownloadBtn.length) {
    $bulkDownloadBtn.on('click', function () {
      submitBulkAction('download');
    });
  }

  if ($bulkDeleteBtn.length) {
    $bulkDeleteBtn.on('click', function () {
      if (bulkInFlight) {
        return;
      }
      var selectedItems = getSelectedBulkItems();
      if (!selectedItems.length) {
        return;
      }
      lastBulkDeleteTrigger = this;
      var bulkType = $('form#bulk-action input[name=type]').val() || $bulkDeleteModal.attr('data-type') || 'dynamic';
      populateBulkDeleteModal(selectedItems, bulkType);
      if ($bulkDeleteModal.length) {
        $bulkDeleteModal.modal('show');
      }
    });
  }

  if ($bulkDeleteConfirmBtn.length) {
    $bulkDeleteConfirmBtn.on('click', function () {
      submitBulkAction('delete');
    });
  }

  // Shared jQuery Validation ARIA adapter (WCAG 2.2 SC 3.3.1, 4.1.3, ARIA19, ARIA21, SCR32)
  function getValidationErrorId(element) {
    var base = (element && (element.id || element.name)) ? String(element.id || element.name) : 'field';
    return base.replace(/[^A-Za-z0-9_-]/g, '_') + '-error';
  }

  function addDescribedByToken($el, token) {
    if (!$el || !$el.length || !token) return;
    var existing = ($el.attr('aria-describedby') || '').trim();
    var tokens = existing ? existing.split(/\s+/) : [];
    if (tokens.indexOf(token) === -1) {
      tokens.push(token);
      $el.attr('aria-describedby', tokens.join(' '));
    }
  }

  function removeDescribedByToken($el, token) {
    if (!$el || !$el.length || !token) return;
    var existing = ($el.attr('aria-describedby') || '').trim();
    if (!existing) return;
    var tokens = existing.split(/\s+/).filter(function (t) {
      return t && t !== token;
    });
    if (tokens.length) {
      $el.attr('aria-describedby', tokens.join(' '));
    } else {
      $el.removeAttr('aria-describedby');
    }
  }

  function getFieldLabelText($form, element) {
    var $el = $(element);
    var id = $el.attr('id');
    if (id) {
      var escapedId = id.replace(/\\/g, '\\\\').replace(/"/g, '\\"');
      var $label = $form.find('label[for="' + escapedId + '"]').first();
      if ($label.length) {
        var $clone = $label.clone();
        $clone.find('[aria-hidden="true"]').remove();
        var text = $.trim($clone.text()).replace(/\s*\*$/, '').replace(/:\s*$/, '');
        if (text) return text;
      }
    }
    if ($el.attr('type') === 'radio') {
      var $legend = $el.closest('fieldset').children('legend').first();
      if ($legend.length) {
        var $legendClone = $legend.clone();
        $legendClone.find('[aria-hidden="true"]').remove();
        var legendText = $.trim($legendClone.text()).replace(/\s*\*$/, '').replace(/:\s*$/, '');
        if (legendText) return legendText;
      }
    }
    return $el.attr('name') || id || 'Field';
  }

  function resolveSummaryContainer($form, summarySelector) {
    if (summarySelector) {
      var $bySelector = $(summarySelector).first();
      if ($bySelector.length) return $bySelector;
    }
    return $form.find('.form-validation-summary').first();
  }

  function renderValidationSummary($form, $summary, errorList) {
    if (!$summary || !$summary.length) return;
    $summary.empty();
    if (!errorList || !errorList.length) return;

    var count = errorList.length;
    var headingText = count === 1
      ? 'Please fix the following error:'
      : 'Please fix the following ' + count + ' errors:';

    var $alert = $('<div class="alert alert-danger mb-0"></div>');
    var $heading = $('<p class="mb-1 font-weight-bold"></p>');
    $heading.append($('<i class="fas fa-exclamation-circle mr-1" aria-hidden="true"></i>'));
    $heading.append(document.createTextNode(headingText));

    var $list = $('<ul class="mb-0 pl-3"></ul>');
    errorList.forEach(function (err) {
      var el = err.element;
      var $el = $(el);
      var targetId = $el.attr('id');
      if (!targetId) {
        targetId = 'validation-field-' + ($el.attr('name') || Math.random().toString(36).slice(2, 8)).replace(/[^A-Za-z0-9_-]/g, '_');
        $el.attr('id', targetId);
      }
      var labelText = getFieldLabelText($form, el);
      var itemText = labelText + ': ' + err.message;
      var $li = $('<li></li>');
      var $link = $('<a class="alert-link text-white"></a>')
        .css('text-decoration', 'underline')
        .attr('href', '#' + targetId)
        .text(itemText)
        .on('click', function (ev) {
          ev.preventDefault();
          var target = document.getElementById(targetId);
          if (target && typeof target.focus === 'function') {
            target.focus();
            if (typeof target.scrollIntoView === 'function') {
              target.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
          }
        });
      $li.append($link);
      $list.append($li);
    });

    $alert.append($heading, $list);
    $summary.append($alert);
  }

  window.clearFormValidationState = function (formSelector, summarySelector) {
    $(formSelector).each(function () {
      var $form = $(this);
      var validator = $form.data('validator');
      if (validator && typeof validator.resetForm === 'function') {
        validator.resetForm();
      }
      $form.find('.is-invalid').each(function () {
        var $field = $(this);
        if ($field.hasClass('input-logo-file')) {
          return;
        }
        $field.removeClass('is-invalid').removeAttr('aria-invalid');
        removeDescribedByToken($field, getValidationErrorId(this));
      });
      $form.find('div.invalid-feedback').not('.logo-file-error').remove();
      var $summary = resolveSummaryContainer($form, summarySelector);
      if ($summary.length) {
        $summary.empty();
      }
    });
  };

  window.initAccessibleValidation = function (formSelector, options) {
    if (!$.fn.validate) {
      return;
    }
    var opts = options || {};
    $(formSelector).each(function () {
      var $form = $(this);
      var $summary = resolveSummaryContainer($form, opts.summarySelector);

      var config = $.extend(true, {}, opts, {
        errorElement: 'div',
        errorClass: 'invalid-feedback',
        ignore: opts.ignore || ':hidden, :disabled',
        highlight: function (element) {
          var $el = $(element);
          $el.addClass('is-invalid').attr('aria-invalid', 'true');
          addDescribedByToken($el, getValidationErrorId(element));
        },
        unhighlight: function (element) {
          var $el = $(element);
          $el.removeClass('is-invalid').removeAttr('aria-invalid');
          removeDescribedByToken($el, getValidationErrorId(element));
          var validator = $form.data('validator');
          if (validator && validator.numberOfInvalids() === 0 && $summary.length) {
            $summary.empty();
          }
        },
        errorPlacement: function (error, element) {
          var errId = getValidationErrorId(element.get(0));
          error.attr('id', errId);
          addDescribedByToken(element, errId);

          var $inputGroup = element.closest('.input-group');
          var $customFile = element.closest('.custom-file');
          if ($inputGroup.length) {
            error.addClass('d-block');
            error.insertAfter($inputGroup);
          } else if ($customFile.length) {
            error.addClass('d-block');
            error.insertAfter($customFile);
          } else if (element.attr('type') === 'radio' || element.attr('type') === 'checkbox') {
            var $group = element.closest('.form-group');
            error.addClass('d-block');
            if ($group.length) {
              error.appendTo($group);
            } else {
              error.insertAfter(element);
            }
          } else {
            error.insertAfter(element);
          }
        },
        invalidHandler: function (event, validator) {
          renderValidationSummary($form, $summary, validator.errorList);
          if (typeof opts.invalidHandler === 'function') {
            opts.invalidHandler.call(this, event, validator);
          }
        },
        showErrors: function (errorMap, errorList) {
          this.defaultShowErrors();
          for (var i = 0; i < errorList.length; i++) {
            var el = errorList[i].element;
            var $el = $(el);
            $el.addClass('is-invalid').attr('aria-invalid', 'true');
            addDescribedByToken($el, getValidationErrorId(el));
          }
          if (this.numberOfInvalids() === 0 && $summary.length) {
            $summary.empty();
          }
        }
      });

      delete config.summarySelector;
      $form.validate(config);
    });
  };
})(jQuery);
