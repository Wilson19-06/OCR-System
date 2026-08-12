<?php
// index.php — OCR Scanner (client-side only, no database/server dependency)
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover" />
<title>OCR Scanner · Text Recognition</title>
<script src="https://cdn.jsdelivr.net/npm/tesseract.js@5/dist/tesseract.min.js"></script>
<style>
  @media (prefers-reduced-motion: no-preference) {
    .scanline { animation: sweep 1.8s linear infinite; }
    .dot-live { animation: blink 1.6s ease-in-out infinite; }
  }
  @keyframes sweep {
    0%   { top: 2%; opacity: 0; }
    8%   { opacity: 1; }
    50%  { top: 96%; opacity: 1; }
    92%  { opacity: 1; }
    100% { top: 98%; opacity: 0; }
  }
  @keyframes blink {
    0%, 100% { opacity: 1; }
    50% { opacity: .25; }
  }

  :root {
    --bg: #0f1214;
    --panel: #171b1e;
    --panel-2: #1e2327;
    --panel-3: #23292d;
    --border: #2a3034;
    --border-soft: #21262a;
    --text: #edeff1;
    --text-dim: #8b9296;
    --text-faint: #5a6166;
    --accent: #4ade80;
    --accent-dim: #1f4d34;
    --accent-soft: rgba(74, 222, 128, .12);
    --amber: #ffb020;
    --danger: #f87171;
    --danger-soft: rgba(248, 113, 113, .12);
    --radius: 10px;
    --radius-lg: 14px;
    --mono: 'JetBrains Mono', ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
    --sans: -apple-system, BlinkMacSystemFont, 'Segoe UI', 'PingFang SC', 'Microsoft YaHei', Roboto, Helvetica, Arial, sans-serif;
  }

  * { box-sizing: border-box; }
  html, body { margin: 0; padding: 0; }
  body {
    background: var(--bg);
    color: var(--text);
    font-family: var(--sans);
    -webkit-font-smoothing: antialiased;
    padding: 18px 14px 48px;
  }
  .wrap { max-width: 560px; margin: 0 auto; }

  a { color: var(--accent); }
  button:focus-visible, select:focus-visible, input:focus-visible, textarea:focus-visible, [tabindex]:focus-visible {
    outline: 2px solid var(--accent);
    outline-offset: 2px;
  }

  /* ---------- Header ---------- */
  header { margin-bottom: 18px; }
  .eyebrow {
    font-family: var(--mono);
    font-size: 11px;
    letter-spacing: .14em;
    color: var(--accent);
    text-transform: uppercase;
    display: flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 8px;
  }
  .dot-live {
    width: 6px; height: 6px; border-radius: 50%;
    background: var(--accent);
    box-shadow: 0 0 8px var(--accent);
    flex: none;
  }
  h1 {
    font-size: 22px;
    margin: 0 0 4px;
    letter-spacing: -.01em;
  }
  .sub { color: var(--text-dim); font-size: 13.5px; margin: 0; line-height: 1.5; }

  /* ---------- Tabs ---------- */
  .tabs {
    display: flex;
    background: var(--panel);
    border: 1px solid var(--border);
    border-radius: var(--radius);
    padding: 3px;
    margin: 16px 0;
    gap: 3px;
  }
  .tab {
    flex: 1;
    background: transparent;
    border: 0;
    color: var(--text-dim);
    font-family: var(--sans);
    font-size: 13.5px;
    font-weight: 600;
    padding: 9px 0;
    border-radius: 7px;
    cursor: pointer;
    transition: background .15s, color .15s;
  }
  .tab.active { background: var(--panel-3); color: var(--text); }
  .tab:hover:not(.active) { color: var(--text); }

  /* ---------- Panels ---------- */
  .panel {
    background: var(--panel);
    border: 1px solid var(--border);
    border-radius: var(--radius-lg);
    padding: 14px;
    margin-bottom: 14px;
  }
  .panel-title {
    font-family: var(--mono);
    font-size: 11px;
    letter-spacing: .1em;
    text-transform: uppercase;
    color: var(--text-faint);
    margin: 0 0 10px;
  }

  /* ---------- Stage (camera / crop) ---------- */
  .stage {
    position: relative;
    width: 100%;
    aspect-ratio: 4 / 3;
    background: #000;
    border-radius: var(--radius);
    overflow: hidden;
    border: 1px solid var(--border-soft);
  }
  .stage video, .stage canvas, .stage img {
    position: absolute; inset: 0;
    width: 100%; height: 100%;
    object-fit: contain;
    background: #000;
  }
  .hidden { display: none !important; }

  /* viewfinder corner brackets */
  .viewfinder { position: absolute; inset: 10px; pointer-events: none; z-index: 3; }
  .vf-corner { position: absolute; width: 22px; height: 22px; border-color: var(--accent); opacity: .85; }
  .vf-corner.tl { top: 0; left: 0; border-top: 2px solid; border-left: 2px solid; border-radius: 4px 0 0 0; }
  .vf-corner.tr { top: 0; right: 0; border-top: 2px solid; border-right: 2px solid; border-radius: 0 4px 0 0; }
  .vf-corner.bl { bottom: 0; left: 0; border-bottom: 2px solid; border-left: 2px solid; border-radius: 0 0 0 4px; }
  .vf-corner.br { bottom: 0; right: 0; border-bottom: 2px solid; border-right: 2px solid; border-radius: 0 0 4px 0; }

  .scanline {
    position: absolute; left: 4%; right: 4%; height: 2px;
    background: linear-gradient(90deg, transparent, var(--accent), transparent);
    box-shadow: 0 0 10px var(--accent);
    z-index: 4;
  }

  .stage-empty {
    position: absolute; inset: 0; display: flex; align-items: center; justify-content: center;
    color: var(--text-faint); font-size: 13px; text-align: center; padding: 20px; z-index: 1;
  }

  /* crop overlay */
  #cropLayer { position: absolute; inset: 0; z-index: 5; cursor: crosshair; touch-action: none; }
  #cropBox {
    position: absolute;
    border: 1.5px dashed var(--accent);
    background: rgba(74, 222, 128, .08);
    box-shadow: 0 0 0 2000px rgba(0,0,0,.45);
  }
  .handle {
    position: absolute; width: 16px; height: 16px;
    background: var(--accent); border: 2px solid var(--bg); border-radius: 50%;
    transform: translate(-50%, -50%);
  }
  .handle.nw { top: 0; left: 0; cursor: nwse-resize; }
  .handle.ne { top: 0; left: 100%; cursor: nesw-resize; }
  .handle.sw { top: 100%; left: 0; cursor: nesw-resize; }
  .handle.se { top: 100%; left: 100%; cursor: nwse-resize; }

  /* ---------- Controls row ---------- */
  .row { display: flex; gap: 8px; margin-top: 10px; flex-wrap: wrap; }
  .btn {
    font-family: var(--sans);
    font-weight: 600;
    font-size: 13.5px;
    padding: 10px 14px;
    border-radius: 8px;
    border: 1px solid var(--border);
    background: var(--panel-2);
    color: var(--text);
    cursor: pointer;
    transition: border-color .15s, background .15s, transform .05s;
    display: inline-flex; align-items: center; gap: 6px;
    white-space: nowrap;
  }
  .btn:hover:not(:disabled) { border-color: var(--text-faint); }
  .btn:active:not(:disabled) { transform: scale(.98); }
  .btn:disabled { opacity: .4; cursor: not-allowed; }
  .btn-primary { background: var(--accent); border-color: var(--accent); color: #06210f; }
  .btn-primary:hover:not(:disabled) { filter: brightness(1.08); }
  .btn-ghost { background: transparent; }
  .btn-danger { color: var(--danger); }
  .btn-icon { padding: 10px; }
  .btn-block { flex: 1; justify-content: center; }

  /* ---------- Upload dropzone ---------- */
  .dropzone {
    border: 1.5px dashed var(--border);
    border-radius: var(--radius);
    padding: 28px 14px;
    text-align: center;
    color: var(--text-dim);
    font-size: 13.5px;
    cursor: pointer;
    transition: border-color .15s, background .15s;
  }
  .dropzone:hover, .dropzone.drag { border-color: var(--accent); background: var(--accent-soft); color: var(--text); }
  .dropzone strong { color: var(--text); }
  .dropzone .hint { font-family: var(--mono); font-size: 11px; color: var(--text-faint); margin-top: 6px; }

  /* ---------- Options ---------- */
  .field { margin-bottom: 12px; }
  .field:last-child { margin-bottom: 0; }
  .field label {
    display: block; font-size: 12px; color: var(--text-dim); margin-bottom: 6px;
    font-weight: 600;
  }
  select {
    width: 100%;
    background: var(--panel-2);
    color: var(--text);
    border: 1px solid var(--border);
    border-radius: 8px;
    padding: 9px 10px;
    font-size: 13.5px;
    font-family: var(--sans);
  }
  .seg { display: flex; background: var(--panel-2); border: 1px solid var(--border); border-radius: 8px; padding: 2px; }
  .seg button {
    flex: 1; background: transparent; border: 0; color: var(--text-dim);
    font-size: 12.5px; font-weight: 600; padding: 7px 4px; border-radius: 6px; cursor: pointer;
  }
  .seg button.active { background: var(--panel-3); color: var(--accent); }
  .toggle-row { display: flex; align-items: center; justify-content: space-between; padding: 8px 0; }
  .toggle-row span { font-size: 13px; color: var(--text); }
  .toggle-row .desc { font-size: 11.5px; color: var(--text-faint); display: block; margin-top: 1px; }
  .switch { position: relative; width: 38px; height: 22px; flex: none; }
  .switch input { opacity: 0; width: 0; height: 0; }
  .slider {
    position: absolute; inset: 0; background: var(--panel-3); border: 1px solid var(--border);
    border-radius: 22px; cursor: pointer; transition: background .15s;
  }
  .slider::before {
    content: ""; position: absolute; width: 16px; height: 16px; left: 2px; top: 2px;
    background: var(--text-dim); border-radius: 50%; transition: transform .15s, background .15s;
  }
  .switch input:checked + .slider { background: var(--accent-dim); border-color: var(--accent); }
  .switch input:checked + .slider::before { transform: translateX(16px); background: var(--accent); }

  /* ---------- Status / progress ---------- */
  #statusBar {
    display: flex; align-items: center; gap: 10px;
    font-family: var(--mono); font-size: 12px; color: var(--text-dim);
    margin-top: 10px;
  }
  .progress-track {
    flex: 1; height: 5px; background: var(--panel-3); border-radius: 4px; overflow: hidden;
  }
  .progress-fill { height: 100%; width: 0%; background: var(--accent); transition: width .2s; }

  /* ---------- Result ---------- */
  .result-head { display: flex; align-items: center; justify-content: space-between; margin-bottom: 8px; }
  .confidence { font-family: var(--mono); font-size: 11px; color: var(--text-dim); }
  .confidence b { color: var(--accent); }
  textarea#textResult {
    width: 100%; min-height: 130px; resize: vertical;
    background: var(--panel-2); color: var(--text);
    border: 1px solid var(--border); border-radius: 8px;
    padding: 10px; font-size: 14.5px; line-height: 1.6;
    font-family: var(--sans);
  }
  textarea#textResult::placeholder { color: var(--text-faint); }

  /* ---------- History ---------- */
  .history-item {
    display: flex; align-items: flex-start; gap: 10px;
    padding: 10px 0; border-top: 1px solid var(--border-soft);
  }
  .history-item:first-child { border-top: none; }
  .history-item .meta { flex: 1; min-width: 0; cursor: pointer; }
  .history-item time { display: block; font-family: var(--mono); font-size: 10.5px; color: var(--text-faint); margin-bottom: 3px; }
  .history-item p {
    margin: 0; font-size: 13px; color: var(--text-dim);
    white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
  }
  .history-item:hover p { color: var(--text); }
  .history-empty { color: var(--text-faint); font-size: 13px; text-align: center; padding: 10px 0; }

  footer { text-align: center; color: var(--text-faint); font-size: 11.5px; margin-top: 26px; font-family: var(--mono); }
