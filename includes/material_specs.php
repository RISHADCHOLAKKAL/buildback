<?php
/**
 * Shared Dynamic Category Specifications & Stock Calculation Helper
 */

function get_category_spec_definitions(): array {
    return [
        'Bricks' => [
            ['key' => 'brick_type', 'label' => 'Brick Type', 'type' => 'select', 'options' => ['Red Clay', 'Wire-Cut Clay', 'Fly Ash', 'AAC Block', 'Concrete Solid Block', 'Other']],
            ['key' => 'strength_class', 'label' => 'Strength / Class', 'type' => 'text', 'placeholder' => 'e.g., Class A, 7.5 MPa'],
            ['key' => 'water_absorption', 'label' => 'Moisture / Palletized', 'type' => 'select', 'options' => ['Dry & Palletized', 'Dry Stacked', 'Outdoor Tarpaulin Covered', 'Unprotected']],
        ],
        'Cement' => [
            ['key' => 'cement_type', 'label' => 'Cement Type', 'type' => 'select', 'options' => ['OPC 43 Grade', 'OPC 53 Grade', 'PPC', 'PSC', 'White Cement']],
            ['key' => 'bag_weight', 'label' => 'Bag Weight', 'type' => 'text', 'placeholder' => 'e.g., 50 kg'],
            ['key' => 'batch_date', 'label' => 'Mfg. Month / Year', 'type' => 'text', 'placeholder' => 'e.g., Oct 2026'],
            ['key' => 'seal_status', 'label' => 'Bag Seal Status', 'type' => 'select', 'options' => ['All Unopened & Dry', 'Mostly Unopened', 'Some Opened / Hardened']],
        ],
        'Tiles' => [
            ['key' => 'tile_type', 'label' => 'Tile Type', 'type' => 'select', 'options' => ['Vitrified', 'Ceramic', 'Porcelain', 'Terracotta', 'Granite / Marble', 'Roof Tile']],
            ['key' => 'finish', 'label' => 'Surface Finish', 'type' => 'select', 'options' => ['Matte', 'Glossy', 'Anti-Skid', 'Textured / Rustic']],
            ['key' => 'box_coverage', 'label' => 'Box Coverage / Boxes', 'type' => 'text', 'placeholder' => 'e.g., 16 sq.ft/box, 26 boxes'],
        ],
        'Steel' => [
            ['key' => 'steel_type', 'label' => 'Steel Form', 'type' => 'select', 'options' => ['TMT Rebar', 'I-Beam / H-Beam', 'MS Angle / Channel', 'Square Pipe / Tube', 'MS Plate / Sheet', 'Binding Wire']],
            ['key' => 'diameter', 'label' => 'Diameter / Thickness', 'type' => 'text', 'placeholder' => 'e.g., 12 mm / 16 mm'],
            ['key' => 'length_m', 'label' => 'Length per Piece', 'type' => 'text', 'placeholder' => 'e.g., 12 m or 6 m cut'],
            ['key' => 'rust_level', 'label' => 'Surface Rust Level', 'type' => 'select', 'options' => ['Rust-Free / Covered', 'Light Surface Dust', 'Moderate Surface Rust', 'Heavy Oxidation']],
        ],
        'Sand' => [
            ['key' => 'sand_type', 'label' => 'Sand Type', 'type' => 'select', 'options' => ['River Sand', 'M-Sand (Concrete)', 'P-Sand (Plastering)', 'Filling Sand']],
            ['key' => 'washed', 'label' => 'Washed / Screened', 'type' => 'select', 'options' => ['Washed & Screened', 'Screened Only', 'Unscreened']],
        ],
        'Gravel' => [
            ['key' => 'agg_size', 'label' => 'Aggregate Size', 'type' => 'select', 'options' => ['6 mm', '12 mm', '20 mm', '40 mm', 'Mixed Crusher Run']],
            ['key' => 'source_type', 'label' => 'Material Type', 'type' => 'select', 'options' => ['Blue Metal Crushed', 'River Gravel', 'Recycled Concrete Aggregate']],
        ],
        'Wood' => [
            ['key' => 'wood_type', 'label' => 'Wood / Board Type', 'type' => 'select', 'options' => ['Teak / Hardwood', 'Pine / Softwood', 'BWR Marine Plywood', 'Commercial Plywood', 'MDF / Particle Board', 'Shuttering Timber']],
            ['key' => 'thickness', 'label' => 'Thickness', 'type' => 'text', 'placeholder' => 'e.g., 18 mm, 12 mm'],
            ['key' => 'termite_status', 'label' => 'Pest / Nail Status', 'type' => 'select', 'options' => ['Clean & Termite-Free', 'Minor Nail Holes', 'Needs Planing / Cleaning']],
        ],
        'Pipes' => [
            ['key' => 'pipe_material', 'label' => 'Pipe Material', 'type' => 'select', 'options' => ['CPVC', 'UPVC', 'PVC', 'HDPE', 'GI (Galvanized Iron)', 'MS / Cast Iron']],
            ['key' => 'diameter', 'label' => 'Diameter (OD / Inch)', 'type' => 'text', 'placeholder' => 'e.g., 1.5 inch / 110 mm'],
            ['key' => 'pressure_class', 'label' => 'Pressure Rating / Schedule', 'type' => 'text', 'placeholder' => 'e.g., SDR 11, 6 kg/cm²'],
        ],
        'Doors' => [
            ['key' => 'door_material', 'label' => 'Door Material', 'type' => 'select', 'options' => ['Solid Teak / Wood', 'Flush / Veneer', 'UPVC', 'Steel / Security', 'Aluminum']],
            ['key' => 'frame_included', 'label' => 'Frame & Hardware', 'type' => 'select', 'options' => ['Shutter + Frame + Hinges', 'Shutter + Frame Only', 'Shutter Only']],
            ['key' => 'thickness', 'label' => 'Door Thickness', 'type' => 'text', 'placeholder' => 'e.g., 32 mm, 35 mm'],
        ],
        'Windows' => [
            ['key' => 'window_material', 'label' => 'Frame Material', 'type' => 'select', 'options' => ['UPVC', 'Aluminum', 'Teak / Wood', 'Steel']],
            ['key' => 'glazing', 'label' => 'Glass / Glazing', 'type' => 'select', 'options' => ['Double-Glazed Clear', 'Single Toughened', 'Frosted', 'Frame Only (No Glass)']],
            ['key' => 'window_style', 'label' => 'Style', 'type' => 'select', 'options' => ['Sliding (2/3 Track)', 'Casement', 'Fixed', 'Ventilator']],
        ],
        'Electrical Materials' => [
            ['key' => 'elec_type', 'label' => 'Item Type', 'type' => 'select', 'options' => ['Armoured Cable', 'House Wiring Coil', 'Conduit Pipe', 'Distribution Board / MCB', 'Switches & Sockets', 'Lighting Fixture']],
            ['key' => 'rating', 'label' => 'Gauge / Voltage Rating', 'type' => 'text', 'placeholder' => 'e.g., 2.5 sq.mm, 1100V, 32A'],
            ['key' => 'coil_length', 'label' => 'Coil / Pack Status', 'type' => 'text', 'placeholder' => 'e.g., 90m sealed coil'],
        ],
        'Plumbing Materials' => [
            ['key' => 'plumb_type', 'label' => 'Item Type', 'type' => 'select', 'options' => ['Valves / Fittings', 'Taps / Mixers', 'Water Tank', 'Sanitaryware', 'Pump / Motor', 'Floor Trap / Drain']],
            ['key' => 'connection_size', 'label' => 'Connection Size', 'type' => 'text', 'placeholder' => 'e.g., 1 inch BSP, 50 mm'],
            ['key' => 'material_body', 'label' => 'Body Material', 'type' => 'select', 'options' => ['Brass', 'Stainless Steel', 'Cast Iron', 'Ceramic', 'UPVC / Plastic']],
        ],
        'Roofing Materials' => [
            ['key' => 'roof_type', 'label' => 'Sheet / Tile Type', 'type' => 'select', 'options' => ['GI Corrugated Sheet', 'PPGI Color-Coated', 'Polycarbonate Panel', 'Clay Roof Tile', 'UPVC Roofing']],
            ['key' => 'thickness', 'label' => 'Sheet Thickness', 'type' => 'text', 'placeholder' => 'e.g., 0.45 mm / 0.50 mm'],
            ['key' => 'bolt_holes', 'label' => 'Fastener / Hole Status', 'type' => 'select', 'options' => ['New / Unpunched', 'Minimal Edge Holes', 'Used with Bolt Holes']],
        ],
        'Other Construction Materials' => [
            ['key' => 'item_subtype', 'label' => 'Item Sub-Type', 'type' => 'text', 'placeholder' => 'e.g., Scaffolding, Paint, Adhesive'],
            ['key' => 'packaging', 'label' => 'Packaging Status', 'type' => 'text', 'placeholder' => 'e.g., Sealed buckets / Palletized'],
        ],
    ];
}

/**
 * Automatically compute remaining available stock for a material:
 * total quantity minus agreed quantity in confirmed/completed orders.
 */
function calculate_remaining_stock(int $materialId, float $totalQuantity): float {
    $stmt = db()->prepare(
        "SELECT COALESCE(SUM(agreed_quantity), 0)
         FROM transactions
         WHERE material_id = ? AND status IN ('confirmed', 'completed')"
    );
    $stmt->execute([$materialId]);
    $committed = (float)$stmt->fetchColumn();
    return max(0.0, round($totalQuantity - $committed, 2));
}

function parse_material_specs(?string $json): array {
    if (!$json) return [];
    $data = json_decode($json, true);
    return is_array($data) ? $data : [];
}

