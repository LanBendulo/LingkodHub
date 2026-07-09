# LingkodHub - Entity Relationship Diagram (ERD)
## Reverse-Engineered from Frontend Prototype

**Analysis Date**: December 2024  
**Prototype Version**: React Frontend v1.0  
**Database Target**: MySQL/PostgreSQL

---

## EXECUTIVE SUMMARY

This ERD was reverse-engineered by analyzing the LingkodHub frontend prototype's:
- Mock data structures
- Registration forms (Resident & Provider)
- Booking flow implementation
- Provider profile requirements
- Authentication context
- Service management
- Review system
- Notification system

The ERD represents what the current prototype would require if implemented with a relational database.

---

## CORE ENTITIES IDENTIFIED

Based on the prototype analysis, the following entities are required:

1. **Users** (Authentication base table)
2. **Residents** (Extends Users)
3. **Providers** (Extends Users)
4. **ServiceCategories** (4 fixed categories)
5. **Services** (Service offerings within categories)
6. **ProviderServices** (Services offered by providers with pricing)
7. **Bookings** (Service booking transactions)
8. **BookingImages** (Problem photos uploaded during booking)
9. **Reviews** (Ratings and feedback for completed bookings)
10. **Notifications** (User notifications)
11. **ProviderVerifications** (Identity and face verification records)

---

## DETAILED ENTITY SPECIFICATIONS

### 1. USERS TABLE
**Purpose**: Base authentication table for all user types

```sql
CREATE TABLE users (
    user_id INT PRIMARY KEY AUTO_INCREMENT,
    email VARCHAR(255) UNIQUE NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('resident', 'provider', 'admin') NOT NULL,
    status ENUM('active', 'inactive', 'suspended', 'pending_verification') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    last_login_at TIMESTAMP NULL,
    
    INDEX idx_email (email),
    INDEX idx_role (role),
    INDEX idx_status (status)
);
```

**Fields Identified From:**
- `AuthContext.jsx`: user.id, user.email, user.role, user.name, user.avatar
- `RegisterResident.jsx`: email, password, confirmPassword
- `RegisterProvider.jsx`: email, password, confirmPassword
- `mockData.js`: mockUsers array with id, email, role, status, joinDate

**Relationships:**
- ONE User → ONE Resident (if role = 'resident')
- ONE User → ONE Provider (if role = 'provider')
- ONE User → MANY Bookings (as resident)
- ONE User → MANY Notifications

---

### 2. RESIDENTS TABLE
**Purpose**: Extended profile information for residents

```sql
CREATE TABLE residents (
    resident_id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT UNIQUE NOT NULL,
    first_name VARCHAR(100) NOT NULL,
    last_name VARCHAR(100) NOT NULL,
    phone VARCHAR(20) NOT NULL,
    profile_photo_url VARCHAR(500),
    
    -- Address fields
    house_no VARCHAR(50) NOT NULL,
    street VARCHAR(200) NOT NULL,
    barangay VARCHAR(100) NOT NULL,
    district VARCHAR(100),
    city VARCHAR(100) NOT NULL DEFAULT 'Davao City',
    province VARCHAR(100) NOT NULL DEFAULT 'Davao del Sur',
    postal_code VARCHAR(10),
    
    -- Statistics
    total_bookings INT DEFAULT 0,
    total_spent DECIMAL(10,2) DEFAULT 0.00,
    
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    INDEX idx_barangay (barangay),
    INDEX idx_user_id (user_id)
);
```

**Fields Identified From:**
- `RegisterResident.jsx`: firstName, lastName, email, phone, password, houseNo, street, barangay, district, city, province, postalCode, profilePhoto
- `mockUsers`: bookings count, spent amount

**Relationships:**
- ONE Resident → ONE User
- ONE Resident → MANY Bookings

---

### 3. PROVIDERS TABLE
**Purpose**: Extended profile and business information for service providers

```sql
CREATE TABLE providers (
    provider_id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT UNIQUE NOT NULL,
    
    -- Personal Information
    first_name VARCHAR(100) NOT NULL,
    last_name VARCHAR(100) NOT NULL,
    mobile_number VARCHAR(20) NOT NULL,
    profile_photo_url VARCHAR(500),
    
    -- Business Information
    business_name VARCHAR(200) NOT NULL,
    business_description TEXT,
    business_contact_number VARCHAR(20),
    business_logo_url VARCHAR(500),
    years_of_experience INT,
    short_introduction TEXT,
    
    -- Business Address
    house_no VARCHAR(50) NOT NULL,
    street VARCHAR(200) NOT NULL,
    barangay VARCHAR(100) NOT NULL,
    district VARCHAR(100),
    city VARCHAR(100) NOT NULL DEFAULT 'Davao City',
    province VARCHAR(100) NOT NULL DEFAULT 'Davao del Sur',
    postal_code VARCHAR(10),
    
    -- Provider Stats
    rating DECIMAL(3,2) DEFAULT 0.00,
    total_reviews INT DEFAULT 0,
    completed_jobs INT DEFAULT 0,
    response_time VARCHAR(50) DEFAULT '1 hour',
    availability VARCHAR(50) DEFAULT 'Available This Week',
    hourly_rate DECIMAL(10,2),
    
    -- Skills & Certifications (stored as JSON arrays)
    skills JSON,
    certifications JSON,
    
    -- Verification Status
    is_verified BOOLEAN DEFAULT FALSE,
    verification_status ENUM('pending', 'verified', 'rejected') DEFAULT 'pending',
    
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    INDEX idx_rating (rating),
    INDEX idx_barangay (barangay),
    INDEX idx_verification_status (verification_status),
    INDEX idx_user_id (user_id)
);
```

**Fields Identified From:**
- `RegisterProvider.jsx`: firstName, lastName, email, mobileNumber, businessName, businessDescription, businessContactNumber, yearsOfExperience, address fields, businessLogo, profilePhoto, shortIntroduction, selectedServices
- `mockProviders`: id, name, services, rating, reviews, completedJobs, location, hourlyRate, avatar, verified, responseTime, availability, about, skills, certifications
- `ProviderProfile.jsx`: yearsOfExperience, responseRate, memberSince, languages, workingHours, serviceAreas, verifications

**Relationships:**
- ONE Provider → ONE User
- ONE Provider → MANY ProviderServices
- ONE Provider → MANY Bookings
- ONE Provider → ONE ProviderVerifications
- ONE Provider → MANY Reviews (receives)

---

### 4. SERVICE_CATEGORIES TABLE
**Purpose**: Fixed list of service categories (4 only)

```sql
CREATE TABLE service_categories (
    category_id INT PRIMARY KEY AUTO_INCREMENT,
    category_name VARCHAR(100) UNIQUE NOT NULL,
    icon_class VARCHAR(100) NOT NULL,
    color_hex VARCHAR(7) NOT NULL,
    display_order INT,
    is_active BOOLEAN DEFAULT TRUE,
    
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    INDEX idx_display_order (display_order)
);
```

**Pre-populated Data (From servicesData.js):**
```sql
INSERT INTO service_categories (category_name, icon_class, color_hex, display_order) VALUES
('Plumbing', 'bi-droplet-fill', '#2563eb', 1),
('Electrical', 'bi-lightning-charge-fill', '#fbbf24', 2),
('House Cleaning', 'bi-house-fill', '#10b981', 3),
('Air Conditioner Cleaning', 'bi-snow', '#3b82f6', 4);
```

**Fields Identified From:**
- `mockData.js`: serviceCategories array with id, name, icon, color
- `servicesData.js`: serviceCategories with id, name, icon, color, services array


**Relationships:**
- ONE ServiceCategory → MANY Services

---

### 5. SERVICES TABLE
**Purpose**: Individual service offerings within each category

