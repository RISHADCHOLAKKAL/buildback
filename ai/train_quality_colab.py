#!/usr/bin/env python3
"""
BuildBack Deep Learning Trainer (Google Colab / GPU -> ONNX Export)
Fine-tunes a pretrained CNN (ResNet-18, MobileNetV3-Small) or Ultralytics YOLOv8-cls
on ai/dataset/ and exports ai/models/quality_cnn.onnx + quality_cnn_labels.json.

Example (Colab / GPU environment with torch, torchvision, or ultralytics installed):
    pip install torch torchvision onnx ultralytics
    python ai/train_quality_colab.py --dataset ai/dataset --arch resnet18 --epochs 15
    python ai/train_quality_colab.py --dataset ai/dataset --arch yolov8n-cls --epochs 20
"""

import argparse
from datetime import datetime, timezone
import json
import os
import shutil
import sys

SCRIPT_DIR = os.path.dirname(os.path.abspath(__file__))
if SCRIPT_DIR not in sys.path:
    sys.path.insert(0, SCRIPT_DIR)

from quality_features import resolve_class_metadata


def train_torchvision_cnn(dataset_dir: str, out_onnx: str, out_labels: str, arch: str, epochs: int, batch_size: int, lr: float):
    import torch
    import torch.nn as nn
    from torch.utils.data import DataLoader, Subset
    from torchvision import datasets, models, transforms

    if not os.path.isdir(dataset_dir):
        raise FileNotFoundError(f"Dataset directory not found: {dataset_dir}")

    mean = [0.485, 0.456, 0.406]
    std = [0.229, 0.224, 0.225]
    input_size = 224

    train_tf = transforms.Compose([
        transforms.RandomResizedCrop(input_size, scale=(0.75, 1.0)),
        transforms.RandomHorizontalFlip(),
        transforms.RandomVerticalFlip(),
        transforms.RandomRotation(15),
        transforms.ColorJitter(brightness=0.2, contrast=0.2, saturation=0.15),
        transforms.ToTensor(),
        transforms.Normalize(mean=mean, std=std),
    ])
    val_tf = transforms.Compose([
        transforms.Resize(256),
        transforms.CenterCrop(input_size),
        transforms.ToTensor(),
        transforms.Normalize(mean=mean, std=std),
    ])

    base_ds = datasets.ImageFolder(dataset_dir)
    if len(base_ds.classes) < 2:
        raise RuntimeError(f"Need at least 2 class folders in {dataset_dir}, found: {base_ds.classes}")

    # Stratified 80/20 split without external sklearn dependency in Colab if unavailable
    from collections import defaultdict
    import random

    rng = random.Random(42)
    by_cls = defaultdict(list)
    for idx, (_, label) in enumerate(base_ds.samples):
        by_cls[label].append(idx)

    train_idx, val_idx = [], []
    for label, idxs in by_cls.items():
        rng.shuffle(idxs)
        n_val = max(1, int(round(len(idxs) * 0.2)))
        val_idx.extend(idxs[:n_val])
        train_idx.extend(idxs[n_val:])

    train_ds = Subset(datasets.ImageFolder(dataset_dir, transform=train_tf), train_idx)
    val_ds = Subset(datasets.ImageFolder(dataset_dir, transform=val_tf), val_idx)

    train_loader = DataLoader(train_ds, batch_size=batch_size, shuffle=True, num_workers=2)
    val_loader = DataLoader(val_ds, batch_size=batch_size, shuffle=False, num_workers=2)

    num_classes = len(base_ds.classes)
    device = torch.device("cuda" if torch.cuda.is_available() else "cpu")
    print(f"Training {arch} on {device} | classes={base_ds.classes} | train={len(train_idx)} | val={len(val_idx)}")

    if arch == "resnet18":
        model = models.resnet18(weights=models.ResNet18_Weights.DEFAULT)
        model.fc = nn.Sequential(nn.Dropout(0.3), nn.Linear(model.fc.in_features, num_classes))
    elif arch == "mobilenet_v3_small":
        model = models.mobilenet_v3_small(weights=models.MobileNet_V3_Small_Weights.DEFAULT)
        in_f = model.classifier[-1].in_features
        model.classifier[-1] = nn.Linear(in_f, num_classes)
    else:
        raise ValueError(f"Unsupported torchvision architecture: {arch}")

    model = model.to(device)
    criterion = nn.CrossEntropyLoss()
    optimizer = torch.optim.AdamW(model.parameters(), lr=lr, weight_decay=1e-4)
    scheduler = torch.optim.lr_scheduler.CosineAnnealingLR(optimizer, T_max=max(1, epochs))

    best_acc = -1.0
    best_state = None

    for epoch in range(1, epochs + 1):
        model.train()
        tr_loss = 0.0
        for imgs, targets in train_loader:
            imgs, targets = imgs.to(device), targets.to(device)
            optimizer.zero_grad()
            out = model(imgs)
            loss = criterion(out, targets)
            loss.backward()
            optimizer.step()
            tr_loss += loss.item() * imgs.size(0)
        scheduler.step()

        model.eval()
        correct = 0
        total = 0
        with torch.no_grad():
            for imgs, targets in val_loader:
                imgs, targets = imgs.to(device), targets.to(device)
                preds = model(imgs).argmax(dim=1)
                correct += int((preds == targets).sum().item())
                total += targets.size(0)
        val_acc = correct / max(1, total)
        print(f"Epoch {epoch:02d}/{epochs} | train_loss={tr_loss / max(1, len(train_idx)):.4f} | val_acc={val_acc * 100:.2f}%")
        if val_acc >= best_acc:
            best_acc = val_acc
            best_state = {k: v.cpu().clone() for k, v in model.state_dict().items()}

    if best_state is not None:
        model.load_state_dict(best_state)
    model = model.to("cpu").eval()

    os.makedirs(os.path.dirname(out_onnx), exist_ok=True)
    dummy = torch.randn(1, 3, input_size, input_size)
    torch.onnx.export(
        model,
        dummy,
        out_onnx,
        export_params=True,
        opset_version=13,
        do_constant_folding=True,
        input_names=["input"],
        output_names=["logits"],
    )

    meta = {
        "arch": arch,
        "classes": base_ds.classes,
        "class_metadata": {c: resolve_class_metadata(c) for c in base_ds.classes},
        "input_size": input_size,
        "mean": mean,
        "std": std,
        "output_is_logits": True,
        "val_accuracy": round(best_acc, 4),
        "trained_at": datetime.now(timezone.utc).isoformat(),
    }
    with open(out_labels, "w", encoding="utf-8") as f:
        json.dump(meta, f, indent=2)

    print(f"Exported ONNX model to {out_onnx} and labels to {out_labels}")


