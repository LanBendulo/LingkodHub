import { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { useAuth } from '../../hooks/useAuth';
import { getErrorMessage } from '../../api/client';
import RegisterShell from '../../components/register/RegisterShell';
import RegisterResult from '../../components/register/RegisterResult';
import { focusFirstError } from '../../utils/forms';
import { useBarangays } from '../../hooks/useBarangays';
import { DAVAO_CITY, DAVAO_PROVINCE, DEFAULT_POSTAL_CODE, isPostalCode } from '../../data/davaoCity';
import './RegisterResident.css';

// Server field name -> form field name, and the step that field is on.
const SERVER_FIELDS = {
  first_name: ['firstName', 1],
  last_name: ['lastName', 1],
  email: ['email', 1],
  phone: ['phone', 1],
  password: ['password', 1],
  house_no: ['houseNo', 2],
  street: ['street', 2],
  barangay: ['barangay', 2],
  postal_code: ['postalCode', 2],
  profile_photo: ['profilePhoto', 3],
};

// The steps listed in the side panel.
const RESIDENT_STEPS = [
  { label: 'Account', hint: 'Name, email and password' },
  { label: 'Address', hint: 'Where providers do the work' },
  { label: 'Photo and confirm', hint: 'Optional photo, then check your details' },
];

const RegisterResident = () => {
  const { registerResident } = useAuth();
  const navigate = useNavigate();
  const barangays = useBarangays();
  const [currentStep, setCurrentStep] = useState(1);
  const [showPassword, setShowPassword] = useState(false);
  const [showConfirmPassword, setShowConfirmPassword] = useState(false);
  const [loading, setLoading] = useState(false);
  const [errors, setErrors] = useState({});
  const [showSuccess, setShowSuccess] = useState(false);

  const [formData, setFormData] = useState({
    // Step 1: Account Information
    firstName: '',
    lastName: '',
    email: '',
    phone: '',
    password: '',
    confirmPassword: '',
    
    // Step 2: Address Information
    houseNo: '',
    street: '',
    barangay: '',
    district: '',
    city: DAVAO_CITY,
    province: DAVAO_PROVINCE,
    postalCode: DEFAULT_POSTAL_CODE,
    
    // Step 3: Profile
    profilePhoto: null,
    profilePhotoPreview: null,
  });

  const handleChange = (e) => {
    const { name, value } = e.target;
    
    // Special handling for barangay selection
    if (name === 'barangay') {
      const selectedBarangay = barangays.find((b) => b.name === value);
      if (selectedBarangay) {
        setFormData(prev => ({
          ...prev,
          barangay: value,
          district: selectedBarangay.district,
        }));
      } else {
        setFormData(prev => ({
          ...prev,
          [name]: value,
        }));
      }
    } else {
      setFormData(prev => ({
        ...prev,
        [name]: value,
      }));
    }
    
    // Clear error for this field
    if (errors[name]) {
      setErrors(prev => ({
        ...prev,
        [name]: '',
      }));
    }
  };

  const handlePhotoUpload = (e) => {
    const file = e.target.files[0];
    if (file) {
      if (file.size > 5000000) { // 5MB limit
        setErrors(prev => ({
          ...prev,
          profilePhoto: 'File size must be less than 5MB',
        }));
        return;
      }
      
      const reader = new FileReader();
      reader.onloadend = () => {
        setFormData(prev => ({
          ...prev,
          profilePhoto: file,
          profilePhotoPreview: reader.result,
        }));
        setErrors(prev => ({
          ...prev,
          profilePhoto: '',
        }));
      };
      reader.readAsDataURL(file);
    }
  };

  const removePhoto = () => {
    setFormData(prev => ({
      ...prev,
      profilePhoto: null,
      profilePhotoPreview: null,
    }));
  };

  const validateStep1 = () => {
    const newErrors = {};
    
    if (!formData.firstName.trim()) {
      newErrors.firstName = 'First name is required';
    }
    
    if (!formData.lastName.trim()) {
      newErrors.lastName = 'Last name is required';
    }
    
    if (!formData.email.trim()) {
      newErrors.email = 'Email is required';
    } else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(formData.email)) {
      newErrors.email = 'Please enter a valid email address';
    }
    
    if (!formData.phone.trim()) {
      newErrors.phone = 'Phone number is required';
    } else if (!/^(\+63|0)[0-9]{10}$/.test(formData.phone.replace(/\s/g, ''))) {
      newErrors.phone = 'Please enter a valid Philippine phone number';
    }
    
    if (!formData.password) {
      newErrors.password = 'Password is required';
    } else if (formData.password.length < 8) {
      newErrors.password = 'Password must be at least 8 characters';
    }
    
    if (!formData.confirmPassword) {
      newErrors.confirmPassword = 'Please confirm your password';
    } else if (formData.password !== formData.confirmPassword) {
      newErrors.confirmPassword = 'Passwords do not match';
    }
    
    setErrors(newErrors);
    return Object.keys(newErrors).length === 0;
  };

  const validateStep2 = () => {
    const newErrors = {};
    
    if (!formData.houseNo.trim()) {
      newErrors.houseNo = 'House number is required';
    }
    
    if (!formData.street.trim()) {
      newErrors.street = 'Street is required';
    }
    
    if (!formData.barangay) {
      newErrors.barangay = 'Please select your barangay';
    }

    if (!isPostalCode(formData.postalCode)) newErrors.postalCode = 'Please enter a 4-digit postal code';
    
    setErrors(newErrors);
    return Object.keys(newErrors).length === 0;
  };

  const getPasswordStrength = () => {
    const password = formData.password;
    if (!password) return { strength: 0, label: '', color: '' };
    
    let strength = 0;
    if (password.length >= 8) strength++;
    if (password.length >= 12) strength++;
    if (/[a-z]/.test(password) && /[A-Z]/.test(password)) strength++;
    if (/\d/.test(password)) strength++;
    if (/[^a-zA-Z0-9]/.test(password)) strength++;
    
    if (strength <= 2) return { strength: 33, label: 'Weak', color: '#dc2626' };
    if (strength <= 3) return { strength: 66, label: 'Good', color: '#fbbf24' };
    return { strength: 100, label: 'Strong', color: '#2563eb' };
  };

  // Continue is always clickable: a click on an unfinished step shows what is missing.
  const handleNext = () => {
    const valid = currentStep === 1 ? validateStep1() : validateStep2();
    if (!valid) {
      focusFirstError();
      return;
    }
    setCurrentStep((step) => step + 1);
    window.scrollTo(0, 0);
  };

  const handleBack = () => {
    setCurrentStep(prev => prev - 1);
    window.scrollTo(0, 0);
  };

  const handleSubmit = async (e) => {
    e.preventDefault();
    // Only the final step creates the account (e.g. Enter on an earlier step does not).
    if (currentStep !== 3) return;
    setLoading(true);
    setErrors({});

    try {
      await registerResident({
        first_name: formData.firstName.trim(),
        last_name: formData.lastName.trim(),
        email: formData.email.trim(),
        phone: formData.phone,
        password: formData.password,
        password_confirmation: formData.confirmPassword,
        house_no: formData.houseNo.trim(),
        street: formData.street.trim(),
        barangay: formData.barangay,
        postal_code: formData.postalCode,
        profile_photo: formData.profilePhoto,
      });
      setShowSuccess(true);
    } catch (err) {
      const serverErrors = err.response?.status === 422 ? err.response.data.errors || {} : {};
      const fieldErrors = {};
      let firstStep = null;
      Object.entries(serverErrors).forEach(([field, messages]) => {
        const [formField, step] = SERVER_FIELDS[field] || [];
        if (!formField) return;
        fieldErrors[formField] = fieldErrors[formField] || messages[0];
        firstStep = firstStep === null ? step : Math.min(firstStep, step);
      });

      if (firstStep !== null) {
        // Go back to the step with the problem so the field error is visible.
        setErrors(fieldErrors);
        setCurrentStep(firstStep);
        focusFirstError();
      } else {
        setErrors({ submit: getErrorMessage(err, 'Registration failed. Please try again.') });
      }
    } finally {
      setLoading(false);
    }
  };

  if (showSuccess) {
    return (
      <RegisterResult
        icon="bi-check-lg"
        title={`Welcome to LingkodHub, ${formData.firstName.trim()}!`}
        lead="Your account is ready. Find a provider near you and book your first service."
      >
        <div className="rg-done-actions">
          <button type="button" className="pl-btn pl-btn-primary pl-btn-lg" onClick={() => navigate('/resident/find-services')}>
            <i className="bi bi-search"></i> Find a service
          </button>
          <button type="button" className="pl-btn pl-btn-ghost pl-btn-lg" onClick={() => navigate('/resident/dashboard')}>
            Go to my home page
          </button>
        </div>
      </RegisterResult>
    );
  }

  return (
    <RegisterShell
      kicker="Resident account"
      title="Book trusted help for your home."
      intro="It takes about two minutes. You can book a provider as soon as you finish."
      steps={RESIDENT_STEPS}
      current={currentStep}
      note={(
        <>
          <strong><i className="bi bi-shield-check"></i> Checked providers only</strong>
          You can only book providers whose government ID and selfie were checked by a LingkodHub admin.
        </>
      )}
    >
      <form onSubmit={handleSubmit} noValidate>
        {/* Step 1: Account */}
        {currentStep === 1 && (
          <div className="registration-step">
            <h1 className="step-title">Create your account</h1>
            <p className="step-description">You&apos;ll log in with your email and password.</p>

            <div className="row">
              <div className="col-md-6 mb-3">
                <label className="form-label-enhanced" htmlFor="rr-first">
                  First name <span className="text-danger">*</span>
                </label>
                <input
                  id="rr-first"
                  type="text"
                  autoComplete="given-name"
                  className={`form-input-enhanced ${errors.firstName ? 'is-invalid' : ''}`}
                  name="firstName"
                  value={formData.firstName}
                  onChange={handleChange}
                  placeholder="Juan"
                />
                {errors.firstName && <div className="invalid-feedback">{errors.firstName}</div>}
              </div>
              <div className="col-md-6 mb-3">
                <label className="form-label-enhanced" htmlFor="rr-last">
                  Last name <span className="text-danger">*</span>
                </label>
                <input
                  id="rr-last"
                  type="text"
                  autoComplete="family-name"
                  className={`form-input-enhanced ${errors.lastName ? 'is-invalid' : ''}`}
                  name="lastName"
                  value={formData.lastName}
                  onChange={handleChange}
                  placeholder="Dela Cruz"
                />
                {errors.lastName && <div className="invalid-feedback">{errors.lastName}</div>}
              </div>
            </div>

            <div className="mb-3">
              <label className="form-label-enhanced" htmlFor="rr-email">
                Email address <span className="text-danger">*</span>
              </label>
              <input
                id="rr-email"
                type="email"
                autoComplete="email"
                className={`form-input-enhanced ${errors.email ? 'is-invalid' : ''}`}
                name="email"
                value={formData.email}
                onChange={handleChange}
                placeholder="you@example.com"
              />
              {errors.email && <div className="invalid-feedback">{errors.email}</div>}
            </div>

            <div className="mb-3">
              <label className="form-label-enhanced" htmlFor="rr-phone">
                Mobile number <span className="text-danger">*</span>
              </label>
              <input
                id="rr-phone"
                type="tel"
                autoComplete="tel"
                inputMode="tel"
                className={`form-input-enhanced ${errors.phone ? 'is-invalid' : ''}`}
                name="phone"
                value={formData.phone}
                onChange={handleChange}
                placeholder="09XX XXX XXXX"
              />
              {errors.phone ? (
                <div className="invalid-feedback">{errors.phone}</div>
              ) : (
                <div className="form-hint">Providers see it only on bookings they accept.</div>
              )}
            </div>

            <div className="row">
              <div className="col-md-6 mb-3">
                <label className="form-label-enhanced" htmlFor="rr-password">
                  Password <span className="text-danger">*</span>
                </label>
                <div className="password-input-wrapper">
                  <input
                    id="rr-password"
                    type={showPassword ? 'text' : 'password'}
                    autoComplete="new-password"
                    className={`form-input-enhanced ${errors.password ? 'is-invalid' : ''}`}
                    name="password"
                    value={formData.password}
                    onChange={handleChange}
                    placeholder="At least 8 characters"
                  />
                  <button
                    type="button"
                    className="password-toggle"
                    onClick={() => setShowPassword(!showPassword)}
                    aria-label={showPassword ? 'Hide password' : 'Show password'}
                    aria-pressed={showPassword}
                  >
                    <i className={`bi bi-eye${showPassword ? '-slash' : ''}`}></i>
                  </button>
                </div>
                {errors.password && <div className="invalid-feedback">{errors.password}</div>}
                {formData.password && (
                  <div className="password-strength">
                    <div className="strength-bar">
                      <div
                        className="strength-fill"
                        style={{ width: `${getPasswordStrength().strength}%`, backgroundColor: getPasswordStrength().color }}
                      ></div>
                    </div>
                    <span className="strength-label" style={{ color: getPasswordStrength().color }}>
                      {getPasswordStrength().label}
                    </span>
                  </div>
                )}
              </div>
              <div className="col-md-6 mb-3">
                <label className="form-label-enhanced" htmlFor="rr-confirm">
                  Confirm password <span className="text-danger">*</span>
                </label>
                <div className="password-input-wrapper">
                  <input
                    id="rr-confirm"
                    type={showConfirmPassword ? 'text' : 'password'}
                    autoComplete="new-password"
                    className={`form-input-enhanced ${errors.confirmPassword ? 'is-invalid' : ''}`}
                    name="confirmPassword"
                    value={formData.confirmPassword}
                    onChange={handleChange}
                    placeholder="Type it again"
                  />
                  <button
                    type="button"
                    className="password-toggle"
                    onClick={() => setShowConfirmPassword(!showConfirmPassword)}
                    aria-label={showConfirmPassword ? 'Hide password' : 'Show password'}
                    aria-pressed={showConfirmPassword}
                  >
                    <i className={`bi bi-eye${showConfirmPassword ? '-slash' : ''}`}></i>
                  </button>
                </div>
                {errors.confirmPassword && <div className="invalid-feedback">{errors.confirmPassword}</div>}
              </div>
            </div>
          </div>
        )}

        {/* Step 2: Address */}
        {currentStep === 2 && (
          <div className="registration-step">
            <h1 className="step-title">Your home address</h1>
            <p className="step-description">
              New bookings start with this address, so providers know where to go. You can change it on each booking.
            </p>

            <div className="row">
              <div className="col-md-4 mb-3">
                <label className="form-label-enhanced" htmlFor="rr-house">
                  House no. <span className="text-danger">*</span>
                </label>
                <input
                  id="rr-house"
                  type="text"
                  className={`form-input-enhanced ${errors.houseNo ? 'is-invalid' : ''}`}
                  name="houseNo"
                  value={formData.houseNo}
                  onChange={handleChange}
                  placeholder="123"
                />
                {errors.houseNo && <div className="invalid-feedback">{errors.houseNo}</div>}
              </div>
              <div className="col-md-8 mb-3">
                <label className="form-label-enhanced" htmlFor="rr-street">
                  Street <span className="text-danger">*</span>
                </label>
                <input
                  id="rr-street"
                  type="text"
                  autoComplete="address-line1"
                  className={`form-input-enhanced ${errors.street ? 'is-invalid' : ''}`}
                  name="street"
                  value={formData.street}
                  onChange={handleChange}
                  placeholder="JP Laurel Avenue"
                />
                {errors.street && <div className="invalid-feedback">{errors.street}</div>}
              </div>
            </div>

            <div className="mb-3">
              <label className="form-label-enhanced" htmlFor="rr-barangay">
                Barangay <span className="text-danger">*</span>
              </label>
              <select
                id="rr-barangay"
                className={`form-input-enhanced barangay-select ${errors.barangay ? 'is-invalid' : ''}`}
                name="barangay"
                value={formData.barangay}
                onChange={handleChange}
              >
                <option value="">{barangays.length ? 'Select your barangay' : 'Loading barangays...'}</option>
                {barangays.map((barangay) => (
                  <option key={barangay.id} value={barangay.name}>{barangay.name}</option>
                ))}
              </select>
              {errors.barangay ? (
                <div className="invalid-feedback">{errors.barangay}</div>
              ) : (
                <div className="form-hint">All 182 barangays of Davao City. Providers choose the barangays they serve.</div>
              )}
            </div>

            <div className="row">
              <div className="col-md-4 mb-3">
                <label className="form-label-enhanced" htmlFor="postalCode">
                  Postal code <span className="text-danger">*</span>
                </label>
                <input
                  id="postalCode"
                  type="text"
                  inputMode="numeric"
                  autoComplete="postal-code"
                  maxLength={4}
                  className={`form-input-enhanced ${errors.postalCode ? 'is-invalid' : ''}`}
                  name="postalCode"
                  value={formData.postalCode}
                  onChange={handleChange}
                />
                {errors.postalCode && <div className="invalid-feedback">{errors.postalCode}</div>}
              </div>
              <div className="col-md-8 mb-3">
                <span className="form-label-enhanced">District and city</span>
                <div className="form-input-readonly">
                  <i className="bi bi-geo-alt-fill"></i>
                  {formData.district ? `${formData.district}, ` : ''}{DAVAO_CITY}
                </div>
              </div>
            </div>
            <div className="form-hint">
              <i className="bi bi-info-circle"></i> Most of Davao City uses 8000; change it if your area has its own code.
            </div>
          </div>
        )}

        {/* Step 3: Photo and confirm */}
        {currentStep === 3 && (
          <div className="registration-step">
            <h1 className="step-title">Add a photo and confirm</h1>
            <p className="step-description">
              The photo is optional: you can add or change it later in My Profile.
            </p>

            <div className="photo-upload-section">
              {!formData.profilePhotoPreview ? (
                <label className="photo-upload-area">
                  <input type="file" accept="image/*" onChange={handlePhotoUpload} style={{ display: 'none' }} />
                  <span className="upload-icon"><i className="bi bi-camera"></i></span>
                  <span>
                    <p className="upload-text">Upload a profile photo</p>
                    <p className="upload-hint">PNG or JPG, up to 5 MB</p>
                  </span>
                </label>
              ) : (
                <div className="photo-preview-container">
                  <div className="photo-preview">
                    <img src={formData.profilePhotoPreview} alt="Your profile photo" />
                  </div>
                  <button type="button" className="btn-remove-photo" onClick={removePhoto}>
                    <i className="bi bi-trash"></i> Remove
                  </button>
                </div>
              )}
              {errors.profilePhoto && <div className="invalid-feedback">{errors.profilePhoto}</div>}
            </div>

            <div className="registration-summary">
              <h2 className="summary-title">Check your details</h2>
              <div className="summary-section">
                <div className="summary-label"><i className="bi bi-person"></i> Name</div>
                <div className="summary-value">{formData.firstName} {formData.lastName}</div>
              </div>
              <div className="summary-section">
                <div className="summary-label"><i className="bi bi-envelope"></i> Email</div>
                <div className="summary-value">{formData.email}</div>
              </div>
              <div className="summary-section">
                <div className="summary-label"><i className="bi bi-telephone"></i> Mobile</div>
                <div className="summary-value">{formData.phone}</div>
              </div>
              <div className="summary-section">
                <div className="summary-label"><i className="bi bi-geo-alt"></i> Address</div>
                <div className="summary-value">
                  {formData.houseNo} {formData.street}, {formData.barangay}
                  <br />
                  {formData.district ? `${formData.district}, ` : ''}{formData.city} {formData.postalCode}
                </div>
              </div>
            </div>
          </div>
        )}

        {errors.submit && (
          <div className="alert alert-danger mt-3" role="alert">
            <i className="bi bi-exclamation-triangle me-2"></i>
            {errors.submit}
          </div>
        )}

        <div className="registration-actions">
          {currentStep > 1 && (
            <button type="button" className="btn btn-back" onClick={handleBack}>
              <i className="bi bi-arrow-left"></i> Back
            </button>
          )}

          {currentStep < 3 ? (
            // Distinct keys stop React from reusing this button as the submit button,
            // which would make the "Continue" click on step 2 submit the form.
            <button key="next" type="button" className="btn btn-next" onClick={handleNext}>
              Continue <i className="bi bi-arrow-right"></i>
            </button>
          ) : (
            <button key="submit" type="submit" className="btn btn-submit" disabled={loading}>
              {loading ? (
                <><span className="spinner-border spinner-border-sm"></span> Creating account...</>
              ) : (
                <>Create account <i className="bi bi-arrow-right"></i></>
              )}
            </button>
          )}
        </div>
      </form>

      <div className="registration-footer">
        <p className="footer-text">
          Already have an account? <Link to="/login" className="footer-link">Log in</Link>
        </p>
        <p className="footer-text">
          Offering home services? <Link to="/register/provider" className="footer-link">Apply as a provider</Link>
        </p>
      </div>
    </RegisterShell>
  );
};

export default RegisterResident;
