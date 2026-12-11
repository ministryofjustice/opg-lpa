package main

import (
	"encoding/json/v2"
	"log"
	"net/http"
	"os"
	"strings"

	"github.com/golang-jwt/jwt/v5"
)

type responseItem struct {
	OnlineLpaID string `json:"onlineLpaId"`

	Deleted bool `json:"deleted,omitzero"`

	RegistrationDate string `json:"registrationDate,omitempty"`
	ReceiptDate      string `json:"ReceiptDate,omitempty"`
	RejectedDate     string `json:"rejectedDate,omitempty"`
	InvalidDate      string `json:"invalidDate,omitempty"`
	WithdrawnDate    string `json:"withdrawnDate,omitempty"`
	DispatchDate     string `json:"dispatchDate,omitempty"`
	Status           string `json:"status,omitempty"`
}

type claims struct {
	jwt.RegisteredClaims

	SessionData string `json:"session-data"`
}

func main() {
	secretKey := os.Getenv("SECRET_KEY")

	http.HandleFunc("/api/v1/lpas/statuses", func(w http.ResponseWriter, r *http.Request) {
		if r.Method != http.MethodPost {
			http.Error(w, "Method not allowed: "+r.Method, http.StatusMethodNotAllowed)
			return
		}

		if ct := r.Header.Get("Content-Type"); ct != "application/json" {
			http.Error(w, "Unsupported media type: "+ct, http.StatusUnsupportedMediaType)
			return
		}

		{
			_, bearerToken, ok := strings.Cut(r.Header.Get("Authorization"), "Bearer ")
			if !ok {
				http.Error(w, "Unauthorized", http.StatusUnauthorized)
				return
			}

			token, err := jwt.ParseWithClaims(strings.TrimSpace(bearerToken), &claims{}, func(token *jwt.Token) (any, error) {
				return []byte(secretKey), nil
			},
				jwt.WithExpirationRequired(),
				jwt.WithIssuedAt())

			if err != nil {
				log.Println("parse jwt:", err)
				http.Error(w, "Unauthorized", http.StatusUnauthorized)
				return
			}

			if token.Claims.(*claims).SessionData != "publicapi@opgtest.com" {
				http.Error(w, "Unknown session-data", http.StatusUnauthorized)
				return
			}
		}

		var v struct {
			IDs []string `json:"lpa-online-tool-ids"`
		}
		if err := json.UnmarshalRead(r.Body, &v); err != nil {
			http.Error(w, err.Error(), http.StatusBadRequest)
			return
		}

		var result []responseItem
		for _, id := range v.IDs {
			switch id {
			case "A91155453023": // received
				result = append(result, responseItem{
					OnlineLpaID: id,
					ReceiptDate: "2021-02-28",
					Status:      "Pending",
				})

			case "A88668805824": // returned rejected
				result = append(result, responseItem{
					OnlineLpaID:  id,
					ReceiptDate:  "2021-02-11",
					RejectedDate: "2021-02-14",
					Status:       "Rejected",
				})

			case "A68582508781": // returned registered
				result = append(result, responseItem{
					OnlineLpaID:      id,
					ReceiptDate:      "2021-03-01",
					RegistrationDate: "2021-03-04",
					Status:           "Registered",
				})

			case "A32004638272": // returned registered and dispatched
				result = append(result, responseItem{
					OnlineLpaID:      id,
					ReceiptDate:      "2021-05-01",
					RegistrationDate: "2021-05-02",
					DispatchDate:     "2021-05-03",
					Status:           "Registered",
				})

			case "A93348314693": // returned invalid
				result = append(result, responseItem{
					OnlineLpaID: id,
					ReceiptDate: "2021-01-02",
					InvalidDate: "2021-01-05",
					Status:      "Invalid",
				})

			case "A43476377885": // returned withdrawn
				result = append(result, responseItem{
					OnlineLpaID: id,
					ReceiptDate: "2020-05-01",
					InvalidDate: "2020-05-06",
					Status:      "Withdrawn",
				})

			case "A54171193342": // checking
				result = append(result, responseItem{
					OnlineLpaID: id,
					ReceiptDate: "2020-11-21",
					Status:      "Perfect",
				})

			case "A48218451245": // received payment pending
				result = append(result, responseItem{
					OnlineLpaID: id,
					ReceiptDate: "2021-10-03",
					Status:      "Payment Pending",
				})

			case "A15527329531": // received payment unpaid
				result = append(result, responseItem{
					OnlineLpaID: id,
					ReceiptDate: "2020-02-21",
					Status:      "Return - unpaid",
				})

			case "A13316443118": // received payment unpaid no status date (which is not returned by the new API)
				result = append(result, responseItem{
					OnlineLpaID: id,
					ReceiptDate: "2020-05-11",
					Status:      "Return - unpaid",
				})

			case "A97998888883": // deleted
				result = append(result, responseItem{
					OnlineLpaID: id,
					Deleted:     true,
				})
			}
		}

		if err := json.MarshalWrite(w, result); err != nil {
			http.Error(w, err.Error(), http.StatusInternalServerError)
			return
		}
	})

	log.Println("Starting on :8080")
	http.ListenAndServe(":8080", nil)
}
