/**
 * VN Speed Optimizer - Admin JavaScript
 * Core interactions handled via inline JS in AdminPage.php
 * This file provides additional polyfills and enhancements.
 */

(function ($) {
  "use strict";

  // Card collapse
  $(document).on("click", ".vnspo-card-header:not(.no-cursor)", function () {
    var $body = $(this).next(".vnspo-card-body");
    if ($body.length) {
      $body.slideToggle(200);
      // Handle both .vnspo-chevron (tab cards) and .vnspo-card-toggle (SmartSEOCard etc.)
      $(this).find(".vnspo-chevron, .vnspo-card-toggle").toggleClass("rotated");
    }
  });

  // Theme toggle
  $(document).on("click", ".vnspo-theme-toggle", function () {
    var $wrap = $(".vnspo-wrap");
    var isDark = $wrap.attr("data-theme") === "dark";
    $wrap.attr("data-theme", isDark ? "" : "dark");
    $.post(vnspo_vars.ajax_url, {
      action: "vnspo_save_toggle",
      nonce: vnspo_vars.nonce,
      option: "admin_theme",
      value: isDark ? "0" : "1",
    });
  });

  // Show inline notices
  window.vnspo_show_notice = function (msg, type) {
    var cls =
      type === "success" ? "vnspo-notice-success" : "vnspo-notice-error";
    var $n = $(
      '<div class="vnspo-notice ' +
        cls +
        '" style="margin:16px 28px 0">' +
        msg +
        "</div>",
    );
    $(".vnspo-wrap").prepend($n);
    setTimeout(function () {
      $n.fadeOut(300, function () {
        $(this).remove();
      });
    }, 4000);
  };

  // ── Responsive Image Compression ─────────────────────────────────────────────

  var $responsiveStatus = $("#vnspo-responsive-status");
  var $progressBar = $("#vnspo-responsive-progress-bar");
  var $progressFill = $("#vnspo-responsive-progress-fill");
  var $progressText = $("#vnspo-responsive-progress-text");

  /**
   * Update status text and optionally show a spinner.
   */
  function responsiveStatus(msg, type) {
    var color = "#64748b";
    if (type === "success") color = "#16a34a";
    if (type === "error") color = "#dc2626";
    if (type === "info") color = "#2563eb";
    $responsiveStatus.css("color", color).text(msg);
  }

  /**
   * Pool the bulk status endpoint until complete.
   */
  function pollResponsiveStatus() {
    $.post(
      vnspo_vars.ajax_url,
      {
        action: "vnspo_responsive_status",
        security: vnspo_vars.responsive_nonce,
      },
      function (res) {
        if (!res.success) {
          responsiveStatus(
            "Polling error: " + ((res.data && res.data.message) || "unknown"),
            "error",
          );
          return;
        }
        var p = res.data;
        var pct =
          p.total > 0
            ? Math.round(((p.done + p.failed + p.skipped) / p.total) * 100)
            : 0;
        $progressFill.css("width", pct + "%");
        $progressText.text(
          p.done +
            "/" +
            p.total +
            " done" +
            (p.failed > 0 ? ", " + p.failed + " failed" : "") +
            (p.skipped > 0 ? ", " + p.skipped + " skipped" : ""),
        );

        if (!p.complete) {
          setTimeout(pollResponsiveStatus, 1500);
        } else {
          responsiveStatus(
            "Done! Compressed " + p.done + " images (" + pct + "%).",
            "success",
          );
          $progressBar.fadeOut(300);
        }
      },
      "json",
    );
  }

  // Scan library
  $(document).on("click", "#vnspo-responsive-scan", function () {
    var $btn = $(this).prop("disabled", true).text("Scanning\u2026");
    $.post(
      vnspo_vars.ajax_url,
      {
        action: "vnspo_responsive_scan",
        security: vnspo_vars.responsive_nonce,
      },
      function (res) {
        $btn
          .prop("disabled", false)
          .html(
            '<span class="dashicons dashicons-search" style="margin-top:2px"></span> Scan Library',
          );
        if (!res.success) {
          responsiveStatus(res.data.message || "Scan failed", "error");
          return;
        }
        responsiveStatus(
          "Found " +
            res.data.oversized +
            " oversized images out of " +
            res.data.total +
            " total.",
          res.data.oversized > 0 ? "info" : "success",
        );
      },
      "json",
    );
  });

  // Start bulk compression
  $(document).on("click", "#vnspo-responsive-bulk", function () {
    if (
      !window.confirm(
        "This will resize oversized images in your Media Library. Continue?",
      )
    )
      return;
    var $btn = $(this).prop("disabled", true).text("Compressing\u2026");
    responsiveStatus("Starting compression\u2026", "info");
    $progressFill.css("width", "0%");
    $progressBar.show();
    $.post(
      vnspo_vars.ajax_url,
      {
        action: "vnspo_responsive_bulk_start",
        security: vnspo_vars.responsive_nonce,
      },
      function (res) {
        $btn
          .prop("disabled", false)
          .html(
            '<span class="dashicons dashicons-image-crop" style="margin-top:2px"></span> Compress Oversized',
          );
        if (!res.success) {
          responsiveStatus(res.data.message || "Bulk start failed", "error");
          $progressBar.fadeOut(300);
          return;
        }
        responsiveStatus(res.data.message, "info");
        pollResponsiveStatus();
      },
      "json",
    );
  });

  // Reset compression data
  $(document).on("click", "#vnspo-responsive-reset", function () {
    if (
      !window.confirm(
        "Clear all responsive compression data? This cannot be undone.",
      )
    )
      return;
    var $btn = $(this).prop("disabled", true);
    $.post(
      vnspo_vars.ajax_url,
      {
        action: "vnspo_responsive_reset",
        security: vnspo_vars.responsive_nonce,
      },
      function (res) {
        $btn.prop("disabled", false);
        if (!res.success) {
          responsiveStatus(res.data.message || "Reset failed", "error");
          return;
        }
        responsiveStatus(res.data.message, "success");
        $progressBar.fadeOut(300);
        $progressFill.css("width", "0%");
      },
      "json",
    );
  });
})(jQuery);
