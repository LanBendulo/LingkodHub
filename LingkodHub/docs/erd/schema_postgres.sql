-- 0001_01_01_000000_create_users_table.php
create table "users" ("id" bigserial not null primary key, "first_name" varchar(100) not null, "last_name" varchar(100) not null, "email" varchar(255) not null, "password" varchar(255) not null, "phone" varchar(20) not null, "profile_photo" varchar(255) null, "role" varchar(255) check ("role" in ('resident', 'provider', 'admin')) not null default 'resident', "status" varchar(255) check ("status" in ('active', 'inactive', 'suspended')) not null default 'active', "email_verified_at" timestamp(0) without time zone null, "remember_token" varchar(100) null, "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null, "deleted_at" timestamp(0) without time zone null);
create index "users_role_index" on "users" ("role");
alter table "users" add constraint "users_email_unique" unique ("email");
create table "password_reset_tokens" ("email" varchar(255) not null, "token" varchar(255) not null, "created_at" timestamp(0) without time zone null);
alter table "password_reset_tokens" add primary key ("email");
create table "sessions" ("id" varchar(255) not null, "user_id" bigint null, "ip_address" varchar(45) null, "user_agent" text null, "payload" text not null, "last_activity" integer not null);
alter table "sessions" add primary key ("id");
create index "sessions_user_id_index" on "sessions" ("user_id");
create index "sessions_last_activity_index" on "sessions" ("last_activity");
-- 0001_01_01_000001_create_cache_table.php
create table "cache" ("key" varchar(255) not null, "value" text not null, "expiration" integer not null);
alter table "cache" add primary key ("key");
create table "cache_locks" ("key" varchar(255) not null, "owner" varchar(255) not null, "expiration" integer not null);
alter table "cache_locks" add primary key ("key");
-- 0001_01_01_000002_create_jobs_table.php
create table "jobs" ("id" bigserial not null primary key, "queue" varchar(255) not null, "payload" text not null, "attempts" smallint not null, "reserved_at" integer null, "available_at" integer not null, "created_at" integer not null);
create index "jobs_queue_index" on "jobs" ("queue");
create table "job_batches" ("id" varchar(255) not null, "name" varchar(255) not null, "total_jobs" integer not null, "pending_jobs" integer not null, "failed_jobs" integer not null, "failed_job_ids" text not null, "options" text null, "cancelled_at" integer null, "created_at" integer not null, "finished_at" integer null);
alter table "job_batches" add primary key ("id");
create table "failed_jobs" ("id" bigserial not null primary key, "uuid" varchar(255) not null, "connection" text not null, "queue" text not null, "payload" text not null, "exception" text not null, "failed_at" timestamp(0) without time zone not null default CURRENT_TIMESTAMP);
alter table "failed_jobs" add constraint "failed_jobs_uuid_unique" unique ("uuid");
-- 2026_12_14_000001_create_barangays_table.php
create table "barangays" ("id" bigserial not null primary key, "name" varchar(100) not null, "district" varchar(100) not null, "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
alter table "barangays" add constraint "barangays_name_unique" unique ("name");
-- 2026_12_14_000002_create_resident_profiles_table.php
create table "resident_profiles" ("id" bigserial not null primary key, "user_id" bigint not null, "barangay_id" bigint not null, "address" text not null, "city" varchar(100) not null, "province" varchar(100) not null, "postal_code" varchar(10) not null, "latitude" decimal(10, 7) null, "longitude" decimal(10, 7) null, "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
alter table "resident_profiles" add constraint "resident_profiles_user_id_foreign" foreign key ("user_id") references "users" ("id") on delete cascade;
alter table "resident_profiles" add constraint "resident_profiles_barangay_id_foreign" foreign key ("barangay_id") references "barangays" ("id") on delete restrict;
alter table "resident_profiles" add constraint "resident_profiles_user_id_unique" unique ("user_id");
create index "resident_profiles_barangay_id_index" on "resident_profiles" ("barangay_id");
-- 2026_12_14_000003_create_provider_profiles_table.php
create table "provider_profiles" ("id" bigserial not null primary key, "user_id" bigint not null, "business_name" varchar(150) not null, "bio" text null, "experience_years" smallint not null default '0', "average_rating" decimal(3, 2) not null default '0', "total_reviews" integer not null default '0', "is_verified" boolean not null default '0', "verification_status" varchar(255) check ("verification_status" in ('pending', 'approved', 'rejected')) not null default 'pending', "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
alter table "provider_profiles" add constraint "provider_profiles_user_id_foreign" foreign key ("user_id") references "users" ("id") on delete cascade;
alter table "provider_profiles" add constraint "provider_profiles_user_id_unique" unique ("user_id");
ALTER TABLE provider_profiles ADD CONSTRAINT provider_profiles_average_rating_check CHECK (average_rating BETWEEN 0 AND 5);
ALTER TABLE provider_profiles ADD CONSTRAINT provider_profiles_experience_years_check CHECK (experience_years >= 0);
-- 2026_12_14_000004_create_provider_service_areas_table.php
create table "provider_service_areas" ("id" bigserial not null primary key, "provider_id" bigint not null, "barangay_id" bigint not null, "created_at" timestamp(0) without time zone not null default CURRENT_TIMESTAMP);
alter table "provider_service_areas" add constraint "provider_service_areas_provider_id_foreign" foreign key ("provider_id") references "provider_profiles" ("id") on delete cascade;
alter table "provider_service_areas" add constraint "provider_service_areas_barangay_id_foreign" foreign key ("barangay_id") references "barangays" ("id") on delete restrict;
alter table "provider_service_areas" add constraint "provider_service_areas_provider_id_barangay_id_unique" unique ("provider_id", "barangay_id");
create index "provider_service_areas_barangay_id_index" on "provider_service_areas" ("barangay_id");
-- 2026_12_14_000005_create_provider_applications_table.php
create table "provider_applications" ("id" bigserial not null primary key, "provider_id" bigint not null, "application_status" varchar(255) check ("application_status" in ('pending', 'approved', 'rejected')) not null default 'pending', "submitted_at" timestamp(0) without time zone not null default CURRENT_TIMESTAMP, "reviewed_by" bigint null, "reviewed_at" timestamp(0) without time zone null, "remarks" text null);
alter table "provider_applications" add constraint "provider_applications_provider_id_foreign" foreign key ("provider_id") references "provider_profiles" ("id") on delete cascade;
alter table "provider_applications" add constraint "provider_applications_reviewed_by_foreign" foreign key ("reviewed_by") references "users" ("id") on delete set null;
create index "provider_applications_provider_id_index" on "provider_applications" ("provider_id");
create index "provider_applications_reviewed_by_index" on "provider_applications" ("reviewed_by");
-- 2026_12_14_000006_create_face_verifications_table.php
create table "face_verifications" ("id" bigserial not null primary key, "provider_id" bigint not null, "selfie_image" varchar(255) not null, "admin_review_notes" text null, "verification_result" varchar(255) check ("verification_result" in ('pending', 'passed', 'failed')) not null default 'pending', "verified_at" timestamp(0) without time zone null, "created_at" timestamp(0) without time zone not null default CURRENT_TIMESTAMP);
alter table "face_verifications" add constraint "face_verifications_provider_id_foreign" foreign key ("provider_id") references "provider_profiles" ("id") on delete cascade;
create index "face_verifications_provider_id_index" on "face_verifications" ("provider_id");
-- 2026_12_14_000007_create_government_ids_table.php
create table "government_ids" ("id" bigserial not null primary key, "provider_id" bigint not null, "id_type" varchar(50) not null, "front_image" varchar(255) not null, "back_image" varchar(255) null, "review_status" varchar(255) check ("review_status" in ('pending', 'approved', 'rejected')) not null default 'pending', "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
alter table "government_ids" add constraint "government_ids_provider_id_foreign" foreign key ("provider_id") references "provider_profiles" ("id") on delete cascade;
create index "government_ids_provider_id_index" on "government_ids" ("provider_id");
-- 2026_12_14_000008_create_provider_documents_table.php
create table "provider_documents" ("id" bigserial not null primary key, "provider_id" bigint not null, "document_type" varchar(50) not null, "file_path" varchar(255) not null, "uploaded_at" timestamp(0) without time zone not null default CURRENT_TIMESTAMP, "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
alter table "provider_documents" add constraint "provider_documents_provider_id_foreign" foreign key ("provider_id") references "provider_profiles" ("id") on delete cascade;
create index "provider_documents_provider_id_index" on "provider_documents" ("provider_id");
-- 2026_12_14_000009_create_service_categories_table.php
create table "service_categories" ("id" bigserial not null primary key, "name" varchar(100) not null, "icon" varchar(100) not null, "description" text null, "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
alter table "service_categories" add constraint "service_categories_name_unique" unique ("name");
-- 2026_12_14_000010_create_services_table.php
create table "services" ("id" bigserial not null primary key, "category_id" bigint not null, "name" varchar(150) not null, "description" text not null, "base_price" decimal(10, 2) not null, "min_price" decimal(10, 2) not null, "max_price" decimal(10, 2) not null, "estimated_duration" varchar(50) not null, "is_active" boolean not null default '1', "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
alter table "services" add constraint "services_category_id_foreign" foreign key ("category_id") references "service_categories" ("id") on delete restrict;
create index "services_category_id_index" on "services" ("category_id");
ALTER TABLE services ADD CONSTRAINT services_price_range_check CHECK (min_price >= 0 AND min_price <= max_price);
ALTER TABLE services ADD CONSTRAINT services_base_price_check CHECK (base_price >= 0);
-- 2026_12_14_000011_create_provider_services_table.php
create table "provider_services" ("id" bigserial not null primary key, "provider_id" bigint not null, "service_id" bigint not null, "price" decimal(10, 2) not null, "experience" text null, "is_available" boolean not null default '1', "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
alter table "provider_services" add constraint "provider_services_provider_id_foreign" foreign key ("provider_id") references "provider_profiles" ("id") on delete cascade;
alter table "provider_services" add constraint "provider_services_service_id_foreign" foreign key ("service_id") references "services" ("id") on delete restrict;
alter table "provider_services" add constraint "provider_services_provider_id_service_id_unique" unique ("provider_id", "service_id");
create index "provider_services_service_id_index" on "provider_services" ("service_id");
ALTER TABLE provider_services ADD CONSTRAINT provider_services_price_check CHECK (price >= 0);
-- 2026_12_14_000012_create_provider_availability_table.php
create table "provider_availability" ("id" bigserial not null primary key, "provider_id" bigint not null, "day_of_week" smallint not null, "start_time" time(0) without time zone not null, "end_time" time(0) without time zone not null, "is_available" boolean not null default '1', "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
alter table "provider_availability" add constraint "provider_availability_provider_id_foreign" foreign key ("provider_id") references "provider_profiles" ("id") on delete cascade;
create index "provider_availability_provider_id_index" on "provider_availability" ("provider_id");
ALTER TABLE provider_availability ADD CONSTRAINT provider_availability_day_of_week_check CHECK (day_of_week BETWEEN 0 AND 6);
ALTER TABLE provider_availability ADD CONSTRAINT provider_availability_time_range_check CHECK (end_time > start_time);
-- 2026_12_14_000013_create_bookings_table.php
create table "bookings" ("id" bigserial not null primary key, "resident_id" bigint not null, "provider_service_id" bigint not null, "barangay_id" bigint not null, "booking_date" date not null, "booking_time" time(0) without time zone not null, "address" text not null, "latitude" decimal(10, 7) null, "longitude" decimal(10, 7) null, "platform_fee" decimal(10, 2) not null default '0', "total_amount" decimal(10, 2) not null, "notes" text null, "status" varchar(255) check ("status" in ('pending', 'confirmed', 'scheduled', 'in-progress', 'completed', 'cancelled', 'declined')) not null default 'pending', "cancel_reason" text null, "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
alter table "bookings" add constraint "bookings_resident_id_foreign" foreign key ("resident_id") references "resident_profiles" ("id") on delete restrict;
alter table "bookings" add constraint "bookings_provider_service_id_foreign" foreign key ("provider_service_id") references "provider_services" ("id") on delete restrict;
alter table "bookings" add constraint "bookings_barangay_id_foreign" foreign key ("barangay_id") references "barangays" ("id") on delete restrict;
create index "bookings_status_booking_date_index" on "bookings" ("status", "booking_date");
create index "bookings_resident_id_index" on "bookings" ("resident_id");
create index "bookings_provider_service_id_index" on "bookings" ("provider_service_id");
create index "bookings_barangay_id_index" on "bookings" ("barangay_id");
ALTER TABLE bookings ADD CONSTRAINT bookings_amounts_check CHECK (platform_fee >= 0 AND total_amount >= 0);
-- 2026_12_14_000014_create_booking_status_history_table.php
create table "booking_status_history" ("id" bigserial not null primary key, "booking_id" bigint not null, "status" varchar(255) check ("status" in ('pending', 'confirmed', 'scheduled', 'in-progress', 'completed', 'cancelled', 'declined')) not null, "remarks" text null, "changed_by" bigint not null, "created_at" timestamp(0) without time zone not null default CURRENT_TIMESTAMP);
alter table "booking_status_history" add constraint "booking_status_history_booking_id_foreign" foreign key ("booking_id") references "bookings" ("id") on delete cascade;
alter table "booking_status_history" add constraint "booking_status_history_changed_by_foreign" foreign key ("changed_by") references "users" ("id") on delete restrict;
create index "booking_status_history_booking_id_index" on "booking_status_history" ("booking_id");
create index "booking_status_history_changed_by_index" on "booking_status_history" ("changed_by");
-- 2026_12_14_000015_create_booking_images_table.php
create table "booking_images" ("id" bigserial not null primary key, "booking_id" bigint not null, "uploaded_by" bigint not null, "image_path" varchar(255) not null, "stage" varchar(255) check ("stage" in ('before', 'during', 'after')) not null, "caption" varchar(255) null, "created_at" timestamp(0) without time zone not null default CURRENT_TIMESTAMP);
alter table "booking_images" add constraint "booking_images_booking_id_foreign" foreign key ("booking_id") references "bookings" ("id") on delete cascade;
alter table "booking_images" add constraint "booking_images_uploaded_by_foreign" foreign key ("uploaded_by") references "users" ("id") on delete restrict;
create index "booking_images_booking_id_index" on "booking_images" ("booking_id");
create index "booking_images_uploaded_by_index" on "booking_images" ("uploaded_by");
-- 2026_12_14_000016_create_messages_table.php
create table "messages" ("id" bigserial not null primary key, "booking_id" bigint not null, "sender_id" bigint not null, "body" text not null, "read_at" timestamp(0) without time zone null, "created_at" timestamp(0) without time zone not null default CURRENT_TIMESTAMP);
alter table "messages" add constraint "messages_booking_id_foreign" foreign key ("booking_id") references "bookings" ("id") on delete cascade;
alter table "messages" add constraint "messages_sender_id_foreign" foreign key ("sender_id") references "users" ("id") on delete restrict;
create index "messages_booking_id_index" on "messages" ("booking_id");
create index "messages_sender_id_index" on "messages" ("sender_id");
-- 2026_12_14_000017_create_payments_table.php
create table "payments" ("id" bigserial not null primary key, "booking_id" bigint not null, "amount" decimal(10, 2) not null, "payment_method" varchar(255) check ("payment_method" in ('cash', 'gcash', 'maya')) not null, "reference_number" varchar(100) null, "status" varchar(255) check ("status" in ('pending', 'paid', 'failed', 'refunded')) not null default 'pending', "paid_at" timestamp(0) without time zone null, "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
alter table "payments" add constraint "payments_booking_id_foreign" foreign key ("booking_id") references "bookings" ("id") on delete restrict;
create index "payments_booking_id_index" on "payments" ("booking_id");
alter table "payments" add constraint "payments_reference_number_unique" unique ("reference_number");
ALTER TABLE payments ADD CONSTRAINT payments_amount_check CHECK (amount >= 0);
-- 2026_12_14_000018_create_reviews_table.php
create table "reviews" ("id" bigserial not null primary key, "booking_id" bigint not null, "resident_id" bigint not null, "rating" smallint not null, "review" text null, "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
alter table "reviews" add constraint "reviews_booking_id_foreign" foreign key ("booking_id") references "bookings" ("id") on delete cascade;
alter table "reviews" add constraint "reviews_resident_id_foreign" foreign key ("resident_id") references "resident_profiles" ("id") on delete restrict;
alter table "reviews" add constraint "reviews_booking_id_unique" unique ("booking_id");
create index "reviews_resident_id_index" on "reviews" ("resident_id");
ALTER TABLE reviews ADD CONSTRAINT reviews_rating_check CHECK (rating BETWEEN 1 AND 5);
-- 2026_12_14_000019_create_notifications_table.php
create table "notifications" ("id" uuid not null, "type" varchar(255) not null, "notifiable_type" varchar(255) not null, "notifiable_id" bigint not null, "data" jsonb not null, "read_at" timestamp(0) without time zone null, "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
create index "notifications_notifiable_type_notifiable_id_index" on "notifications" ("notifiable_type", "notifiable_id");
alter table "notifications" add primary key ("id");
-- 2026_12_14_000020_create_activity_logs_table.php
create table "activity_logs" ("id" bigserial not null primary key, "user_id" bigint null, "action" varchar(100) not null, "description" text null, "ip_address" inet null, "created_at" timestamp(0) without time zone not null default CURRENT_TIMESTAMP);
alter table "activity_logs" add constraint "activity_logs_user_id_foreign" foreign key ("user_id") references "users" ("id") on delete set null;
create index "activity_logs_created_at_index" on "activity_logs" ("created_at");
create index "activity_logs_user_id_index" on "activity_logs" ("user_id");
-- 2026_12_14_000021_create_settings_table.php
create table "settings" ("id" bigserial not null primary key, "key" varchar(100) not null, "value" text not null, "updated_at" timestamp(0) without time zone null);
alter table "settings" add constraint "settings_key_unique" unique ("key");
-- 2026_12_14_000022_add_slug_and_color_to_service_categories_table.php
alter table "service_categories" add column "slug" varchar(100) null;
alter table "service_categories" add column "color" varchar(7) null;
alter table "service_categories" add constraint "service_categories_slug_unique" unique ("slug");
-- 2026_12_14_000023_add_business_details_to_provider_profiles_table.php
alter table "provider_profiles" add column "business_phone" varchar(20) null;
alter table "provider_profiles" add column "barangay_id" bigint null;
alter table "provider_profiles" add constraint "provider_profiles_barangay_id_foreign" foreign key ("barangay_id") references "barangays" ("id") on delete restrict;
alter table "provider_profiles" add column "address" text null;
alter table "provider_profiles" add column "postal_code" varchar(10) null;
alter table "provider_profiles" add column "introduction" text null;
alter table "provider_profiles" add column "logo" varchar(255) null;
create index "provider_profiles_barangay_id_index" on "provider_profiles" ("barangay_id");
-- 2026_12_14_112141_create_personal_access_tokens_table.php
create table "personal_access_tokens" ("id" bigserial not null primary key, "tokenable_type" varchar(255) not null, "tokenable_id" bigint not null, "name" text not null, "token" varchar(64) not null, "abilities" text null, "last_used_at" timestamp(0) without time zone null, "expires_at" timestamp(0) without time zone null, "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
create index "personal_access_tokens_tokenable_type_tokenable_id_index" on "personal_access_tokens" ("tokenable_type", "tokenable_id");
alter table "personal_access_tokens" add constraint "personal_access_tokens_token_unique" unique ("token");
create index "personal_access_tokens_expires_at_index" on "personal_access_tokens" ("expires_at");