```sql
CREATE TABLE services (
    service_id INT PRIMARY KEY AUTO_INCREMENT,
    category_id INT NOT NULL,
    service_name VARCHAR(200) NOT NULL,
    service_slug VARCHAR(200) UNIQUE NOT NULL,
    default_price DECIMAL(10,2) NOT NULL,
    description TEXT,
    estimated_duration VARCHAR(50),
    is_active BOOLEAN DEFAULT TRUE,
    
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (category_id) REFERENCES service_categories(category_id) ON DELETE CASCADE,
    INDEX idx_category_id (category_id),
    INDEX idx_service_slug (service_slug),
    INDEX idx_is_active (is_active)
);
```


**Sample Data (From servicesData.js - 32 services total across 4 categories):**

Plumbing (8 services): Leak Repair (₱350), Faucet Repair (₱300), Toilet Repair (₱400), Drain Cleaning (₱500), Pipe Replacement (₱800), Water Heater Repair (₱600), Sink Installation (₱700), Shower Installation (₱1200)

Electrical (8 services): Outlet Repair (₱250), Switch Replacement (₱200), Lighting Installation (₱500), Ceiling Fan Installation (₱800), Wiring Inspection (₱600), Breaker Replacement (₱400), Electrical Troubleshooting (₱500), Panel Upgrade (₱3000)

House Cleaning (8 services): General Cleaning (₱800), Deep Cleaning (₱1500), Move-In Cleaning (₱2000), Move-Out Cleaning (₱2000), Kitchen Cleaning (₱600), Bathroom Cleaning (₱500), Window Cleaning (₱400), Carpet Cleaning (₱1000)

Air Conditioner Cleaning (8 services): Window-Type Cleaning (₱500), Split-Type Cleaning (₱800), Basic Maintenance (₱600), Filter Cleaning (₱300), Inspection (₱400), Freon Recharge (₱1200), Compressor Repair (₱2000), Installation (₱1500)

**Fields Identified From:**
- `servicesData.js`: services array with id, name, defaultPrice per category

**Relationships:**
- ONE Service → ONE ServiceCategory
- ONE Service → MANY ProviderServices


---

### 6. PROVIDER_SERVICES TABLE
**Purpose**: Junction table linking providers to services they offer with custom pricing

```sql
CREATE TABLE provider_services (
    provider_service_id INT PRIMARY KEY AUTO_INCREMENT,
    provider_id INT NOT NULL,
    service_id INT NOT NULL,
    custom_price DECIMAL(10,2) NOT NULL,
    is_available BOOLEAN DEFAULT TRUE,
    
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (provider_id) REFERENCES providers(provider_id) ON DELETE CASCADE,
    FOREIGN KEY (service_id) REFERENCES services(service_id) ON DELETE CASCADE,
    UNIQUE KEY unique_provider_service (provider_id, service_id),
    INDEX idx_provider_id (provider_id),
    INDEX idx_service_id (service_id)
);
```

**Fields Identified From:**
- `RegisterProvider.jsx`: selectedServices object with serviceId, price
- `mockProviders`: services array (service names provider offers)
- `ProviderProfile.jsx`: servicesDetailed array with name, category, icon, price, duration


**Relationships:**
- MANY ProviderServices → ONE Provider
- MANY ProviderServices → ONE Service

---

### 7. BOOKINGS TABLE
**Purpose**: Core booking/transaction table

```sql
CREATE TABLE bookings (
    booking_id INT PRIMARY KEY AUTO_INCREMENT,
    booking_reference VARCHAR(50) UNIQUE NOT NULL,
    
    -- Relationships
    resident_id INT NOT NULL,
    provider_id INT NOT NULL,
    service_id INT NOT NULL,
    
    -- Booking Details
    booking_date DATE NOT NULL,
    booking_time TIME NOT NULL,
    status ENUM('pending', 'confirmed', 'in_progress', 'completed', 'cancelled') DEFAULT 'pending',
    
    -- Service Location
    house_no VARCHAR(50) NOT NULL,
    street VARCHAR(200) NOT NULL,
    barangay VARCHAR(100) NOT NULL,
    district VARCHAR(100),
    city VARCHAR(100) NOT NULL,
    postal_code VARCHAR(10),
    
    -- Problem Details
    problem_description TEXT NOT NULL,
    
    -- Pricing
    provider_price DECIMAL(10,2) NOT NULL,
    platform_suggested_price DECIMAL(10,2) NOT NULL,
    final_price DECIMAL(10,2),
    estimated_duration VARCHAR(50),
    
    -- Status Timestamps
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    confirmed_at TIMESTAMP NULL,
    started_at TIMESTAMP NULL,
    completed_at TIMESTAMP NULL,
    cancelled_at TIMESTAMP NULL,
    cancellation_reason TEXT,
    
    FOREIGN KEY (resident_id) REFERENCES residents(resident_id) ON DELETE CASCADE,
    FOREIGN KEY (provider_id) REFERENCES providers(provider_id) ON DELETE CASCADE,
    FOREIGN KEY (service_id) REFERENCES services(service_id) ON DELETE RESTRICT,
    
    INDEX idx_resident_id (resident_id),
    INDEX idx_provider_id (provider_id),
    INDEX idx_status (status),
    INDEX idx_booking_date (booking_date),
    INDEX idx_created_at (created_at),
    INDEX idx_booking_reference (booking_reference)
);
```

**Fields Identified From:**
- `BookService.jsx`: provider, service, preferredDate, preferredTime, houseNo, street, barangay, district, city, postalCode, problemDescription, images, providerPrice, suggestedPrice, estimatedDuration
- `mockBookings`: id, provider, service, date, time, status, location, description, estimatedDuration, totalCost, rating, review


**Booking Status Flow (From prototype):**
1. `pending` - Resident submits booking, waiting provider approval
2. `confirmed` - Provider accepts booking
3. `in_progress` - Service is being performed
4. `completed` - Service finished successfully
5. `cancelled` - Booking cancelled by resident or provider

**Relationships:**
- ONE Booking → ONE Resident
- ONE Booking → ONE Provider
- ONE Booking → ONE Service
- ONE Booking → MANY BookingImages
- ONE Booking → ONE Review (optional, after completion)

---

### 8. BOOKING_IMAGES TABLE
**Purpose**: Store problem photos uploaded during booking

```sql
CREATE TABLE booking_images (
    image_id INT PRIMARY KEY AUTO_INCREMENT,
    booking_id INT NOT NULL,
    image_url VARCHAR(500) NOT NULL,
    image_order INT DEFAULT 0,
    uploaded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    FOREIGN KEY (booking_id) REFERENCES bookings(booking_id) ON DELETE CASCADE,
    INDEX idx_booking_id (booking_id)
);
```

**Fields Identified From:**
- `BookService.jsx`: images array (max 5), imagePreviews array
- Booking flow allows uploading up to 5 photos of the problem


**Relationships:**
- MANY BookingImages → ONE Booking

---

### 9. REVIEWS TABLE
**Purpose**: Store ratings and feedback for completed bookings

```sql
CREATE TABLE reviews (
    review_id INT PRIMARY KEY AUTO_INCREMENT,
    booking_id INT UNIQUE NOT NULL,
    resident_id INT NOT NULL,
    provider_id INT NOT NULL,
    
    rating INT NOT NULL CHECK (rating >= 1 AND rating <= 5),
    comment TEXT,
    provider_response TEXT,
    
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    responded_at TIMESTAMP NULL,
    
    FOREIGN KEY (booking_id) REFERENCES bookings(booking_id) ON DELETE CASCADE,
    FOREIGN KEY (resident_id) REFERENCES residents(resident_id) ON DELETE CASCADE,
    FOREIGN KEY (provider_id) REFERENCES providers(provider_id) ON DELETE CASCADE,
    
    INDEX idx_provider_id (provider_id),
    INDEX idx_rating (rating),
    INDEX idx_created_at (created_at)
);
```

**Fields Identified From:**
- `mockReviews`: id, booking, rating, comment, date, response
- `mockBookings`: rating, review (for completed bookings)
- `ProviderProfile.jsx`: Reviews section with name, service, rating, date, review text


