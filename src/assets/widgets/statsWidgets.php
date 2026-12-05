<?php
use Money\Currency;
use Money\Money;
require_once __DIR__ . '/../../common/libs/bCMS/projectBoard.php';
require_once __DIR__ . '/../../common/libs/bCMS/maintenanceBoard.php';
/*
 * HOW TO ADD A NEW STATS WIDGET
 * - Duplicate & edit one of the .twig files (maintenanceOutstanding.twig is a good one to start)
 * - Create a class for it here - whatever name you give the class set in the top of the twig file
 * - Add it to the "$widgetsList" variable at the top of this class
 * - Add it to instances/instances_stats.twig
 */
class statsWidgets
{
    /*
     * Designed to be accessed by Twig
     */
    protected $widgetsArray = [];
    protected $userWidgetsExcludeArray = [];
    protected $showAll = false;
    protected $widgetsList = ["inventoryValueGraph", "inventoryTotal", "storageUsage", "userCount", "maintenanceOutstanding", "projectsToDeliver", "projectsToReturn", "projectsFollowUp", "myMaintenance", "myCalendar"];
    public function __construct($userWidgetsExcludeArray = [],$showAll=false) {
        $this->showAll = $showAll;
        foreach ($userWidgetsExcludeArray as $widgetName) {
            //Get a list of widgets the user wants to hide from the dashboard
            if (method_exists($this, $widgetName)) $this->userWidgetsExcludeArray[] = $widgetName;
        }
        foreach ($this->widgetsList as $widgetName) {
            //Add all the requested widgets
            if (method_exists($this, $widgetName) and (!in_array($widgetName,$this->userWidgetsExcludeArray) or $showAll)) $this->widgetsArray[] = $widgetName;
        }
    }
    public function getAllDashboard() {
        return $this->widgetsArray;
    }
    public function checkUser($widgetName) {
        if (in_array($widgetName, $this->userWidgetsExcludeArray)) return false;
        else return true;
    }
    public function widget($widgetName, $arguments = []) {
        if(method_exists($this, $widgetName)) return $this->$widgetName($arguments);
        else return false;
    }

