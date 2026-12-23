<?php
/**
 * Standalone responsive HTML5 error page template.
 *
 * Expected variables (populated by renderErrorPageHtml()):
 * - int         $errorStatusCode
 * - string      $errorTitle
 * - string      $errorMessage
 * - string      $errorStatusCaption
 * - string      $errorBadgeClass   ('error-badge--warning'|'error-badge--danger'|'error-badge--info')
 * - string      $errorIcon         ('link_off'|'not_found'|'alert')
 * - string      $errorActionLabel
 * - string      $errorActionUrl
 * - string|null $errorSecondaryLabel
 * - string|null $errorSecondaryUrl
 * - bool        $errorSecondaryExternal
 * - string      $errorPageTitle
 * - string      $errorCssHref
 */

$safePageTitle = htmlspecialchars($errorPageTitle ?? 'Error — QR Code Generator', ENT_QUOTES, 'UTF-8');
$safeCssHref = htmlspecialchars($errorCssHref ?? 'dist/css/error-page.css', ENT_QUOTES, 'UTF-8');
$safeTitle = htmlspecialchars($errorTitle ?? 'Something went wrong', ENT_QUOTES, 'UTF-8');
$safeMessage = htmlspecialchars($errorMessage ?? '', ENT_QUOTES, 'UTF-8');
$safeStatusCaption = htmlspecialchars($errorStatusCaption ?? '', ENT_QUOTES, 'UTF-8');
$safeBadgeClass = htmlspecialchars($errorBadgeClass ?? 'error-badge--warning', ENT_QUOTES, 'UTF-8');
$safeActionLabel = htmlspecialchars($errorActionLabel ?? '', ENT_QUOTES, 'UTF-8');
$safeActionUrl = htmlspecialchars($errorActionUrl ?? '', ENT_QUOTES, 'UTF-8');
$hasPrimaryAction = ($safeActionLabel !== '' && $safeActionUrl !== '');

$safeSecondaryLabel = isset($errorSecondaryLabel) ? htmlspecialchars((string)$errorSecondaryLabel, ENT_QUOTES, 'UTF-8') : '';
$safeSecondaryUrl = isset($errorSecondaryUrl) ? htmlspecialchars((string)$errorSecondaryUrl, ENT_QUOTES, 'UTF-8') : '';
$hasSecondaryAction = ($safeSecondaryLabel !== '' && $safeSecondaryUrl !== '');
$secondaryIsExternal = !empty($errorSecondaryExternal);
$iconName = $errorIcon ?? 'alert';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?php echo $safePageTitle; ?></title>
  <link rel="stylesheet" href="<?php echo $safeCssHref; ?>">
</head>
<body class="error-page">
  <main class="error-shell">
    <div class="error-brand">
      <div class="error-brand-icon" aria-hidden="true">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" focusable="false">
          <rect x="3" y="3" width="7" height="7" rx="1"></rect>
          <rect x="14" y="3" width="7" height="7" rx="1"></rect>
          <rect x="3" y="14" width="7" height="7" rx="1"></rect>
          <path d="M14 14h3v3h-3z"></path>
          <path d="M20 14v3"></path>
          <path d="M14 20h7"></path>
        </svg>
      </div>
      <span class="error-brand-name">QR Code Generator</span>
    </div>

    <section class="error-card" aria-labelledby="error-page-heading">
      <div class="error-badge <?php echo $safeBadgeClass; ?>" aria-hidden="true">
        <?php if ($iconName === 'link_off'): ?>
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" focusable="false">
            <path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"></path>
            <path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"></path>
            <line x1="2" y1="2" x2="22" y2="22"></line>
          </svg>
        <?php elseif ($iconName === 'not_found'): ?>
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" focusable="false">
            <circle cx="11" cy="11" r="7"></circle>
            <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
            <line x1="8.5" y1="8.5" x2="13.5" y2="13.5"></line>
            <line x1="13.5" y1="8.5" x2="8.5" y2="13.5"></line>
          </svg>
        <?php else: ?>
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" focusable="false">
            <circle cx="12" cy="12" r="9"></circle>
            <line x1="12" y1="8" x2="12" y2="12"></line>
            <line x1="12" y1="16" x2="12.01" y2="16"></line>
          </svg>
        <?php endif; ?>
      </div>

      <h1 id="error-page-heading" class="error-title"><?php echo $safeTitle; ?></h1>
      <p class="error-message"><?php echo $safeMessage; ?></p>

      <?php if ($hasPrimaryAction || $hasSecondaryAction): ?>
        <div class="error-actions">
          <?php if ($hasPrimaryAction): ?>
            <a href="<?php echo $safeActionUrl; ?>" class="error-btn error-btn-primary"><?php echo $safeActionLabel; ?></a>
          <?php endif; ?>
          <?php if ($hasSecondaryAction): ?>
            <a href="<?php echo $safeSecondaryUrl; ?>" class="error-btn error-btn-secondary"<?php echo $secondaryIsExternal ? ' rel="noopener noreferrer"' : ''; ?>><?php echo $safeSecondaryLabel; ?></a>
          <?php endif; ?>
        </div>
      <?php endif; ?>

      <?php if ($safeStatusCaption !== ''): ?>
        <hr class="error-divider">
        <p class="error-status"><?php echo $safeStatusCaption; ?></p>
      <?php endif; ?>
    </section>
  </main>
</body>
</html>
