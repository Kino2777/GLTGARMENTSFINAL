USE glt_garments;

-- Demo password for both accounts is "123". Replace these accounts and passwords before deployment.
INSERT IGNORE INTO users
  (username, email, password_hash, role, full_name, organization_name, phone)
VALUES
  ('user123', 'john@tigers.com', '$2y$10$Fa/c07OxAxR/zBwcTPTkR.d2alPuxkA4gh/vRzFNqV3Gqjlusc17W', 'customer', 'John Captain', 'Tigers FC', '09123456789'),
  ('admin123', 'owner@gltgarments.com', '$2y$10$Fa/c07OxAxR/zBwcTPTkR.d2alPuxkA4gh/vRzFNqV3Gqjlusc17W', 'admin', 'GLT Master Admin', 'G.L.T. Headquarters', '09988776655');

INSERT IGNORE INTO site_settings (settings_id, brand_name, brand_logo_path)
VALUES (1, 'G.L.T. GARMENTS', 'images/LOGO.png');

-- The image paths below are the product assets currently present in this repository.
INSERT IGNORE INTO products
  (slug, name, category, base_price, unit_label, moq, jersey_number_mode, image_path, description, is_active)
VALUES
  ('basketball-jersey', 'Sports Jersey', 'Jerseys', 350.00, 'Set', 14, 'always_enabled',
   'images/SPORTS_JERSEYS-removebg-preview.png',
   'Complete premium athletic jersey and shorts set featuring full-dye sublimation printing on breathable Dri-Fit MicroMesh.', 1),
  ('custom-sublimation-shirts-polos', 'Custom Sublimation T-Shirts / Polo Shirts', 'T-Shirts', 350.00, 'Piece', 14, 'togglable',
   'images/TSHIRT_POLO_SHIRT-removebg-preview.png',
   'Vibrant full-color sublimation tees with unlimited color prints that never fade, crack, or peel.', 1),
  ('company-polo-shirts', 'Company Polo Shirts (Embroidery / DTF)', 'Polos', 350.00, 'Piece', 30, 'disabled',
   'images/COMPANY_POLO_SHIRTS-removebg-preview.png',
   'Professional corporate pique cotton-blend polos customized with high-density direct embroidery or DTF logo branding.', 1),
  ('company-t-shirts', 'Company T-Shirts (Silk Screen / DTF)', 'T-Shirts', 350.00, 'Piece', 30, 'disabled',
   'images/COMPANY_TSHIRTS-removebg-preview.png',
   'High-durability event and corporate shirts printed with premium silk screen or vibrant DTF transfers.', 1),
  ('pe-uniform-sets', 'PE Uniform Sets (T-Shirt + Jogging Pants)', 'PE Uniforms', 350.00, 'Set', 30, 'disabled',
   'images/PE_UNIFORMS-removebg-preview.png',
   'Complete school and organization physical education uniform featuring breathable cotton-poly tee and tailored jogging pants with zippered pockets.', 1);
