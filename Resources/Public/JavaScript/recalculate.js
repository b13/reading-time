import AjaxRequest from "@typo3/core/ajax/ajax-request.js";
import Modal from "@typo3/backend/modal.js";
import Severity from "@typo3/backend/severity.js";

/**
 * Wires up the "recalculate reading time" button rendered by
 * RecalculateButtonElement. Calls the backend AJAX route, then updates the
 * minutes, words and last-changed fields in place. On a page with a manual
 * value, the calculated value is only applied after the editor confirms it.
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

  label(key, ...values) {
    let text = TYPO3.lang?.[key] ?? key;
    values.forEach((value) => {
      text = text.replace("%s", String(value));
    });
    return text;
  }

  confirm(suggested) {
    return new Promise((resolve) => {
      const modal = Modal.confirm(
        this.label("readingTime.recalculate.confirm.title"),
        this.label("readingTime.recalculate.confirm.message", suggested),
        Severity.warning,
        [
          {
            text: this.label("readingTime.recalculate.confirm.cancel"),
            active: true,
            btnClass: "btn-default",
            name: "cancel",
          },
          {
            text: this.label("readingTime.recalculate.confirm.apply"),
            btnClass: "btn-warning",
            name: "apply",
          },
        ]
      );
      modal.addEventListener("button.clicked", (event) => {
        resolve(event.target.getAttribute("name") === "apply");
        Modal.dismiss();
      });
    });
  }

  async recalculate(field) {
    const button = field.querySelector(".t3js-reading-time-recalculate");
    const input = field.querySelector(".t3js-reading-time-value");
    const feedback = field.querySelector(".t3js-reading-time-feedback");
    const pageId = field.dataset.pageId;
    const languageId = field.dataset.languageId;
    const isManual = field.dataset.manual === "1";

    button.disabled = true;
    feedback.textContent = this.label("readingTime.recalculate.working");

    try {
      const response = await new AjaxRequest(TYPO3.settings.ajaxUrls.reading_time_recalculate)
        .post({ pageId, languageId });
      const data = await response.resolve();

      if (!data.success) {
        feedback.textContent = this.label("readingTime.recalculate.failed");
        return;
      }

      // The word count and the time of the last change are stored on every
      // calculation, manual or not, so the read-only fields show the fresh
      // values right away.
      const form = field.closest("form");
      const words = form?.querySelector('input[name$="[tx_readingtime_words]"]');
      if (words && data.words !== undefined) {
        words.value = data.words;
      }
      const calculatedAt = form?.querySelector('input[name$="[tx_readingtime_calculated_at]"]');
      if (calculatedAt && data.calculatedAt !== undefined) {
        calculatedAt.value = data.calculatedAt;
      }

      const suggested = data.suggested;
      if (isManual && suggested !== data.minutes) {
        if (!(await this.confirm(suggested))) {
          feedback.textContent = this.label("readingTime.recalculate.kept", suggested);
          return;
        }
      }

      if (input) {
        input.value = suggested;
        // Mark the form as changed so FormEngine saves the editable value.
        input.dispatchEvent(new Event("change", { bubbles: true }));
      }
      feedback.textContent = "";
    } catch (e) {
      feedback.textContent = this.label("readingTime.recalculate.failed");
    } finally {
      button.disabled = false;
    }
  }
}

export default new ReadingTimeRecalculate();
