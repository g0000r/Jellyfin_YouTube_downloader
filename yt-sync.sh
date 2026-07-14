#!/bin/bash

# Configuration
USER1_DIR="/opt/youtube/g00r"
USER1_LIST="/opt/youtube/g00r_list.txt"
USER2_DIR="/opt/youtube/bev"
USER2_LIST="/opt/youtube/bev_list.txt"
COOKIES="/opt/youtube/youtube-cookies.txt"

# Ensure root directories exist
mkdir -p "$USER1_DIR" "$USER2_DIR"

# Helper core logic execution function
process_pipeline() {
    local list_file="$1"
    local base_dir="$2"
    
    [ ! -f "$list_file" ] && return

    # Read config structure line-by-line using individual column mapping
    while IFS="|" read -r url count days exclude block_shorts || [ -n "$url" ]; do
        [[ -z "$url" || "$url" =~ ^# ]] && continue

        # Format parsing and data cleanup
        url=$(echo "$url" | tr -d '\r' | xargs)
        count=$(echo "$count" | tr -d '\r' | xargs)
        days=$(echo "$days" | tr -d '\r' | xargs)
        exclude=$(echo "$exclude" | tr -d '\r' | xargs)
        block_shorts=$(echo "$block_shorts" | tr -d '\r' | xargs)

        # Config fallbacks
        [ -z "$count" ] && count=5
        [ -z "$days" ] && days=14
        [ -z "$block_shorts" ] && block_shorts=0

        echo "Processing Pipeline Target: $url"

        # Dynamically build the regex filtering argument string
        REJECT_FILTER=""
        
        if [ "$block_shorts" -eq 1 ]; then
            REJECT_FILTER="(?i)shorts|#shorts"
        fi

        if [ -n "$exclude" ]; then
            if [ -n "$REJECT_FILTER" ]; then
                REJECT_FILTER="$REJECT_FILTER|(?i)$exclude"
            else
                REJECT_FILTER="(?i)$exclude"
            fi
            echo "   -> Active Exclusion Rule: Block titles matching '$exclude'"
        fi

        # Build execution array safely
        local opts=(
            --cookies "$COOKIES"
            --limit-rate 5M
            --format "bestvideo+bestaudio/best"
            --merge-output-format mp4
            --playlist-end "$count"
            --break-per-input
            --ignore-errors
            --no-overwrites
            --download-archive "$base_dir/archive.txt"
            -o "$base_dir/%(uploader)s/%(title)s [%(id)s].%(ext)s"
        )

        # Inject title filter rule if any exclusions are set
        if [ -n "$REJECT_FILTER" ]; then
            opts+=(--reject-title "$REJECT_FILTER")
        fi

        # Fire standard fetch block
        yt-dlp "${opts[@]}" "$url"

        # Safely extract folder directory name via modern schema footprint
        UPLOADER=$(yt-dlp --playlist-items 1 --print "%(uploader)s" "$url" 2>/dev/null)
        
        if [ -n "$UPLOADER" ]; then
            TARGET_DIR="$base_dir/$UPLOADER"
            if [ -d "$TARGET_DIR" ]; then
                echo "   -> Running purge cleanup matrix for '$UPLOADER'"
                find "$TARGET_DIR" -type f -mtime +"$days" -delete
            fi
        fi
    done < "$list_file"
}

# Run loop executions for both household dashboards
echo "=== Starting User 1 (g00r) Pipeline ==="
process_pipeline "$USER1_LIST" "$USER1_DIR"

echo "=== Starting User 2 (Bev) Pipeline ==="
process_pipeline "$USER2_LIST" "$USER2_DIR"

# ==============================================================================
# 3.5 JELLYFIN FAVORITES TIMESTAMP PROTECTION
# ==============================================================================
JELLYFIN_DB="/var/lib/jellyfin/data/jellyfin.db"
if [ -f "$JELLYFIN_DB" ] && command -v sqlite3 &>/dev/null; then
    echo "Checking Jellyfin system database for favorited videos to insulate..."
    FAVORITES=$(sqlite3 "$JELLYFIN_DB" "
        SELECT BaseItems.Path 
        FROM BaseItems 
        JOIN UserData ON BaseItems.Id = UserData.ItemId 
        WHERE UserData.IsFavorite = 1 AND BaseItems.Path LIKE '/opt/youtube/%';
    ")
    while read -r file_path; do
        if [ -n "$file_path" ] && [ -f "$file_path" ]; then
            echo "   -> Extending Retention for Favorite: $(basename "$file_path")"
            touch "$file_path"
        fi
    done <<< "$FAVORITES"
fi

# Final clean up of empty directories across the mount volume paths
find "$USER1_DIR" "$USER2_DIR" -type d -empty -delete
