<?php
/**
 * Melis Technology (http://www.melistechnology.com)
 *
 * @copyright Copyright (c) 2016 Melis Technology (http://www.melistechnology.com)
 *
 */
namespace MelisCommerce\Controller\ReactApi;

/**
 * Links between accounts and contacts, shared by the Accounts and Contacts React APIs. A link lives in two
 * tables: melis_ecom_client_account_rel (car_default_person = the account's default contact) and
 * melis_ecom_client_person_rel (cpr_default_client = the contact's default account).
 *
 * Each side keeps a default as long as it has links (Mantis #11170, #11173): a link gives a default to the
 * side that has none, and unlinking or deleting the default one makes the oldest remaining link the default.
 * Before, linking from one screen never set the other side's default, and removing the default left none.
 */
trait MelisComReactApiClientLinkTrait
{
    /** Links a contact to an account in both tables; each side without a default gets this one. */
    private function linkClientPerson($db, int $clientId, int $contactId): void
    {
        if (!iterator_to_array($db->query('SELECT car_id FROM melis_ecom_client_account_rel WHERE car_client_id = ? AND car_client_person_id = ? LIMIT 1', [$clientId, $contactId]))) {
            $db->query('INSERT INTO melis_ecom_client_account_rel (car_client_id, car_client_person_id, car_default_person) VALUES (?, ?, 0)', [$clientId, $contactId]);
        }
        if (!iterator_to_array($db->query('SELECT cpr_id FROM melis_ecom_client_person_rel WHERE cpr_client_id = ? AND cpr_client_person_id = ? LIMIT 1', [$clientId, $contactId]))) {
            $db->query('INSERT INTO melis_ecom_client_person_rel (cpr_client_id, cpr_client_person_id, cpr_default_client) VALUES (?, ?, 0)', [$clientId, $contactId]);
        }
        $this->keepAccountDefaultContact($db, $clientId);
        $this->keepContactDefaultAccount($db, $contactId);
    }

    /** Unlinks a contact from an account in both tables; a default removed is replaced by a remaining link. */
    private function unlinkClientPerson($db, int $clientId, int $contactId): void
    {
        $db->query('DELETE FROM melis_ecom_client_account_rel WHERE car_client_id = ? AND car_client_person_id = ?', [$clientId, $contactId]);
        $db->query('DELETE FROM melis_ecom_client_person_rel WHERE cpr_client_id = ? AND cpr_client_person_id = ?', [$clientId, $contactId]);
        $this->keepAccountDefaultContact($db, $clientId);
        $this->keepContactDefaultAccount($db, $contactId);
    }

    /** Removes every link of a deleted contact; the accounts it was the default contact of get another one. */
    private function deleteContactLinks($db, int $contactId): void
    {
        $accountIds = [];
        foreach ($db->query('SELECT DISTINCT car_client_id FROM melis_ecom_client_account_rel WHERE car_client_person_id = ?', [$contactId]) as $r) {
            $accountIds[] = (int) ((array) $r)['car_client_id'];
        }
        $db->query('DELETE FROM melis_ecom_client_account_rel WHERE car_client_person_id = ?', [$contactId]);
        $db->query('DELETE FROM melis_ecom_client_person_rel WHERE cpr_client_person_id = ?', [$contactId]);
        foreach ($accountIds as $accountId) {
            $this->keepAccountDefaultContact($db, $accountId);
        }
    }

    /**
     * Accounts that would be left with no contact if this contact went (it is their only one), when the account
     * name setting takes the name from the default contact: the account would have an empty name, a state the
     * account form refuses on creation. Their ids; empty in the other name settings.
     *
     * @return array<int,int> account id => account id
     */
    private function accountsOnlyNamedByContact($db, int $contactId, ?int $onlyAccountId = null): array
    {
        $rows = iterator_to_array($db->query('SELECT sa_type FROM melis_ecom_settings_account LIMIT 1', []));
        if (!$rows || (string) ((array) $rows[0])['sa_type'] !== 'contact_name') {
            return [];
        }
        $out = [];
        $sql = 'SELECT c.cli_id
                  FROM melis_ecom_client_account_rel car
                  JOIN melis_ecom_client c ON c.cli_id = car.car_client_id
                 WHERE car.car_client_person_id = ?'
             . ($onlyAccountId ? ' AND car.car_client_id = ?' : '')
             . ' AND NOT EXISTS (SELECT 1 FROM melis_ecom_client_account_rel o
                                   JOIN melis_ecom_client_person op ON op.cper_id = o.car_client_person_id
                                  WHERE o.car_client_id = car.car_client_id AND o.car_client_person_id <> car.car_client_person_id)
              ORDER BY c.cli_id';
        foreach ($db->query($sql, $onlyAccountId ? [$contactId, $onlyAccountId] : [$contactId]) as $r) {
            $id = (int) ((array) $r)['cli_id'];
            $out[$id] = $id;
        }
        return $out;
    }

    /** An account with contacts and no default contact gets its oldest link as default. */
    private function keepAccountDefaultContact($db, int $clientId): void
    {
        if (!iterator_to_array($db->query('SELECT car_id FROM melis_ecom_client_account_rel WHERE car_client_id = ? AND car_default_person = 1 LIMIT 1', [$clientId]))) {
            $db->query('UPDATE melis_ecom_client_account_rel SET car_default_person = 1 WHERE car_client_id = ? ORDER BY car_id LIMIT 1', [$clientId]);
        }
    }

    /** A contact with accounts and no default account gets its oldest link as default. */
    private function keepContactDefaultAccount($db, int $contactId): void
    {
        if (!iterator_to_array($db->query('SELECT cpr_id FROM melis_ecom_client_person_rel WHERE cpr_client_person_id = ? AND cpr_default_client = 1 LIMIT 1', [$contactId]))) {
            $db->query('UPDATE melis_ecom_client_person_rel SET cpr_default_client = 1 WHERE cpr_client_person_id = ? ORDER BY cpr_id LIMIT 1', [$contactId]);
        }
    }
}
