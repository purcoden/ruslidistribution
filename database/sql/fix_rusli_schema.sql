-- Perbaikan skema database `rusli`: index yang hilang, AUTO_INCREMENT, dan foreign key.
-- Diturunkan dari migrasi Laravel proyek (database/migrations). Jalankan SEKALI pada database hasil import dump lama.
-- Backup dulu sebelum menjalankan.

SET @OLD_SQL_MODE = @@SQL_MODE;
SET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';
SET @OLD_FOREIGN_KEY_CHECKS = @@FOREIGN_KEY_CHECKS;
SET FOREIGN_KEY_CHECKS = 0;

-- 1. Primary key & index yang tidak ikut terekspor (7 tabel)

ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `users_email_unique` (`email`);

ALTER TABLE `visit_attachments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `visit_attachments_company_id_foreign` (`company_id`),
  ADD KEY `visit_attachments_visit_id_foreign` (`visit_id`);

ALTER TABLE `visit_flags`
  ADD PRIMARY KEY (`id`),
  ADD KEY `visit_flags_visit_id_rule_index` (`visit_id`,`rule`),
  ADD KEY `visit_flags_company_id_foreign` (`company_id`);

ALTER TABLE `visit_reports`
  ADD PRIMARY KEY (`id`),
  ADD KEY `visit_reports_company_id_foreign` (`company_id`),
  ADD UNIQUE KEY `visit_reports_visit_id_unique` (`visit_id`);

ALTER TABLE `visits`
  ADD PRIMARY KEY (`id`),
  ADD KEY `visits_clarification_by_foreign` (`clarification_by`),
  ADD KEY `visits_created_by_foreign` (`created_by`),
  ADD KEY `visits_company_id_user_id_scheduled_at_index` (`company_id`,`user_id`,`scheduled_at`),
  ADD KEY `visits_reviewed_by_foreign` (`reviewed_by`),
  ADD KEY `visits_company_id_status_scheduled_at_index` (`company_id`,`status`,`scheduled_at`),
  ADD KEY `visits_customer_id_foreign` (`customer_id`),
  ADD KEY `visits_company_id_approval_index` (`company_id`,`approval`),
  ADD KEY `visits_done_index` (`company_id`,`status`,`checked_out_at`),
  ADD KEY `visits_user_id_foreign` (`user_id`),
  ADD KEY `visits_branch_id_foreign` (`branch_id`),
  ADD KEY `visits_approved_by_foreign` (`approved_by`),
  ADD KEY `visits_opportunity_id_foreign` (`opportunity_id`),
  ADD KEY `visits_company_id_review_index` (`company_id`,`review`);

ALTER TABLE `wa_messages`
  ADD PRIMARY KEY (`id`),
  ADD KEY `wa_messages_customer_id_foreign` (`customer_id`),
  ADD KEY `wa_messages_wa_number_id_from_e164_received_at_index` (`wa_number_id`,`from_e164`,`received_at`),
  ADD KEY `wa_messages_company_id_handled_at_received_at_index` (`company_id`,`handled_at`,`received_at`),
  ADD KEY `wa_messages_contact_id_foreign` (`contact_id`),
  ADD UNIQUE KEY `wa_messages_wa_message_id_unique` (`wa_message_id`),
  ADD KEY `wa_messages_sent_by_foreign` (`sent_by`);

ALTER TABLE `wa_numbers`
  ADD PRIMARY KEY (`id`),
  ADD KEY `wa_numbers_company_id_user_id_index` (`company_id`,`user_id`),
  ADD KEY `wa_numbers_user_id_foreign` (`user_id`),
  ADD UNIQUE KEY `wa_numbers_phone_number_id_unique` (`phone_number_id`);

-- 2. AUTO_INCREMENT (60 kolom)

ALTER TABLE `activity_logs` MODIFY `id` bigint unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `application_events` MODIFY `id` bigint unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `applications` MODIFY `id` bigint unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `audit_logs` MODIFY `id` bigint unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `branches` MODIFY `id` bigint unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `campaign_clicks` MODIFY `id` bigint unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `campaign_recipients` MODIFY `id` bigint unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `campaign_templates` MODIFY `id` bigint unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `campaigns` MODIFY `id` bigint unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `candidates` MODIFY `id` bigint unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `companies` MODIFY `id` bigint unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `company_users` MODIFY `id` bigint unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `contacts` MODIFY `id` bigint unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `currencies` MODIFY `id` bigint unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `customers` MODIFY `id` bigint unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `documents` MODIFY `id` bigint unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `duplicate_candidates` MODIFY `id` bigint unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `failed_jobs` MODIFY `id` bigint unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `gps_logs` MODIFY `id` bigint unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `import_batches` MODIFY `id` bigint unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `interactions` MODIFY `id` bigint unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `job_postings` MODIFY `id` bigint unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `job_templates` MODIFY `id` bigint unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `jobs` MODIFY `id` bigint unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `lead_sources` MODIFY `id` bigint unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `location_corrections` MODIFY `id` bigint unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `lost_reasons` MODIFY `id` bigint unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `messenger_events` MODIFY `id` bigint unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `messenger_sequences` MODIFY `id` bigint unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `messenger_stops` MODIFY `id` bigint unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `messenger_tasks` MODIFY `id` bigint unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `migrations` MODIFY `id` int unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `notification_mutes` MODIFY `id` bigint unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `opportunities` MODIFY `id` bigint unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `opportunity_stage_history` MODIFY `id` bigint unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `permissions` MODIFY `id` bigint unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `quotation_items` MODIFY `id` bigint unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `quotation_sections` MODIFY `id` bigint unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `quotation_sequences` MODIFY `id` bigint unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `quotation_templates` MODIFY `id` bigint unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `quotations` MODIFY `id` bigint unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `rate_inquiries` MODIFY `id` bigint unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `recruitment_settings` MODIFY `id` bigint unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `roles` MODIFY `id` bigint unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `suppressions` MODIFY `id` bigint unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `target_periods` MODIFY `id` bigint unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `targets` MODIFY `id` bigint unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `tasks` MODIFY `id` bigint unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `ticket_attachments` MODIFY `id` bigint unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `ticket_events` MODIFY `id` bigint unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `ticket_sequences` MODIFY `id` bigint unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `tickets` MODIFY `id` bigint unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `units` MODIFY `id` bigint unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `users` MODIFY `id` bigint unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `visit_attachments` MODIFY `id` bigint unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `visit_flags` MODIFY `id` bigint unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `visit_reports` MODIFY `id` bigint unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `visits` MODIFY `id` bigint unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `wa_messages` MODIFY `id` bigint unsigned NOT NULL AUTO_INCREMENT;
ALTER TABLE `wa_numbers` MODIFY `id` bigint unsigned NOT NULL AUTO_INCREMENT;

-- 3. Foreign key (157 constraint)

ALTER TABLE `activity_logs`
  ADD CONSTRAINT `activity_logs_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `activity_logs_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;

ALTER TABLE `application_events`
  ADD CONSTRAINT `application_events_application_id_foreign` FOREIGN KEY (`application_id`) REFERENCES `applications` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `application_events_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `application_events_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;

ALTER TABLE `applications`
  ADD CONSTRAINT `applications_candidate_id_foreign` FOREIGN KEY (`candidate_id`) REFERENCES `candidates` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `applications_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `applications_decision_by_foreign` FOREIGN KEY (`decision_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `applications_job_id_foreign` FOREIGN KEY (`job_id`) REFERENCES `job_postings` (`id`) ON DELETE CASCADE;

ALTER TABLE `audit_logs`
  ADD CONSTRAINT `audit_logs_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `audit_logs_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;

ALTER TABLE `branches`
  ADD CONSTRAINT `branches_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE RESTRICT;

ALTER TABLE `campaign_clicks`
  ADD CONSTRAINT `campaign_clicks_campaign_id_foreign` FOREIGN KEY (`campaign_id`) REFERENCES `campaigns` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `campaign_clicks_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `campaign_clicks_recipient_id_foreign` FOREIGN KEY (`recipient_id`) REFERENCES `campaign_recipients` (`id`) ON DELETE CASCADE;

ALTER TABLE `campaign_recipients`
  ADD CONSTRAINT `campaign_recipients_campaign_id_foreign` FOREIGN KEY (`campaign_id`) REFERENCES `campaigns` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `campaign_recipients_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `campaign_recipients_contact_id_foreign` FOREIGN KEY (`contact_id`) REFERENCES `contacts` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `campaign_recipients_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE;

ALTER TABLE `campaign_templates`
  ADD CONSTRAINT `campaign_templates_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `campaign_templates_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE CASCADE;

ALTER TABLE `campaigns`
  ADD CONSTRAINT `campaigns_approved_by_foreign` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `campaigns_branch_id_foreign` FOREIGN KEY (`branch_id`) REFERENCES `branches` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `campaigns_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `campaigns_owner_id_foreign` FOREIGN KEY (`owner_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `campaigns_wa_number_id_foreign` FOREIGN KEY (`wa_number_id`) REFERENCES `wa_numbers` (`id`) ON DELETE SET NULL;

ALTER TABLE `candidates`
  ADD CONSTRAINT `candidates_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE;

ALTER TABLE `company_users`
  ADD CONSTRAINT `company_users_branch_id_foreign` FOREIGN KEY (`branch_id`) REFERENCES `branches` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `company_users_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `company_users_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

ALTER TABLE `contacts`
  ADD CONSTRAINT `contacts_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `contacts_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE;

ALTER TABLE `customers`
  ADD CONSTRAINT `customers_branch_id_foreign` FOREIGN KEY (`branch_id`) REFERENCES `branches` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `customers_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `customers_owner_id_foreign` FOREIGN KEY (`owner_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;

ALTER TABLE `documents`
  ADD CONSTRAINT `documents_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `documents_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `documents_uploaded_by_foreign` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

ALTER TABLE `duplicate_candidates`
  ADD CONSTRAINT `duplicate_candidates_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `duplicate_candidates_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `duplicate_candidates_decided_by_foreign` FOREIGN KEY (`decided_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `duplicate_candidates_import_batch_id_foreign` FOREIGN KEY (`import_batch_id`) REFERENCES `import_batches` (`id`) ON DELETE CASCADE;

ALTER TABLE `gps_logs`
  ADD CONSTRAINT `gps_logs_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `gps_logs_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `gps_logs_visit_id_foreign` FOREIGN KEY (`visit_id`) REFERENCES `visits` (`id`) ON DELETE CASCADE;

ALTER TABLE `import_batches`
  ADD CONSTRAINT `import_batches_branch_id_foreign` FOREIGN KEY (`branch_id`) REFERENCES `branches` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `import_batches_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `import_batches_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;

ALTER TABLE `interactions`
  ADD CONSTRAINT `interactions_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `interactions_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `interactions_opportunity_id_foreign` FOREIGN KEY (`opportunity_id`) REFERENCES `opportunities` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `interactions_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;

ALTER TABLE `job_postings`
  ADD CONSTRAINT `job_postings_branch_id_foreign` FOREIGN KEY (`branch_id`) REFERENCES `branches` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `job_postings_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `job_postings_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

ALTER TABLE `job_templates`
  ADD CONSTRAINT `job_templates_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE;

ALTER TABLE `location_corrections`
  ADD CONSTRAINT `location_corrections_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `location_corrections_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `location_corrections_decided_by_foreign` FOREIGN KEY (`decided_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `location_corrections_requested_by_foreign` FOREIGN KEY (`requested_by`) REFERENCES `users` (`id`) ON DELETE CASCADE;

ALTER TABLE `messenger_events`
  ADD CONSTRAINT `messenger_events_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `messenger_events_stop_id_foreign` FOREIGN KEY (`stop_id`) REFERENCES `messenger_stops` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `messenger_events_task_id_foreign` FOREIGN KEY (`task_id`) REFERENCES `messenger_tasks` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `messenger_events_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

ALTER TABLE `messenger_sequences`
  ADD CONSTRAINT `messenger_sequences_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE;

ALTER TABLE `messenger_stops`
  ADD CONSTRAINT `messenger_stops_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `messenger_stops_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `messenger_stops_task_id_foreign` FOREIGN KEY (`task_id`) REFERENCES `messenger_tasks` (`id`) ON DELETE CASCADE;

ALTER TABLE `messenger_tasks`
  ADD CONSTRAINT `messenger_tasks_assigned_by_foreign` FOREIGN KEY (`assigned_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `messenger_tasks_assignee_id_foreign` FOREIGN KEY (`assignee_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `messenger_tasks_branch_id_foreign` FOREIGN KEY (`branch_id`) REFERENCES `branches` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `messenger_tasks_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `messenger_tasks_parent_id_foreign` FOREIGN KEY (`parent_id`) REFERENCES `messenger_tasks` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `messenger_tasks_requested_by_foreign` FOREIGN KEY (`requested_by`) REFERENCES `users` (`id`) ON DELETE CASCADE;

ALTER TABLE `model_has_permissions`
  ADD CONSTRAINT `model_has_permissions_permission_id_foreign` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE;

ALTER TABLE `model_has_roles`
  ADD CONSTRAINT `model_has_roles_role_id_foreign` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE;

ALTER TABLE `notification_mutes`
  ADD CONSTRAINT `notification_mutes_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

ALTER TABLE `opportunities`
  ADD CONSTRAINT `opportunities_branch_id_foreign` FOREIGN KEY (`branch_id`) REFERENCES `branches` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `opportunities_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `opportunities_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `opportunities_lost_reason_id_foreign` FOREIGN KEY (`lost_reason_id`) REFERENCES `lost_reasons` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `opportunities_owner_id_foreign` FOREIGN KEY (`owner_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `opportunities_source_id_foreign` FOREIGN KEY (`source_id`) REFERENCES `lead_sources` (`id`) ON DELETE SET NULL;

ALTER TABLE `opportunity_stage_history`
  ADD CONSTRAINT `opportunity_stage_history_changed_by_foreign` FOREIGN KEY (`changed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `opportunity_stage_history_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `opportunity_stage_history_opportunity_id_foreign` FOREIGN KEY (`opportunity_id`) REFERENCES `opportunities` (`id`) ON DELETE CASCADE;

ALTER TABLE `quotation_items`
  ADD CONSTRAINT `quotation_items_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `quotation_items_quotation_id_foreign` FOREIGN KEY (`quotation_id`) REFERENCES `quotations` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `quotation_items_section_id_foreign` FOREIGN KEY (`section_id`) REFERENCES `quotation_sections` (`id`) ON DELETE SET NULL;

ALTER TABLE `quotation_sections`
  ADD CONSTRAINT `quotation_sections_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `quotation_sections_quotation_id_foreign` FOREIGN KEY (`quotation_id`) REFERENCES `quotations` (`id`) ON DELETE CASCADE;

ALTER TABLE `quotation_sequences`
  ADD CONSTRAINT `quotation_sequences_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE RESTRICT;

ALTER TABLE `quotation_templates`
  ADD CONSTRAINT `quotation_templates_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `quotation_templates_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE CASCADE;

ALTER TABLE `quotations`
  ADD CONSTRAINT `quotations_approved_by_foreign` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `quotations_branch_id_foreign` FOREIGN KEY (`branch_id`) REFERENCES `branches` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `quotations_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `quotations_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `quotations_opportunity_id_foreign` FOREIGN KEY (`opportunity_id`) REFERENCES `opportunities` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `quotations_owner_id_foreign` FOREIGN KEY (`owner_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `quotations_parent_id_foreign` FOREIGN KEY (`parent_id`) REFERENCES `quotations` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `quotations_rate_inquiry_id_foreign` FOREIGN KEY (`rate_inquiry_id`) REFERENCES `rate_inquiries` (`id`) ON DELETE SET NULL;

ALTER TABLE `rate_inquiries`
  ADD CONSTRAINT `rate_inquiries_answered_by_foreign` FOREIGN KEY (`answered_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `rate_inquiries_branch_id_foreign` FOREIGN KEY (`branch_id`) REFERENCES `branches` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `rate_inquiries_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `rate_inquiries_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `rate_inquiries_opportunity_id_foreign` FOREIGN KEY (`opportunity_id`) REFERENCES `opportunities` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `rate_inquiries_requested_by_foreign` FOREIGN KEY (`requested_by`) REFERENCES `users` (`id`) ON DELETE CASCADE;

ALTER TABLE `recruitment_settings`
  ADD CONSTRAINT `recruitment_settings_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE;

ALTER TABLE `role_has_permissions`
  ADD CONSTRAINT `role_has_permissions_permission_id_foreign` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `role_has_permissions_role_id_foreign` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE;

ALTER TABLE `suppressions`
  ADD CONSTRAINT `suppressions_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE RESTRICT;

ALTER TABLE `target_periods`
  ADD CONSTRAINT `target_periods_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `target_periods_decided_by_foreign` FOREIGN KEY (`decided_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `target_periods_submitted_by_foreign` FOREIGN KEY (`submitted_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

ALTER TABLE `targets`
  ADD CONSTRAINT `targets_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `targets_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

ALTER TABLE `tasks`
  ADD CONSTRAINT `tasks_assignee_id_foreign` FOREIGN KEY (`assignee_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `tasks_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `tasks_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `tasks_opportunity_id_foreign` FOREIGN KEY (`opportunity_id`) REFERENCES `opportunities` (`id`) ON DELETE CASCADE;

ALTER TABLE `ticket_attachments`
  ADD CONSTRAINT `ticket_attachments_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `ticket_attachments_event_id_foreign` FOREIGN KEY (`event_id`) REFERENCES `ticket_events` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `ticket_attachments_ticket_id_foreign` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `ticket_attachments_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

ALTER TABLE `ticket_events`
  ADD CONSTRAINT `ticket_events_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `ticket_events_ticket_id_foreign` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `ticket_events_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

ALTER TABLE `ticket_sequences`
  ADD CONSTRAINT `ticket_sequences_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE;

ALTER TABLE `tickets`
  ADD CONSTRAINT `tickets_assigned_by_foreign` FOREIGN KEY (`assigned_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `tickets_assignee_id_foreign` FOREIGN KEY (`assignee_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `tickets_branch_id_foreign` FOREIGN KEY (`branch_id`) REFERENCES `branches` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `tickets_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `tickets_requester_id_foreign` FOREIGN KEY (`requester_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `tickets_visit_branch_id_foreign` FOREIGN KEY (`visit_branch_id`) REFERENCES `branches` (`id`) ON DELETE SET NULL;

ALTER TABLE `visit_attachments`
  ADD CONSTRAINT `visit_attachments_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `visit_attachments_visit_id_foreign` FOREIGN KEY (`visit_id`) REFERENCES `visits` (`id`) ON DELETE CASCADE;

ALTER TABLE `visit_flags`
  ADD CONSTRAINT `visit_flags_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `visit_flags_visit_id_foreign` FOREIGN KEY (`visit_id`) REFERENCES `visits` (`id`) ON DELETE CASCADE;

ALTER TABLE `visit_reports`
  ADD CONSTRAINT `visit_reports_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `visit_reports_visit_id_foreign` FOREIGN KEY (`visit_id`) REFERENCES `visits` (`id`) ON DELETE CASCADE;

ALTER TABLE `visits`
  ADD CONSTRAINT `visits_approved_by_foreign` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `visits_branch_id_foreign` FOREIGN KEY (`branch_id`) REFERENCES `branches` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `visits_clarification_by_foreign` FOREIGN KEY (`clarification_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `visits_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `visits_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `visits_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `visits_opportunity_id_foreign` FOREIGN KEY (`opportunity_id`) REFERENCES `opportunities` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `visits_reviewed_by_foreign` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `visits_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

ALTER TABLE `wa_messages`
  ADD CONSTRAINT `wa_messages_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `wa_messages_contact_id_foreign` FOREIGN KEY (`contact_id`) REFERENCES `contacts` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `wa_messages_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `wa_messages_sent_by_foreign` FOREIGN KEY (`sent_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `wa_messages_wa_number_id_foreign` FOREIGN KEY (`wa_number_id`) REFERENCES `wa_numbers` (`id`) ON DELETE CASCADE;

ALTER TABLE `wa_numbers`
  ADD CONSTRAINT `wa_numbers_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `wa_numbers_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;

SET FOREIGN_KEY_CHECKS = @OLD_FOREIGN_KEY_CHECKS;
SET SQL_MODE = @OLD_SQL_MODE;