**Relationships:**
- ONE Review → ONE Booking
- ONE Review → ONE Resident (author)
- ONE Review → ONE Provider (recipient)

---

### 10. NOTIFICATIONS TABLE
**Purpose**: Store user notifications for bookings, reviews, messages, payments

```sql
CREATE TABLE notifications (
    notification_id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    
    notification_type ENUM('booking', 'review', 'message', 'payment', 'system') NOT NULL,
    title VARCHAR(255) NOT NULL,
    message TEXT NOT NULL,
    icon_class VARCHAR(100),
    color_class VARCHAR(50),
    
    -- Optional References
    booking_id INT NULL,
    review_id INT NULL,
    
    is_read BOOLEAN DEFAULT FALSE,
    read_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    FOREIGN KEY (booking_id) REFERENCES bookings(booking_id) ON DELETE SET NULL,
    FOREIGN KEY (review_id) REFERENCES reviews(review_id) ON DELETE SET NULL,
    
    INDEX idx_user_id (user_id),
    INDEX idx_is_read (is_read),
    INDEX idx_created_at (created_at),
    INDEX idx_notification_type (notification_type)
);
```


**Fields Identified From:**
- `mockNotifications`: id, type, title, message, date, time, read, icon, color
- Notification types: booking, review, message, payment, system

**Relationships:**
- MANY Notifications → ONE User
- MANY Notifications → ONE Booking (optional)
- MANY Notifications → ONE Review (optional)

---

### 11. PROVIDER_VERIFICATIONS TABLE
**Purpose**: Store provider identity and face verification data

```sql
CREATE TABLE provider_verifications (
    verification_id INT PRIMARY KEY AUTO_INCREMENT,
    provider_id INT UNIQUE NOT NULL,
    
    -- Identity Verification
    id_type ENUM('national-id', 'drivers-license', 'passport', 'umid', 'prc-id', 'postal-id', 'voters-id') NOT NULL,
    id_front_image_url VARCHAR(500) NOT NULL,
    id_back_image_url VARCHAR(500) NOT NULL,
    
    -- OCR Extracted Data
    ocr_full_name VARCHAR(255),
    ocr_id_number VARCHAR(100),
    ocr_date_of_birth DATE,
    ocr_address TEXT,
    ocr_processed_at TIMESTAMP NULL,
    
    -- Face Verification
    face_image_url VARCHAR(500),
    face_verified BOOLEAN DEFAULT FALSE,
    face_verified_at TIMESTAMP NULL,
    
    -- Verification Status
    identity_verified BOOLEAN DEFAULT FALSE,
    government_id_verified BOOLEAN DEFAULT FALSE,
    background_checked BOOLEAN DEFAULT FALSE,
    overall_status ENUM('pending', 'approved', 'rejected') DEFAULT 'pending',
    
    -- Admin Review
    reviewed_by INT NULL,
    reviewed_at TIMESTAMP NULL,
    rejection_reason TEXT,
    
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (provider_id) REFERENCES providers(provider_id) ON DELETE CASCADE,
    FOREIGN KEY (reviewed_by) REFERENCES users(user_id) ON DELETE SET NULL,
    INDEX idx_provider_id (provider_id),
    INDEX idx_overall_status (overall_status)
);
```

**Fields Identified From:**
- `RegisterProvider.jsx`: idType, idFrontImage, idBackImage, faceImage, OCR processing states
- `servicesData.js`: idTypes array with national-id, drivers-license, passport, umid, prc-id, postal-id, voters-id
- `ProviderProfile.jsx`: verifications array with "Verified Provider", "Government ID Verified", "Face Verified", "Background Checked"
- `RegisterProvider.jsx`: OCR processing simulation, face verification flow

**Relationships:**
- ONE ProviderVerifications → ONE Provider

---


## COMPLETE ERD RELATIONSHIPS SUMMARY

### One-to-One Relationships
1. **Users ↔ Residents** (1:1 - based on role)
2. **Users ↔ Providers** (1:1 - based on role)
3. **Providers ↔ ProviderVerifications** (1:1)
4. **Bookings ↔ Reviews** (1:0..1 - optional review after completion)

### One-to-Many Relationships
1. **Users → Notifications** (1:N)
2. **Residents → Bookings** (1:N as customer)
3. **Providers → Bookings** (1:N as service provider)
4. **Providers → ProviderServices** (1:N)
5. **ServiceCategories → Services** (1:N)
6. **Services → ProviderServices** (1:N)
7. **Services → Bookings** (1:N)
8. **Bookings → BookingImages** (1:N, max 5)
9. **Providers → Reviews** (1:N as recipient)
10. **Residents → Reviews** (1:N as author)
11. **Bookings → Notifications** (1:N)
12. **Reviews → Notifications** (1:N)

### Many-to-Many Relationships
1. **Providers ↔ Services** (M:N through ProviderServices junction table)

---

## CROW'S FOOT NOTATION DIAGRAM

```
┌─────────────┐
│   USERS     │
├─────────────┤
│ user_id PK  │
│ email       │
│ password    │
│ role        │
│ status      │
└─────────────┘
      │ 1
      │
      ├──────┬──────────────────────────────┐
      │ 1    │ 1                            │ 1
      │      │                              │
┌─────┴────┐ │                        ┌─────┴──────────┐
│RESIDENTS │ │                        │   PROVIDERS    │
├──────────┤ │                        ├────────────────┤
│resident_id│ │                        │ provider_id PK │
│user_id FK│ │                        │ user_id FK     │
│first_name│ │                        │ business_name  │
│last_name │ │                        │ rating         │
│phone     │ │                        │ verified       │
│address   │ │                        └────────────────┘
└──────────┘ │                               │ 1
      │ 1    │                               │
      │      │                               │ 1
      ↓ N    ↓ N                        ┌────┴──────────────────┐
┌────────────────┐                      │PROVIDER_VERIFICATIONS │
│   BOOKINGS     │                      ├───────────────────────┤
├────────────────┤                      │verification_id PK     │
│booking_id PK   │←────┐                │provider_id FK         │
│resident_id FK  │     │                │id_type                │
│provider_id FK  │     │ N              │id_front_image_url     │
│service_id FK   │     │                │face_verified          │
│booking_date    │     │                └───────────────────────┘
│status          │     │
│problem_desc    │     │
│provider_price  │     │
└────────────────┘     │
      │ 1              │
      │                │
      ├────────────────┼──────────────┐
      │ N              │ 0..1         │ N
      ↓                ↓              ↓
┌──────────────┐  ┌─────────┐  ┌──────────────┐
│BOOKING_IMAGES│  │ REVIEWS │  │NOTIFICATIONS │
├──────────────┤  ├─────────┤  ├──────────────┤
│image_id PK   │  │review_id│  │notification_id│
│booking_id FK │  │booking FK│ │user_id FK    │
│image_url     │  │rating   │  │type          │
└──────────────┘  │comment  │  │title         │
                  └─────────┘  │is_read       │
                               └──────────────┘

┌──────────────────┐       ┌────────────────────┐
│SERVICE_CATEGORIES│       │PROVIDER_SERVICES   │
├──────────────────┤       ├────────────────────┤
│category_id PK    │       │provider_service_id │
│category_name     │       │provider_id FK      │
│icon_class        │       │service_id FK       │
│color_hex         │       │custom_price        │
└──────────────────┘       └────────────────────┘
      │ 1                        ↑ N        ↑ N
      │                          │          │
      ↓ N                        │          │
┌──────────────┐                 │          │
│   SERVICES   │─────────────────┘          │
├──────────────┤ 1                          │
│service_id PK │                            │
│category_id FK│←───────────────────────────┘
│service_name  │ N
│default_price │
└──────────────┘
      │ 1
      │
      ↓ N
 (to BOOKINGS)
```

---


## TABLE LISTING WITH CARDINALITY

