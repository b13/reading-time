import AjaxRequest from "@typo3/core/ajax/ajax-request.js";

/**
 * Wires up the "recalculate reading time" button rendered by
 * RecalculateButtonElement. Calls the backend AJAX route, then updates the
 * minutes field in place. When the page uses a manual value, the suggested
 * value is only applied after explicit confirmation.
 */
class ReadingTimeRecalculate {
  constructor() {
    document.querySelectorAll(".reading-time-field").forEach((field) => {
      const button = field.querySelector(".t3js-reading-time-recalculate");
      if (button) {
        button.addEventListener("click", () => this.recalculate(field));
      }
    });
  }

  async recalculate(field) {
    const button = field.querySelector(".t3js-reading-time-recalculate");
    const input = field.querySelector(".t3js-reading-time-value");
    const hidden = field.querySelector(".t3js-reading-time-hidden");
    const feedback = field.querySelector(".t3js-reading-time-feedback");
    const pageId = field.dataset.pageId;
    const languageId = field.dataset.languageId;
    const isManual = field.dataset.manual === "1";

    button.disabled = true;
    feedback.textContent = "…";

    try {
      const response = await new AjaxRequest(TYPO3.settings.ajaxUrls.reading_time_recalculate)
        .post({ pageId, languageId });
      const data = await response.resolve();

      if (!data.success) {
        feedback.textContent = data.message || "Recalculation failed.";
        return;
      }

      // The freshly computed value. On a manual page it is a suggestion the
      // editor must confirm before it replaces the manual value.
      const suggested = data.suggested;

      if (isManual) {
        const confirmed = window.confirm(
          `Overwrite the manual value with ${suggested} min?`
        );
        if (!confirmed) {
          feedback.textContent = `Suggestion: ${suggested} min (kept manual value)`;
          return;
        }
      }

      if (input) {
        input.value = suggested;
      }
      if (hidden) {
        hidden.value = suggested;
      }
      // The value is already shown in the field itself; no need to echo it.
      feedback.textContent = "";
    } catch (e) {
      feedback.textContent = "Recalculation failed.";
    } finally {
      button.disabled = false;
    }
  }
}

export default new ReadingTimeRecalculate();
