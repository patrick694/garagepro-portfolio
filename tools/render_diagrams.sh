#!/bin/bash
# Render alle Mermaid .mmd bestanden naar .png
# Werkt rond snap-isolatie door tijdelijk via $HOME te renderen

set -e
D=/var/www/garagepro/tools/diagrams
W=/var/www/garagepro/tools

render() {
    local IN=$1 OUT=$2 WIDTH=${3:-2000}
    local TMP_IN=~/mmd_render_in.mmd
    local TMP_OUT=~/mmd_render_out.png
    cp "$IN" "$TMP_IN"
    mmdc -i "$TMP_IN" -o "$TMP_OUT" --width "$WIDTH"
    sudo cp "$TMP_OUT" "$OUT"
    rm -f "$TMP_IN" "$TMP_OUT"
    echo "  OK $(basename $OUT)"
}

echo "=== GaragePro diagram render ==="
render "$D/hybride_workflow.mmd"              "$D/hybride_workflow.png"              2400
render "$W/whiteboard.mmd"                    "$D/whiteboard_status.png"             2800
render "$D/schema1_architectuur.mmd"          "$D/schema1_architectuur.png"          2000
render "$D/schema2_controllers_services.mmd"  "$D/schema2_controllers_services.png"  2000
render "$D/schema3_factuur_cron_orders.mmd"   "$D/schema3_factuur_cron_orders.png"   2000
render "$D/garage_structuur/garage_structuur.mmd"   "$D/garage_structuur/garage_structuur.png"      2600
render "$W/garage-process/garage_process.mmd"      "$W/garage-process/garage_process.png"           2600
render "$D/erd/erd.mmd"                            "$D/erd/erd.png"                                 3200
render "$D/mvc_structuur/mvc_structuur.mmd"        "$D/mvc_structuur/mvc_structuur.png"             2800
render "$D/events_jobs/events_jobs.mmd"            "$D/events_jobs/events_jobs.png"                 3000
render "$D/saas_roadmap/saas_roadmap.mmd"          "$D/saas_roadmap/saas_roadmap.png"               4000
echo "=== Klaar ==="