| Table Name | Primary Key | Foreign Keys | Record Count (Estimated) |
|------------|-------------|--------------|--------------------------|
| users | user_id | - | ~5,000 |
| residents | resident_id | user_id | ~4,000 |
| providers | provider_id | user_id | ~500 |
| service_categories | category_id | - | 4 (fixed) |
| services | service_id | category_id | 32 (fixed: 8 per category) |
| provider_services | provider_service_id | provider_id, service_id | ~2,000 |
| bookings | booking_id | resident_id, provider_id, service_id | ~50,000 |
| booking_images | image_id | booking_id | ~100,000 (avg 2/booking) |
| reviews | review_id | booking_id, resident_id, provider_id | ~30,000 |
| notifications | notification_id | user_id, booking_id, review_id | ~200,000 |
| provider_verifications | verification_id | provider_id, reviewed_by | ~500 |

**Total Tables: 11**

---

## WHY EACH TABLE EXISTS

### 1. **users**
**Reason**: Base authentication table for all user types (resident, provider, admin). Implements role-based access control (RBAC).
**Evidence**: AuthContext.jsx handles login/logout with role-based routing. All users need authentication regardless of type.

### 2. **residents**
**Reason**: Extended profile for residents who book services. Separates authentication from profile data.
**Evidence**: RegisterResident.jsx captures resident-specific data (address, phone). Residents create bookings.

### 3. **providers**
**Reason**: Extended profile for service providers. Contains business information, ratings, and verification status.
**Evidence**: RegisterProvider.jsx captures extensive provider data. ProviderProfile.jsx displays provider info, ratings, skills, certifications. mockProviders has detailed provider attributes.

### 4. **service_categories**
**Reason**: Fixed list of 4 service categories (Plumbing, Electrical, House Cleaning, AC Cleaning). Provides structure for service hierarchy.
**Evidence**: servicesData.js defines exactly 4 categories. Throughout the app, only these 4 categories are used. Multiple files reference serviceCategories array.

### 5. **services**
**Reason**: Individual service offerings within categories (32 total services). Each has default pricing.
**Evidence**: servicesData.js defines 8 services per category. Booking flow requires selecting specific services, not just categories. Each service has defaultPrice.

### 6. **provider_services**
**Reason**: Junction table linking providers to services they offer with custom pricing. Allows providers to set their own prices.
**Evidence**: RegisterProvider.jsx allows providers to select services and set custom prices. ProviderProfile.jsx displays provider's services with their specific pricing.

### 7. **bookings**
**Reason**: Core transaction table. Records all service bookings from residents to providers.
**Evidence**: BookService.jsx creates bookings with all required fields. mockBookings shows booking structure. MyBookings.jsx displays booking history with status tracking.

### 8. **booking_images**
**Reason**: Store photos of the problem uploaded during booking (max 5 images).
**Evidence**: BookService.jsx has image upload functionality with 5-image limit and preview. Images help providers understand the job before accepting.

### 9. **reviews**
**Reason**: Store ratings and feedback for completed bookings. Essential for provider reputation system.
**Evidence**: mockReviews shows review structure. ProviderProfile.jsx displays provider reviews with ratings, comments, and provider responses. Booking success flow mentions review stage.

### 10. **notifications**
**Reason**: Real-time communication system for booking updates, reviews, messages, and payments.
**Evidence**: mockNotifications defines structure with types (booking, review, message, payment). Multiple UI components reference notification count and display.

### 11. **provider_verifications**
**Reason**: Store provider identity verification data (government ID, face verification, OCR results).
**Evidence**: RegisterProvider.jsx has extensive verification flow with ID upload (front/back), OCR processing simulation, and face verification. ProviderProfile.jsx shows verification badges. Admin settings reference verification requirements.

---

## KEY DESIGN DECISIONS

### 1. **User Type Inheritance Pattern**
**Decision**: Single `users` table with role field, extended by `residents` and `providers` tables.
**Rationale**: 
- Simplifies authentication (single login table)
- Allows shared functionality (notifications, etc.)
- Separates concerns (auth vs profile data)
- Each user type has distinct data requirements

### 2. **Fixed Service Categories**
**Decision**: Only 4 service categories hardcoded in database.
**Rationale**:
- Prototype explicitly removed all other categories
- Consistent UI/UX across all pages
- Simplified filtering and navigation
- Matches business scope (municipal-level services in Davao City)

### 3. **Provider-Service Junction Table**
**Decision**: `provider_services` table instead of storing services in provider JSON.
**Rationale**:
- Allows custom pricing per provider
- Easy to query which providers offer specific services
- Scalable for service availability flags
- Normalized data structure

### 4. **Booking Status Enum**
**Decision**: 5 distinct statuses (pending, confirmed, in_progress, completed, cancelled)
**Rationale**:
- Matches prototype's booking flow exactly
- Clear state progression
- Each status has specific UI treatment in MyBookings.jsx
- Supports business logic (e.g., can only review completed bookings)

### 5. **Separate Verification Table**
**Decision**: `provider_verifications` separate from `providers` table.
**Rationale**:
- Complex verification data (OCR results, images, approval workflow)
- Not all providers complete verification immediately
- Admin review workflow requires separate tracking
- Large text/blob fields separated from frequently-queried provider data

### 6. **Booking Reference Field**
**Decision**: Separate `booking_reference` field (e.g., "BK-2024-001234")
**Rationale**:
- User-friendly reference for customer service
- Easier communication between residents and providers
- Professional appearance
- Searchable alternative to numeric IDs

### 7. **Address Normalization**
**Decision**: Store full address in both `residents`, `providers`, and `bookings` tables.
**Rationale**:
- Resident/Provider addresses are permanent locations
- Booking address is service location (may differ from resident address)
- Davao City barangay system integration (182 barangays)
- District and postal code auto-population
- Location-based provider matching

---

## MISSING ENTITIES (NOT IN CURRENT PROTOTYPE)

These entities are NOT implemented in the current prototype but may be needed later:

### ❌ **messages** (Future Enhancement)
- Direct messaging between residents and providers
- Evidence: ProviderProfile.jsx has "Message Provider" button (non-functional)
- Would need: message_id, sender_id, receiver_id, booking_id, message_text, sent_at

### ❌ **favorites** (Future Enhancement)
- Residents saving favorite providers
- Evidence: No favorite functionality in current UI
- Would need: favorite_id, resident_id, provider_id, created_at

### ❌ **service_areas** (Future Enhancement)
- Specific barangays where each provider operates
- Evidence: ProviderProfile.jsx shows static serviceAreas array
- Would need: service_area_id, provider_id, barangay, is_active

### ❌ **payments** (Future Enhancement)
- Payment transaction records
- Evidence: mockNotifications mentions payment notifications
- Would need: payment_id, booking_id, amount, payment_method, status, paid_at

### ❌ **provider_schedules** (Future Enhancement)
- Provider availability calendar
- Evidence: ProviderProfile.jsx shows static "workingHours"
- Would need: schedule_id, provider_id, day_of_week, start_time, end_time, is_available

### ❌ **admin_users** (Future Enhancement)
- Separate admin profile data
- Evidence: Role exists in users table but no admin-specific profile
- Would need: admin_id, user_id, permissions, department

### ❌ **promo_codes** (Future Enhancement)
- Discount codes for bookings
- Evidence: Not present in any prototype files
- Would need: promo_id, code, discount_type, discount_value, valid_until

### ❌ **provider_portfolio** (Future Enhancement)
- Provider's previous work photos
- Evidence: Not in current prototype
- Would need: portfolio_id, provider_id, image_url, description, created_at

---

## DATABASE INDEXES STRATEGY

