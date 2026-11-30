<?php
/**
 * Phase 2 Sample Data Fixtures (UI demonstration only — no database connection).
 * Matches entities and seed catalog defined in database/schema.sql and database/seed.sql.
 */
return [
    'customer' => [
        'id' => 101,
        'full_name' => 'Amina Patel',
        'email' => 'amina.patel@example.com',
        'phone' => '+1 555-0148',
        'available_points' => 420,
        'lifetime_points' => 740,
        'redeemed_points' => 320,
        'tier' => [
            'id' => 2,
            'name' => 'Silver',
            'slug' => 'silver',
            'multiplier' => '1.10',
            'next_name' => 'Gold',
            'next_threshold' => 1500,
            'points_to_next' => 760,
            'progress_pct' => 49,
        ],
    ],
    'tiers' => [
        ['id' => 1, 'name' => 'Bronze',   'min_points' => 0,    'multiplier' => '1.00x', 'perks' => 'Standard base points on every verified factory-issued code claim and starter rewards.'],
        ['id' => 2, 'name' => 'Silver',   'min_points' => 500,  'multiplier' => '1.10x', 'perks' => 'Priority Silver-tier reward access and 10% tier multiplier (when enabled by policy).'],
        ['id' => 3, 'name' => 'Gold',     'min_points' => 1500, 'multiplier' => '1.25x', 'perks' => 'Unlocks artisan merchandise rewards and 25% tier multiplier (when enabled by policy).'],
        ['id' => 4, 'name' => 'Platinum', 'min_points' => 3500, 'multiplier' => '1.50x', 'perks' => 'VIP tasting hampers, limited-edition releases, and 50% tier multiplier (when enabled).'],
    ],
    'products' => [
        ['id' => 1, 'sku' => 'TR-BEV-001',  'name' => 'PureRoast Heritage Coffee 250g',       'category' => 'Beverages',     'base_points' => 100, 'batches_count' => 2, 'claims_count' => 184, 'status' => 'active'],
        ['id' => 2, 'sku' => 'TR-BEV-002',  'name' => 'Ceylon Reserve Green Tea Box (50 Bags)','category' => 'Beverages',     'base_points' => 80,  'batches_count' => 1, 'claims_count' => 129, 'status' => 'active'],
        ['id' => 3, 'sku' => 'TR-CARE-001', 'name' => 'BotaniShield Herbal Moisturizer 150ml','category' => 'Personal Care', 'base_points' => 150, 'batches_count' => 1, 'claims_count' => 96,  'status' => 'active'],
        ['id' => 4, 'sku' => 'TR-CARE-002', 'name' => 'VitalGlow Vitamin C Serum 30ml',        'category' => 'Personal Care', 'base_points' => 200, 'batches_count' => 1, 'claims_count' => 74,  'status' => 'active'],
        ['id' => 5, 'sku' => 'TR-HOME-001', 'name' => 'EcoClean Multi-Surface Concentrate 1L', 'category' => 'Home Care',     'base_points' => 120, 'batches_count' => 1, 'claims_count' => 61,  'status' => 'inactive'],
    ],
    'batches' => [
        ['id' => 1, 'batch_code' => 'BATCH-2026-11-COF01', 'product' => 'PureRoast Heritage Coffee 250g',        'sku' => 'TR-BEV-001',  'line' => 'Line-A1', 'mfg' => '2026-11-01', 'exp' => '2027-11-01', 'planned' => 500, 'generated' => 500, 'redeemed' => 142, 'status' => 'active'],
        ['id' => 2, 'batch_code' => 'BATCH-2026-11-TEA01', 'product' => 'Ceylon Reserve Green Tea Box (50 Bags)', 'sku' => 'TR-BEV-002',  'line' => 'Line-A2', 'mfg' => '2026-11-05', 'exp' => '2028-05-05', 'planned' => 400, 'generated' => 400, 'redeemed' => 129, 'status' => 'active'],
        ['id' => 3, 'batch_code' => 'BATCH-2026-11-MOI01', 'product' => 'BotaniShield Herbal Moisturizer 150ml', 'sku' => 'TR-CARE-001', 'line' => 'Line-B1', 'mfg' => '2026-11-10', 'exp' => '2028-11-10', 'planned' => 300, 'generated' => 300, 'redeemed' => 96,  'status' => 'active'],
        ['id' => 4, 'batch_code' => 'BATCH-2026-11-SER01', 'product' => 'VitalGlow Vitamin C Serum 30ml',        'sku' => 'TR-CARE-002', 'line' => 'Line-B2', 'mfg' => '2026-11-12', 'exp' => '2028-05-12', 'planned' => 250, 'generated' => 250, 'redeemed' => 74,  'status' => 'recalled'],
        ['id' => 5, 'batch_code' => 'BATCH-2026-10-CLN01', 'product' => 'EcoClean Multi-Surface Concentrate 1L',  'sku' => 'TR-HOME-001', 'line' => 'Line-C1', 'mfg' => '2026-10-15', 'exp' => '2028-10-15', 'planned' => 600, 'generated' => 600, 'redeemed' => 61,  'status' => 'exhausted'],
    ],
    'codes' => [
        ['serial' => 'TRCOF01-000101', 'batch_code' => 'BATCH-2026-11-COF01', 'sku' => 'TR-BEV-001',  'hmac_prefix' => '7a4c9f...e102', 'print_count' => 1, 'last_printed' => '2026-11-02 09:15', 'status' => 'printed'],
        ['serial' => 'TRCOF01-000102', 'batch_code' => 'BATCH-2026-11-COF01', 'sku' => 'TR-BEV-001',  'hmac_prefix' => 'b82d11...49a8', 'print_count' => 1, 'last_printed' => '2026-11-02 09:15', 'status' => 'redeemed'],
        ['serial' => 'TRTEA01-000044', 'batch_code' => 'BATCH-2026-11-TEA01', 'sku' => 'TR-BEV-002',  'hmac_prefix' => '4f09a2...9c31', 'print_count' => 0, 'last_printed' => 'Never',            'status' => 'generated'],
        ['serial' => 'TRMOI01-000019', 'batch_code' => 'BATCH-2026-11-MOI01', 'sku' => 'TR-CARE-001', 'hmac_prefix' => 'd19c55...780a', 'print_count' => 2, 'last_printed' => '2026-11-15 14:22', 'status' => 'blocked'],
        ['serial' => 'TRSER01-000008', 'batch_code' => 'BATCH-2026-11-SER01', 'sku' => 'TR-CARE-002', 'hmac_prefix' => '91e7aa...33f4', 'print_count' => 1, 'last_printed' => '2026-11-12 11:05', 'status' => 'recalled'],
    ],
    'rewards' => [
        ['id' => 1, 'name' => 'Insulated Stainless Travel Mug',     'category' => 'Merchandise',   'cost' => 300,  'stock' => 50, 'min_tier' => 'Bronze',   'min_tier_id' => 1, 'target_category' => 'Beverages',     'recommended' => true,  'status' => 'active',   'description' => 'Double-walled 400ml branded travel mug for hot or iced drinks.'],
        ['id' => 2, 'name' => '$10 Official Store Voucher',          'category' => 'Vouchers',      'cost' => 500,  'stock' => 100,'min_tier' => 'Bronze',   'min_tier_id' => 1, 'target_category' => null,            'recommended' => false, 'status' => 'active',   'description' => 'Digital store voucher code redeemable on partner retail purchases.'],
        ['id' => 3, 'name' => 'Botanical Travel Skincare Pouch',     'category' => 'Lifestyle',     'cost' => 650,  'stock' => 30, 'min_tier' => 'Silver',   'min_tier_id' => 2, 'target_category' => 'Personal Care', 'recommended' => true,  'status' => 'active',   'description' => 'Compact waterproof toiletry kit tailored for Personal Care fans.'],
        ['id' => 4, 'name' => 'Eco-Friendly Microfiber Cleaning Kit','category' => 'Home & Living', 'cost' => 400,  'stock' => 4,  'min_tier' => 'Bronze',   'min_tier_id' => 1, 'target_category' => 'Home Care',     'recommended' => false, 'status' => 'active',   'description' => 'Reusable 5-piece microfiber cloth and refill spray bottle bundle.'],
        ['id' => 5, 'name' => 'Artisan Ceramic Pour-Over Set',       'category' => 'Merchandise',   'cost' => 1200, 'stock' => 15, 'min_tier' => 'Gold',     'min_tier_id' => 3, 'target_category' => 'Beverages',     'recommended' => false, 'status' => 'active',   'description' => 'Limited-edition ceramic coffee dripper and carafe for Gold+ members.'],
        ['id' => 6, 'name' => 'VIP Factory Tasting & Gift Hamper',   'category' => 'Experiences',   'cost' => 2500, 'stock' => 0,  'min_tier' => 'Platinum', 'min_tier_id' => 4, 'target_category' => null,            'recommended' => false, 'status' => 'active',   'description' => 'Curated full-size assortment box reserved for Platinum members.'],
    ],
    'ledger' => [
        ['id' => 508, 'date' => '2026-11-26 16:40', 'type' => 'campaign_bonus',   'label' => 'Campaign Bonus',   'description' => 'Winter Warmth Double Beverages (PureRoast Heritage Coffee)', 'delta' => 100,  'balance_after' => 420],
        ['id' => 507, 'date' => '2026-11-26 16:40', 'type' => 'claim_base',       'label' => 'Code Claim',       'description' => 'PureRoast Heritage Coffee 250g (TRCOF01-000102)',         'delta' => 100,  'balance_after' => 320],
        ['id' => 506, 'date' => '2026-11-21 11:12', 'type' => 'redemption_debit', 'label' => 'Reward Redeemed',  'description' => 'Redemption TR-RED-202611-009 (Insulated Travel Mug)',     'delta' => -300, 'balance_after' => 220],
        ['id' => 505, 'date' => '2026-11-18 09:05', 'type' => 'challenge_reward', 'label' => 'Challenge Bonus',  'description' => 'Completed Monthly Discovery Sprint',                      'delta' => 120,  'balance_after' => 520],
        ['id' => 504, 'date' => '2026-11-14 19:22', 'type' => 'redemption_refund','label' => 'Refund Credit',    'description' => 'Cancelled Pending Voucher (TR-RED-202611-004)',           'delta' => 200,  'balance_after' => 400],
        ['id' => 503, 'date' => '2026-11-10 14:03', 'type' => 'claim_base',       'label' => 'Code Claim',       'description' => 'BotaniShield Herbal Moisturizer 150ml',                   'delta' => 150,  'balance_after' => 200],
    ],
    'redemptions' => [
        ['id' => 9, 'code' => 'TR-RED-202611-009', 'customer' => 'Amina Patel',  'reward' => 'Insulated Stainless Travel Mug',      'qty' => 1, 'points' => 300,  'status' => 'approved',  'created_at' => '2026-11-21 11:12', 'notes' => 'Packed for dispatch via courier batch #14.'],
        ['id' => 8, 'code' => 'TR-RED-202611-008', 'customer' => 'Daniel Okafor','reward' => '$10 Official Store Voucher',           'qty' => 1, 'points' => 500,  'status' => 'pending',   'created_at' => '2026-11-25 10:04', 'notes' => 'Awaiting admin voucher approval.'],
        ['id' => 7, 'code' => 'TR-RED-202611-007', 'customer' => 'Sofia Chen',   'reward' => 'Eco-Friendly Microfiber Cleaning Kit', 'qty' => 1, 'points' => 400,  'status' => 'fulfilled', 'created_at' => '2026-11-15 15:40', 'notes' => 'Delivered on 2026-11-19.'],
        ['id' => 4, 'code' => 'TR-RED-202611-004', 'customer' => 'Amina Patel',  'reward' => '$10 Official Store Voucher',           'qty' => 1, 'points' => 200,  'status' => 'cancelled', 'created_at' => '2026-11-12 08:30', 'notes' => 'Cancelled prior to approval; 200 pts refunded to ledger.'],
    ],
    'campaigns' => [
        ['id' => 1, 'name' => 'Winter Warmth Double Beverages',  'type' => 'multiplier',   'value' => '2.00x Base Pts', 'priority' => 10, 'window' => 'Nov 01, 2026 - Jan 31, 2027', 'products' => 'PureRoast Coffee, Ceylon Green Tea', 'cap' => '5 claims/user', 'status' => 'active'],
        ['id' => 2, 'name' => 'Skincare Welcome Bonus (+50 Pts)','type' => 'bonus_points', 'value' => '+50 Bonus Pts',  'priority' => 20, 'window' => 'Nov 01, 2026 - Feb 28, 2027', 'products' => 'BotaniShield Moisturizer, VitalGlow Serum', 'cap' => '3 claims/user', 'status' => 'active'],
        ['id' => 3, 'name' => 'New Year Home Care Boost',        'type' => 'bonus_points', 'value' => '+40 Bonus Pts',  'priority' => 30, 'window' => 'Jan 01, 2027 - Jan 31, 2027', 'products' => 'EcoClean Concentrate 1L', 'cap' => '4 claims/user', 'status' => 'inactive'],
    ],
    'badges' => [
        ['code' => 'FIRST_SCAN',     'name' => 'First Validated Code', 'description' => 'Successfully claim your first valid factory-issued product code.', 'earned' => true,  'date' => '2026-11-10', 'progress' => '1 / 1'],
        ['code' => 'EXPLORER_3',     'name' => 'Product Explorer',     'description' => 'Claim valid factory-issued codes across 3 different products.',   'earned' => false, 'date' => null,         'progress' => '2 / 3'],
        ['code' => 'COLLECTOR_5',    'name' => 'Brand Collector',      'description' => 'Complete 5 verified product code claims.',                        'earned' => false, 'date' => null,         'progress' => '3 / 5'],
        ['code' => 'POINTS_1000',    'name' => 'Millennium Earner',    'description' => 'Accumulate 1,000 net lifetime loyalty points.',                   'earned' => false, 'date' => null,         'progress' => '740 / 1,000'],
        ['code' => 'CHALLENGE_HERO', 'name' => 'Challenge Finisher',   'description' => 'Complete your first monthly loyalty challenge.',                  'earned' => true,  'date' => '2026-11-18', 'progress' => '1 / 1'],
    ],
    'challenges' => [
        ['id' => 1, 'title' => 'December Beverage Trio',      'description' => 'Claim 3 Beverage factory-issued codes this month to earn 150 bonus points.',             'progress' => 2, 'target' => 3, 'bonus' => 150, 'period' => 'Dec 2026', 'status' => 'in_progress'],
        ['id' => 2, 'title' => 'Variety Discovery Challenge', 'description' => 'Claim valid codes from 2 distinct products this month to earn 120 bonus points.',        'progress' => 1, 'target' => 2, 'bonus' => 120, 'period' => 'Dec 2026', 'status' => 'in_progress'],
    ],
    'feedback' => [
        ['id' => 1, 'customer' => 'Amina Patel',  'product' => 'PureRoast Heritage Coffee 250g',        'claim_ref' => '#CLM-4012', 'rating' => 5, 'title' => 'Rich aroma and easy inner QR scan', 'comment' => 'Foil seal was intact and scanning the code took two seconds.', 'date' => '2026-11-26', 'status' => 'visible'],
        ['id' => 2, 'customer' => 'Daniel Okafor','product' => 'BotaniShield Herbal Moisturizer 150ml', 'claim_ref' => '#CLM-3988', 'rating' => 4, 'title' => 'Gentle daily formula',               'comment' => 'Absorbs quickly without greasiness. Batch code verified cleanly.', 'date' => '2026-11-24', 'status' => 'visible'],
        ['id' => 3, 'customer' => 'Liam Brooks',  'product' => 'Ceylon Reserve Green Tea Box',          'claim_ref' => '#CLM-3941', 'rating' => 3, 'title' => 'Outer carton slightly dented',       'comment' => 'Tea tastes fresh, though shipping box corner was compressed.', 'date' => '2026-11-19', 'status' => 'hidden'],
    ],
    'customers' => [
        ['id' => 101, 'name' => 'Amina Patel',   'email' => 'amina.patel@example.com',  'tier' => 'Silver',   'available' => 420,  'lifetime' => 740,  'claims' => 4, 'status' => 'active'],
        ['id' => 102, 'name' => 'Daniel Okafor', 'email' => 'daniel.okafor@example.com','tier' => 'Gold',     'available' => 1120, 'lifetime' => 1620, 'claims' => 9, 'status' => 'active'],
        ['id' => 103, 'name' => 'Sofia Chen',    'email' => 'sofia.chen@example.com',   'tier' => 'Bronze',   'available' => 180,  'lifetime' => 480,  'claims' => 3, 'status' => 'active'],
        ['id' => 104, 'name' => 'Marcus Reid',   'email' => 'marcus.reid@example.com',  'tier' => 'Bronze',   'available' => -120, 'lifetime' => 0,    'claims' => 2, 'status' => 'suspended'],
    ],
    'fraud_events' => [
        ['id' => 31, 'type' => 'velocity_anomaly',        'severity' => 'high',   'customer' => 'marcus.reid@example.com',   'serial' => 'TRCOF01-000188', 'ip_hash' => '8f31c2a9...', 'summary' => '11 claims submitted within 45 minutes from shared IP hash.', 'created_at' => '2026-11-28 14:18', 'status' => 'flagged'],
        ['id' => 30, 'type' => 'duplicate_claim_attempt', 'severity' => 'medium', 'customer' => 'sofia.chen@example.com',    'serial' => 'TRCOF01-000102', 'ip_hash' => '2c90e41b...', 'summary' => 'Attempted claim on code already redeemed by another account.', 'created_at' => '2026-11-27 19:02', 'status' => 'under_review'],
        ['id' => 29, 'type' => 'invalid_code_attempt',    'severity' => 'low',    'customer' => 'daniel.okafor@example.com', 'serial' => 'N/A',            'ip_hash' => '7a11b09d...', 'summary' => '5 consecutive invalid codes entered within 10 minutes.',       'created_at' => '2026-11-26 09:44', 'status' => 'dismissed'],
        ['id' => 28, 'type' => 'recalled_batch_attempt',  'severity' => 'high',   'customer' => 'amina.patel@example.com',   'serial' => 'TRSER01-000008', 'ip_hash' => '5e04d72c...', 'summary' => 'Code submitted from recalled batch BATCH-2026-11-SER01.',      'created_at' => '2026-11-25 11:30', 'status' => 'flagged'],
    ],
    'audit_logs' => [
        ['id' => 904, 'timestamp' => '2026-11-28 15:02', 'actor' => 'factory.owner@truereward.local', 'role' => 'admin',    'action' => 'code.reprint',       'resource' => 'product_batches #1',     'summary' => 'Reprinted 25 unredeemed labels (TRCOF01-000101..000125); zero plaintext codes logged.'],
        ['id' => 903, 'timestamp' => '2026-11-28 14:25', 'actor' => 'factory.owner@truereward.local', 'role' => 'admin',    'action' => 'claim.reverse',      'resource' => 'product_claims #3890',   'summary' => 'Reversed 150-pt claim; allocated 30 unconsumed pts; recorded unallocated_deficit=120.'],
        ['id' => 902, 'timestamp' => '2026-11-27 11:10', 'actor' => 'factory.owner@truereward.local', 'role' => 'admin',    'action' => 'code.export',        'resource' => 'product_batches #2',     'summary' => 'Exported 100 generated serial/QR records for factory line printing.'],
        ['id' => 901, 'timestamp' => '2026-11-25 16:40', 'actor' => 'amina.patel@example.com',        'role' => 'customer', 'action' => 'reward.redeem',      'resource' => 'reward_redemptions #9',  'summary' => 'Requested Insulated Stainless Travel Mug (300 pts debited).'],
        ['id' => 900, 'timestamp' => '2026-11-24 09:00', 'actor' => 'system',                         'role' => 'system',   'action' => 'admin.setup',        'resource' => 'users #1',               'summary' => 'One-time setup script initialized primary factory admin account.'],
    ],
];