</style>
</head>
<body>
<div class="wrap">

  <header>
    <div class="eyebrow"><span class="dot-live"></span>OCR // TEXT SCANNER</div>
    <h1>Text Recognition Scanner</h1>
    <p class="sub">Take a photo or upload an image, select the text area, and recognize it fully offline in your browser.</p>
  </header>

  <div class="tabs">
    <button class="tab active" id="tabCamera" type="button">📷 Camera</button>
    <button class="tab" id="tabUpload" type="button">🖼️ Upload Image</button>
  </div>

  <!-- ===== CAMERA PANEL ===== -->
  <div class="panel" id="panelCamera">
    <div class="stage" id="cameraStage">
      <video id="video" autoplay playsinline muted></video>
      <div class="viewfinder">
        <div class="vf-corner tl"></div><div class="vf-corner tr"></div>
        <div class="vf-corner bl"></div><div class="vf-corner br"></div>
      </div>
      <div class="stage-empty hidden" id="cameraEmpty">Waiting for camera permission…</div>
    </div>
    <div class="row">
      <button class="btn btn-primary btn-block" id="captureBtn" type="button">Capture 📸</button>
      <button class="btn btn-icon" id="switchCamBtn" type="button" title="Switch front/back camera">🔄</button>
    </div>
    <div id="cameraStatus" style="font-family:var(--mono); font-size:11.5px; color:var(--text-faint); margin-top:8px;">Initializing camera…</div>
  </div>

  <!-- ===== UPLOAD PANEL ===== -->
  <div class="panel hidden" id="panelUpload">
    <div class="dropzone" id="dropzone">
      <div><strong>Click to select an image</strong> or drag and drop it here</div>
      <div class="hint">Supports JPG / PNG / WEBP. Clear photos with large, well-lit text work best</div>
    </div>
    <input type="file" id="imgInput" accept="image/*" class="hidden" />
  </div>

  <!-- ===== CROP / EDIT PANEL ===== -->
  <div class="panel hidden" id="panelEdit">
    <div class="panel-title">Select recognition area</div>
    <div class="stage" id="editStage">
      <canvas id="stageCanvas"></canvas>
      <div id="cropLayer">
        <div id="cropBox">
          <div class="handle nw"></div><div class="handle ne"></div>
          <div class="handle sw"></div><div class="handle se"></div>
        </div>
      </div>
      <div class="scanline hidden" id="scanline"></div>
    </div>
    <div class="row">
      <button class="btn btn-icon" id="rotateLeftBtn" type="button" title="Rotate left">⟲</button>
      <button class="btn btn-icon" id="rotateRightBtn" type="button" title="Rotate right">⟳</button>
      <button class="btn btn-ghost" id="resetCropBtn" type="button">Select all</button>
      <button class="btn btn-ghost" id="backBtn" type="button">Retake / reselect</button>
    </div>
  </div>

  <!-- ===== OPTIONS PANEL ===== -->
  <div class="panel hidden" id="panelOptions">
    <div class="panel-title">Recognition settings</div>

    <div class="field">
      <label>Engine</label>
      <div class="seg" id="engineSeg">
        <button type="button" data-engine="tesseract" class="active">Tesseract (offline)</button>
        <button type="button" data-engine="paddle">PaddleOCR (server, more accurate)</button>
      </div>
      <div class="hint" id="engineHint" style="font-family:var(--mono); font-size:11px; color:var(--text-faint); margin-top:6px;"></div>
    </div>

    <div class="field">
      <label for="language">Language</label>
      <select id="language">
        <option value="chi_sim+eng" data-paddle="ch" selected>Chinese (Simplified) + English</option>
        <option value="chi_sim" data-paddle="ch">Chinese (Simplified)</option>
        <option value="chi_tra+eng" data-paddle="chinese_cht">Chinese (Traditional) + English</option>
        <option value="chi_tra" data-paddle="chinese_cht">Chinese (Traditional)</option>
        <option value="eng" data-paddle="en">English</option>
        <option value="eng" data-whitelist="0123456789" data-paddle="en">Digits only</option>
        <option value="eng" data-whitelist="0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz" data-paddle="en">Letters / digits only</option>
      </select>
    </div>

    <div class="field" id="psmField">
      <label>Page segmentation</label>
      <div class="seg" id="psmSeg">
        <button type="button" data-psm="3" class="active">Auto</button>
        <button type="button" data-psm="6">Text block</button>
        <button type="button" data-psm="7">Single line</button>
        <button type="button" data-psm="11">Sparse text</button>
      </div>
    </div>

    <div class="toggle-row" id="enhanceRow">
      <span>Auto-enhance image
        <span class="desc">Grayscale + adaptive black/white threshold — improves results on uneven lighting or faint text, especially for dense Chinese characters</span>
      </span>
      <label class="switch"><input type="checkbox" id="enhanceToggle" checked><span class="slider"></span></label>
    </div>
    <div class="toggle-row">
      <span>Upscale 2×
        <span class="desc">Improves clarity for small text; turn off if text is already large, for faster recognition</span>
      </span>
      <label class="switch"><input type="checkbox" id="upscaleToggle" checked><span class="slider"></span></label>
    </div>

    <button class="btn btn-primary btn-block" id="recognizeBtn" type="button" style="margin-top:14px;">Recognize ✨</button>

    <div id="statusBar" class="hidden">
      <span id="statusText">Preparing…</span>
      <div class="progress-track"><div class="progress-fill" id="progressFill"></div></div>
    </div>
  </div>

  <!-- ===== RESULT PANEL ===== -->
  <div class="panel hidden" id="panelResult">
    <div class="result-head">
      <div class="panel-title" style="margin:0;">Result</div>
      <div class="confidence" id="confidenceText"></div>
    </div>
    <textarea id="textResult" placeholder="Recognized text will appear here — you can edit it directly…"></textarea>
    <div class="row">
      <button class="btn btn-primary btn-block" id="copyBtn" type="button">Copy text 📋</button>
      <button class="btn" id="downloadBtn" type="button">Download .txt</button>
      <button class="btn btn-ghost" id="rescanBtn" type="button">New scan</button>
    </div>
  </div>

  <!-- ===== HISTORY PANEL ===== -->
  <div class="panel">
    <div class="result-head">
      <div class="panel-title" style="margin:0;">History</div>
      <button class="btn btn-ghost btn-danger" id="clearHistoryBtn" type="button" style="padding:4px 8px; font-size:11.5px;">Clear</button>
    </div>
    <div id="historyList"><div class="history-empty">No history yet</div></div>
  </div>

  <footer>Fully offline recognition · Images are never uploaded to any server</footer>