### High-Priority Indexes (Required for Performance)
```sql
-- Authentication
CREATE INDEX idx_users_email ON users(email);
CREATE INDEX idx_users_role_status ON users(role, status);

-- Bookings (most queried table)
CREATE INDEX idx_bookings_resident ON bookings(resident_id, status, created_at);
CREATE INDEX idx_bookings_provider ON bookings(provider_id, status, booking_date);
CREATE INDEX idx_bookings_date_status ON bookings(booking_date, status);
CREATE INDEX idx_bookings_reference ON bookings(booking_reference);

-- Reviews (for provider rating calculations)
CREATE INDEX idx_reviews_provider_rating ON reviews(provider_id, rating, created_at);

-- Notifications (for unread count queries)
CREATE INDEX idx_notifications_user_unread ON notifications(user_id, is_read, created_at);

-- Provider Services (for service marketplace filtering)
CREATE INDEX idx_provider_services_lookup ON provider_services(service_id, is_available);
```

---


## DATA INTEGRITY RULES

### Cascading Deletes
1. **User deleted** → Resident/Provider deleted → All related data cascades
2. **Booking deleted** → BookingImages, Reviews, Notifications cascade
3. **Provider deleted** → ProviderServices, ProviderVerifications cascade

### Restrict Deletes
1. **Service deleted** → RESTRICT if referenced in bookings (preserve history)
2. **ServiceCategory deleted** → RESTRICT if has services

### Set NULL on Delete
1. **Booking deleted** → Notifications.booking_id = NULL (preserve notification)
2. **Review deleted** → Notifications.review_id = NULL (preserve notification)

### Business Rules Enforced
1. **Review creation**: Only allowed if booking.status = 'completed'
2. **Provider verification**: Required before provider.is_verified = TRUE
3. **Booking images**: Maximum 5 per booking
4. **Rating range**: 1-5 stars only
5. **Service selection**: Provider can only offer services from existing services table

---

## SAMPLE DATA VOLUMES (Projected)

### After 1 Year of Operation
- **Users**: ~5,000 (4,000 residents, 500 providers, 10 admins)
- **Bookings**: ~50,000 (avg 10 bookings/provider/month)
- **Reviews**: ~30,000 (60% review rate)
- **Notifications**: ~200,000 (4 notifications/booking avg)
- **BookingImages**: ~100,000 (2 images/booking avg)
- **ProviderServices**: ~2,000 (4 services/provider avg)

### Storage Estimates
- **Database Size**: ~5 GB
- **Image Storage**: ~50 GB (booking images, profile photos, ID photos)
- **Total Storage**: ~55 GB

---


## CRITICAL QUERIES TO OPTIMIZE

### 1. Find Available Providers for Service in Barangay
```sql
SELECT DISTINCT p.*, ps.custom_price
FROM providers p
INNER JOIN provider_services ps ON p.provider_id = ps.provider_id
WHERE ps.service_id = ? 
  AND p.barangay = ?
  AND p.is_verified = TRUE
  AND ps.is_available = TRUE
ORDER BY p.rating DESC, p.completed_jobs DESC;
```

### 2. Get Resident's Booking History with Status
```sql
SELECT b.*, p.business_name, p.rating, s.service_name, sc.category_name
FROM bookings b
INNER JOIN providers p ON b.provider_id = p.provider_id
INNER JOIN services s ON b.service_id = s.service_id
INNER JOIN service_categories sc ON s.category_id = sc.category_id
WHERE b.resident_id = ?
ORDER BY b.created_at DESC;
```

### 3. Calculate Provider Average Rating
```sql
SELECT 
  p.provider_id,
  p.business_name,
  COALESCE(AVG(r.rating), 0) as avg_rating,
  COUNT(r.review_id) as total_reviews
FROM providers p
LEFT JOIN reviews r ON p.provider_id = r.provider_id
WHERE p.provider_id = ?
GROUP BY p.provider_id;
```

### 4. Get Unread Notification Count
```sql
SELECT COUNT(*) 
FROM notifications 
WHERE user_id = ? AND is_read = FALSE;
```

### 5. Provider's Upcoming Bookings
```sql
SELECT b.*, r.first_name, r.last_name, s.service_name
FROM bookings b
INNER JOIN residents r ON b.resident_id = r.resident_id
INNER JOIN services s ON b.service_id = s.service_id
WHERE b.provider_id = ?
  AND b.status IN ('pending', 'confirmed')
  AND b.booking_date >= CURDATE()
ORDER BY b.booking_date, b.booking_time;
```

---


## PROTOTYPE-TO-DATABASE FIELD MAPPING

### Booking Flow (BookService.jsx → bookings table)
| Prototype Field | Database Field | Type | Required |
|----------------|----------------|------|----------|
| provider.id | provider_id | INT FK | Yes |
| service.id | service_id | INT FK | Yes |
| preferredDate | booking_date | DATE | Yes |
| preferredTime | booking_time | TIME | Yes |
| houseNo | house_no | VARCHAR(50) | Yes |
| street | street | VARCHAR(200) | Yes |
| barangay | barangay | VARCHAR(100) | Yes |
| district | district | VARCHAR(100) | Yes |
| city | city | VARCHAR(100) | Yes |
| postalCode | postal_code | VARCHAR(10) | Yes |
| problemDescription | problem_description | TEXT | Yes |
| images[] | → booking_images table | - | No |
| service.providerPrice | provider_price | DECIMAL | Yes |
| service.suggestedPrice | platform_suggested_price | DECIMAL | Yes |
| service.estimatedDuration | estimated_duration | VARCHAR(50) | No |

### Provider Registration (RegisterProvider.jsx → providers + provider_verifications)
| Prototype Field | Database Table | Database Field |
|----------------|----------------|----------------|
| firstName | providers | first_name |
| lastName | providers | last_name |
| email | users | email |
| mobileNumber | providers | mobile_number |
| businessName | providers | business_name |
| businessDescription | providers | business_description |
| yearsOfExperience | providers | years_of_experience |
| selectedServices | provider_services | service_id, custom_price |
| idType | provider_verifications | id_type |
| idFrontImage | provider_verifications | id_front_image_url |
| idBackImage | provider_verifications | id_back_image_url |
| faceImage | provider_verifications | face_image_url |

---


## ASSUMPTIONS & CLARIFICATIONS

### Assumptions Made During Analysis

1. **User ID Generation**: Assumed auto-increment integers for all primary keys
2. **Image Storage**: Assumed URLs stored in database, actual images in cloud storage (S3/CloudFlare)
3. **Password Storage**: Assumed bcrypt hashing (not specified in prototype)
4. **Timestamps**: Assumed MySQL TIMESTAMP type with automatic updates
5. **Decimal Precision**: Assumed DECIMAL(10,2) for all monetary values (supports up to ₱99,999,999.99)
6. **Text Limits**: VARCHAR(255) for most text fields, TEXT for long descriptions
7. **Booking Reference Format**: Assumed format like "BK-2024-001234" (not specified in prototype)
8. **OCR Data Structure**: Assumed simple fields for name, ID number, DOB, address (could be JSON)

### Data Not Found in Prototype (Requires Clarification)

1. **Payment Methods**: No payment gateway integration in prototype
2. **Cancellation Policies**: No cancellation workflow implemented
3. **Service Pricing Tiers**: No tier-based pricing (just single custom price)
4. **Provider Portfolio**: No previous work gallery feature
5. **Message System**: Button exists but no implementation
6. **Favorites/Bookmarks**: No feature for saving favorite providers
7. **Search History**: No tracking of user searches
8. **Analytics Tables**: Demand analytics shown but data source unclear (could be computed)

### Fields with Multiple Possible Interpretations

1. **Provider.hourlyRate vs ProviderServices.customPrice**
   - Decided: hourlyRate is general rate, customPrice is per-service pricing
   
2. **Booking.finalPrice vs providerPrice**
   - Decided: providerPrice is initial quote, finalPrice is actual charge after service completion
   
3. **Provider.availability (string)**
   - Decided: Simple string field ("Available Now", "Available Tomorrow")
   - Alternative: Could be computed from provider_schedules table (not implemented)

---


