<?php

return [
    'Service technicians' => [
        ['prompt' => 'How many years of hands-on vehicle repair experience do you have?', 'type' => 'number', 'required' => true],
        ['prompt' => 'Have you used a scan tool to diagnose a vehicle fault?', 'type' => 'yes_no', 'required' => true],
        ['prompt' => 'Which current ASE certifications would you like us to consider?', 'type' => 'text', 'required' => false],
    ],
    'Sales and customer care' => [
        ['prompt' => 'Which sales channel have you worked in most?', 'type' => 'choice', 'required' => true, 'choices' => ['Showroom', 'Internet sales', 'Fleet sales', 'Other', 'New to sales']],
        ['prompt' => 'How would you follow up with a customer after a test drive?', 'type' => 'text', 'required' => true],
        ['prompt' => 'Which automotive CRM systems have you used?', 'type' => 'text', 'required' => false],
    ],
    'Parts and inventory' => [
        ['prompt' => 'Have you used an electronic parts catalog?', 'type' => 'yes_no', 'required' => true],
        ['prompt' => 'Where do you have the most parts experience?', 'type' => 'choice', 'required' => true, 'choices' => ['Retail counter', 'Wholesale', 'Shop counter', 'Warehouse', 'Other', 'New to parts']],
        ['prompt' => 'How would you check a part for fit before placing an order?', 'type' => 'text', 'required' => false],
    ],
    'Service advisors' => [
        ['prompt' => 'Have you written repair orders in a dealership management system?', 'type' => 'yes_no', 'required' => true],
        ['prompt' => 'How would you explain an unexpected repair to a customer?', 'type' => 'text', 'required' => true],
        ['prompt' => 'How many repair orders did you typically handle per day?', 'type' => 'number', 'required' => false],
    ],
    'Collision and refinishing' => [
        ['prompt' => 'Which area of collision repair is your strongest?', 'type' => 'choice', 'required' => true, 'choices' => ['Estimating', 'Body repair', 'Structural repair', 'Paint and refinish', 'Other', 'New to collision repair']],
        ['prompt' => 'Have you worked from OEM collision repair procedures?', 'type' => 'yes_no', 'required' => true],
        ['prompt' => 'Which welding or refinishing training have you completed?', 'type' => 'text', 'required' => false],
    ],
];