    /*
     * ACTUAL WIDGETS GO BELOW - TWIG CALLS EM
     */
    private function userCount($arguments = []) {
        global $DBLIB;
        if (!$arguments['instanceid']) return [];

        $DBLIB->join("instancePositions","instancePositions.instancePositions_id=userInstances.instancePositions_id","LEFT");
        $DBLIB->where("instancePositions.instances_id", $arguments['instanceid']);
        $DBLIB->where("userInstances.userInstances_deleted",  0);
        $DBLIB->where("(userInstances.userInstances_archived IS NULL OR userInstances.userInstances_archived >= '" . date('Y-m-d H:i:s') . "')");
        return ["COUNT" => $DBLIB->getValue ("userInstances", "count(*)")];
    }
    private function inventoryValueGraph($arguments = []) {
        global $DBLIB,$AUTH;
        if (!$arguments['instanceid']) return [];

        $DBLIB->where("assets.instances_id", $arguments['instanceid']);
        $DBLIB->orderBy("assets_inserted", "ASC");
        $DBLIB->where("assets_deleted", 0);
        $DBLIB->where("(assets.assets_endDate IS NULL OR assets.assets_endDate >= CURRENT_TIMESTAMP())");
        $DBLIB->join("assetTypes", "assets.assetTypes_id=assetTypes.assetTypes_id", "LEFT");
        $assets= $DBLIB->get("assets", null, ["assets_inserted", "assets_value", "assetTypes_value", "assetTypes_mass"]);
        if (!$assets) return [];

        $timeSeriesDataValue = [];
        $timeSeriesDataMass = [];
        $first = $assets[0];
        $last = end($assets);
        reset($assets);

        $difference = (strtotime($last["assets_inserted"])-strtotime($first['assets_inserted']));
        /*
         * Get first and last element to decide how much to break down the data - we're aiming for upto 30 data points
         */

        if ((10*365*24*3600) < $difference) { //10 years
            //Years
            $timeSeries = function ($date) {
                return date("Y", strtotime($date));
            };
        } elseif (94608000 < $difference) {//3 years
            //Quarters
            $timeSeries = function ($date) {
                $quarter = ceil(date("n", strtotime($date)) / 3);
                $year = date("Y", strtotime($date));
                return "Q" . $quarter . " " . $year;
            };
        } elseif (31536000 < $difference) { //1 year
            //Months
            $timeSeries = function ($date) {
                return date("M Y", strtotime($date));
            };
        } else {
            //Weeks
            $timeSeries = function ($date) {
                return "w" . date("W Y", strtotime($date));
            };
        }

        $totalValue = new Money(null, new Currency($AUTH->data['instance']['instances_config_currency']));
        foreach ($assets as $asset) {
            $asset['timeSeries'] = $timeSeries($asset['assets_inserted']);
            if (!isset($timeSeriesDataValue[$asset['timeSeries']])) $timeSeriesDataValue[$asset['timeSeries']] = new Money(null, new Currency($AUTH->data['instance']['instances_config_currency']));
            $timeSeriesDataValue[$asset['timeSeries']] = $totalValue->add(new Money(($asset['assets_value'] === null ? $asset['assetTypes_value'] : $asset['assets_value']),new Currency($AUTH->data['instance']['instances_config_currency'])));
            $totalValue=$timeSeriesDataValue[$asset['timeSeries']];
            if (!isset($timeSeriesDataMass[$asset['timeSeries']])) $timeSeriesDataMass[$asset['timeSeries']] = 0.0;
            $timeSeriesDataMass[$asset['timeSeries']] += $asset['assetTypes_mass'];
        }

        return ["timeSeriesValue" => $timeSeriesDataValue, "timeSeriesMass" => $timeSeriesDataMass];
    }
    private function inventoryTotal($arguments = []) {
        global $DBLIB,$AUTH;
        if (!$arguments['instanceid']) return [];

        $DBLIB->where("assets.instances_id", $arguments['instanceid']);
        $DBLIB->orderBy("assets_inserted", "ASC");
        $DBLIB->where("assets_deleted", 0);
        $DBLIB->where("(assets.assets_endDate IS NULL OR assets.assets_endDate >= CURRENT_TIMESTAMP())");
        $DBLIB->join("assetTypes", "assets.assetTypes_id=assetTypes.assetTypes_id", "LEFT");
        $assets= $DBLIB->get("assets", null, ["assets_inserted", "assets_value","assetTypes_value", "assetTypes_mass"]);
        if (!$assets) return [];

        $return = ["VALUE" => new Money(null, new Currency($AUTH->data['instance']['instances_config_currency'])),"MASS" => 0.0];
        foreach ($assets as $asset) {
            $return['VALUE'] = $return['VALUE']->add(new Money(($asset['assets_value'] === null ? $asset['assetTypes_value'] : $asset['assets_value']),new Currency($AUTH->data['instance']['instances_config_currency'])));
            $return['MASS'] += $asset['assetTypes_mass'];
        }
        return $return;
    }
    private function storageUsage($arguments = []) {
        global $DBLIB, $bCMS;
        if (!$arguments['instanceid']) return [];

        $return = ["USED" => 0.0, "CAPACITY" => 0];

        $DBLIB->where("instances_id", $arguments['instanceid']);
        $return['CAPACITY'] = $DBLIB->getvalue("instances", "instances_storageLimit");

        $return['USED'] = $bCMS->s3StorageUsed($arguments['instanceid']);
        return $return;
    }
    private function maintenanceOutstanding($arguments = []) {
        global $DBLIB;
        if (!$arguments['instanceid']) return [];
        if (!$arguments['userid']) return [];

        $DBLIB->where("maintenanceJobs.instances_id", $arguments['instanceid']);
        $DBLIB->where("maintenanceJobs.maintenanceJobs_deleted", 0);
        $DBLIB->join("maintenanceJobsStatuses", "maintenanceJobs.maintenanceJobsStatuses_id=maintenanceJobsStatuses.maintenanceJobsStatuses_id", "LEFT");
        $DBLIB->where("(maintenanceJobsStatuses.maintenanceJobsStatuses_showJobInMainList = 1 OR maintenanceJobs.maintenanceJobsStatuses_id IS NULL)");
        $totalJobCount = $DBLIB->getValue("maintenanceJobs", "COUNT(*)");

        $DBLIB->where("maintenanceJobs.instances_id", $arguments['instanceid']);
        $DBLIB->where("maintenanceJobs.maintenanceJobs_deleted", 0);
        $DBLIB->join("maintenanceJobsStatuses", "maintenanceJobs.maintenanceJobsStatuses_id=maintenanceJobsStatuses.maintenanceJobsStatuses_id", "LEFT");
        $DBLIB->where("(maintenanceJobsStatuses.maintenanceJobsStatuses_showJobInMainList = 1 OR maintenanceJobs.maintenanceJobsStatuses_id IS NULL)");
        $DBLIB->where("maintenanceJobs_user_assignedTo",$arguments['userid']);
        $myJobCount = $DBLIB->getValue("maintenanceJobs", "COUNT(*)");

        return ["TOTAL" => $totalJobCount, "MY" => $myJobCount];
    }
    private function myMaintenance($arguments = []) {
        global $DBLIB, $AUTH;
        $return = ["allowed" => false, "rows" => []];
        if (!$arguments['instanceid'] or !$arguments['userid'] or !$AUTH->instancePermissionCheck("MAINTENANCE_JOBS:VIEW")) return $return;
        $return['allowed'] = true;

        $DBLIB->join("maintenanceJobsStatuses", "maintenanceJobs.maintenanceJobsStatuses_id=maintenanceJobsStatuses.maintenanceJobsStatuses_id", "LEFT");
        $DBLIB->join("users", "maintenanceJobs.maintenanceJobs_user_assignedTo=users.users_userid", "LEFT");
        $DBLIB->where("maintenanceJobs.instances_id", $arguments['instanceid']);
        $DBLIB->where("maintenanceJobs.maintenanceJobs_deleted", 0);
        $DBLIB->where("(maintenanceJobsStatuses.maintenanceJobsStatuses_showJobInMainList = 1 OR maintenanceJobs.maintenanceJobsStatuses_id IS NULL)");
        $DBLIB->where("(maintenanceJobs.maintenanceJobs_user_assignedTo = ? OR maintenanceJobs.maintenanceJobs_user_assignedTo IS NULL OR maintenanceJobs.maintenanceJobs_user_assignedTo = 0)", [$arguments['userid']]);
        $jobs = $DBLIB->get("maintenanceJobs", null, ["maintenanceJobs.maintenanceJobs_id", "maintenanceJobs.maintenanceJobs_title", "maintenanceJobs.maintenanceJobs_priority", "maintenanceJobs.maintenanceJobs_timestamp_due", "maintenanceJobs.maintenanceJobs_assets", "maintenanceJobs.maintenanceJobs_blockAssets", "maintenanceJobsStatuses.maintenanceJobsStatuses_name", "users.users_name1", "users.users_name2"]);
        $return['rows'] = buildMaintenanceBoard($jobs ?: [], time());

        $assetIds = array_values(array_filter(array_column($return['rows'], "board_assetId")));
        if (!$assetIds) return $return;
        $DBLIB->join("assetTypes", "assets.assetTypes_id=assetTypes.assetTypes_id", "LEFT");
        $DBLIB->where("assets.assets_id", $assetIds, "IN");
        $DBLIB->where("assets.instances_id", $arguments['instanceid']);
        $DBLIB->where("assets.assets_deleted", 0);
        $assets = $DBLIB->get("assets", null, ["assets.assets_id", "assets.assets_tag", "assets.assetTypes_id", "assetTypes.assetTypes_name"]);
        $assets = array_column($assets ?: [], null, "assets_id");
        foreach ($return['rows'] as &$row) $row['board_asset'] = $assets[$row['board_assetId']] ?? null;
        unset($row);
        return $return;
    }