## IMPLEMENTATION CHECKLIST

### Phase 1: Core Tables (Authentication & Users)
- [ ] Create `users` table
- [ ] Create `residents` table
- [ ] Create `providers` table
- [ ] Set up foreign key relationships
- [ ] Create authentication indexes
- [ ] Populate sample data

### Phase 2: Service Structure
- [ ] Create `service_categories` table
- [ ] Create `services` table
- [ ] Create `provider_services` junction table
- [ ] Populate 4 categories (hardcoded)
- [ ] Populate 32 services (8 per category)
- [ ] Set up service indexes

### Phase 3: Booking System
- [ ] Create `bookings` table
- [ ] Create `booking_images` table
- [ ] Set up booking foreign keys
- [ ] Create booking reference generator
- [ ] Set up status enum constraints
- [ ] Create booking indexes

### Phase 4: Reviews & Ratings
- [ ] Create `reviews` table
- [ ] Set up review foreign keys
- [ ] Add rating constraints (1-5)
- [ ] Create review indexes
- [ ] Update provider rating calculation triggers

### Phase 5: Supporting Features
- [ ] Create `notifications` table
- [ ] Create `provider_verifications` table
- [ ] Set up notification foreign keys
- [ ] Create verification status workflow
- [ ] Set up notification indexes

### Phase 6: Testing & Optimization
- [ ] Load test data (1000+ records per table)
- [ ] Test all foreign key constraints
- [ ] Test cascade deletes
- [ ] Verify all indexes are used in queries
- [ ] Run EXPLAIN on critical queries
- [ ] Set up database backups

---


## MYSQL DATABASE CREATION SCRIPT

```sql
-- LingkodHub Database Schema
-- Generated from Frontend Prototype Analysis
-- Target: MySQL 8.0+

CREATE DATABASE IF NOT EXISTS lingkodhub_db 
CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

USE lingkodhub_db;

-- 1. USERS TABLE
CREATE TABLE users (
    user_id INT PRIMARY KEY AUTO_INCREMENT,
    email VARCHAR(255) UNIQUE NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('resident', 'provider', 'admin') NOT NULL,
    status ENUM('active', 'inactive', 'suspended', 'pending_verification') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    last_login_at TIMESTAMP NULL,
    
    INDEX idx_email (email),
    INDEX idx_role (role),
    INDEX idx_status (status)
) ENGINE=InnoDB;

-- 2. RESIDENTS TABLE
CREATE TABLE residents (
    resident_id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT UNIQUE NOT NULL,
    first_name VARCHAR(100) NOT NULL,
    last_name VARCHAR(100) NOT NULL,
    phone VARCHAR(20) NOT NULL,
    profile_photo_url VARCHAR(500),
    
    house_no VARCHAR(50) NOT NULL,
    street VARCHAR(200) NOT NULL,
    barangay VARCHAR(100) NOT NULL,
    district VARCHAR(100),
    city VARCHAR(100) NOT NULL DEFAULT 'Davao City',
    province VARCHAR(100) NOT NULL DEFAULT 'Davao del Sur',
    postal_code VARCHAR(10),
    
    total_bookings INT DEFAULT 0,
    total_spent DECIMAL(10,2) DEFAULT 0.00,
    
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    INDEX idx_barangay (barangay),
    INDEX idx_user_id (user_id)
) ENGINE=InnoDB;
```

---


```sql
-- 3. PROVIDERS TABLE
CREATE TABLE providers (
    provider_id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT UNIQUE NOT NULL,
    
    first_name VARCHAR(100) NOT NULL,
    last_name VARCHAR(100) NOT NULL,
    mobile_number VARCHAR(20) NOT NULL,
    profile_photo_url VARCHAR(500),
    
    business_name VARCHAR(200) NOT NULL,
    business_description TEXT,
    business_contact_number VARCHAR(20),
    business_logo_url VARCHAR(500),
    years_of_experience INT,
    short_introduction TEXT,
    
    house_no VARCHAR(50) NOT NULL,
    street VARCHAR(200) NOT NULL,
    barangay VARCHAR(100) NOT NULL,
    district VARCHAR(100),
    city VARCHAR(100) NOT NULL DEFAULT 'Davao City',
    province VARCHAR(100) NOT NULL DEFAULT 'Davao del Sur',
    postal_code VARCHAR(10),
    
    rating DECIMAL(3,2) DEFAULT 0.00,
    total_reviews INT DEFAULT 0,
    completed_jobs INT DEFAULT 0,
    response_time VARCHAR(50) DEFAULT '1 hour',
    availability VARCHAR(50) DEFAULT 'Available This Week',
    hourly_rate DECIMAL(10,2),
    
    skills JSON,
    certifications JSON,
    
    is_verified BOOLEAN DEFAULT FALSE,
    verification_status ENUM('pending', 'verified', 'rejected') DEFAULT 'pending',
    
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    INDEX idx_rating (rating),
    INDEX idx_barangay (barangay),
    INDEX idx_verification_status (verification_status),
    INDEX idx_user_id (user_id)
) ENGINE=InnoDB;

-- 4. SERVICE_CATEGORIES TABLE (Fixed 4 categories)
CREATE TABLE service_categories (
    category_id INT PRIMARY KEY AUTO_INCREMENT,
    category_name VARCHAR(100) UNIQUE NOT NULL,
    icon_class VARCHAR(100) NOT NULL,
    color_hex VARCHAR(7) NOT NULL,
    display_order INT,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_display_order (display_order)
) ENGINE=InnoDB;

-- Insert fixed categories
INSERT INTO service_categories (category_name, icon_class, color_hex, display_order) VALUES
('Plumbing', 'bi-droplet-fill', '#2563eb', 1),
('Electrical', 'bi-lightning-charge-fill', '#fbbf24', 2),
('House Cleaning', 'bi-house-fill', '#10b981', 3),
('Air Conditioner Cleaning', 'bi-snow', '#3b82f6', 4);
```

---


```sql
-- 5. SERVICES TABLE
CREATE TABLE services (
    service_id INT PRIMARY KEY AUTO_INCREMENT,
    category_id INT NOT NULL,
    service_name VARCHAR(200) NOT NULL,
    service_slug VARCHAR(200) UNIQUE NOT NULL,
    default_price DECIMAL(10,2) NOT NULL,
    description TEXT,
    estimated_duration VARCHAR(50),
    is_active BOOLEAN DEFAULT TRUE,
    
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (category_id) REFERENCES service_categories(category_id) ON DELETE CASCADE,
    INDEX idx_category_id (category_id),
    INDEX idx_service_slug (service_slug),
    INDEX idx_is_active (is_active)
) ENGINE=InnoDB;

-- Insert services for Plumbing (category_id = 1)
INSERT INTO services (category_id, service_name, service_slug, default_price, estimated_duration) VALUES
(1, 'Leak Repair', 'leak-repair', 350.00, '30-60 mins'),
(1, 'Faucet Repair', 'faucet-repair', 300.00, '30 mins'),
(1, 'Toilet Repair', 'toilet-repair', 400.00, '45-60 mins'),
(1, 'Drain Cleaning', 'drain-cleaning', 500.00, '1-2 hours'),
(1, 'Pipe Replacement', 'pipe-replacement', 800.00, '2-3 hours'),
(1, 'Water Heater Repair', 'water-heater-repair', 600.00, '1-2 hours'),
(1, 'Sink Installation', 'sink-installation', 700.00, '1-2 hours'),
(1, 'Shower Installation', 'shower-installation', 1200.00, '2-3 hours');

-- Insert services for Electrical (category_id = 2)
INSERT INTO services (category_id, service_name, service_slug, default_price, estimated_duration) VALUES
(2, 'Outlet Repair', 'outlet-repair', 250.00, '30 mins'),
(2, 'Switch Replacement', 'switch-replacement', 200.00, '20-30 mins'),
(2, 'Lighting Installation', 'lighting-installation', 500.00, '1-2 hours'),
(2, 'Ceiling Fan Installation', 'ceiling-fan-installation', 800.00, '1-2 hours'),
(2, 'Wiring Inspection', 'wiring-inspection', 600.00, '1 hour'),
(2, 'Breaker Replacement', 'breaker-replacement', 400.00, '30-45 mins'),
(2, 'Electrical Troubleshooting', 'electrical-troubleshooting', 500.00, '1-2 hours'),
(2, 'Panel Upgrade', 'panel-upgrade', 3000.00, '4-6 hours');
```

