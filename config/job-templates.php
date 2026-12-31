<?php

// Keys are job category slugs. Benefit ideas are never inserted automatically.
return [
    'automotive-technician' => [
        'title' => 'Automotive Technician',
        'summary' => 'Diagnose drivability concerns and repair customer vehicles from the first inspection through the final road test.',
        'responsibilities' => [
            'Reproduce customer concerns and use scan data and service information to isolate faults.',
            'Inspect brakes, steering and suspension, then document findings for the service advisor.',
            'Complete approved repairs and verify the result before returning each vehicle.',
        ],
        'qualifications' => [
            'Experience using scan tools, multimeters and repair manuals.',
            'Ability to explain diagnostic findings and write clear repair notes.',
        ],
        'ideas' => ['Paid ASE training', 'Tool allowance', 'Uniform service'],
    ],
    'service-advisor' => [
        'title' => 'Service Advisor',
        'summary' => 'Guide customers through service visits, from writing up concerns to explaining completed repairs at pickup.',
        'responsibilities' => [
            'Record symptoms, vehicle history and promised completion times on each repair order.',
            'Review findings with technicians and explain estimates and repair priorities to customers.',
            'Document approvals, communicate delays and review the final invoice at pickup.',
        ],
        'qualifications' => [
            'Experience coordinating appointments or handling customer service in a busy setting.',
            'Ability to explain repairs and costs in plain language.',
        ],
        'ideas' => ['Paid advisor training', 'Employee service discounts', 'Health coverage'],
    ],
    'vehicle-sales' => [
        'title' => 'Automotive Sales Consultant',
        'summary' => 'Help shoppers compare vehicles, explore features on a test drive and feel confident at delivery.',
        'responsibilities' => [
            'Ask about driving habits, budget and must-have features before recommending vehicles.',
            'Prepare vehicles for appointments and lead product demonstrations and test drives.',
            'Record next steps in the CRM and coordinate handoffs to finance and delivery staff.',
        ],
        'qualifications' => [
            'Experience helping customers compare products or services.',
            'Consistent follow-up and comfort learning new vehicle technology.',
        ],
        'ideas' => ['Paid product training', 'Vehicle purchase discounts', 'Retirement plan'],
    ],
    'parts-counter' => [
        'title' => 'Parts Counter Specialist',
        'summary' => 'Find the right parts for technicians and retail customers and keep repair orders moving.',
        'responsibilities' => [
            'Use VINs, diagrams and electronic catalogs to confirm fitment and part numbers.',
            'Quote availability and pricing, place special orders and notify customers when parts arrive.',
            'Receive shipments, reconcile returns and investigate stock discrepancies during cycle counts.',
        ],
        'qualifications' => [
            'Familiarity with automotive parts and inventory systems.',
            'Attention to detail when matching orders, invoices and bin locations.',
        ],
        'ideas' => ['Parts discounts', 'Catalog training', 'Paid time off'],
    ],
    'diesel-technician' => [
        'title' => 'Diesel Technician',
        'summary' => 'Keep diesel vehicles in service with preventive maintenance, fault diagnosis and dependable repairs.',
        'responsibilities' => [
            'Inspect fleet vehicles for wear and identify work due at each maintenance interval.',
            'Trace engine, electrical and aftertreatment faults using diagnostic software and service data.',
            'Record parts and labor, verify repairs and report remaining concerns to the shop lead.',
        ],
        'qualifications' => [
            'Hands-on experience servicing diesel engines and related systems.',
            'Ability to read wiring diagrams and interpret fault codes and live data.',
        ],
        'ideas' => ['Boot allowance', 'Paid manufacturer training', 'Tool reimbursement'],
    ],
    'body-repair' => [
        'title' => 'Collision Repair Technician',
        'summary' => 'Restore damaged vehicles and coordinate repairs with estimators, painters and the reassembly team.',
        'responsibilities' => [
            'Disassemble damaged areas and photograph hidden damage for estimate supplements.',
            'Follow manufacturer repair procedures to restore or replace damaged panels.',
            'Check panel alignment, gaps and hardware before handing each vehicle off for refinishing.',
        ],
        'qualifications' => [
            'Experience with panel removal, metal finishing and collision repair tools.',
            'Ability to follow a repair plan and document any changes.',
        ],
        'ideas' => ['Paid I-CAR training', 'Tool allowance', 'Uniform service'],
    ],
    'business-development' => [
        'title' => 'BDC Representative',
        'summary' => 'Turn incoming vehicle inquiries into appointments and help customers connect with the sales team.',
        'responsibilities' => [
            'Answer phone and online inquiries with accurate inventory and availability information.',
            'Confirm appointment details and brief the assigned salesperson on customer preferences.',
            'Update CRM records and follow up on missed appointments using the customer’s preferred channel.',
        ],
        'qualifications' => [
            'Clear phone and written communication skills.',
            'Experience managing multiple conversations and keeping accurate customer records.',
        ],
        'ideas' => ['Paid CRM training', 'Employee vehicle discounts', 'Dental coverage'],
    ],
    'detailing' => [
        'title' => 'Automotive Detailer',
        'summary' => 'Prepare vehicles for the showroom, online photos and customer delivery with careful interior and exterior detailing.',
        'responsibilities' => [
            'Inspect each vehicle and note existing damage before starting work.',
            'Wash exteriors, clean wheels and select appropriate products for upholstery and trim.',
            'Check glass, finishes and cabin details under good lighting before marking the vehicle ready.',
        ],
        'qualifications' => [
            'Ability to follow product instructions and care for different interior materials.',
            'An eye for detail and the ability to organize work around delivery times.',
        ],
        'ideas' => ['Uniform service', 'Paid detailing training', 'Employee service discounts'],
    ],
];
