(function () {
  "use strict";

  const URL_ENDPOINT = "/includes/change_photo";
  const MAX_SIDE = 800; // phone photos are shrunk to this before upload

  const holder = document.querySelector("[data-change-photo]");
  if (!holder) return;
  const pageImg = holder.querySelector("img");
  if (!pageImg) return;

  // ---- Eye button on the edge of the circle ----
  const target = pageImg.closest("a") || pageImg;
  const wrap = document.createElement("span");
  wrap.className = "cp-wrap";
  target.parentNode.insertBefore(wrap, target);
  wrap.appendChild(target);
  wrap.insertAdjacentHTML("beforeend",
    '<button type="button" class="cp-eye" aria-label="Change student photo">' +
    '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">' +
    '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg></button>');

  // ---- Popup ----
  const dialog = document.createElement("dialog");
  dialog.className = "cp-dialog";
  dialog.setAttribute("aria-labelledby", "cp-title");
  dialog.innerHTML = `
    <div class="cp-head">
      <h2 id="cp-title">Change student photo</h2>
      <button type="button" class="cp-close" aria-label="Close">&times;</button>
    </div>
    <img class="cp-preview" alt="Photo preview">
    <p class="cp-caption"></p>
    <input type="file" accept="image/*" hidden>
    <button type="button" class="cp-btn cp-outline cp-choose"></button>
    <fieldset class="cp-scope" hidden>
      <legend>Where should this photo be used?</legend>
      <label class="cp-option">
        <input type="radio" name="cp-scope" value="result_only">
        <span><b>This result only</b><small>The student’s profile photo stays the same.</small></span>
      </label>
      <label class="cp-option">
        <input type="radio" name="cp-scope" value="result_and_profile">
        <span><b>This result and student profile</b><small>Also becomes the student’s profile photo.</small></span>
      </label>
    </fieldset>
    <div class="cp-spinner" hidden></div>
    <p class="cp-status" role="status"></p>
    <button type="button" class="cp-btn cp-save">Save new photo</button>`;
  document.body.appendChild(dialog);

  const $ = (s) => dialog.querySelector(s);
  const preview = $(".cp-preview"), caption = $(".cp-caption"), fileInput = $("input[type=file]");
  const chooseBtn = $(".cp-choose"), saveBtn = $(".cp-save"), closeBtn = $(".cp-close");
  const scope = $(".cp-scope"), spinner = $(".cp-spinner"), status = $(".cp-status");

  let photo = null;     // resized Blob ready to upload
  let previewUrl = null;
  let busy = false;
  let pick = 0;         // ignores a slow resize that is no longer wanted
  let closeTimer = null;

  function say(text, type) {
    status.textContent = text;
    status.className = "cp-status" + (type ? " cp-" + type : "");
  }

  function markScope() {
    scope.querySelectorAll("label").forEach((l) =>
      l.classList.toggle("cp-on", l.querySelector("input").checked));
  }

  function setBusy(on) {
    busy = on;
    spinner.hidden = !on;
    saveBtn.disabled = on || !photo;
    chooseBtn.disabled = closeBtn.disabled = scope.disabled = on;
  }

  function reset() {
    clearTimeout(closeTimer);
    pick++;
    photo = null;
    if (previewUrl) URL.revokeObjectURL(previewUrl);
    previewUrl = null;
    fileInput.value = "";
    preview.src = pageImg.src;
    caption.textContent = "Current photo on this result";
    chooseBtn.textContent = "Choose from phone";
    scope.hidden = true;
    scope.querySelector("[value=result_only]").checked = true; // safest default
    markScope();
    say("");
    setBusy(false);
  }

  function shrink(file) {
    return new Promise((resolve, reject) => {
      const url = URL.createObjectURL(file);
      const img = new Image();
      img.onload = () => {
        const ratio = Math.min(1, MAX_SIDE / Math.max(img.width, img.height));
        const canvas = document.createElement("canvas");
        canvas.width = Math.round(img.width * ratio);
        canvas.height = Math.round(img.height * ratio);
        const ctx = canvas.getContext("2d");
        ctx.fillStyle = "#fff"; // transparent PNGs would otherwise turn black
        ctx.fillRect(0, 0, canvas.width, canvas.height);
        ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
        URL.revokeObjectURL(url);
        canvas.toBlob((b) => (b ? resolve(b) : reject()), "image/jpeg", 0.85);
      };
      img.onerror = () => { URL.revokeObjectURL(url); reject(); };
      img.src = url;
    });
  }

  async function onFile() {
    const file = fileInput.files[0];
    if (!file) return;
    const mine = ++pick;
    photo = null;
    saveBtn.disabled = true;
    say("Preparing photo…");
    try {
      const blob = await shrink(file);
      if (mine !== pick) return;
      photo = blob;
      if (previewUrl) URL.revokeObjectURL(previewUrl);
      previewUrl = URL.createObjectURL(blob);
      preview.src = previewUrl;
      caption.textContent = "New photo (not saved yet)";
      chooseBtn.textContent = "Choose a different photo";
      scope.hidden = false;
      saveBtn.disabled = false;
      say("");
    } catch (e) {
      if (mine !== pick) return;
      reset();
      say("That file could not be opened. Please choose a JPG or PNG photo.", "error");
    }
  }

  async function save() {
    if (!photo || busy) return;

    const data = new FormData();
    data.append("button_name", "change_photo");
    data.append("scope", scope.querySelector("input:checked").value);
    data.append("std_id", holder.dataset.stdId);
    data.append("std_class", holder.dataset.stdClass);
    data.append("term", holder.dataset.term);
    data.append("session", holder.dataset.session);
    data.append("photo", photo, "photo.jpg");

    setBusy(true);
    say("Uploading photo… Please keep this page open.");

    const abort = new AbortController();
    const timer = setTimeout(() => abort.abort(), 60000);

    try {
      // No Content-Type header: the browser sets it for FormData
      const res = await fetch(URL_ENDPOINT, {
        method: "POST", body: data, credentials: "same-origin", signal: abort.signal
      });
      const reply = await res.json();

      if (reply.status !== "success") {
        setBusy(false);
        say(reply.message || "The photo was not saved. Please try again.", "error");
        return;
      }

      if (reply.profile) {
        const fresh = "/" + reply.profile.replace(/^\/+/, "") + "?v=" + Date.now();
        pageImg.src = fresh;
        const link = pageImg.closest("a");
        if (link) link.href = fresh;
      }
      spinner.hidden = true;
      scope.hidden = true;
      chooseBtn.hidden = saveBtn.hidden = true;
      caption.textContent = "";
      say(reply.message || "Photo saved", "ok");
      busy = false;
      closeBtn.disabled = false;
      closeTimer = setTimeout(() => dialog.close(), 1500);
    } catch (e) {
      setBusy(false);
      say("No clear reply from the server. Reload the page to check the photo before trying again.", "error");
    } finally {
      clearTimeout(timer);
    }
  }

  wrap.querySelector(".cp-eye").addEventListener("click", () => {
    reset();
    chooseBtn.hidden = saveBtn.hidden = false;
    dialog.showModal();
  });
  chooseBtn.addEventListener("click", () => fileInput.click());
  fileInput.addEventListener("change", onFile);
  scope.addEventListener("change", markScope);
  saveBtn.addEventListener("click", save);
  closeBtn.addEventListener("click", () => dialog.close());

  // Keep the popup open while uploading
  dialog.addEventListener("cancel", (e) => { if (busy) e.preventDefault(); });
  dialog.addEventListener("close", () => { if (busy) dialog.showModal(); });
  window.addEventListener("beforeunload", (e) => {
    if (busy) { e.preventDefault(); e.returnValue = ""; }
  });
})();