    private function projectsToDeliver($arguments = []) {
        return $this->projectBoard("deliver", $arguments);
    }
    private function projectsToReturn($arguments = []) {
        return $this->projectBoard("return", $arguments);
    }
    private function projectsFollowUp($arguments = []) {
        return $this->projectBoard("followup", $arguments);
    }
    private function projectBoard($list, $arguments) {
        global $DBLIB, $AUTH;
        $return = ["allowed" => false, "rows" => [], "missing" => []];
        if (!$arguments['instanceid'] or !$AUTH->instancePermissionCheck("PROJECTS:VIEW")) return $return;
        $return['allowed'] = true;

        $DBLIB->where("instances_id", $arguments['instanceid']);
        $DBLIB->where("projectsStatuses_deleted", 0);
        $statuses = $DBLIB->get("projectsStatuses", null, ["projectsStatuses_name"]);
        $return['missing'] = missingProjectBoardStatuses($list, array_column($statuses ?: [], "projectsStatuses_name"));

        $DBLIB->join("projectsStatuses", "projects.projectsStatuses_id=projectsStatuses.projectsStatuses_id", "LEFT");
        $DBLIB->join("clients", "projects.clients_id=clients.clients_id", "LEFT");
        $DBLIB->join("users", "projects.projects_manager=users.users_userid", "LEFT");
        $DBLIB->where("projects.instances_id", $arguments['instanceid']);
        $DBLIB->where("projects.projects_deleted", 0);
        $DBLIB->where("projects.projects_archived", 0);
        $projects = $DBLIB->get("projects", null, ["projects.projects_id", "projects.projects_name", "projects.clients_id", "clients.clients_name", "projects.projects_dates_use_start", "projects.projects_dates_use_end", "projects.projects_dates_deliver_start", "projects.projects_dates_deliver_end", "projectsStatuses.projectsStatuses_name", "projectsStatuses.projectsStatuses_foregroundColour", "projectsStatuses.projectsStatuses_backgroundColour", "users.users_name1", "users.users_name2"]);
        $return['rows'] = buildProjectBoard($projects ?: [], $list, time());
        if (!$return['rows']) return $return;

        $DBLIB->join("users", "auditLog.users_userid=users.users_userid", "LEFT");
        $DBLIB->where("auditLog.auditLog_deleted", 0);
        $DBLIB->where("auditLog.auditLog_actionType", "QUICKCOMMENT");
        $DBLIB->where("auditLog.projects_id", array_column($return['rows'], "projects_id"), "IN");
        $DBLIB->orderBy("auditLog.auditLog_timestamp", "DESC");
        $DBLIB->orderBy("auditLog.auditLog_id", "DESC");
        $comments = groupProjectBoardComments($DBLIB->get("auditLog", null, ["auditLog.projects_id", "auditLog.auditLog_actionData", "auditLog.auditLog_timestamp", "users.users_name1", "users.users_name2"]) ?: []);
        foreach ($return['rows'] as &$row) $row['board_comments'] = $comments[$row['projects_id']] ?? null;
        unset($row);
        return $return;
    }

