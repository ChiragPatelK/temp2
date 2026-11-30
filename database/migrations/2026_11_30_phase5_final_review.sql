-- Phase 5 Final Review Migration: allow unallocated_deficit on negative admin_adjustment (challenge clawbacks)
USE `truereward`;

ALTER TABLE `points_ledger`
  DROP CONSTRAINT `chk_points_ledger_deficit`;

ALTER TABLE `points_ledger`
  ADD CONSTRAINT `chk_points_ledger_deficit` CHECK (
    ((`entry_type` = 'claim_reversal' OR (`entry_type` = 'admin_adjustment' AND `points_delta` < 0)) AND `unallocated_deficit` <= ABS(`points_delta`))
    OR (`unallocated_deficit` = 0)
  );
