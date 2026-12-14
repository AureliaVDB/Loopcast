#!/bin/sh
# Started by .ddev/docker-compose.stripe.yaml. Forwards the two Stripe events Laravel uses.
key=$(grep '^STRIPE_SECRET=' /project.env | tail -n 1 | cut -d= -f2- | tr -d '"' | tr -d "'" | tr -d '\r')

case "$key" in
  sk_test_*) ;;
  *)
    echo "Stripe CLI idle: no sk_test_ key in STRIPE_SECRET (.env). Only needed for PAYMENT_DRIVER=stripe."
    while :; do sleep 3600; done
    ;;
esac

exec stripe listen --api-key "$key" \
  --events checkout.session.completed,checkout.session.async_payment_succeeded \
  --forward-to http://web/stripe/webhook
