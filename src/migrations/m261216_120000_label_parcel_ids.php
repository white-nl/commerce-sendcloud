<?php

namespace white\commerce\sendcloud\migrations;

use craft\db\Migration;

class m261216_120000_label_parcel_ids extends Migration
{
    public function safeUp(): void
    {
        if (!$this->db->columnExists('{{%sendcloud_ordersyncstatus}}', 'labelParcelIds')) {
            $this->addColumn('{{%sendcloud_ordersyncstatus}}', 'labelParcelIds', $this->json());
        }
    }

    public function safeDown(): void
    {
        $this->dropColumn('{{%sendcloud_ordersyncstatus}}', 'labelParcelIds');
    }
}