def train_yolov8_cls(dataset_dir: str, out_onnx: str, out_labels: str, epochs: int):
    from ultralytics import YOLO

    model = YOLO("yolov8n-cls.pt")
    results = model.train(data=dataset_dir, epochs=epochs, imgsz=224)
    best_pt = os.path.join(str(results.save_dir), "weights", "best.pt")
    best_model = YOLO(best_pt)
    exported_path = best_model.export(format="onnx", imgsz=224, opset=13)

    os.makedirs(os.path.dirname(out_onnx), exist_ok=True)
    shutil.copy2(str(exported_path), out_onnx)

    names = [best_model.names[i] for i in sorted(best_model.names.keys())]
    meta = {
        "arch": "yolov8n-cls",
        "classes": names,
        "class_metadata": {c: resolve_class_metadata(c) for c in names},
        "input_size": 224,
        "mean": [0.0, 0.0, 0.0],
        "std": [1.0, 1.0, 1.0],
        "output_is_logits": False,
        "trained_at": datetime.now(timezone.utc).isoformat(),
    }
    with open(out_labels, "w", encoding="utf-8") as f:
        json.dump(meta, f, indent=2)

    print(f"Exported YOLOv8-cls ONNX model to {out_onnx} and labels to {out_labels}")


def main():
    parser = argparse.ArgumentParser(description="Train BuildBack CNN/YOLO quality model and export ONNX.")
    parser.add_argument("--dataset", default=os.path.join(SCRIPT_DIR, "dataset"), help="Dataset folder")
    parser.add_argument(
        "--arch",
        default="resnet18",
        choices=["resnet18", "mobilenet_v3_small", "yolov8n-cls"],
        help="Backbone architecture",
    )
    parser.add_argument("--epochs", type=int, default=15)
    parser.add_argument("--batch-size", type=int, default=16)
    parser.add_argument("--lr", type=float, default=3e-4)
    parser.add_argument("--out-onnx", default=os.path.join(SCRIPT_DIR, "models", "quality_cnn.onnx"))
    args = parser.parse_args()

    out_labels = os.path.splitext(args.out_onnx)[0] + "_labels.json"
    if args.arch == "yolov8n-cls":
        train_yolov8_cls(args.dataset, args.out_onnx, out_labels, args.epochs)
    else:
        train_torchvision_cnn(args.dataset, args.out_onnx, out_labels, args.arch, args.epochs, args.batch_size, args.lr)


if __name__ == "__main__":
    main()
