-- Run once on existing databases to keep cancelled orders after a member is deleted.
ALTER TABLE orders
    DROP FOREIGN KEY fk_orders_member;

SET @member_id_type = (
    SELECT column_type
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'members'
      AND column_name = 'id'
);

SET @member_order_column_migration = CONCAT(
      'ALTER TABLE orders MODIFY COLUMN member_id ',
      @member_id_type,
      ' NULL'
);

PREPARE member_order_column_migration FROM @member_order_column_migration;
EXECUTE member_order_column_migration;
DEALLOCATE PREPARE member_order_column_migration;

ALTER TABLE orders
      ADD CONSTRAINT fk_orders_member
          FOREIGN KEY (member_id) REFERENCES members (id) ON DELETE SET NULL;
