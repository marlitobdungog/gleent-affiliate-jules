import { useState, type FormEvent } from "react"
import { Link, useNavigate, useSearchParams } from "react-router-dom"
import { Button } from "@/components/ui/button"
import { Input } from "@/components/ui/input"
import { Label } from "@/components/ui/label"
import { useAuth } from "@/hooks/useAuth"
import { partnerAuthApi } from "@/services/api"
import { PartnerAuthCard, PartnerAuthFeedback, partnerAuthError } from "./PartnerAuthCard"

export function PartnerPasswordReset() {
  const [searchParams] = useSearchParams()
  const navigate = useNavigate()
  const { user, logout } = useAuth()
  const token = searchParams.get("token")
  const [error, setError] = useState("")
  const [message, setMessage] = useState("")
  const [submitting, setSubmitting] = useState(false)

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setError("")
    setSubmitting(true)
    const fields = new FormData(event.currentTarget)
    const email = String(fields.get("email"))
    try {
      if (token) {
        await partnerAuthApi.resetPassword({
          email,
          token,
          password: String(fields.get("password")),
          password_confirmation: String(fields.get("password_confirmation")),
        })
        if (user?.role === "partner") logout()
        navigate("/partner/login?reset=1", { replace: true })
      } else {
        const response = await partnerAuthApi.requestPasswordReset(email)
        setMessage(response.message)
      }
    } catch (error) {
      setError(partnerAuthError(error, "Could not reset your password. Try again."))
    } finally {
      setSubmitting(false)
    }
  }

  return (
    <PartnerAuthCard title={token ? "Choose a new password" : "Reset your partner password"}>
      <form onSubmit={handleSubmit} className="grid gap-4">
        <PartnerAuthFeedback error={error} message={message} />
        {!message && (
          <>
            <div className="grid gap-2">
              <Label htmlFor="reset-email">Email</Label>
              <Input id="reset-email" name="email" type="email" autoComplete="email" defaultValue={searchParams.get("email") ?? ""} maxLength={255} required />
            </div>
            {token && (
              <>
                <div className="grid gap-2">
                  <Label htmlFor="reset-password">New password</Label>
                  <Input id="reset-password" name="password" type="password" autoComplete="new-password" minLength={12} maxLength={72} required />
                  <p className="text-xs text-muted-foreground">Use at least 12 characters.</p>
                </div>
                <div className="grid gap-2">
                  <Label htmlFor="reset-confirmation">Confirm password</Label>
                  <Input id="reset-confirmation" name="password_confirmation" type="password" autoComplete="new-password" minLength={12} maxLength={72} required />
                </div>
              </>
            )}
            <Button type="submit" disabled={submitting}>{submitting ? "Submitting…" : token ? "Change password" : "Send reset link"}</Button>
          </>
        )}
        {token && <Link to="/partner/forgot-password" className="text-center text-sm text-primary hover:underline">Request a new link</Link>}
        <Link to="/partner/login" className="text-center text-sm font-medium text-primary hover:underline">Back to sign in</Link>
      </form>
    </PartnerAuthCard>
  )
}
