-- Migration 002: Safe default business settings
INSERT IGNORE INTO `business_settings` (
  `id`, `business_name`, `tagline`, `address`, `phone`, `whatsapp`, `email`,
  `currency_symbol`, `measurement_unit`, `order_prefix`, `customer_prefix`, `receipt_prefix`,
  `payment_methods`, `receipt_footer`
) VALUES (
  1,
  'Golden Stitch & Fabric',
  'Men''s Bespoke Tailoring & Stitching',
  'Suite 14, Main Boulevard Commercial Area, Lahore',
  '+92 300 0000000',
  '923000000000',
  'atelier@goldenstitch.local',
  'Rs. ',
  'in',
  'GS-ORD-',
  'GS-C-',
  'GS-RCP-',
  '["Cash","Easypaisa","JazzCash","Bank Transfer","Other"]',
  'Thank you for choosing Golden Stitch & Fabric. Please present this receipt at suit collection. Alterations accepted within 7 days of delivery.'
);
