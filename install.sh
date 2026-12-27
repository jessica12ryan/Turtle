#!/bin/bash

while [ -n "$1" ]; do
    case $1 in
        --yes|-y)
            TURTLE_INSTALL_YES=1
            shift
            ;;
        *)
            echo "Unknown option $1" >&2
            exit 1
            ;;
    esac
done

echo ""
echo "You are about to install: Turtle - Tenant Management Portal"
echo ""
echo "WARNINGS:"
echo "  Does this system have docker compose installed?"
echo "  The script is not designed to be re-run multiple times."
echo ""

if [ "x${TURTLE_INSTALL_YES}" = "x1" ]; then
    echo "Non-interactive mode (TURTLE_INSTALL_YES=1), proceeding."
else
    echo -n "Do you wish to proceed? [N/y] "
    read ANSWER
    if [ "x${ANSWER}" != "xY" -a "x${ANSWER}" != "xy" ]
    then
        echo
        echo "Install cancelled."
        echo
        exit
    fi
fi

echo "Downloading Turtle..."
git clone --branch stable https://github.com/jessica12ryan/Turtle.git

echo "Starting Turtle..."
cd Turtle
docker compose up -d --build