    private function myCalendar($arguments = [])
    {
        global $DBLIB;
        if (!$arguments['instanceid']) return [];
        if (!$arguments['userid']) return [];

        $DBLIB->join("crewAssignments", "crewAssignments.projects_id=projects.projects_id", "LEFT");
        $DBLIB->join("projectsStatuses", "projects.projectsStatuses_id=projectsStatuses.projectsStatuses_id", "LEFT");
        $DBLIB->join("clients", "projects.clients_id=clients.clients_id", "LEFT");
        $DBLIB->where("crewAssignments.users_userid", $arguments['userid']);
        $DBLIB->where("crewAssignments.crewAssignments_deleted", 0);
        $DBLIB->where("projectsStatuses.projectsStatuses_assetsReleased", 0);
        $DBLIB->where("projects.instances_id",  $arguments['instanceid']);
        $DBLIB->orderBy("projects.projects_dates_use_start", "ASC");
        $DBLIB->orderBy(
            "projects.projects_dates_use_end",
            "ASC"
        );
        $DBLIB->orderBy("projects.projects_name", "ASC");
        return $DBLIB->get("projects", null, ["crewAssignments.*", "projects.projects_dates_use_start", "projects.projects_dates_use_end", "projects.projects_name", "clients.clients_name", "projects.projects_id", "projectsStatuses.projectsStatuses_name", "projectsStatuses.projectsStatuses_foregroundColour", "projectsStatuses.projectsStatuses_backgroundColour"]);
    }
}