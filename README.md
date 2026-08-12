# OCR System · Text Recognition Scanner

Browser-based OCR tool: capture or upload an image, crop the text area, and recognize text.  
Default engine (**Tesseract.js**) runs fully offline in the browser. Optional **PaddleOCR** uses a local PHP + Python backend for higher accuracy.

---

## Features

| Feature | Description |
|--------|-------------|
| Camera capture | Live viewfinder, capture, front/back camera switch |
| Image upload | Click or drag-and-drop (JPG / PNG / WEBP) |
| Crop & rotate | Drag handles to select the text region; rotate left/right |
| Dual engines | Tesseract (offline) · PaddleOCR (local server) |
| Languages | Simplified/Traditional Chinese, English, digits / letters |
| Preprocess | Auto-enhance (Tesseract) · Upscale 2× |
| Results | Edit, copy, download `.txt` |
| History | Last 20 results in browser `localStorage` |

---

## Quick start (XAMPP)

1. Place this folder under `htdocs` (e.g. `C:\xampp\htdocs\ocr-web1`).
2. Start **Apache** in XAMPP.
3. Open: `http://localhost/ocr-web1/`
4. For **Tesseract only**, no extra install is required (first run downloads language data, then caches it).

### Optional: PaddleOCR (higher accuracy)

1. Install Python 3.9–3.12.
2. `pip install paddlepaddle paddleocr`
3. In `ocr_process.php`, set `$PYTHON_BIN` to your real `python.exe` path (Apache on Windows often has no Python on `PATH`).
4. Ensure `php.ini` does **not** list `proc_open` in `disable_functions`.
5. Keep `index.php`, `ocr_process.php`, and `ocr_paddle.py` in the same folder.

First PaddleOCR run per language may download ~50–100MB of models (needs internet once).

---

## User manual

### 1. Home — Camera

Open the app. The **Camera** tab shows a live preview. Allow camera permission, point at the text, then tap **Capture**.

![Home — Camera](docs/screenshots/01-home-camera.png)

- **Capture** — take a photo and enter the crop screen  
- **🔄** — switch front / back camera  
- If the camera is unavailable, switch to **Upload Image**

---

### 2. Upload image

Switch to **Upload Image**, then click the dashed area or drag a file in.

![Upload](docs/screenshots/02-upload.png)

Tips: good lighting, large clear characters, and little glare work best.

---

### 3. Select recognition area

After capture or upload, adjust the green dashed box so it covers only the text you need.

![Crop / edit](docs/screenshots/03-crop-edit.png)

| Control | Action |
|--------|--------|
| Corner handles | Resize the selection |
| Drag inside box | Move the selection |
| ⟲ / ⟳ | Rotate 90° |
| **Select all** | Reset to nearly full image |
| **Retake / reselect** | Go back to camera or upload |

---

### 4. Recognition settings

Below the crop panel, choose engine, language, and options, then tap **Recognize**.

![Settings](docs/screenshots/04-settings.png)

| Setting | Notes |
|--------|--------|
| **Tesseract (offline)** | Runs in the browser; free; no server. Supports page segmentation + auto-enhance. |
| **PaddleOCR (local server)** | Sends the crop to `ocr_process.php` → Python. Needs setup above. Usually better on phones / tilted shots. |
| **Language** | Match the text (e.g. Chinese Simplified + English). |
| **Page segmentation** | Tesseract only: Auto / Text block / Single line / Sparse text. |
| **Auto-enhance** | Tesseract only: grayscale + threshold for uneven lighting. |
| **Upscale 2×** | Helps small text; turn off for large text / faster runs. |

---

### 5. Progress

While running, a status line and progress bar appear (first Tesseract language download can be slow).

![Progress](docs/screenshots/05-progress.png)

---

### 6. Result

Recognized text appears in an editable box. You can fix mistakes before copying.

![Result](docs/screenshots/06-result.png)

| Button | Action |
|--------|--------|
| **Copy text** | Copy to clipboard |
| **Download .txt** | Save as a text file |
| **New scan** | Start another capture / upload |

---

### 7. History

Recent scans are listed at the bottom (stored only in this browser). Click a row to reopen it; **Delete** removes one item; **Clear** removes all.

![History](docs/screenshots/07-history.png)

---

## Project layout

```
ocr-web1/
├── index.php              # Front-end UI + Tesseract.js
├── ocr_process.php        # PHP bridge → PaddleOCR
├── ocr_paddle.py          # Python PaddleOCR script
├── docs/screenshots/      # User-manual screenshots
└── README.md
```

---

## Privacy

- **Tesseract**: images stay in the browser; nothing is uploaded for recognition.  
- **PaddleOCR**: the cropped image is POSTed only to your own `ocr_process.php` on the same server.  
- History uses `localStorage` on the device; clear it anytime from the UI.

---

## Troubleshooting

| Problem | What to try |
|--------|-------------|
| Camera blocked | Allow permission, or use Upload |
| Empty / garbled text | Tighter crop, correct language, enable enhance/upscale, or switch to PaddleOCR |
| PaddleOCR fails | Check `$PYTHON_BIN`, `pip install paddlepaddle paddleocr`, and that `ocr_paddle.py` is beside `ocr_process.php` |
| Paddle timeout | Smaller crop, turn off Upscale 2×, or raise `$TIMEOUT_SECONDS` in `ocr_process.php` |

---

## License

Use and modify freely for personal / course / demo projects unless you add a different license later.
