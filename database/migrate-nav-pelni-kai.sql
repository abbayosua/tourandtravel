INSERT INTO nav_menus (label,url,icon,match_key,show_in_tabs,show_in_menu,sort_order,is_active)
SELECT 'PELNI','pelni.php','bi-ship','pelni',0,1,55,1 WHERE NOT EXISTS (SELECT 1 FROM nav_menus WHERE url='pelni.php');
INSERT INTO nav_menus (label,url,icon,match_key,show_in_tabs,show_in_menu,sort_order,is_active)
SELECT 'KAI','trains.php','bi-train-front','train',0,1,65,1 WHERE NOT EXISTS (SELECT 1 FROM nav_menus WHERE url='trains.php');
UPDATE nav_menus SET is_active=1 WHERE url IN ('pelni.php','trains.php');
