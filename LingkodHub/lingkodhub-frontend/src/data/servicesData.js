/**
 * Service Categories and Offerings for LingkodHub
 * Used in Provider Registration and throughout the platform
 * ONLY 4 CATEGORIES SUPPORTED
 */

export const serviceCategories = [
  {
    id: 'plumbing',
    name: 'Plumbing',
    icon: 'bi-droplet-fill',
    color: '#2563eb',
    services: [
      { 
        id: 'leak-repair', 
        name: 'Leak Repair', 
        category: 'Plumbing',
        defaultPrice: 350,
        averagePrice: 450,
        minimumPrice: 300,
        maximumPrice: 650,
        estimatedDuration: '45–60 mins',
        description: 'Professional repair of leaking pipes, faucets, and fixtures. Includes inspection, diagnosis, and repair of water leaks.',
        isActive: true
      },
      { 
        id: 'faucet-repair', 
        name: 'Faucet Repair', 
        category: 'Plumbing',
        defaultPrice: 300,
        averagePrice: 380,
        minimumPrice: 250,
        maximumPrice: 550,
        estimatedDuration: '30–45 mins',
        description: 'Repair or replacement of faulty faucets, handles, and valves. Fixes drips, leaks, and water flow issues.',
        isActive: true
      },
      { 
        id: 'toilet-repair', 
        name: 'Toilet Repair', 
        category: 'Plumbing',
        defaultPrice: 400,
        averagePrice: 520,
        minimumPrice: 350,
        maximumPrice: 750,
        estimatedDuration: '1–2 hours',
        description: 'Complete toilet repair including flush mechanisms, fill valves, flappers, and seal replacements.',
        isActive: true
      },
      { 
        id: 'drain-cleaning', 
        name: 'Drain Cleaning', 
        category: 'Plumbing',
        defaultPrice: 500,
        averagePrice: 620,
        minimumPrice: 400,
        maximumPrice: 850,
        estimatedDuration: '1–2 hours',
        description: 'Professional drain cleaning and unclogging service. Removes blockages from kitchen, bathroom, and floor drains.',
        isActive: true
      },
      { 
        id: 'pipe-replacement', 
        name: 'Pipe Replacement', 
        category: 'Plumbing',
        defaultPrice: 800,
        averagePrice: 1050,
        minimumPrice: 650,
        maximumPrice: 1500,
        estimatedDuration: '2–3 hours',
        description: 'Replacement of damaged or corroded pipes. Includes cutting, fitting, and installation of new pipes.',
        isActive: true
      },
      { 
        id: 'water-heater-repair', 
        name: 'Water Heater Repair', 
        category: 'Plumbing',
        defaultPrice: 600,
        averagePrice: 780,
        minimumPrice: 500,
        maximumPrice: 1200,
        estimatedDuration: '1–2 hours',
        description: 'Repair and maintenance of water heaters. Includes thermostat, heating element, and tank inspection.',
        isActive: true
      },
      { 
        id: 'sink-installation', 
        name: 'Sink Installation', 
        category: 'Plumbing',
        defaultPrice: 700,
        averagePrice: 920,
        minimumPrice: 600,
        maximumPrice: 1300,
        estimatedDuration: '1–2 hours',
        description: 'Complete sink installation including mounting, drain connection, and faucet setup.',
        isActive: true
      },
      { 
        id: 'shower-installation', 
        name: 'Shower Installation', 
        category: 'Plumbing',
        defaultPrice: 1200,
        averagePrice: 1580,
        minimumPrice: 1000,
        maximumPrice: 2200,
        estimatedDuration: '2–4 hours',
        description: 'Professional shower head and fixture installation. Includes connections, sealing, and testing.',
        isActive: true
      },
    ]
  },
  {
    id: 'electrical',
    name: 'Electrical',
    icon: 'bi-lightning-charge-fill',
    color: '#fbbf24',
    services: [
      { 
        id: 'outlet-repair', 
        name: 'Outlet Repair', 
        category: 'Electrical',
        defaultPrice: 250,
        averagePrice: 320,
        minimumPrice: 200,
        maximumPrice: 450,
        estimatedDuration: '30–45 mins',
        description: 'Repair or replacement of faulty electrical outlets. Ensures safe and proper power connection.',
        isActive: true
      },
      { 
        id: 'switch-replacement', 
        name: 'Switch Replacement', 
        category: 'Electrical',
        defaultPrice: 200,
        averagePrice: 280,
        minimumPrice: 150,
        maximumPrice: 400,
        estimatedDuration: '20–30 mins',
        description: 'Replacement of damaged or malfunctioning light switches. Includes testing and safety checks.',
        isActive: true
      },
      { 
        id: 'lighting-installation', 
        name: 'Lighting Installation', 
        category: 'Electrical',
        defaultPrice: 500,
        averagePrice: 650,
        minimumPrice: 400,
        maximumPrice: 950,
        estimatedDuration: '45 mins–1 hour',
        description: 'Installation of indoor and outdoor lighting fixtures. Includes wiring, mounting, and testing.',
        isActive: true
      },
      { 
        id: 'ceiling-fan-installation', 
        name: 'Ceiling Fan Installation', 
        category: 'Electrical',
        defaultPrice: 800,
        averagePrice: 1020,
        minimumPrice: 650,
        maximumPrice: 1450,
        estimatedDuration: '1–2 hours',
        description: 'Complete ceiling fan installation including mounting bracket, wiring, and balance testing.',
        isActive: true
      },
      { 
        id: 'wiring-inspection', 
        name: 'Wiring Inspection', 
        category: 'Electrical',
        defaultPrice: 600,
        averagePrice: 780,
        minimumPrice: 500,
        maximumPrice: 1100,
        estimatedDuration: '1–2 hours',
        description: 'Comprehensive electrical wiring inspection. Identifies hazards and ensures code compliance.',
        isActive: true
      },
      { 
        id: 'breaker-replacement', 
        name: 'Breaker Replacement', 
        category: 'Electrical',
        defaultPrice: 400,
        averagePrice: 520,
        minimumPrice: 350,
        maximumPrice: 750,
        estimatedDuration: '45 mins–1 hour',
        description: 'Replacement of circuit breakers. Ensures proper electrical protection and circuit safety.',
        isActive: true
      },
      { 
        id: 'electrical-troubleshooting', 
        name: 'Electrical Troubleshooting', 
        category: 'Electrical',
        defaultPrice: 500,
        averagePrice: 650,
        minimumPrice: 400,
        maximumPrice: 900,
        estimatedDuration: '1–2 hours',
        description: 'Diagnostic service to identify and resolve electrical issues. Includes testing and recommendations.',
        isActive: true
      },
      { 
        id: 'panel-upgrade', 
        name: 'Panel Upgrade', 
        category: 'Electrical',
        defaultPrice: 3000,
        averagePrice: 3850,
        minimumPrice: 2500,
        maximumPrice: 5500,
        estimatedDuration: '4–6 hours',
        description: 'Complete electrical panel upgrade. Increases capacity and improves safety for modern electrical needs.',
        isActive: true
      },
    ]
  },
  {
    id: 'house-cleaning',
    name: 'House Cleaning',
    icon: 'bi-house-fill',
    color: '#2563eb',
    services: [
      { 
        id: 'general-cleaning', 
        name: 'General Cleaning', 
        category: 'House Cleaning',
        defaultPrice: 800,
        averagePrice: 1050,
        minimumPrice: 700,
        maximumPrice: 1450,
        estimatedDuration: '2–3 hours',
        description: 'Standard house cleaning including dusting, vacuuming, mopping, and bathroom sanitization.',
        isActive: true
      },
      { 
        id: 'deep-cleaning', 
        name: 'Deep Cleaning', 
        category: 'House Cleaning',
        defaultPrice: 1500,
        averagePrice: 1950,
        minimumPrice: 1300,
        maximumPrice: 2750,
        estimatedDuration: '4–6 hours',
        description: 'Thorough deep cleaning service. Includes baseboards, behind appliances, inside cabinets, and detailed sanitization.',
        isActive: true
      },
      { 
        id: 'move-in-cleaning', 
        name: 'Move-In Cleaning', 
        category: 'House Cleaning',
        defaultPrice: 2000,
        averagePrice: 2600,
        minimumPrice: 1700,
        maximumPrice: 3600,
        estimatedDuration: '4–6 hours',
        description: 'Comprehensive move-in cleaning. Makes your new space spotless and ready for occupancy.',
        isActive: true
      },
      { 
        id: 'move-out-cleaning', 
        name: 'Move-Out Cleaning', 
        category: 'House Cleaning',
        defaultPrice: 2000,
        averagePrice: 2600,
        minimumPrice: 1700,
        maximumPrice: 3600,
        estimatedDuration: '4–6 hours',
        description: 'Complete move-out cleaning. Ensures property is clean for next tenant or final inspection.',
        isActive: true
      },
      { 
        id: 'kitchen-cleaning', 
        name: 'Kitchen Cleaning', 
        category: 'House Cleaning',
        defaultPrice: 600,
        averagePrice: 780,
        minimumPrice: 500,
        maximumPrice: 1100,
        estimatedDuration: '1–2 hours',
        description: 'Detailed kitchen cleaning including appliances, countertops, cabinets, and floor sanitization.',
        isActive: true
      },
      { 
        id: 'bathroom-cleaning', 
        name: 'Bathroom Cleaning', 
        category: 'House Cleaning',
        defaultPrice: 500,
        averagePrice: 650,
        minimumPrice: 400,
        maximumPrice: 900,
        estimatedDuration: '45 mins–1 hour',
        description: 'Complete bathroom sanitization including tiles, fixtures, toilet, shower, and mirror cleaning.',
        isActive: true
      },
      { 
        id: 'window-cleaning', 
        name: 'Window Cleaning', 
        category: 'House Cleaning',
        defaultPrice: 400,
        averagePrice: 520,
        minimumPrice: 300,
        maximumPrice: 750,
        estimatedDuration: '1–2 hours',
        description: 'Professional window cleaning inside and out. Includes frames, sills, and glass polishing.',
        isActive: true
      },
      { 
        id: 'carpet-cleaning', 
        name: 'Carpet Cleaning', 
        category: 'House Cleaning',
        defaultPrice: 1000,
        averagePrice: 1300,
        minimumPrice: 850,
        maximumPrice: 1850,
        estimatedDuration: '2–3 hours',
        description: 'Deep carpet cleaning using professional equipment. Removes stains, odors, and allergens.',
        isActive: true
      },
    ]
  },
  {
    id: 'aircon-cleaning',
    name: 'Air Conditioner Cleaning',
    icon: 'bi-snow',
    color: '#2563eb',
    services: [
      { 
        id: 'window-type-cleaning', 
        name: 'Window-Type Cleaning', 
        category: 'Air Conditioner Cleaning',
        defaultPrice: 500,
        averagePrice: 650,
        minimumPrice: 450,
        maximumPrice: 900,
        estimatedDuration: '45 mins–1 hour',
        description: 'Complete cleaning of window-type AC units. Includes filters, coils, and external cleaning.',
        isActive: true
      },
      { 
        id: 'split-type-cleaning', 
        name: 'Split-Type Cleaning', 
        category: 'Air Conditioner Cleaning',
        defaultPrice: 800,
        averagePrice: 1050,
        minimumPrice: 700,
        maximumPrice: 1450,
        estimatedDuration: '1–2 hours',
        description: 'Professional split-type AC cleaning. Includes indoor and outdoor unit, filters, and coil cleaning.',
        isActive: true
      },
      { 
        id: 'basic-maintenance', 
        name: 'Basic Maintenance', 
        category: 'Air Conditioner Cleaning',
        defaultPrice: 600,
        averagePrice: 780,
        minimumPrice: 500,
        maximumPrice: 1100,
        estimatedDuration: '45 mins–1 hour',
        description: 'Routine AC maintenance including cleaning, inspection, and performance check.',
        isActive: true
      },
      { 
        id: 'filter-cleaning', 
        name: 'Filter Cleaning', 
        category: 'Air Conditioner Cleaning',
        defaultPrice: 300,
        averagePrice: 400,
        minimumPrice: 250,
        maximumPrice: 550,
        estimatedDuration: '30–45 mins',
        description: 'Thorough AC filter cleaning and sanitization. Improves air quality and cooling efficiency.',
        isActive: true
      },
      { 
        id: 'inspection', 
        name: 'Inspection', 
        category: 'Air Conditioner Cleaning',
        defaultPrice: 400,
        averagePrice: 520,
        minimumPrice: 350,
        maximumPrice: 700,
        estimatedDuration: '30–45 mins',
        description: 'Complete AC system inspection. Identifies issues and provides maintenance recommendations.',
        isActive: true
      },
      { 
        id: 'freon-recharge', 
        name: 'Freon Recharge', 
        category: 'Air Conditioner Cleaning',
        defaultPrice: 1200,
        averagePrice: 1580,
        minimumPrice: 1000,
        maximumPrice: 2200,
        estimatedDuration: '1–2 hours',
        description: 'Refrigerant recharge service. Restores cooling efficiency and fixes low freon issues.',
        isActive: true
      },
      { 
        id: 'compressor-repair', 
        name: 'Compressor Repair', 
        category: 'Air Conditioner Cleaning',
        defaultPrice: 2000,
        averagePrice: 2600,
        minimumPrice: 1700,
        maximumPrice: 3600,
        estimatedDuration: '2–4 hours',
        description: 'Professional AC compressor repair. Diagnoses and fixes compressor issues for optimal cooling.',
        isActive: true
      },
      { 
        id: 'installation', 
        name: 'Installation', 
        category: 'Air Conditioner Cleaning',
        defaultPrice: 1500,
        averagePrice: 1950,
        minimumPrice: 1250,
        maximumPrice: 2750,
        estimatedDuration: '2–3 hours',
        description: 'Complete AC installation service. Includes mounting, connections, and system testing.',
        isActive: true
      },
    ]
  }
];

// Helper function to get all services flat
export const getAllServices = () => {
  return serviceCategories.flatMap(category => 
    category.services.map(service => ({
      ...service,
      categoryId: category.id,
      categoryName: category.name,
    }))
  );
};

// Helper function to get services by category
export const getServicesByCategory = (categoryId) => {
  const category = serviceCategories.find(c => c.id === categoryId);
  return category ? category.services : [];
};

// ID Types for verification
export const idTypes = [
  { value: 'national-id', label: 'Philippine National ID' },
  { value: 'drivers-license', label: "Driver's License" },
  { value: 'passport', label: 'Passport' },
  { value: 'umid', label: 'UMID' },
  { value: 'prc-id', label: 'PRC ID' },
  { value: 'postal-id', label: 'Postal ID' },
  { value: 'voters-id', label: "Voter's ID" },
];
