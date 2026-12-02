import os

import pymysql

DB_CONFIG = {
    "host": os.getenv("DB_HOST", "db"),
    "port": int(os.getenv("DB_PORT", "3306")),
    "user": os.getenv("DB_USER", "root"),
    "password": os.getenv("DB_PASSWORD", "rootpass"),
    "database": os.getenv("DB_NAME", "superhero"),
    "cursorclass": pymysql.cursors.DictCursor,
}


def get_connection() -> pymysql.connections.Connection:
    return pymysql.connect(**DB_CONFIG)