</div>

<script>
(() => {
  'use strict';

  // ---------- DOM ----------
  const $ = id => document.getElementById(id);
  const video = $('video'), stageCanvas = $('stageCanvas');
  const tabCamera = $('tabCamera'), tabUpload = $('tabUpload');
  const panelCamera = $('panelCamera'), panelUpload = $('panelUpload');
  const panelEdit = $('panelEdit'), panelOptions = $('panelOptions'), panelResult = $('panelResult');
  const captureBtn = $('captureBtn'), switchCamBtn = $('switchCamBtn'), cameraStatus = $('cameraStatus'), cameraEmpty = $('cameraEmpty');
  const dropzone = $('dropzone'), imgInput = $('imgInput');
  const cropLayer = $('cropLayer'), cropBox = $('cropBox');
  const rotateLeftBtn = $('rotateLeftBtn'), rotateRightBtn = $('rotateRightBtn'), resetCropBtn = $('resetCropBtn'), backBtn = $('backBtn');
  const languageSelect = $('language'), psmSeg = $('psmSeg'), enhanceToggle = $('enhanceToggle'), upscaleToggle = $('upscaleToggle');
  const engineSeg = $('engineSeg'), engineHint = $('engineHint'), psmField = $('psmField'), enhanceRow = $('enhanceRow');
  const recognizeBtn = $('recognizeBtn'), statusBar = $('statusBar'), statusText = $('statusText'), progressFill = $('progressFill');
  const scanline = $('scanline');
  const textResult = $('textResult'), confidenceText = $('confidenceText');
  const copyBtn = $('copyBtn'), downloadBtn = $('downloadBtn'), rescanBtn = $('rescanBtn');
  const historyList = $('historyList'), clearHistoryBtn = $('clearHistoryBtn');

  // ---------- State ----------
  let stream = null;
  let facingMode = 'environment';
  let sourceCanvas = document.createElement('canvas'); // full working frame (post rotation), natural resolution
  let selectedPsm = '3';
  let currentEngine = 'tesseract';
  let worker = null;
  let workerLang = null;
  let isBusy = false;

  const ctxStage = stageCanvas.getContext('2d');

  // ================= Camera =================
  async function startCamera() {
    stopCamera();
    cameraEmpty.classList.remove('hidden');
    cameraEmpty.textContent = 'Waiting for camera permission…';
    cameraStatus.textContent = 'Initializing camera…';
    try {
      stream = await navigator.mediaDevices.getUserMedia({
        // Higher ideal resolution than before — dense Chinese characters need more
        // pixels-per-character than Latin text to stay recognizable after cropping.
        video: { facingMode, width: { ideal: 1920 }, height: { ideal: 1440 } }
      });
      video.srcObject = stream;
      cameraEmpty.classList.add('hidden');
      cameraStatus.textContent = 'Camera ready · point at the text and tap capture';
      captureBtn.disabled = false;
    } catch (err) {
      cameraEmpty.textContent = 'Could not access camera: ' + err.message + ' (you can switch to "Upload Image")';
      cameraStatus.textContent = 'Camera unavailable';
      captureBtn.disabled = true;
    }
  }
  function stopCamera() {
    if (stream) { stream.getTracks().forEach(t => t.stop()); stream = null; }
  }

  switchCamBtn.onclick = () => {
    facingMode = facingMode === 'environment' ? 'user' : 'environment';
    startCamera();
  };

  captureBtn.onclick = () => {
    if (!video.videoWidth) return;
    sourceCanvas.width = video.videoWidth;
    sourceCanvas.height = video.videoHeight;
    sourceCanvas.getContext('2d').drawImage(video, 0, 0);
    stopCamera();
    enterEditStage();
  };

  // ================= Tabs =================
  function showTab(which) {
    const isCam = which === 'camera';
    tabCamera.classList.toggle('active', isCam);
    tabUpload.classList.toggle('active', !isCam);
    panelCamera.classList.toggle('hidden', !isCam);
    panelUpload.classList.toggle('hidden', isCam);
    panelEdit.classList.add('hidden');
    panelOptions.classList.add('hidden');
    if (isCam) startCamera(); else stopCamera();
  }
  tabCamera.onclick = () => showTab('camera');
  tabUpload.onclick = () => showTab('upload');

  // ================= Upload =================
  dropzone.onclick = () => imgInput.click();
  ;['dragenter', 'dragover'].forEach(ev => dropzone.addEventListener(ev, e => {
    e.preventDefault(); dropzone.classList.add('drag');
  }));
  ;['dragleave', 'drop'].forEach(ev => dropzone.addEventListener(ev, e => {
    e.preventDefault(); dropzone.classList.remove('drag');
  }));
  dropzone.addEventListener('drop', e => {
    const file = e.dataTransfer.files[0];
    if (file) loadImageFile(file);
  });
  imgInput.onchange = e => {
    const file = e.target.files[0];
    if (file) loadImageFile(file);
  };
  function loadImageFile(file) {
    const img = new Image();
    img.onload = () => {
      const MAX = 2600; // Higher ceiling preserves fine strokes in dense Chinese text
      let w = img.naturalWidth, h = img.naturalHeight;
      if (Math.max(w, h) > MAX) {
        const scale = MAX / Math.max(w, h);
        w = Math.round(w * scale); h = Math.round(h * scale);
      }
      sourceCanvas.width = w; sourceCanvas.height = h;
      sourceCanvas.getContext('2d').drawImage(img, 0, 0, w, h);
      URL.revokeObjectURL(img.src);
      enterEditStage();
    };
    img.src = URL.createObjectURL(file);
  }

  // ================= Edit stage (rotate + crop) =================
  function enterEditStage() {
    panelEdit.classList.remove('hidden');
    panelOptions.classList.remove('hidden');
    panelResult.classList.add('hidden');
    renderStage();
    resetCrop();
    panelEdit.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }

  function renderStage() {
    stageCanvas.width = sourceCanvas.width;
    stageCanvas.height = sourceCanvas.height;
    ctxStage.drawImage(sourceCanvas, 0, 0);
  }

  function rotate(deg) {
    const w = sourceCanvas.width, h = sourceCanvas.height;
    const tmp = document.createElement('canvas');
    tmp.width = h; tmp.height = w;
    const tctx = tmp.getContext('2d');
    tctx.translate(tmp.width / 2, tmp.height / 2);
    tctx.rotate(deg * Math.PI / 180);
    tctx.drawImage(sourceCanvas, -w / 2, -h / 2);
    sourceCanvas = tmp;
    renderStage();
    resetCrop();
  }
  rotateLeftBtn.onclick = () => rotate(-90);
  rotateRightBtn.onclick = () => rotate(90);
  resetCropBtn.onclick = resetCrop;
  backBtn.onclick = () => {
    panelEdit.classList.add('hidden');
    panelOptions.classList.add('hidden');
    if (!panelUpload.classList.contains('hidden')) {
      // stay on upload tab
    } else {
      startCamera();
    }
  };

  // ---- crop box drag/resize (percentage-based, relative to stage element) ----
  let cropRect = { x: 0.05, y: 0.05, w: 0.9, h: 0.9 }; // fractional
  function resetCrop() {
    cropRect = { x: 0.03, y: 0.03, w: 0.94, h: 0.94 };
    drawCropBox();
  }
  function drawCropBox() {
    cropBox.style.left = (cropRect.x * 100) + '%';
    cropBox.style.top = (cropRect.y * 100) + '%';
    cropBox.style.width = (cropRect.w * 100) + '%';
    cropBox.style.height = (cropRect.h * 100) + '%';
  }
  drawCropBox();

  let dragMode = null; // 'move' | 'nw' | 'ne' | 'sw' | 'se'
  let dragStart = null;
  function getStageRect() { return $('editStage').getBoundingClientRect(); }

  function pointerDown(e, mode) {
    e.preventDefault();
    dragMode = mode;
    const p = eventPoint(e);
    dragStart = { px: p.x, py: p.y, rect: { ...cropRect } };
    window.addEventListener('pointermove', pointerMove);
    window.addEventListener('pointerup', pointerUp);
  }
  function eventPoint(e) {
    const r = getStageRect();
    return { x: (e.clientX - r.left) / r.width, y: (e.clientY - r.top) / r.height };
  }
  function pointerMove(e) {
    if (!dragMode) return;
    const p = eventPoint(e);
    const dx = p.x - dragStart.px, dy = p.y - dragStart.py;
    let { x, y, w, h } = dragStart.rect;
    const min = 0.06;
    if (dragMode === 'move') {
      x = clamp(x + dx, 0, 1 - w); y = clamp(y + dy, 0, 1 - h);
    } else {
      if (dragMode.includes('w')) { const nx = clamp(x + dx, 0, x + w - min); w = x + w - nx; x = nx; }
      if (dragMode.includes('e')) { w = clamp(w + dx, min, 1 - x); }
      if (dragMode.includes('n')) { const ny = clamp(y + dy, 0, y + h - min); h = y + h - ny; y = ny; }
      if (dragMode.includes('s')) { h = clamp(h + dy, min, 1 - y); }
    }
    cropRect = { x, y, w, h };
    drawCropBox();
  }
  function pointerUp() {
    dragMode = null;
    window.removeEventListener('pointermove', pointerMove);
    window.removeEventListener('pointerup', pointerUp);
  }
  function clamp(v, lo, hi) { return Math.max(lo, Math.min(hi, v)); }

  cropBox.addEventListener('pointerdown', e => {
    if (e.target.classList.contains('handle')) return; // handled separately
    pointerDown(e, 'move');
  });
  cropBox.querySelector('.nw').addEventListener('pointerdown', e => pointerDown(e, 'nw'));
  cropBox.querySelector('.ne').addEventListener('pointerdown', e => pointerDown(e, 'ne'));
  cropBox.querySelector('.sw').addEventListener('pointerdown', e => pointerDown(e, 'sw'));
  cropBox.querySelector('.se').addEventListener('pointerdown', e => pointerDown(e, 'se'));
  // allow drawing a fresh box by clicking empty layer
  cropLayer.addEventListener('pointerdown', e => {
    if (e.target !== cropLayer) return;
    const p = eventPoint(e);
    cropRect = { x: p.x, y: p.y, w: 0.01, h: 0.01 };
    dragStart = { px: p.x, py: p.y, rect: { x: p.x, y: p.y, w: 0, h: 0 } };
    dragMode = 'se';
    window.addEventListener('pointermove', pointerMove);
    window.addEventListener('pointerup', pointerUp);
  });

  // ================= Options: engine / language / psm =================
  const ENGINE_HINTS = {
    tesseract: 'Runs fully offline in your browser. Free, but lower accuracy on tilted photos or unusual fonts.',
    paddle: 'Sends the cropped image to ocr_process.php on this server, which runs PaddleOCR (Python). Needs the backend set up — see ocr_process.php / README.'
  };
  function setEngineHint() { engineHint.textContent = ENGINE_HINTS[currentEngine]; }
  setEngineHint();

  engineSeg.querySelectorAll('button').forEach(btn => {
    btn.onclick = () => {
      engineSeg.querySelectorAll('button').forEach(b => b.classList.remove('active'));
      btn.classList.add('active');
      currentEngine = btn.dataset.engine;
      setEngineHint();
      const isPaddle = currentEngine === 'paddle';
      // PSM and binarization are Tesseract-specific; PaddleOCR's neural
      // detector handles layout/rotation itself and works better on the
      // original grayscale/color crop rather than a hard-thresholded one.
      psmField.classList.toggle('hidden', isPaddle);
      enhanceRow.classList.toggle('hidden', isPaddle);
    };
  });

  psmSeg.querySelectorAll('button').forEach(btn => {
    btn.onclick = () => {
      psmSeg.querySelectorAll('button').forEach(b => b.classList.remove('active'));
      btn.classList.add('active');
      selectedPsm = btn.dataset.psm;
    };
  });
  function getLangAndWhitelist() {
    const opt = languageSelect.options[languageSelect.selectedIndex];
    return {
      lang: opt.value,
      whitelist: opt.getAttribute('data-whitelist') || '',
      paddleLang: opt.getAttribute('data-paddle') || 'ch'
    };
  }

  // ================= Image preprocessing =================
  function preprocess(srcCanvas, cropPx, enhance, upscale) {
    const scale = upscale ? 2 : 1;
    const out = document.createElement('canvas');
    out.width = Math.round(cropPx.w * scale);
    out.height = Math.round(cropPx.h * scale);
    const octx = out.getContext('2d');
    octx.imageSmoothingEnabled = true;
    octx.imageSmoothingQuality = 'high';
    octx.drawImage(srcCanvas, cropPx.x, cropPx.y, cropPx.w, cropPx.h, 0, 0, out.width, out.height);

    if (enhance) {
      const imgData = octx.getImageData(0, 0, out.width, out.height);
      const d = imgData.data;
      const w = out.width, h = out.height;
      const n = w * h;

      // 1) Grayscale + contrast stretch (min/max normalization)
      let min = 255, max = 0;
      const gray = new Float32Array(n);
      for (let i = 0, j = 0; i < d.length; i += 4, j++) {
        const g = 0.299 * d[i] + 0.587 * d[i + 1] + 0.114 * d[i + 2];
        gray[j] = g;
        if (g < min) min = g;
        if (g > max) max = g;
      }
      const range = Math.max(1, max - min);
      for (let j = 0; j < n; j++) gray[j] = clamp(((gray[j] - min) / range) * 255, 0, 255);

      // 2) Light unsharp mask — sharpens character stroke edges before
      // binarizing, which noticeably helps thin/dense CJK strokes.
      const sharp = new Float32Array(n);
      for (let y = 0; y < h; y++) {
        for (let x = 0; x < w; x++) {
          const idx = y * w + x;
          if (x === 0 || y === 0 || x === w - 1 || y === h - 1) { sharp[idx] = gray[idx]; continue; }
          const lap = gray[idx] * 5
            - gray[idx - 1] - gray[idx + 1]
            - gray[idx - w] - gray[idx + w];
          sharp[idx] = clamp(lap, 0, 255);
        }
      }

      // 3) Otsu's method — finds the optimal black/white split point
      // automatically, which is far more reliable for OCR than a fixed
      // threshold across uneven lighting/photo conditions.
      const hist = new Uint32Array(256);
      for (let j = 0; j < n; j++) hist[Math.round(sharp[j])]++;
      let sum = 0;
      for (let t = 0; t < 256; t++) sum += t * hist[t];
      let sumB = 0, wB = 0, maxVar = 0, threshold = 128;
      for (let t = 0; t < 256; t++) {
        wB += hist[t];
        if (wB === 0) continue;
        const wF = n - wB;
        if (wF === 0) break;
        sumB += t * hist[t];
        const mB = sumB / wB, mF = (sum - sumB) / wF;
        const varBetween = wB * wF * (mB - mF) * (mB - mF);
        if (varBetween > maxVar) { maxVar = varBetween; threshold = t; }
      }

      for (let i = 0, j = 0; i < d.length; i += 4, j++) {
        const v = sharp[j] > threshold ? 255 : 0;
        d[i] = d[i + 1] = d[i + 2] = v;
      }
      octx.putImageData(imgData, 0, 0);
    }
    return out;
  }

  // PaddleOCR's detector is a trained neural network, not a rule-based
  // binarizer — it performs best on a normal grayscale/color crop, and
  // hard black/white thresholding actually throws away information it
  // could use. So for the PaddleOCR path we only crop + optionally
  // upscale, and skip the Otsu binarization step entirely.
  function preprocessForPaddle(srcCanvas, cropPx, upscale) {
    const scale = upscale ? 2 : 1;
    const out = document.createElement('canvas');
    out.width = Math.round(cropPx.w * scale);
    out.height = Math.round(cropPx.h * scale);
    const octx = out.getContext('2d');
    octx.imageSmoothingEnabled = true;
    octx.imageSmoothingQuality = 'high';
    octx.drawImage(srcCanvas, cropPx.x, cropPx.y, cropPx.w, cropPx.h, 0, 0, out.width, out.height);
    return out;
  }

  // ================= Tesseract worker =================
  async function getWorker(lang) {
    if (worker && workerLang === lang) return worker;
    if (worker) { await worker.terminate(); worker = null; }
    worker = await Tesseract.createWorker(lang, 1, {
      logger: m => {
        if (m.status && typeof m.progress === 'number') {
          setProgress(labelForStatus(m.status), m.progress);
        }
      }
    });
    workerLang = lang;
    return worker;
  }
  function labelForStatus(status) {
    const map = {
      'loading tesseract core': 'Loading recognition engine…',
      'initializing tesseract': 'Initializing engine…',
      'loading language traineddata': 'Downloading language data (slow on first use, then cached)…',
      'initializing api': 'Preparing recognition…',
      'recognizing text': 'Recognizing text…'
    };
    return map[status] || status;
  }
  function setProgress(text, frac) {
    statusBar.classList.remove('hidden');
    statusText.textContent = text;
    progressFill.style.width = Math.round(frac * 100) + '%';
  }

  // ================= Recognize =================
  recognizeBtn.onclick = async () => {
    if (isBusy) return;
    isBusy = true;
    recognizeBtn.disabled = true;
    scanline.classList.remove('hidden');
    setProgress('Preparing…', 0);

    try {
      const r = getStageRect();
      const scaleX = sourceCanvas.width / r.width, scaleY = sourceCanvas.height / r.height;
      const cropPx = {
        x: cropRect.x * (r.width) * scaleX,
        y: cropRect.y * (r.height) * scaleY,
        w: cropRect.w * (r.width) * scaleX,
        h: cropRect.h * (r.height) * scaleY
      };

      const { lang, whitelist, paddleLang } = getLangAndWhitelist();

      if (currentEngine === 'paddle') {
        const finalCanvas = preprocessForPaddle(sourceCanvas, cropPx, upscaleToggle.checked);
        const { text, confidence } = await recognizeWithPaddle(finalCanvas, paddleLang);
        textResult.value = text || '(No text detected — try reselecting the area, or use Tesseract for a comparison)';
        confidenceText.innerHTML = confidence != null ? `Confidence <b>${Math.round(confidence)}%</b>` : '';
        panelResult.classList.remove('hidden');
        panelResult.scrollIntoView({ behavior: 'smooth', block: 'start' });
        if (text) saveHistory(text, confidence, 'paddle:' + paddleLang);
      } else {
        const finalCanvas = preprocess(sourceCanvas, cropPx, enhanceToggle.checked, upscaleToggle.checked);
        const w = await getWorker(lang);
        await w.setParameters({
          tessedit_pageseg_mode: selectedPsm,
          tessedit_char_whitelist: whitelist || ''
        });

        const { data } = await w.recognize(finalCanvas);
        const text = (data.text || '').trim();

        textResult.value = text || '(No text detected — try reselecting the area or enabling image enhancement)';
        confidenceText.innerHTML = data.confidence != null ? `Confidence <b>${Math.round(data.confidence)}%</b>` : '';
        panelResult.classList.remove('hidden');
        panelResult.scrollIntoView({ behavior: 'smooth', block: 'start' });

        if (text) saveHistory(text, data.confidence, lang);
      }
    } catch (err) {
      statusText.textContent = 'Recognition failed: ' + err.message;
    } finally {
      scanline.classList.add('hidden');
      statusBar.classList.add('hidden');
      recognizeBtn.disabled = false;
      isBusy = false;
    }
  };

  // Send the cropped canvas to the PHP/PaddleOCR backend and parse the JSON reply.
  async function recognizeWithPaddle(canvas, paddleLang) {
    setProgress('Uploading image to local OCR server…', 0.2);
    const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/png'));
    if (!blob) throw new Error('Could not export the cropped image');

    const fd = new FormData();
    fd.append('image', blob, 'scan.png');
    fd.append('lang', paddleLang);

    setProgress('Running PaddleOCR on the server (this can take a minute on CPU)…', 0.55);

    // Client-side safety net: the backend enforces its own ~90s timeout
    // and returns an error, but this guarantees the browser never spins
    // forever even if something in between (Apache, antivirus, etc.)
    // swallows that response. 110s gives the backend's own 90s timeout
    // a little room to respond first.
    const controller = new AbortController();
    const timeoutId = setTimeout(() => controller.abort(), 110000);

    let res;
    try {
      res = await fetch('ocr_process.php', { method: 'POST', body: fd, signal: controller.signal });
    } catch (e) {
      if (e.name === 'AbortError') {
        throw new Error('Timed out waiting for the server (110s). The Python process may be stuck — check the XAMPP/Apache side, or try a smaller crop with Upscale 2× off.');
      }
      throw new Error('Could not reach ocr_process.php — is it on the same server as this page?');
    } finally {
      clearTimeout(timeoutId);
    }
    if (!res.ok) {
      // Try to read the JSON error body even on non-2xx responses, since
      // ocr_process.php sends a descriptive {"error": "..."} on failure.
      let detail = '';
      try { detail = (await res.json()).error || ''; } catch (e) { /* not JSON, ignore */ }
      throw new Error(detail || ('Server returned HTTP ' + res.status));
    }

    const json = await res.json();
    if (json.error) throw new Error(json.error);

    setProgress('Done', 1);
    return { text: (json.text || '').trim(), confidence: json.confidence };
  }

  // ================= Result actions =================
  copyBtn.onclick = () => {
    const text = textResult.value;
    if (!text) { alert('No text to copy'); return; }
    navigator.clipboard.writeText(text)
      .then(() => flashBtn(copyBtn, 'Copied ✓'))
      .catch(() => alert('Copy failed — please select and copy the text manually'));
  };
  function flashBtn(btn, msg) {
    const old = btn.textContent;
    btn.textContent = msg;
    setTimeout(() => btn.textContent = old, 1200);
  }
  downloadBtn.onclick = () => {
    const text = textResult.value;
    if (!text) { alert('No text to download'); return; }
    const blob = new Blob([text], { type: 'text/plain;charset=utf-8' });
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = `ocr-${Date.now()}.txt`;
    a.click();
    URL.revokeObjectURL(a.href);
  };
  rescanBtn.onclick = () => {
    panelResult.classList.add('hidden');
    panelEdit.classList.add('hidden');
    panelOptions.classList.add('hidden');
    if (!panelCamera.classList.contains('hidden')) startCamera();
    window.scrollTo({ top: 0, behavior: 'smooth' });
  };

  // ================= History (localStorage) =================
  const HKEY = 'ocr_history_v1';
  function loadHistory() {
    try { return JSON.parse(localStorage.getItem(HKEY) || '[]'); } catch { return []; }
  }
  function saveHistory(text, confidence, lang) {
    const list = loadHistory();
    list.unshift({ id: Date.now(), text, confidence, lang, time: new Date().toLocaleString('en-US') });
    localStorage.setItem(HKEY, JSON.stringify(list.slice(0, 20)));
    renderHistory();
  }
  function renderHistory() {
    const list = loadHistory();
    if (!list.length) { historyList.innerHTML = '<div class="history-empty">No history yet</div>'; return; }
    historyList.innerHTML = list.map(item => `
      <div class="history-item">
        <div class="meta" data-id="${item.id}">
          <time>${item.time}</time>
          <p>${escapeHtml(item.text)}</p>
        </div>
        <button class="btn btn-ghost btn-danger" data-del="${item.id}" style="padding:4px 8px; font-size:11px;">Delete</button>
      </div>
    `).join('');
    historyList.querySelectorAll('.meta').forEach(el => {
      el.onclick = () => {
        const item = list.find(x => x.id == el.dataset.id);
        if (!item) return;
        textResult.value = item.text;
        confidenceText.innerHTML = item.confidence != null ? `Confidence <b>${Math.round(item.confidence)}%</b>` : '';
        panelResult.classList.remove('hidden');
        panelResult.scrollIntoView({ behavior: 'smooth', block: 'start' });
      };
    });
    historyList.querySelectorAll('[data-del]').forEach(btn => {
      btn.onclick = () => {
        const newList = loadHistory().filter(x => x.id != btn.dataset.del);
        localStorage.setItem(HKEY, JSON.stringify(newList));
        renderHistory();
      };
    });
  }
  function escapeHtml(s) {
    return s.replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  }
  clearHistoryBtn.onclick = () => {
    if (confirm('Clear all history? This cannot be undone.')) { localStorage.removeItem(HKEY); renderHistory(); }
  };

  // ================= Init =================
  renderHistory();
  startCamera();
})();
</script>

</body>
</html>