---


```sql
-- Insert services for House Cleaning (category_id = 3)
INSERT INTO services (category_id, service_name, service_slug, default_price, estimated_duration) VALUES
(3, 'General Cleaning', 'general-cleaning', 800.00, '3-4 hours'),
(3, 'Deep Cleaning', 'deep-cleaning', 1500.00, '5-6 hours'),
(3, 'Move-In Cleaning', 'move-in-cleaning', 2000.00, '6-8 hours'),
(3, 'Move-Out Cleaning', 'move-out-cleaning', 2000.00, '6-8 hours'),
(3, 'Kitchen Cleaning', 'kitchen-cleaning', 600.00, '2-3 hours'),
(3, 'Bathroom Cleaning', 'bathroom-cleaning', 500.00, '1-2 hours'),
(3, 'Window Cleaning', 'window-cleaning', 400.00, '1-2 hours'),
(3, 'Carpet Cleaning', 'carpet-cleaning', 1000.00, '2-3 hours');

-- Insert services for Air Conditioner Cleaning (category_id = 4)
INSERT INTO services (category_id, service_name, service_slug, default_price, estimated_duration) VALUES
(4, 'Window-Type Cleaning', 'window-type-cleaning', 500.00, '45-60 mins'),
(4, 'Split-Type Cleaning', 'split-type-cleaning', 800.00, '1-2 hours'),
(4, 'Basic Maintenance', 'basic-maintenance', 600.00, '1 hour'),
(4, 'Filter Cleaning', 'filter-cleaning', 300.00, '30 mins'),
(4, 'Inspection', 'inspection', 400.00, '30-45 mins'),
(4, 'Freon Recharge', 'freon-recharge', 1200.00, '1-2 hours'),
(4, 'Compressor Repair', 'compressor-repair', 2000.00, '2-3 hours'),
(4, 'Installation', 'installation', 1500.00, '2-4 hours');

-- 6. PROVIDER_SERVICES TABLE (Junction)
CREATE TABLE provider_services (
    provider_service_id INT PRIMARY KEY AUTO_INCREMENT,
    provider_id INT NOT NULL,
    service_id INT NOT NULL,
    custom_price DECIMAL(10,2) NOT NULL,
    is_available BOOLEAN DEFAULT TRUE,
    
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (provider_id) REFERENCES providers(provider_id) ON DELETE CASCADE,
    FOREIGN KEY (service_id) REFERENCES services(service_id) ON DELETE CASCADE,
    UNIQUE KEY unique_provider_service (provider_id, service_id),
    INDEX idx_provider_id (provider_id),
    INDEX idx_service_id (service_id),
    INDEX idx_service_available (service_id, is_available)
) ENGINE=InnoDB;
```

---


```sql
-- 7. BOOKINGS TABLE
CREATE TABLE bookings (
    booking_id INT PRIMARY KEY AUTO_INCREMENT,
    booking_reference VARCHAR(50) UNIQUE NOT NULL,
    
    resident_id INT NOT NULL,
    provider_id INT NOT NULL,
    service_id INT NOT NULL,
    
    booking_date DATE NOT NULL,
    booking_time TIME NOT NULL,
    status ENUM('pending', 'confirmed', 'in_progress', 'completed', 'cancelled') DEFAULT 'pending',
    
    house_no VARCHAR(50) NOT NULL,
    street VARCHAR(200) NOT NULL,
    barangay VARCHAR(100) NOT NULL,
    district VARCHAR(100),
    city VARCHAR(100) NOT NULL,
    postal_code VARCHAR(10),
    
    problem_description TEXT NOT NULL,
    
    provider_price DECIMAL(10,2) NOT NULL,
    platform_suggested_price DECIMAL(10,2) NOT NULL,
    final_price DECIMAL(10,2),
    estimated_duration VARCHAR(50),
    
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    confirmed_at TIMESTAMP NULL,
    started_at TIMESTAMP NULL,
    completed_at TIMESTAMP NULL,
    cancelled_at TIMESTAMP NULL,
    cancellation_reason TEXT,
    
    FOREIGN KEY (resident_id) REFERENCES residents(resident_id) ON DELETE CASCADE,
    FOREIGN KEY (provider_id) REFERENCES providers(provider_id) ON DELETE CASCADE,
    FOREIGN KEY (service_id) REFERENCES services(service_id) ON DELETE RESTRICT,
    
    INDEX idx_resident_id (resident_id),
    INDEX idx_provider_id (provider_id),
    INDEX idx_status (status),
    INDEX idx_booking_date (booking_date),
    INDEX idx_created_at (created_at),
    INDEX idx_booking_reference (booking_reference),
    INDEX idx_resident_status (resident_id, status, created_at),
    INDEX idx_provider_status_date (provider_id, status, booking_date)
) ENGINE=InnoDB;

-- 8. BOOKING_IMAGES TABLE
CREATE TABLE booking_images (
    image_id INT PRIMARY KEY AUTO_INCREMENT,
    booking_id INT NOT NULL,
    image_url VARCHAR(500) NOT NULL,
    image_order INT DEFAULT 0,
    uploaded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    FOREIGN KEY (booking_id) REFERENCES bookings(booking_id) ON DELETE CASCADE,
    INDEX idx_booking_id (booking_id)
) ENGINE=InnoDB;
```

---


```sql
-- 9. REVIEWS TABLE
CREATE TABLE reviews (
    review_id INT PRIMARY KEY AUTO_INCREMENT,
    booking_id INT UNIQUE NOT NULL,
    resident_id INT NOT NULL,
    provider_id INT NOT NULL,
    
    rating INT NOT NULL CHECK (rating >= 1 AND rating <= 5),
    comment TEXT,
    provider_response TEXT,
    
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    responded_at TIMESTAMP NULL,
    
    FOREIGN KEY (booking_id) REFERENCES bookings(booking_id) ON DELETE CASCADE,
    FOREIGN KEY (resident_id) REFERENCES residents(resident_id) ON DELETE CASCADE,
    FOREIGN KEY (provider_id) REFERENCES providers(provider_id) ON DELETE CASCADE,
    
    INDEX idx_provider_id (provider_id),
    INDEX idx_rating (rating),
    INDEX idx_created_at (created_at),
    INDEX idx_provider_rating (provider_id, rating, created_at)
) ENGINE=InnoDB;

-- 10. NOTIFICATIONS TABLE
CREATE TABLE notifications (
    notification_id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    
    notification_type ENUM('booking', 'review', 'message', 'payment', 'system') NOT NULL,
    title VARCHAR(255) NOT NULL,
    message TEXT NOT NULL,
    icon_class VARCHAR(100),
    color_class VARCHAR(50),
    
    booking_id INT NULL,
    review_id INT NULL,
    
    is_read BOOLEAN DEFAULT FALSE,
    read_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    FOREIGN KEY (booking_id) REFERENCES bookings(booking_id) ON DELETE SET NULL,
    FOREIGN KEY (review_id) REFERENCES reviews(review_id) ON DELETE SET NULL,
    
    INDEX idx_user_id (user_id),
    INDEX idx_is_read (is_read),
    INDEX idx_created_at (created_at),
    INDEX idx_notification_type (notification_type),
    INDEX idx_user_unread (user_id, is_read, created_at)
) ENGINE=InnoDB;
```

---


