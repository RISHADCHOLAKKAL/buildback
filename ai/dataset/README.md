# BuildBack Quality Inspection Training Dataset

Place your labeled material images in the folders below (supports `.jpg`, `.jpeg`, `.png`, `.bmp`, `.webp`).
You can mix materials (brick, steel, sand, concrete, timber) inside each folder, **or** use subfolders like `brick/`, `steel/`, `sand/` inside any class folder — the training scripts scan recursively.

## Recommended Folder Structure

```text
ai/dataset/
├── good/              # Undamaged items (intact bricks, clean steel/rebar, clean graded sand)
├── average_wear/      # Minor surface wear, slight dust, light weathering (usable but not Grade-A)
├── damaged_cracks/    # Cracked bricks, concrete fractures, broken tiles, structural splits
├── damaged_rust/      # Rusted/corroded steel bars, oxidized metal plates
├── damaged_broken/    # Chipped/broken brick corners, spalled concrete, bent/deformed parts
└── damaged_impure/    # Impure/silty/muddy sand, moisture-damaged/moldy/stained materials
```

## Where to Download Public Datasets

1. **Steel Surface Defects (NEU-CLS / NEU-DET)** — Kaggle / GitHub  
   Put `Crazing`, `Scratches` -> `damaged_cracks/`, `Patches`/`Inclusion` -> `damaged_rust/` or `damaged_broken/`, and clean metal photos -> `good/`.
2. **Brick Defects & Masonry** — Roboflow Universe (`brickdefects`, `DEFECTS IN BRICKS`, `Heritage Defects`)  
   Export as **Folder / Classification** or sort cracked bricks into `damaged_cracks/`, broken bricks into `damaged_broken/`, and intact bricks into `good/`.
3. **Concrete Cracks** — Kaggle *Concrete Crack Images for Classification*  
   `Negative/` -> `good/`, `Positive/` -> `damaged_cracks/`.
4. **Sand & Aggregates** — Kaggle *Regional Construction Sand Image Dataset* + your own close-up photos  
   Clean river/M-sand -> `good/`, muddy/silty/debris-contaminated sand -> `damaged_impure/`.

## How to Train

### Option 1: Train Locally on This PC (scikit-learn + OpenCV — no GPU needed)
```bash
python ai/train_quality_model.py
```
This saves `ai/models/quality_classifier.joblib`, which `ai/quality_analyzer.py` automatically loads.

### Option 2: Train a Deep Learning CNN / YOLOv8 Model (Google Colab or GPU) -> Export ONNX
```bash
python ai/train_quality_colab.py --arch resnet18 --epochs 15
```
Copy the generated `ai/models/quality_cnn.onnx` and `ai/models/quality_cnn_labels.json` into `ai/models/`.
`ai/quality_analyzer.py` automatically prioritizes `quality_cnn.onnx` whenever present.
