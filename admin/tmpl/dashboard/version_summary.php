<?php

\defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;

/*
 * Version information, as in the BreezingForms NG dashboard: a badge with the version that opens
 * the details, and the platform badges beside it.
 */
HTMLHelper::_('bootstrap.collapse');
?>
<div class="card cb-about-version-accordion">
    <div class="cb-about-version-header">
        <h3 class="h5 mb-0 cb-about-version-title">
            <button type="button" id="cb-about-version-toggle" class="cb-collapse-toggle collapsed btn p-0 border-0 bg-transparent text-reset text-start d-flex align-items-center gap-2"
                data-bs-toggle="collapse" data-bs-target="#cb-about-version-collapse"
                aria-expanded="false" aria-controls="cb-about-version-collapse"
                title="<?php echo htmlspecialchars(Text::_('COM_CONTENTBUILDERNG_VERSION_INFORMATION'), ENT_QUOTES, 'UTF-8'); ?>">
                <span class="icon-chevron-down cb-collapse-icon" aria-hidden="true"></span>
                <span class="cb-about-platform-badge cb-about-platform-badge--version">
                    <span><?php echo htmlspecialchars(Text::_('COM_CONTENTBUILDERNG_JS_LIBRARY_VERSION') . ' ' . $versionValue, ENT_QUOTES, 'UTF-8'); ?></span>
                    <span class="cb-about-version-date"><?php echo htmlspecialchars($creationDateDisplay, ENT_QUOTES, 'UTF-8'); ?></span>
                </span>
            </button>
        </h3>
        <span class="cb-about-platform-badges" aria-label="<?php echo htmlspecialchars(Text::_('COM_CONTENTBUILDERNG_ABOUT_PLATFORM_BADGES_LABEL'), ENT_QUOTES, 'UTF-8'); ?>">
            <span class="cb-about-platform-badge">
                <span class="icon-joomla" aria-hidden="true"></span>
                <span class="visually-hidden">Joomla </span><?php echo Text::_('COM_CONTENTBUILDERNG_ABOUT_PLATFORM_JOOMLA_6'); ?>
            </span>
            <span class="cb-about-platform-badge"><?php echo Text::_('COM_CONTENTBUILDERNG_ABOUT_PLATFORM_PHP_84'); ?></span>
        </span>
    </div>

    <div id="cb-about-version-collapse" class="collapse">
        <div class="row g-3 pt-3">
            <div class="col-12 col-md-6 col-lg-3">
                <div class="cb-about-version-tile cb-about-version-tile--version">
                    <span class="cb-about-version-icon"><?php echo Text::_('COM_CONTENTBUILDERNG_JS_LIBRARY_VERSION'); ?></span>
                    <p class="cb-about-version-value"><?php echo htmlspecialchars($versionValue, ENT_QUOTES, 'UTF-8'); ?></p>
                    <span class="cb-about-version-sub"><?php echo htmlspecialchars($buildTypeDisplay, ENT_QUOTES, 'UTF-8'); ?></span>
                </div>
            </div>
            <div class="col-12 col-md-6 col-lg-3">
                <div class="cb-about-version-tile cb-about-version-tile--date">
                    <span class="cb-about-version-icon"><?php echo Text::_('COM_CONTENTBUILDERNG_CREATION_DATE_LABEL'); ?></span>
                    <p class="cb-about-version-value"><?php echo htmlspecialchars($creationDateDisplay, ENT_QUOTES, 'UTF-8'); ?></p>
                </div>
            </div>
            <div class="col-12 col-md-6 col-lg-3">
                <div class="cb-about-version-tile cb-about-version-tile--author">
                    <span class="cb-about-version-icon"><?php echo Text::_('COM_CONTENTBUILDERNG_AUTHOR'); ?></span>
                    <p class="cb-about-version-value"><?php echo htmlspecialchars($copyrightValue, ENT_QUOTES, 'UTF-8'); ?></p>
                </div>
            </div>
            <div class="col-12 col-md-6 col-lg-3">
                <div class="cb-about-version-tile cb-about-version-tile--license">
                    <span class="cb-about-version-icon"><?php echo Text::_('COM_CONTENTBUILDERNG_LICENSE_LABEL'); ?></span>
                    <a
                        class="cb-about-version-value d-block"
                        href="<?php echo htmlspecialchars($licenseUrl, ENT_QUOTES, 'UTF-8'); ?>"
                        target="_blank"
                        rel="noopener noreferrer"
                    ><?php echo htmlspecialchars($licenseValue, ENT_QUOTES, 'UTF-8'); ?></a>
                </div>
            </div>
        </div>
    </div>
</div>