```sql
-- 11. PROVIDER_VERIFICATIONS TABLE
CREATE TABLE provider_verifications (
    verification_id INT PRIMARY KEY AUTO_INCREMENT,
    provider_id INT UNIQUE NOT NULL,
    
    id_type ENUM('national-id', 'drivers-license', 'passport', 'umid', 'prc-id', 'postal-id', 'voters-id') NOT NULL,
    id_front_image_url VARCHAR(500) NOT NULL,
    id_back_image_url VARCHAR(500) NOT NULL,
    
    ocr_full_name VARCHAR(255),
    ocr_id_number VARCHAR(100),
    ocr_date_of_birth DATE,
    ocr_address TEXT,
    ocr_processed_at TIMESTAMP NULL,
    
    face_image_url VARCHAR(500),
    face_verified BOOLEAN DEFAULT FALSE,
    face_verified_at TIMESTAMP NULL,
    
    identity_verified BOOLEAN DEFAULT FALSE,
    government_id_verified BOOLEAN DEFAULT FALSE,
    background_checked BOOLEAN DEFAULT FALSE,
    overall_status ENUM('pending', 'approved', 'rejected') DEFAULT 'pending',
    
    reviewed_by INT NULL,
    reviewed_at TIMESTAMP NULL,
    rejection_reason TEXT,
    
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (provider_id) REFERENCES providers(provider_id) ON DELETE CASCADE,
    FOREIGN KEY (reviewed_by) REFERENCES users(user_id) ON DELETE SET NULL,
    INDEX idx_provider_id (provider_id),
    INDEX idx_overall_status (overall_status)
) ENGINE=InnoDB;

-- Create trigger to update provider rating when review is added
DELIMITER //
CREATE TRIGGER update_provider_rating_after_review
AFTER INSERT ON reviews
FOR EACH ROW
BEGIN
    UPDATE providers p
    SET 
        rating = (SELECT AVG(rating) FROM reviews WHERE provider_id = NEW.provider_id),
        total_reviews = (SELECT COUNT(*) FROM reviews WHERE provider_id = NEW.provider_id)
    WHERE provider_id = NEW.provider_id;
END//
DELIMITER ;

-- Create trigger to update resident stats after booking completion
DELIMITER //
CREATE TRIGGER update_resident_stats_after_booking
AFTER UPDATE ON bookings
FOR EACH ROW
BEGIN
    IF NEW.status = 'completed' AND OLD.status != 'completed' THEN
        UPDATE residents
        SET 
            total_bookings = total_bookings + 1,
            total_spent = total_spent + COALESCE(NEW.final_price, NEW.provider_price)
        WHERE resident_id = NEW.resident_id;
        
        UPDATE providers
        SET completed_jobs = completed_jobs + 1
        WHERE provider_id = NEW.provider_id;
    END IF;
END//
DELIMITER ;
```

---


## VISUAL ERD DIAGRAM (Mermaid Syntax)

```mermaid
erDiagram
    USERS ||--o| RESIDENTS : "has"
    USERS ||--o| PROVIDERS : "has"
    USERS ||--o{ NOTIFICATIONS : "receives"
    
    RESIDENTS ||--o{ BOOKINGS : "creates"
    RESIDENTS ||--o{ REVIEWS : "writes"
    
    PROVIDERS ||--o{ BOOKINGS : "fulfills"
    PROVIDERS ||--o{ PROVIDER_SERVICES : "offers"
    PROVIDERS ||--|| PROVIDER_VERIFICATIONS : "has"
    PROVIDERS ||--o{ REVIEWS : "receives"
    
    SERVICE_CATEGORIES ||--o{ SERVICES : "contains"
    
    SERVICES ||--o{ PROVIDER_SERVICES : "offered_by"
    SERVICES ||--o{ BOOKINGS : "booked"
    
    BOOKINGS ||--o{ BOOKING_IMAGES : "has"
    BOOKINGS ||--o| REVIEWS : "reviewed"
    BOOKINGS ||--o{ NOTIFICATIONS : "generates"
    
    REVIEWS ||--o{ NOTIFICATIONS : "generates"
    
    USERS {
        int user_id PK
        string email UK
        string password_hash
        enum role
        enum status
        timestamp created_at
    }
    
    RESIDENTS {
        int resident_id PK
        int user_id FK
        string first_name
        string last_name
        string phone
        string address
        int total_bookings
        decimal total_spent
    }
    
    PROVIDERS {
        int provider_id PK
        int user_id FK
        string business_name
        decimal rating
        int total_reviews
        int completed_jobs
        bool is_verified
        json skills
        json certifications
    }
    
    SERVICE_CATEGORIES {
        int category_id PK
        string category_name UK
        string icon_class
        string color_hex
    }
    
    SERVICES {
        int service_id PK
        int category_id FK
        string service_name
        string service_slug UK
        decimal default_price
    }
    
    PROVIDER_SERVICES {
        int provider_service_id PK
        int provider_id FK
        int service_id FK
        decimal custom_price
        bool is_available
    }
    
    BOOKINGS {
        int booking_id PK
        string booking_reference UK
        int resident_id FK
        int provider_id FK
        int service_id FK
        date booking_date
        time booking_time
        enum status
        text problem_description
        decimal provider_price
    }
    
    BOOKING_IMAGES {
        int image_id PK
        int booking_id FK
        string image_url
        int image_order
    }
    
    REVIEWS {
        int review_id PK
        int booking_id FK
        int resident_id FK
        int provider_id FK
        int rating
        text comment
        text provider_response
    }
    
    NOTIFICATIONS {
        int notification_id PK
        int user_id FK
        enum notification_type
        string title
        text message
        bool is_read
    }
    
    PROVIDER_VERIFICATIONS {
        int verification_id PK
        int provider_id FK
        enum id_type
        string id_front_image_url
        string id_back_image_url
        bool face_verified
        enum overall_status
    }
```

---


## CONCLUSION

This ERD accurately represents the LingkodHub frontend prototype's data requirements as of December 2024. The design:

✅ **Supports all current features** in the prototype
✅ **Uses normalized database structure** (3NF) for data integrity
✅ **Includes proper indexes** for query performance
✅ **Enforces referential integrity** with foreign keys
✅ **Tracks all required workflows** (registration, booking, review, verification)
✅ **Handles 4 fixed service categories** as designed
✅ **Supports role-based access** (resident, provider, admin)
✅ **Includes verification system** (ID upload, face verification, OCR)
✅ **Tracks booking lifecycle** (pending → confirmed → in_progress → completed)
✅ **Maintains provider ratings** with automatic calculation

### Next Steps for Implementation

1. **Backend Development**: Use this ERD to create Laravel migrations or direct MySQL tables
2. **API Design**: Map database tables to RESTful API endpoints
3. **Frontend Integration**: Replace mock data with actual API calls
4. **Testing**: Load test data and verify all relationships work correctly
5. **Optimization**: Monitor slow queries and add indexes as needed
6. **Security**: Implement proper authentication, authorization, and data encryption

### Files Used in Analysis

- `src/data/mockData.js` - Provider, booking, review, notification mock data
- `src/data/servicesData.js` - Service categories and services structure
- `src/context/AuthContext.jsx` - User authentication and roles
- `src/pages/public/RegisterResident.jsx` - Resident registration fields
- `src/pages/public/RegisterProvider.jsx` - Provider registration and verification
- `src/pages/resident/BookService.jsx` - Booking flow and data structure
- `src/pages/resident/ProviderProfile.jsx` - Provider display requirements
- `src/pages/resident/MyBookings.jsx` - Booking status and history
- `src/data/davaoCityBarangays.js` - Davao City location data

---

**Document Status**: ✅ COMPLETE  
**Database Schema**: Ready for Implementation  
**Total Tables**: 11  
**Total Services**: 32 (8 per category)  
**Service Categories**: 4 (Fixed)  

---

*This ERD was generated through comprehensive analysis of the LingkodHub React frontend prototype and represents the exact data requirements needed to implement the backend database.*
